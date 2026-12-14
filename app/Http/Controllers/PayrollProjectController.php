<?php

namespace App\Http\Controllers;

use App\Models\PayrollAdjustment;
use App\Models\PayrollAdjustmentCompensation;
use App\Models\PayrollPeriod;
use App\Models\PayrollProject;
use App\Models\PayrollSetting;
use App\Models\ProjectWork;
use App\Models\User;
use App\Models\Worker;
use App\Models\WorkerAttendance;
use App\Services\NotificationService;
use App\Services\PayrollAdjustmentService;
use App\Services\PayrollProjectCalculator;
use App\Services\SavingsMovementService;
use App\Services\WorkerLoanLedger;
use Carbon\Carbon;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PayrollProjectController extends Controller
{
    public function __construct(
        private readonly PayrollProjectCalculator $calculator,
        private readonly NotificationService $notification,
        private readonly WorkerLoanLedger $loanLedger,
        private readonly SavingsMovementService $savings,
        private readonly PayrollAdjustmentService $adjustments,
    ) {}

    public function index(Request $request): View
    {
        $filters = $request->validate(['period' => ['nullable', 'date_format:Y-m-d'], 'project' => ['nullable', 'integer', 'min:1']]);
        $default = today()->startOfWeek(Carbon::FRIDAY)->subWeek();
        if (now()->lt($default->copy()->addWeek()->setHour(PayrollSetting::current()->overtime_deadline_hour))) {
            $default->subWeek();
        }
        $start = isset($filters['period']) ? Carbon::parse($filters['period']) : $default;
        if (! $start->isFriday() || $start->gt(today())) {
            throw ValidationException::withMessages(['period' => 'Selecciona el viernes de un periodo que ya inició.']);
        }
        $end = $start->copy()->addDays(6);
        $period = PayrollPeriod::query()->whereDate('start_date', $start)->first()
            ?? PayrollPeriod::query()->firstOrCreate(
                ['year' => $end->isoWeekYear(), 'week_number' => $end->isoWeek()],
                ['start_date' => $start->toDateString(), 'end_date' => $end->toDateString(), 'cutoff_date' => $end->toDateString()],
            );
        if (! $period->start_date->isSameDay($start) || ! $period->end_date->isSameDay($end)) {
            throw ValidationException::withMessages(['period' => 'La semana coincide con un periodo registrado con otras fechas.']);
        }

        $schedule = $this->calculator->schedule($period);
        $range_start = $schedule['dates'][0];
        $attendance_sites = WorkerAttendance::query()->whereNull('voided_at')->whereBetween('date', [$range_start, $end->toDateString()])
            ->whereIn('worker_id', Worker::query()->select('id'))->select('project_work_id');
        $assignment_sites = DB::table('worker_assignments')->where('status', '!=', 'voided')
            ->whereDate('start_date', '<=', $end)->where(fn ($query) => $query->whereNull('end_date')->orWhereDate('end_date', '>=', $range_start))
            ->whereIn('worker_id', Worker::query()->select('id'))->select('project_work_id');
        $projects = ProjectWork::query()->where(fn ($query) => $query->whereIn('id', $attendance_sites)->orWhereIn('id', $assignment_sites))
            ->distinct()->orderBy('project_id')->pluck('project_id');
        if ($projects->isNotEmpty()) {
            $timestamp = now();
            PayrollProject::query()->toBase()->upsert($projects->map(fn ($id) => [
                'project_id' => $id, 'payroll_period_id' => $period->id,
                'created_at' => $timestamp, 'updated_at' => $timestamp,
            ])->all(), ['payroll_period_id', 'project_id'], ['project_id']);
        }
        $this->adjustments->applyPending();
        $payroll_projects = PayrollProject::query()->where('payroll_period_id', $period->id)->with('project')->get()
            ->sortBy(fn ($payroll) => $payroll->project->name)->values();
        $selected = $payroll_projects->firstWhere('project_id', $filters['project'] ?? null) ?? $payroll_projects->first();

        return view('human_resources.payroll-projects.index', compact('period', 'payroll_projects', 'selected'));
    }

    public function show(Request $request, PayrollProject $payrollProject): View
    {
        $payrollProject->load(['project', 'payrollPeriod', 'reviewedBy']);
        $site_reviews = $payrollProject->sites_reviewed ?? [];
        $reviewers = User::query()->whereIn('id', array_column($site_reviews, 'by'))->pluck('name', 'id');
        $sites = ProjectWork::query()->whereIn('id', array_keys($site_reviews))->pluck('name', 'id');
        $changes = [];
        if ($request->user()->can('hr_payroll.view') && $payrollProject->review_snapshot !== null) {
            $changes = $this->calculator->reviewChanges($payrollProject);
        }

        return view('human_resources.payroll-projects.show', compact('payrollProject', 'site_reviews', 'reviewers', 'sites', 'changes'));
    }

    public function hr(Request $request): View
    {
        $filters = $request->validate([
            'period' => ['nullable', 'date_format:Y-m-d'],
            'project' => ['nullable', 'integer', 'min:1'],
            'site_id' => ['nullable', 'integer', 'min:1'],
            'worker_group_id' => ['nullable', 'integer', 'min:1'],
            'q' => ['nullable', 'string', 'max:255'],
        ]);
        $this->adjustments->applyPending();
        // Además de los periodos con nómina, se listan el actual y el siguiente para programar un pago anticipado.
        $current_start = today()->startOfWeek(Carbon::FRIDAY);
        $with_payroll = PayrollProject::query()->distinct()->pluck('payroll_period_id')->all();
        $periods = PayrollPeriod::query()
            ->where(fn ($query) => $query->whereIn('id', $with_payroll)
                ->orWhere(fn ($upcoming) => $upcoming->where('status', 'open')
                    ->whereDate('start_date', '>=', $current_start->toDateString())
                    ->whereDate('start_date', '<=', $current_start->copy()->addWeek()->toDateString())))
            ->orderByDesc('start_date')->get();
        $period = isset($filters['period'])
            ? $periods->first(fn ($item) => $item->start_date->isSameDay($filters['period']))
            : ($periods->first(fn ($item) => in_array($item->id, $with_payroll)) ?? $periods->first());
        if (isset($filters['period']) && ! $period) {
            throw ValidationException::withMessages(['period' => 'No hay nómina para el periodo seleccionado.']);
        }
        $payroll_projects = $period
            ? PayrollProject::query()->where('payroll_period_id', $period->id)->with('project')->get()
                ->sortBy(fn ($item) => $item->project->name)->values()
            : collect();
        $selected = $payroll_projects->firstWhere('project_id', $filters['project'] ?? null)
            ?? $payroll_projects->firstWhere('status', 'reviewed')
            ?? $payroll_projects->first();
        $can_change_cutoff = $period !== null
            && $request->user()->can('hr_payroll.update')
            && ! $request->user()->hasRole('admin');
        $cutoff_blocked = match (true) {
            $period === null => null,
            in_array($period->status, ['authorized', 'paid'], true) => 'El periodo ya está autorizado.',
            $payroll_projects->contains(fn (PayrollProject $item) => $item->status !== 'open')
                => 'Algún Proyecto ya se revisó; regrésalo al Revisor antes de cambiar la fecha de pago.',
            default => null,
        };
        $origin_periods = $can_change_cutoff
            ? PayrollPeriod::query()->whereDate('start_date', '<', $period->start_date)->orderByDesc('start_date')->get()
            : collect();
        $can_register_adjustment = $can_change_cutoff && $period->status === 'open' && $origin_periods->isNotEmpty();
        $adjustment_workers = $can_register_adjustment
            ? Worker::query()->orderBy('last_name')->orderBy('first_name')->get(['id', 'first_name', 'last_name'])
            : collect();
        $automatic_adjustments = $request->user()->can('hr_payroll.update') && ! $request->user()->hasRole('admin')
            ? PayrollAdjustment::query()->where('source', 'automatic')->where('created_at', '>=', now()->subDays(7))->count()
            : 0;
        $pending_compensations = $request->user()->can('hr_payroll.update') && ! $request->user()->hasRole('admin')
            ? PayrollAdjustmentCompensation::query()->whereNull('applied_adjustment_id')->count()
            : 0;

        return view('human_resources.payroll-projects.hr', compact(
            'periods', 'period', 'payroll_projects', 'selected', 'can_change_cutoff', 'cutoff_blocked',
            'origin_periods', 'can_register_adjustment', 'adjustment_workers', 'automatic_adjustments', 'pending_compensations',
        ));
    }

    public function close(Request $request, PayrollProject $payrollProject): RedirectResponse
    {
        $this->authorizeHrUpdate($request);
        $request->validate([]);
        $this->adjustments->applyPending();
        try {
            $message = DB::transaction(function () use ($request, $payrollProject): string {
                $projects = PayrollProject::query()->where('payroll_period_id', $payrollProject->payroll_period_id)
                    ->orderBy('id')->lockForUpdate()->get();
                $project = $projects->findOrFail($payrollProject->id);
                if ($project->status !== 'reviewed') {
                    throw new DomainException('Solo se puede cerrar un Proyecto revisado.');
                }
                $period = PayrollPeriod::query()->lockForUpdate()->findOrFail($project->payroll_period_id);
                if (in_array($period->status, ['authorized', 'paid'], true)) {
                    throw new DomainException('No se puede cerrar un Proyecto de un periodo autorizado o pagado.');
                }
                $project->setRelation('payrollPeriod', $period);

                $rows = $this->calculator->reviewData($project, include_amounts: true)['rows'];
                $incomplete = $rows->flatMap(fn ($row) => collect($row['incomplete'] ?? [])
                    ->map(fn ($reason) => $row['name'].': '.$reason));
                if ($incomplete->isNotEmpty()) {
                    throw new DomainException('No se puede cerrar: '.$incomplete->take(5)->implode('; '));
                }

                $total_cents = 0;
                foreach ($rows as $row) {
                    $total_cents += (int) round($row['final_amount'] * 100);
                    $project->entries()->updateOrCreate(
                        ['worker_id' => $row['worker_id']],
                        ['frozen_row' => $row],
                    );

                    if (! $row['principal']) {
                        continue;
                    }
                    $worker = Worker::query()->findOrFail($row['worker_id']);
                    $loan_cents = (int) round($row['loan'] * 100);
                    if ($loan_cents > 0) {
                        $this->loanLedger->recordInstallments(
                            $worker, $period->start_date, $project->project_id, $loan_cents, $request->user()->id,
                        );
                    }
                    $available_cents = (int) round((
                        array_sum($row['day_amounts']) + $row['overtime_amount'] + $row['incentive_amount']
                        + $row['adjustments'] + $row['reimbursement'] - $row['material'] - $row['alimony'] - $row['infonavit'] - $row['other']
                    ) * 100) - $loan_cents;
                    $savings = $this->savings->recordPayroll(
                        $worker, $period->start_date, $project->project_id, $available_cents,
                        (int) round($row['savings'] * 100), $request->user()->id,
                    );
                    if ($savings['contribution_cents'] !== (int) round($row['savings'] * 100)
                        || $savings['payout_cents'] !== (int) round($row['savings_payout'] * 100)) {
                        throw new DomainException("Cambió el cálculo de caja de ahorro de {$row['name']}; vuelve a revisar la nómina.");
                    }
                }

                $project->update([
                    'status' => 'closed', 'closed_by_user_id' => $request->user()->id, 'closed_at' => now(),
                    'frozen_total' => $total_cents / 100, 'returned_comment' => null,
                    'returned_by_user_id' => null, 'returned_at' => null,
                ]);
                $remaining = $projects->where('status', '!=', 'closed');
                if ($period->status === 'open'
                    && ! $remaining->contains(fn ($item) => $this->calculator->reviewData($item, include_amounts: true)['rows']->isNotEmpty())
                    && ($rows->isNotEmpty() || PayrollProject::query()->where('payroll_period_id', $period->id)->where('status', 'closed')
                        ->whereHas('entries', fn ($query) => $query->whereNotNull('frozen_row'))->exists())) {
                    $period->update(['status' => 'closed']);
                }
                $total = number_format($total_cents / 100, 2, '.', ',');
                $period_label = $period->start_date->format('d/m/Y').'–'.$period->end_date->format('d/m/Y');
                $data = "Proyecto cerrado por RH: {$project->project->name} · {$period_label} · total \${$total}";
                $this->notification->send([
                    'type' => 'PayrollProject', 'action_by' => $request->user()->id,
                    'model_action' => 'update', 'model_id' => $project->id, 'data' => $data,
                ]);

                return "Se cerró la nómina del Proyecto {$project->project->name}.";
            }, 3);
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', $message);
    }

    public function backToReviewer(Request $request, PayrollProject $payrollProject): RedirectResponse
    {
        $this->authorizeHrUpdate($request);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        try {
            $message = DB::transaction(function () use ($request, $payrollProject, $data): string {
                $project = PayrollProject::query()->with('project')->lockForUpdate()->findOrFail($payrollProject->id);
                if ($project->status !== 'reviewed') {
                    throw new DomainException('Solo se puede regresar al Revisor un Proyecto revisado.');
                }
                $project->update([
                    'status' => 'open', 'review_snapshot' => null, 'sites_reviewed' => [],
                    'reviewed_by_user_id' => null, 'reviewed_at' => null,
                    'returned_comment' => $data['reason'], 'returned_by_user_id' => $request->user()->id,
                    'returned_at' => now(),
                ]);
                $this->notification->send([
                    'type' => 'PayrollProject', 'action_by' => $request->user()->id,
                    'model_action' => 'update', 'model_id' => $project->id,
                    'data' => "regresó {$project->project->name} al Revisor: {$data['reason']}",
                ]);

                return "Se regresó {$project->project->name} al Revisor.";
            }, 3);
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', $message);
    }

    public function reopen(Request $request, PayrollProject $payrollProject): RedirectResponse
    {
        $this->authorizeHrUpdate($request);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        return $this->reopenProject($request, $payrollProject, $data['reason'], false);
    }

    public function returnToHr(Request $request, PayrollProject $payrollProject): RedirectResponse
    {
        $data = $request->validate(['returned_comment' => ['required', 'string', 'max:1000']]);

        return $this->reopenProject($request, $payrollProject, $data['returned_comment'], true);
    }

    private function reopenProject(Request $request, PayrollProject $payrollProject, string $reason, bool $returned): RedirectResponse
    {
        try {
            $message = DB::transaction(function () use ($request, $payrollProject, $reason, $returned): string {
                $project = PayrollProject::query()->with(['project', 'payrollPeriod'])
                    ->lockForUpdate()->findOrFail($payrollProject->id);
                $period = PayrollPeriod::query()->lockForUpdate()->findOrFail($project->payroll_period_id);
                if ($project->status !== 'closed') {
                    throw new DomainException('Solo se puede reabrir un Proyecto cerrado.');
                }
                if (in_array($period->status, ['authorized', 'paid'], true)) {
                    throw new DomainException('No se puede reabrir un Proyecto de un periodo autorizado.');
                }

                $this->loanLedger->reverseInstallments(
                    $period->start_date, $project->project_id, $reason, $request->user()->id,
                );
                $this->savings->reversePayroll(
                    $period->start_date, $project->project_id, $reason, $request->user()->id,
                );
                $this->adjustments->compensateReopening($project, $reason, $request->user());
                $project->entries()->update(['frozen_row' => null]);
                $project->update([
                    'status' => 'reviewed', 'closed_by_user_id' => null, 'closed_at' => null, 'frozen_total' => null,
                    ...($returned ? ['returned_comment' => $reason, 'returned_by_user_id' => $request->user()->id, 'returned_at' => now()] : []),
                ]);
                if ($period->status === 'closed') {
                    $period->update(['status' => 'open']);
                }
                $this->notification->send([
                    'type' => 'PayrollProject', 'action_by' => $request->user()->id,
                    'model_action' => 'update', 'model_id' => $project->id,
                    'data' => ($returned ? 'devolvió a RH jefe ' : 'reabrió ').$project->project->name.": {$reason}",
                ]);

                return $returned ? "Se devolvió {$project->project->name} a RH jefe." : "Se reabrió {$project->project->name}.";
            }, 3);
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', $message);
    }

    public function siteReviewed(Request $request, PayrollProject $payrollProject): RedirectResponse
    {
        $data = $request->validate(['site_id' => ['required', 'integer'], 'reviewed' => ['required', 'boolean']]);

        return $this->transition($request, $payrollProject, function (PayrollProject $project, array $review) use ($data, $request): string {
            if (! $review['sites']->contains('id', $data['site_id'])) {
                throw new DomainException('La Obra no pertenece a la revisión de este Proyecto.');
            }
            $site = $review['sites']->firstWhere('id', $data['site_id']);
            $sites = $project->sites_reviewed ?? [];
            if ($data['reviewed']) {
                $sites[$site->id] = ['by' => $request->user()->id, 'at' => now()->toDateTimeString()];
            } else {
                unset($sites[$site->id]);
            }
            $project->update(['sites_reviewed' => $sites]);

            return $data['reviewed'] ? "marcó {$site->name} como revisada." : "quitó la revisión de {$site->name}.";
        });
    }

    public function review(Request $request, PayrollProject $payrollProject): RedirectResponse
    {
        return $this->transition($request, $payrollProject, function (PayrollProject $project, array $review) use ($request): string {
            if ($review['rows']->isEmpty() || $review['sites']->pluck('id')->diff(array_keys($project->sites_reviewed ?? []))->isNotEmpty()) {
                throw new DomainException('Hay Obras pendientes de revisión.');
            }
            $project->update([
                'status' => 'reviewed', 'reviewed_by_user_id' => $request->user()->id, 'reviewed_at' => now(),
                'review_snapshot' => $this->calculator->snapshot($review),
            ]);

            return 'revisó el Proyecto '.$project->project->name.'.';
        });
    }

    private function transition(Request $request, PayrollProject $project, callable $action): RedirectResponse
    {
        try {
            $message = DB::transaction(function () use ($request, $project, $action): string {
                $locked = PayrollProject::query()->with(['project', 'payrollPeriod'])->lockForUpdate()->findOrFail($project->id);
                if ($locked->status !== 'open') {
                    throw new DomainException('El Proyecto ya no está abierto para revisión.');
                }
                $data = $this->calculator->reviewData($locked);
                if (! $data['period_ended']) {
                    throw new DomainException('El periodo aún no cierra: las HE del '.Carbon::parse($data['cutoff_date'])->format('d/m')
                        .' se reciben hasta el '.$data['deadline']->format('d/m \a \l\a\s H:i').'.');
                }
                $message = $action($locked, $data);
                $this->notification->send([
                    'type' => 'PayrollProject', 'action_by' => $request->user()->id, 'model_action' => 'update',
                    'model_id' => $locked->id, 'data' => $message,
                ]);

                return 'Se '.$message;
            }, 3);
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', $message);
    }

    private function authorizeHrUpdate(Request $request): void
    {
        $user = $request->user();
        abort_unless(
            $user instanceof User && $user->can('hr_payroll.update')
                && $user->can('hr_amounts.view') && ! $user->hasRole('admin'),
            403,
        );
    }

    public function export(Request $request, PayrollProject $payrollProject): StreamedResponse
    {
        $filters = $request->validate([
            'site_id' => ['nullable', 'integer'], 'worker_group_id' => ['nullable', 'integer'], 'q' => ['nullable', 'string', 'max:255'],
        ]);
        $data = $this->calculator->reviewData($payrollProject);
        $rows = $this->calculator->filterRows($data['rows'], $filters);

        return response()->streamDownload(function () use ($data, $rows): void {
            $stream = fopen('php://output', 'wb');
            fputcsv($stream, ['Trabajador', 'Cuadrilla', ...$data['dates'], 'HE registradas', 'HE fuera de plazo', 'HE aprobadas', 'Incentivo'], escape: '');
            foreach ($rows as $row) {
                $days = array_map(fn ($day) => $this->calculator->dayLabel($day), $row['days']);
                $cells = [$row['name'], $row['worker_group'], ...array_values($days), $row['registered_overtime'], $row['late_overtime'], $row['approved_overtime'], $row['incentive']];
                fputcsv($stream, array_map(fn ($value) => is_string($value) && preg_match('/^\s*[=+@-]/u', $value) ? "'".$value : $value, $cells), escape: '');
            }
            fclose($stream);
        }, 'revision-'.Str::slug($payrollProject->project->name).'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
