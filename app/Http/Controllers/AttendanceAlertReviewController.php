<?php

namespace App\Http\Controllers;

use App\Models\AttendanceAlertReview;
use App\Models\FieldAuditItem;
use App\Models\PayrollPeriod;
use App\Models\WorkerAssignment;
use App\Services\AttendanceControlsService;
use App\Services\NotificationService;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AttendanceAlertReviewController extends Controller
{
    public function __construct(private NotificationService $notification) {}

    public function index(Request $request, AttendanceControlsService $controls): View
    {
        $filters = $request->validate([
            'type' => ['nullable', 'in:unassigned,multiple_requests,pending_correction'],
            'q' => ['nullable', 'string', 'max:255'],
        ]);
        $type = $filters['type'] ?? '';
        $search = trim($filters['q'] ?? '');
        // Primero lo que alguien está esperando (conflictos y correcciones); dentro de cada tipo, por apellido.
        $order = ['multiple_requests' => 0, 'pending_correction' => 1, 'unassigned' => 2];
        $rows = $controls->inconsistencies($search)
            ->when($type !== '', fn (Collection $items) => $items->where('type', $type))
            ->sortBy(fn (array $row) => $order[$row['type']])
            ->values();
        $rows = $this->paginateRows($rows, $request, 'page');
        $workers = new EloquentCollection($rows->getCollection()->pluck('worker')->all());
        $workers->load(['positionCategory', 'groups' => fn ($query) => $query->wherePivotNull('left_at')]);
        $lastAssignments = WorkerAssignment::query()
            ->whereIn('worker_id', $workers->pluck('id'))
            ->where('status', 'closed')
            ->with('projectWork')
            ->orderByDesc('end_date')
            ->orderByDesc('id')
            ->get()
            ->unique('worker_id')
            ->keyBy('worker_id');

        return view('human_resources.controls.index', [
            'type' => $type,
            'search' => $search,
            'counts' => $controls->inconsistencyCounts(),
            'rows' => $rows,
            'lastAssignments' => $lastAssignments,
            'projectWorks' => $this->visibleProjectWorks('hr_assignments', 'update')->with('project')->orderBy('name')->get(),
            'weeklyPending' => $this->weeklyPendingCount($controls),
            'weeklyNotice' => $this->weeklyNotice($controls),
        ]);
    }

    /** Alertas sin revisar y trabajador-día sin verificar del último periodo terminado. */
    private function weeklyPendingCount(AttendanceControlsService $controls): int
    {
        $period = PayrollPeriod::query()->whereDate('end_date', '<', today())->orderByDesc('end_date')->first();
        if (! $period) {
            return 0;
        }

        $reviewed = AttendanceAlertReview::query()->whereDate('period_start', $period->start_date)->pluck('alert_key');

        return $controls->weeklyAlerts($period)->whereNotIn('key', $reviewed)->count()
            + FieldAuditItem::query()->whereDate('period_start', $period->start_date)->whereNull('result')->count();
    }

    public function weekly(Request $request, AttendanceControlsService $controls): View
    {
        $filters = $request->validate([
            'period' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $periods = PayrollPeriod::query()->orderByDesc('start_date')->get();
        $period = isset($filters['period'])
            ? $periods->first(fn (PayrollPeriod $item) => $item->start_date->toDateString() === $filters['period'])
            // Por defecto, el último periodo terminado (los futuros aún no tienen asistencias que revisar).
            : ($periods->first(fn (PayrollPeriod $item) => $item->end_date->lt(today())) ?? $periods->first());

        if (isset($filters['period']) && ! $period) {
            abort(404);
        }

        $alerts = $period ? $controls->weeklyAlerts($period) : collect();
        $reviews = $period
            ? AttendanceAlertReview::query()->whereDate('period_start', $period->start_date)->with('reviewedBy')->get()->keyBy('alert_key')
            : collect();
        $sampleItems = $period
            ? FieldAuditItem::query()->whereDate('period_start', $period->start_date)
                ->with(['workerAttendance.worker', 'workerAttendance.projectWork', 'generatedBy', 'checkedBy'])
                ->orderBy('id')
                ->get()
            : collect();
        $weeklyNotice = $this->weeklyNotice($controls);

        return view('human_resources.controls.show', [
            'periods' => $periods,
            'period' => $period,
            'alerts' => $alerts,
            'reviews' => $reviews,
            'sampleItems' => $sampleItems,
            'sampleGenerated' => $sampleItems->isNotEmpty(),
            'weeklyNotice' => $weeklyNotice,
            'inconsistencyTotal' => $controls->inconsistencyCount(),
            'weeklyPending' => $this->weeklyPendingCount($controls),
        ]);
    }

    public function review(Request $request, AttendanceControlsService $controls): RedirectResponse
    {
        $data = $request->validate([
            'period_start' => ['required', 'date_format:Y-m-d'],
            'alert_key' => ['required', 'string', 'max:255'],
            'note' => ['required', 'string', 'max:500'],
        ]);
        $period = PayrollPeriod::query()->whereDate('start_date', $data['period_start'])->firstOrFail();
        $alert = $controls->weeklyAlerts($period)->firstWhere('key', $data['alert_key']);
        abort_unless($alert, 404);

        $review = AttendanceAlertReview::query()->firstOrNew([
            'period_start' => $data['period_start'],
            'alert_key' => $data['alert_key'],
        ]);
        $action = $review->exists ? 'update' : 'create';
        $review->fill([
            'note' => trim($data['note']),
            'reviewed_by_user_id' => $request->user()->id,
            'reviewed_at' => now(),
        ]);
        $review->save();

        $this->notification->send([
            'type' => 'AttendanceAlertReview',
            'action_by' => $request->user()->id,
            'model_action' => $action,
            'model_id' => $review->id,
            'data' => 'marcó la alerta '.$alert['title'].' del '.$data['period_start'].' como revisada. Motivo: '.Str::limit($data['note'], 120),
        ]);

        return to_route('human_resources.controls.weekly', ['period' => $data['period_start']])
            ->with('success', 'La alerta quedó marcada como revisada.');
    }

    public function generateSample(Request $request, AttendanceControlsService $controls): RedirectResponse
    {
        $data = $request->validate([
            'period_start' => ['required', 'date_format:Y-m-d'],
        ]);
        $period = PayrollPeriod::query()->whereDate('start_date', $data['period_start'])->firstOrFail();

        if (FieldAuditItem::query()->whereDate('period_start', $period->start_date)->exists()) {
            return to_route('human_resources.controls.weekly', ['period' => $data['period_start']])
                ->with('info', 'La muestra de este periodo ya fue generada.');
        }

        $selected = $controls->sampleCandidates($period)
            ->sortBy(fn ($attendance) => hash('sha256', $period->start_date->toDateString().':'.$attendance->id))
            ->take(8)
            ->values();

        if ($selected->isEmpty()) {
            return to_route('human_resources.controls.weekly', ['period' => $data['period_start']])
                ->with('info', 'No hay registros elegibles para generar una muestra.');
        }

        $items = DB::transaction(function () use ($selected, $period, $request): Collection {
            $lockedPeriod = PayrollPeriod::query()->lockForUpdate()->findOrFail($period->id);
            if (FieldAuditItem::query()->whereDate('period_start', $lockedPeriod->start_date)->exists()) {
                return collect();
            }

            return $selected->map(fn ($attendance) => FieldAuditItem::create([
                'period_start' => $lockedPeriod->start_date->toDateString(),
                'worker_attendance_id' => $attendance->id,
                'generated_by_user_id' => $request->user()->id,
            ]));
        });

        if ($items->isEmpty()) {
            return to_route('human_resources.controls.weekly', ['period' => $data['period_start']])
                ->with('info', 'La muestra de este periodo ya fue generada.');
        }

        $this->notification->send([
            'type' => 'FieldAuditItem',
            'action_by' => $request->user()->id,
            'model_action' => 'create',
            'model_id' => $items->first()->id,
            'data' => 'generó una muestra de '.$items->count().' trabajador-día para el periodo '.$data['period_start'].'.',
        ]);

        return to_route('human_resources.controls.weekly', ['period' => $data['period_start']])
            ->with('success', 'Se generó la muestra de campo.');
    }

    public function updateSample(Request $request, FieldAuditItem $fieldAuditItem): RedirectResponse
    {
        $data = $request->validate([
            'result' => ['required', 'in:ok,mismatch'],
            'note' => ['nullable', 'string', 'max:500', 'required_if:result,mismatch'],
        ]);
        $beforeResult = match ($fieldAuditItem->result) {
            'ok' => 'Coincide',
            'mismatch' => 'Discrepancia',
            default => 'Sin verificar',
        };
        $fieldAuditItem->update([
            'result' => $data['result'],
            'note' => trim($data['note'] ?? '') ?: null,
            'checked_by_user_id' => $request->user()->id,
            'checked_at' => now(),
        ]);

        $this->notification->send([
            'type' => 'FieldAuditItem',
            'action_by' => $request->user()->id,
            'model_action' => 'update',
            'model_id' => $fieldAuditItem->id,
            'data' => 'verificó trabajador-día '.$fieldAuditItem->worker_attendance_id.': '.$beforeResult.' → '
                .($data['result'] === 'ok' ? 'Coincide' : 'Discrepancia')
                .(filled($data['note'] ?? null) ? ' · Nota: '.Str::limit($data['note'], 120) : ''),
        ]);

        return to_route('human_resources.controls.weekly', ['period' => $fieldAuditItem->period_start->toDateString()])
            ->with('success', 'Se guardó el resultado de campo.');
    }

    private function paginateRows(Collection $rows, Request $request, string $pageName): LengthAwarePaginator
    {
        $page = max(1, $request->integer($pageName, 1));
        $paginator = new LengthAwarePaginator(
            $rows->forPage($page, 25)->values(),
            $rows->count(),
            25,
            $page,
            ['path' => $request->url(), 'pageName' => $pageName],
        );

        return $paginator->appends($request->except($pageName));
    }

    private function weeklyNotice(AttendanceControlsService $controls): ?string
    {
        if (! now()->isMonday() && ! now()->isFriday()) {
            return null;
        }

        $previousPeriod = PayrollPeriod::query()
            ->whereDate('end_date', '<', today())
            ->orderByDesc('end_date')
            ->first();

        return $previousPeriod
            ? 'Controles semanales: '.$controls->weeklyAlerts($previousPeriod)->count().' alerta(s) del periodo anterior.'
            : null;
    }
}
