<?php

namespace App\Services;

use App\Models\ProjectWork;
use App\Models\RestRequest;
use App\Models\User;
use App\Models\Worker;
use App\Models\WorkerAssignment;
use App\Models\WorkerAttendance;
use App\Models\WorkerVacation;
use Carbon\Carbon;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class RestRequestService
{
    public function __construct(private readonly NotificationService $notification) {}

    public function propose(ProjectWork $work, array $worker_ids, array $dates, ?string $reason, User $actor): array
    {
        abort_unless($actor->can('hr_rest_requests.create'), 403);
        abort_unless(ProjectWork::query()->visibleTo($actor, 'hr_rest_requests', 'create')->whereKey($work->id)->exists(), 403);

        $dates = collect($dates)->unique()->sort()->values()->all();
        $errors = collect();
        $created = 0;
        foreach (array_unique(array_map('intval', $worker_ids)) as $worker_id) {
            $worker = Worker::query()->find($worker_id);
            if (! $worker) {
                $errors->push("Trabajador {$worker_id}: no existe.");

                continue;
            }

            try {
                $request = DB::transaction(function () use ($work, $dates, $reason, $actor, $worker): RestRequest {
                    Worker::query()->lockForUpdate()->findOrFail($worker->id);
                    $this->assertProposalAllowed($worker, $work, $dates);
                    $rest = RestRequest::create([
                        'worker_id' => $worker->id,
                        'project_work_id' => $work->id,
                        'dates' => $dates,
                        'reason' => filled($reason) ? trim($reason) : null,
                        'proposed_by_user_id' => $actor->id,
                        'status' => 'pending',
                    ]);
                    $this->audit($rest, $actor, 'create', "propuso descanso para {$this->name($worker)} en {$work->name}: ".$this->formatDates($dates).'.');

                    return $rest;
                }, 3);
                $created++;
            } catch (DomainException $exception) {
                $errors->push("{$this->name($worker)}: {$exception->getMessage()}");
            }
        }

        return compact('created', 'errors');
    }

    public function approvableDates(RestRequest $request): array
    {
        return collect($request->dates ?? [])
            ->filter(fn (string $date): bool => $date >= today()->toDateString()
                && ! $this->hasAttendance($request->worker_id, $date)
                && ! $this->hasVacation($request->worker_id, $date))
            ->values()
            ->all();
    }

    public function resolve(RestRequest $request, string $action, ?string $resolution, User $actor): RestRequest
    {
        return DB::transaction(function () use ($request, $action, $resolution, $actor): RestRequest {
            Worker::query()->lockForUpdate()->findOrFail($request->worker_id);
            $request = RestRequest::query()->lockForUpdate()->findOrFail($request->id);
            if ($request->status !== 'pending') {
                throw new DomainException('La propuesta ya fue resuelta.');
            }

            $approvable = $this->approvableDates($request);
            if ($approvable === []) {
                throw new DomainException('La propuesta está vencida; no tiene días por aprobar.');
            }
            if (! in_array($action, ['approved', 'rejected'], true)) {
                throw new DomainException('La resolución no es válida.');
            }
            if ($action === 'rejected' && blank($resolution)) {
                throw new DomainException('Indica el motivo del rechazo.');
            }

            $discarded = array_values(array_diff($request->dates ?? [], $approvable));
            $worker = $request->worker;
            $before = $this->lastRest($worker);
            $request->update([
                'status' => $action,
                'approved_dates' => $action === 'approved' ? $approvable : null,
                'rejected_dates' => $action === 'rejected' ? $approvable : null,
                'resolved_by_user_id' => $actor->id,
                'resolved_at' => now(),
                'resolution' => $action === 'rejected'
                    ? trim((string) $resolution)
                    : ($discarded ? 'No se aprobaron: '.$this->formatDates($discarded).'.' : null),
            ]);

            $work = $request->projectWork;
            $detail = $action === 'approved'
                ? 'Descanso aprobado'
                : 'Descanso rechazado';
            $audit = "{$detail} para {$this->name($worker)} · {$work->name}, ".$this->formatDates($approvable)
                .'. Último descanso antes: '.($before['date'] ?? 'sin descanso registrado').'.';
            if ($discarded !== []) {
                $audit .= ' Días descartados: '.$this->formatDates($discarded).'.';
            }
            if ($action === 'rejected') {
                $audit .= ' Motivo: '.trim((string) $resolution).'.';
            }
            $this->audit($request, $actor, 'update', $audit);

            return $request->fresh(['worker', 'projectWork', 'proposedBy']);
        }, 3);
    }

    public function notifyRequesters(array $requests, User $actor): void
    {
        foreach (collect($requests)->groupBy('proposed_by_user_id') as $user_id => $items) {
            $messages = [];
            foreach ($items->groupBy('status') as $status => $group) {
                $label = $status === 'approved' ? 'aprobados' : 'rechazados';
                $entries = $group->map(fn (RestRequest $rest): string => "{$this->name($rest->worker)} ("
                    .$this->formatDates($status === 'approved' ? $rest->approved_dates : $rest->rejected_dates).')'
                    .($status === 'rejected' && filled($rest->resolution) ? ". Motivo: {$rest->resolution}" : ''))
                    ->implode('; ');
                $messages[] = "Descansos {$label} (".$group->count()."): {$entries}.";
            }
            $this->notification->sendToRecipients([
                'type' => 'RestRequest',
                'action_by' => $actor->id,
                'model_action' => 'update',
                'model_id' => $items->first()->id,
                'data' => implode(' ', $messages),
            ], [(int) $user_id]);
        }
    }

    public function notices(User $user): array
    {
        $notices = [];
        if ($user->can('hr_rest_requests.authorize')) {
            $requests = RestRequest::query()->visibleTo($user, 'hr_rest_requests', 'authorize')->pending()->with('worker')->get();
            $actionable = $requests->filter(fn (RestRequest $request): bool => $this->approvableDates($request) !== [])->count();
            if ($actionable > 0) {
                $notices[] = "{$actionable} descanso(s) propuesto(s) por aprobar en la bandeja.";
            }
        }

        if ($user->can('hr_rest_requests.create')) {
            $resolved = RestRequest::query()
                ->where('proposed_by_user_id', $user->id)
                ->whereIn('status', ['approved', 'rejected'])
                ->where('resolved_at', '>=', now()->subDays(2))
                ->with('worker')
                ->latest('resolved_at')
                ->get();
            foreach ($resolved->groupBy('status') as $status => $items) {
                $label = $status === 'approved' ? 'aprobados' : 'rechazados';
                $entries = $items->map(fn (RestRequest $request): string => "{$this->name($request->worker)} ("
                    .$this->formatDates($status === 'approved' ? $request->approved_dates : $request->rejected_dates).')'
                    .($status === 'rejected' && filled($request->resolution) ? ". Motivo: {$request->resolution}" : ''))
                    ->implode('; ');
                $notices[] = "Descansos {$label} (".$items->count()."): {$entries}.";
            }
        }

        return $notices;
    }

    public function lastRest(Worker $worker): array
    {
        $lastAttendance = WorkerAttendance::query()
            ->where('worker_id', $worker->id)
            ->where('incident', 'rest')
            ->whereNull('voided_at')
            ->whereDate('date', '<=', today())
            ->with('projectWork')
            ->latest('date')
            ->first();

        $approved = RestRequest::query()->where('worker_id', $worker->id)->where('status', 'approved')
            ->with('projectWork')->get()
            ->flatMap(fn (RestRequest $request): Collection => collect($request->approved_dates ?? [])
                ->filter(fn (string $date): bool => $date <= today()->toDateString())
                ->map(fn (string $date): array => ['date' => $date, 'work' => $request->projectWork->name]));
        $approvedLast = $approved->sortByDesc('date')->first();
        $attendanceDate = $lastAttendance?->date?->toDateString();
        $latest = $approvedLast && (! $attendanceDate || $approvedLast['date'] > $attendanceDate)
            ? $approvedLast
            : ($attendanceDate ? ['date' => $attendanceDate, 'work' => $lastAttendance->projectWork?->name] : null);

        $next = RestRequest::query()->where('worker_id', $worker->id)->where('status', 'approved')
            ->get()->flatMap(fn (RestRequest $request): Collection => collect($request->approved_dates ?? [])
            ->filter(fn (string $date): bool => $date > today()->toDateString()))
            ->sort()->first();
        // Sin descanso registrado se cuentan todos los días trabajados capturados (como en el prototipo).
        $worked = WorkerAttendance::query()->where('worker_id', $worker->id)
            ->when($latest, fn ($query) => $query->whereDate('date', '>', $latest['date']))
            ->whereDate('date', '<=', today())
            ->whereNull('voided_at')
            ->whereIn('incident', ['attendance', 'rest_worked', 'vacation_worked'])
            ->count();
        if (! $latest) {
            return ['date' => null, 'work' => null, 'days_ago' => null, 'days_worked' => $worked, 'next' => $next ? Carbon::parse($next) : null];
        }

        return [
            'date' => Carbon::parse($latest['date']),
            'work' => $latest['work'],
            'days_ago' => Carbon::parse($latest['date'])->diffInDays(today()),
            'days_worked' => $worked,
            'next' => $next ? Carbon::parse($next) : null,
        ];
    }

    public function statusLabel(RestRequest $request): string
    {
        return $request->statusLabel($request->status === 'pending' && $this->approvableDates($request) === []);
    }

    private function assertProposalAllowed(Worker $worker, ProjectWork $work, array $dates): void
    {
        if ($worker->status === 'merged' || $worker->status === 'terminated') {
            throw new DomainException('La persona no está activa en la Obra.');
        }
        if ($dates === []) {
            throw new DomainException('Elige al menos un día.');
        }

        $existing = RestRequest::query()->where('worker_id', $worker->id)
            ->whereIn('status', ['pending', 'approved'])->get();
        $existingDates = $existing->flatMap(fn (RestRequest $request): array => $request->status === 'approved'
            ? ($request->approved_dates ?? [])
            : ($request->dates ?? []))->all();

        foreach ($dates as $date) {
            if ($date < today()->toDateString() || $date > today()->addDays(13)->toDateString()) {
                throw new DomainException('Solo se proponen días de hoy en adelante y dentro de las próximas 2 semanas.');
            }
            $assigned = WorkerAssignment::query()->where('worker_id', $worker->id)
                ->where('project_work_id', $work->id)->where('status', '!=', 'voided')
                ->whereDate('start_date', '<=', $date)
                ->where(fn (Builder $query) => $query->whereNull('end_date')->orWhereDate('end_date', '>=', $date))
                ->exists();
            if (! $assigned) {
                throw new DomainException("No estaba en el padrón de {$work->name} el {$this->formatDates([$date])}.");
            }
            if ($this->hasAttendance($worker->id, $date)) {
                throw new DomainException("El {$this->formatDates([$date])} ya está capturado.");
            }
            if ($this->hasVacation($worker->id, $date)) {
                throw new DomainException("Tiene vacaciones el {$this->formatDates([$date])}.");
            }
            if (in_array($date, $existingDates, true)) {
                throw new DomainException("Ya tiene un descanso propuesto o aprobado el {$this->formatDates([$date])}.");
            }
        }
    }

    private function hasAttendance(int $worker_id, string $date): bool
    {
        return WorkerAttendance::query()->where('worker_id', $worker_id)
            ->whereDate('date', $date)->whereNull('voided_at')->exists();
    }

    private function hasVacation(int $worker_id, string $date): bool
    {
        return WorkerVacation::query()->where('worker_id', $worker_id)
            ->whereIn('status', ['requested', 'approved', 'in_progress'])
            ->whereDate('start_date', '<=', $date)->whereDate('end_date', '>=', $date)->exists();
    }

    private function audit(RestRequest $request, User $actor, string $action, string $data): void
    {
        $this->notification->send([
            'type' => 'RestRequest',
            'action_by' => $actor->id,
            'model_action' => $action,
            'model_id' => $request->id,
            'data' => $data,
        ]);
    }

    private function name(Worker $worker): string
    {
        return trim("{$worker->first_name} {$worker->last_name}");
    }

    private function formatDates(array $dates): string
    {
        return collect($dates)->map(fn (string $date): string => Carbon::parse($date)->format('d/m'))->implode(', ');
    }
}
