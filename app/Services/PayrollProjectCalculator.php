<?php

namespace App\Services;

use App\Models\Incentive;
use App\Models\PayrollAdjustment;
use App\Models\PayrollPeriod;
use App\Models\PayrollProject;
use App\Models\PayrollSetting;
use App\Models\PayrollWorkerDeduction;
use App\Models\ProjectWork;
use App\Models\Worker;
use App\Models\WorkerAssignment;
use App\Models\WorkerAttendance;
use App\Models\WorkerOvertime;
use App\Models\WorkerSupport;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;

class PayrollProjectCalculator
{
    /** @var array<int, bool> Periodos con filas cerradas anteriores a HR-045, por id. */
    private array $legacy_overtime = [];

    /**
     * Modo Costos: datos de todo el periodo cargados una vez y compartidos entre sus Proyectos
     * (personas con relaciones, HE, incentivos, apoyos y descuentos, todos buscados por persona).
     *
     * @var array<string, array<string, \Illuminate\Support\Collection>>
     */
    private array $costs_period = [];

    public function schedule(PayrollPeriod $period): array
    {
        $week_dates = array_map(
            fn (int $offset) => $period->start_date->copy()->addDays($offset)->toDateString(),
            range(0, 6),
        );
        $cutoff_date = $period->early_cutoff_date?->toDateString() ?? $period->end_date->toDateString();
        $previous_period = PayrollPeriod::query()
            ->whereDate('end_date', $period->start_date->copy()->subDay()->toDateString())
            ->first();
        $carried_dates = [];

        if ($previous_period?->early_cutoff_date
            && $previous_period->early_cutoff_date->lt($previous_period->end_date)) {
            $date = $previous_period->early_cutoff_date->copy()->addDay();
            while ($date->lte($previous_period->end_date)) {
                $carried_dates[] = $date->toDateString();
                $date->addDay();
            }
        }

        $pay_dates = [
            ...$carried_dates,
            ...array_values(array_filter($week_dates, fn (string $date) => $date <= $cutoff_date)),
        ];
        $deferred_dates = array_values(array_filter($week_dates, fn (string $date) => $date > $cutoff_date));
        $deadline = Carbon::parse($cutoff_date)->addDay()->setHour(PayrollSetting::current()->overtime_deadline_hour);

        return [
            'week_dates' => $week_dates,
            'dates' => [...$carried_dates, ...$week_dates],
            'pay_dates' => $pay_dates,
            'carried_dates' => $carried_dates,
            'deferred_dates' => $deferred_dates,
            'cutoff_date' => $cutoff_date,
            'deadline' => $deadline,
        ];
    }

    /**
     * $for_costs: modo para Costos (HR-045), que solo suma importes. No carga quién capturó, la cuadrilla del día,
     * el puesto ni las correcciones pendientes; esas claves quedan en null/false. No usar para filas que se muestran o se congelan.
     */
    public function reviewData(PayrollProject $payroll_project, bool $include_amounts = false, ?int $worker_id = null, bool $for_costs = false): array
    {
        $period = $payroll_project->payrollPeriod;
        $schedule = $this->schedule($period);
        $start = $period->start_date->toDateString();
        $range_start = $schedule['dates'][0];
        $end = $period->end_date->toDateString();
        $dates = $schedule['dates'];
        $payable_dates = array_fill_keys($schedule['pay_dates'], true);
        $sundays = array_fill_keys(array_filter($schedule['pay_dates'], fn (string $date) => Carbon::parse($date)->isSunday()), true);
        $carried_dates = array_fill_keys($schedule['carried_dates'], true);
        $deferred_dates = array_fill_keys($schedule['deferred_dates'], true);
        $works = ProjectWork::query()->get(['id', 'project_id', 'name'])->keyBy('id');
        $project_id = $payroll_project->project_id;
        // Keep one payroll basis for a period that already has pre-HR-045 closed rows.
        // Se consulta una vez por periodo: Costos y Por persona calculan varios Proyectos del mismo periodo.
        $legacy_overtime = $this->legacy_overtime[$period->id] ??= \App\Models\PayrollEntry::query()
            ->whereHas('payrollProject', fn ($query) => $query->where('payroll_period_id', $period->id)->where('status', 'closed'))
            ->whereNotNull('frozen_row')->where(fn ($query) => $query
                ->whereNull('frozen_row->overtime_by_site')->orWhere('frozen_row->legacy_overtime', true))->exists();
        $site_ids = $works->where('project_id', $project_id)->keys();
        $dates_between = fn ($query, string $column) => $query->whereBetween($column, [$range_start, $end]);
        $attendances = fn ($query) => $dates_between($query, 'date')->whereNull('voided_at');
        $assignments = fn ($query) => $query->where('status', '!=', 'voided')->whereDate('start_date', '<=', $end)
            ->where(fn ($query) => $query->whereNull('end_date')->orWhereDate('end_date', '>=', $range_start));

        $relations = [
            'attendances' => fn ($query) => $attendances($query)->when(! $for_costs, fn ($query) => $query->with([
                'changedBy:id,name', 'capturedBy:id,name', 'workerGroup:id,name',
            ]))->latest('id'),
            'assignments' => fn ($query) => $assignments($query)->when(! $for_costs, fn ($query) => $query->with('workerGroup'))->orderByDesc('start_date')->orderByDesc('id'),
            'vacations' => fn ($query) => $query->where('status', 'approved')->whereDate('start_date', '<=', $end)->whereDate('end_date', '>=', $range_start),
            'restRequests' => fn ($query) => $query->whereIn('status', ['approved', 'rejected'])->where(
                function ($query) use ($dates) {
                    foreach ($dates as $date) {
                        $query->orWhereJsonContains('approved_dates', $date)->orWhereJsonContains('rejected_dates', $date);
                    }
                }
            ),
        ];
        if (! $for_costs) {
            $relations[] = 'positionCategory';
            $relations['attendanceCorrections'] = fn ($query) => $query->pending()->where(function ($query) use ($dates) {
                foreach ($dates as $date) {
                    $query->orWhereJsonContains('dates', $date);
                }
            });
        }
        if ($include_amounts) {
            $relations += [
                'salaries' => fn ($query) => $query->whereDate('effective_period_start', '<=', $start)->orderByDesc('effective_period_start'),
                'standingDeductions' => fn ($query) => $query->forPeriod($period->start_date),
                'loans' => fn ($query) => $query->where('status', 'active')->whereDate('first_installment_period_start', '<=', $start)
                    ->withSum(['appliedInstallments as applied_before' => fn ($query) => $query->whereDate('period_start', '<', $start)], 'amount')
                    ->withSum('appliedInstallments as applied_installments', 'amount'),
                'savingsMovements' => fn ($query) => $query->effective()->whereDate('period_start', '<=', $start),
                'terminations' => fn ($query) => $dates_between($query, 'termination_date'),
            ];
        }
        $adjustments = $period->adjustments()->with(['originPeriod', 'originProject'])
            ->when($worker_id !== null, fn ($query) => $query->where('worker_id', $worker_id))
            ->orderBy('id')->get()->groupBy('worker_id');
        $adjustment_workers = $adjustments->filter(fn ($items) => $this->fallbackProject($items) === $project_id)->keys();
        $frozen_adjustment_ids = [];
        if ($include_amounts && $adjustments->isNotEmpty()) {
            $frozen_adjustment_ids = \App\Models\PayrollEntry::query()
                ->whereHas('payrollProject', fn ($query) => $query->where('payroll_period_id', $period->id)
                    ->where('status', 'closed')->where('id', '!=', $payroll_project->id ?? 0))
                ->whereIn('worker_id', $adjustments->keys())->whereNotNull('frozen_row')->pluck('frozen_row')
                ->flatMap(fn ($row) => array_column($row['adjustment_details'] ?? [], 'id'))->flip()->all();
        }
        // Ids primero (consultas por índice) en lugar de un OR de subconsultas sobre workers.
        $candidates = fn ($site_ids) => $attendances(WorkerAttendance::query())->when($site_ids !== null, fn ($query) => $query->whereIn('project_work_id', $site_ids))->distinct()->pluck('worker_id')
            ->merge($assignments(WorkerAssignment::query())->when($site_ids !== null, fn ($query) => $query->whereIn('project_work_id', $site_ids))->distinct()->pluck('worker_id'));
        $load_workers = fn ($ids) => Worker::query()->select(['id', 'first_name', 'last_name', 'nickname', 'position_category_id'])
            ->when($worker_id !== null, fn ($query) => $query->whereKey($worker_id))->whereIn('id', $ids)
            ->with($relations)->orderBy('last_name')->orderBy('first_name')->orderBy('id')->get();
        $load_hours = fn ($ids) => $dates_between(WorkerOvertime::query()->active(), 'date')->whereIn('worker_id', $ids)->get()->groupBy('worker_id');
        $load_incentives = fn ($ids) => Incentive::query()->where('category', 'incentive')->where('status', 'active')
            ->whereDate('incentive_date', $schedule['cutoff_date'])
            ->whereIn('worker_id', $ids)->orderByDesc('incentive_date')->orderByDesc('id')->get()->groupBy('worker_id');
        $load_supports = fn ($ids) => $dates_between(WorkerSupport::query(), 'date')->whereIn('worker_id', $ids)->get()
            ->groupBy('worker_id')->map(fn ($items) => $items->keyBy(fn ($item) => $item->date->toDateString()));
        $load_deductions = fn ($ids) => $include_amounts
            ? PayrollWorkerDeduction::query()->where('payroll_period_id', $period->id)->whereIn('worker_id', $ids)->get()->keyBy('worker_id')
            : collect();
        if ($for_costs && $worker_id === null) {
            // Todas las personas del periodo (de cualquier Proyecto) una sola vez; cada Proyecto toma las suyas.
            $shared = $this->costs_period[$period->id.'|'.(int) $include_amounts] ??= (function () use (
                $candidates, $adjustments, $load_workers, $load_hours, $load_incentives, $load_supports, $load_deductions,
            ): array {
                $ids = $candidates(null)->merge($adjustments->keys())->unique()->values();

                return [
                    'workers' => $load_workers($ids)->keyBy('id'), 'hours' => $load_hours($ids), 'incentives' => $load_incentives($ids),
                    'supports' => $load_supports($ids), 'deductions' => $load_deductions($ids),
                ];
            })();
            // Mismo criterio que la consulta por Obra (asistencia o asignación en el rango), con lo ya cargado.
            $project_sites = array_fill_keys($site_ids->all(), true);
            $in_project = fn ($items) => $items->contains(fn ($item) => isset($project_sites[(int) $item->project_work_id]));
            $candidate_ids = $shared['workers']->filter(fn (Worker $worker) => $in_project($worker->attendances) || $in_project($worker->assignments))
                ->keys()->merge($adjustment_workers)->unique()->values();
            $workers = $shared['workers']->only($candidate_ids->all())->values();
            ['hours' => $hours, 'incentives' => $incentives, 'supports' => $supports, 'deductions' => $deductions] = $shared;
        } else {
            $workers = $load_workers($candidates($site_ids)->merge($adjustment_workers)->unique()->values());
            $worker_ids = $workers->modelKeys();
            $hours = $load_hours($worker_ids);
            $incentives = $load_incentives($worker_ids);
            $supports = $load_supports($worker_ids);
            $deductions = $load_deductions($worker_ids);
        }
        $worker_ids = $workers->modelKeys();
        $entries = $payroll_project->entries()->whereIn('worker_id', $worker_ids)
            ->get($include_amounts ? ['*'] : ['worker_id', 'overtime_approved_hours', 'incentive_letter'])->keyBy('worker_id');

        $rows = $workers->map(function (Worker $worker) use (
            $dates, $payable_dates, $carried_dates, $deferred_dates, $schedule, $sundays, $works, $project_id,
            $entries, $hours, $incentives, $supports, $site_ids, $include_amounts, $deductions, $period, $adjustments, $frozen_adjustment_ids, $legacy_overtime, $for_costs,
        ) {
            $entry = $entries->get($worker->id);
            $attendance = [];
            $recorded_sites = [];
            foreach ($worker->attendances as $record) {
                $attendance[$record->getRawOriginal('date')] ??= $record;
                $recorded_sites[] = $record->project_work_id;
            }
            $site_membership = $worker->assignments->pluck('project_work_id')->merge($recorded_sites)
                ->filter()->map(fn ($id) => (int) $id)->intersect($site_ids)->unique()->values()->all();
            // Fechas como texto una sola vez por persona; se comparan en cada día del periodo.
            $spans = $worker->assignments->map(fn ($assignment) => [
                $assignment->start_date->toDateString(), $assignment->end_date?->toDateString(), $assignment,
            ])->all();
            $assignment_on = function (string $date, ?int $site_id = null) use ($spans) {
                foreach ($spans as [$from, $to, $assignment]) {
                    if ($from <= $date && ($to === null || $to >= $date)
                        && ($site_id === null || (int) $assignment->project_work_id === $site_id)) {
                        return $assignment;
                    }
                }

                return null;
            };
            $vacation_spans = $worker->vacations->map(fn ($vacation) => [$vacation->start_date->toDateString(), $vacation->end_date->toDateString()])->all();
            $principal = $works->get($assignment_on(end($schedule['pay_dates']))?->project_work_id)?->project_id;
            $worker_hours = $hours->get($worker->id)?->groupBy(fn ($item) => $item->getRawOriginal('date'));
            $worker_supports = $supports->get($worker->id, collect());
            $pending_dates = $for_costs ? [] : array_fill_keys($worker->attendanceCorrections->flatMap(fn ($item) => $item->dates ?? [])->all(), true);
            $overtime_by_site = [];
            $cost_site_id = null;
            $assigned_site_id = $worker->assignments->first(fn ($item) => in_array((int) $item->project_work_id, $site_membership, true))?->project_work_id;
            $adjustment_site_id = null;
            $days = [];
            foreach ($dates as $date) {
                $is_payable = isset($payable_dates[$date]);
                $is_deferred = isset($deferred_dates[$date]);
                $record = $attendance[$date] ?? null;
                $assignment = $assignment_on($date);
                $work = $works->get($record?->project_work_id ?? $assignment?->project_work_id);
                $assignment_for_work = $work === null ? null : ((int) $assignment?->project_work_id === (int) $work->id ? $assignment : $assignment_on($date, (int) $work->id));
                $incident = $record?->incident;
                if ($incident === null && $work) {
                    $vacation = false;
                    foreach ($vacation_spans as [$from, $to]) {
                        $vacation = $vacation || ($from <= $date && $to >= $date);
                    }
                    $approved = $worker->restRequests->contains(fn ($rest) => $rest->status === 'approved' && in_array($date, $rest->approved_dates ?? [], true));
                    $rejected = $worker->restRequests->contains(fn ($rest) => $rest->status === 'rejected' && in_array($date, $rest->rejected_dates ?? [], true));
                    $incident = match (true) { $approved => 'rest', $vacation => 'vacation', $rejected => 'absence', default => null };
                }
                $paid = $is_payable && $work && (WorkerAttendance::INCIDENTS[$incident]['paid'] ?? false);
                if ($paid) {
                    $principal = $work->project_id;
                }
                $in_project = $work !== null && (int) $work->project_id === $project_id;
                $day_hours = 0.0;
                $late_hours = 0.0;
                foreach (($paid ? $worker_hours?->get($date) : null) ?? [] as $overtime) {
                    $charge_site = $overtime->charge_project_work_id ?? $overtime->project_work_id;
                    if ($legacy_overtime
                        ? (int) $works->get($charge_site)?->project_id !== $project_id
                        : (! $in_project || $overtime->project_work_id !== (int) $work->id)) {
                        continue;
                    }
                    $value = (float) $overtime->hours;
                    $overtime_by_site[$charge_site] = ($overtime_by_site[$charge_site] ?? 0) + $value;
                    $day_hours += $value;
                    $late_hours += $overtime->source === WorkerOvertime::SOURCE_LATE ? $value : 0;
                }
                if ($is_payable && $in_project && $incident !== null) {
                    $cost_site_id = $work->id;
                }
                if ($is_payable && (int) $works->get($assignment?->project_work_id)?->project_id === $project_id) {
                    $assigned_site_id = $assignment->project_work_id;
                }
                if ($is_payable && ! $in_project && $work !== null && $paid) {
                    $adjustment_site_id = $work->id;
                }
                $support = $worker_supports->get($date);
                $days[$date] = [
                    'site_id' => $work?->id, 'site' => $work?->name, 'incident' => $incident, 'other_project' => $work && ! $in_project,
                    'missing' => $in_project && $incident === null && ! $is_deferred,
                    'paid' => $in_project && $paid, 'payable' => $is_payable,
                    'carried' => isset($carried_dates[$date]), 'deferred' => $is_deferred,
                    'pending' => isset($pending_dates[$date]),
                    'worker_group_id' => $record?->worker_group_id ?? $assignment_for_work?->worker_group_id,
                    'worker_group' => $for_costs ? null : ($record?->workerGroup?->name ?? $assignment_for_work?->workerGroup?->name),
                    'support' => $in_project && (WorkerAttendance::INCIDENTS[$incident]['counts_as_worked'] ?? false)
                        && $support && (int) $support->from_project_work_id === $work->id
                        ? ['site_id' => $support->to_project_work_id, 'fraction' => $support->fraction] : null,
                    'overtime' => $day_hours, 'late' => $late_hours,
                    'changed_by' => $for_costs ? null : ($record?->changedBy?->name ?? $record?->capturedBy?->name), 'reason' => $record?->change_reason,
                ];
            }
            $ordinary = max(0, array_sum(array_column($days, 'overtime')) - array_sum(array_column($days, 'late')));
            $late = array_sum(array_column($days, 'late'));
            $approved = min($ordinary, (float) ($entry?->overtime_approved_hours ?? $ordinary));
            $proposal = $incentives->get($worker->id, collect())->first(function ($item) use ($attendance, $assignment_on, $worker_supports, $works, $project_id) {
                $date = $item->incentive_date->toDateString();
                $site = $item->project_work_id;
                if ($site === null) {
                    $recorded = ($attendance[$date] ?? null)?->project_work_id;
                    $has_support = $worker_supports->has($date);
                    if (! $has_support && $recorded && (int) $recorded === (int) $assignment_on($date)?->project_work_id) {
                        $site = $recorded;
                    }
                }

                return (int) $works->get($site)?->project_id === $project_id;
            });
            $last_paid_day = collect($days)->filter(fn (array $day) => $day['paid'] && ! $day['other_project'])->last();
            $worker_adjustments = $adjustments->get($worker->id, collect());
            $principal ??= $this->fallbackProject($worker_adjustments);
            if ($site_membership === [] && (int) $principal !== $project_id) {
                return null;
            }
            $row = [
                'worker_id' => $worker->id, 'name' => $worker->fullName(), 'nickname' => $worker->nickname,
                'position' => $for_costs ? null : $worker->positionCategory?->name,
                'worker_group_id' => $last_paid_day['worker_group_id'] ?? null,
                'worker_group' => $last_paid_day['worker_group'] ?? null,
                'site_ids' => $site_membership, 'days' => $days, 'principal' => (int) $principal === $project_id,
                'cost_site_id' => $cost_site_id ?? $assigned_site_id ?? $adjustment_site_id, 'overtime_by_site' => $overtime_by_site,
                'legacy_overtime' => $legacy_overtime,
                'registered_overtime' => $ordinary + $late, 'late_overtime' => $late, 'approved_ordinary' => $approved,
                'approved_overtime' => $approved + $late, 'incentive' => $approved + $late > 0 ? 'NA' : ($entry?->incentive_letter ?? $proposal?->rate_type),
            ];

            return $include_amounts ? $this->amounts($row, $worker, $entry, $deductions->get($worker->id), $period->start_date,
                $row['principal'] ? $worker_adjustments->reject(fn (PayrollAdjustment $item) => isset($frozen_adjustment_ids[$item->id])) : collect(), $sundays,
            ) : $row;
        })->filter()->values();
        $sites = $works->only($rows->pluck('site_ids')->flatten()->unique()->all())->sortBy('name')->values();

        return [
            'rows' => $rows,
            'sites' => $sites,
            'dates' => $dates,
            'pay_dates' => $schedule['pay_dates'],
            'carried_dates' => $schedule['carried_dates'],
            'deferred_dates' => $schedule['deferred_dates'],
            'cutoff_date' => $schedule['cutoff_date'],
            'deadline' => $schedule['deadline'],
            'period_ended' => now()->gte($schedule['deadline']),
        ];
    }

    public function rows(PayrollProject $project, bool $live = false, bool $for_costs = false): \Illuminate\Support\Collection
    {
        return $project->status === 'closed' && ! $live
            ? ($project->relationLoaded('entries')
                ? $project->entries->whereNotNull('frozen_row')
                : $project->entries()->whereNotNull('frozen_row')->get())->pluck('frozen_row')
            : $this->reviewData($project, true, null, $for_costs)['rows'];
    }

    public function hrRow(PayrollProject $project, int $worker_id): array
    {
        if ($project->status !== 'reviewed') {
            throw new DomainException('El Proyecto ya no está disponible para edición de RH.');
        }
        $row = $this->reviewData($project, true)['rows']->firstWhere('worker_id', $worker_id);
        if (! $row) {
            throw new DomainException('El trabajador no pertenece a este Proyecto y periodo.');
        }

        return $row;
    }

    public function saveHrChanges(PayrollProject $project, array $changes): void
    {
        DB::transaction(function () use ($project, $changes): void {
            $locked = PayrollProject::query()->lockForUpdate()->findOrFail($project->id);
            if ($locked->status !== 'reviewed') {
                throw new DomainException('El Proyecto ya no está disponible para edición de RH.');
            }
            $rows = $this->reviewData($locked, include_amounts: true)['rows']->keyBy('worker_id');
            $final_workers = [];
            $cleared_final_workers = [];
            foreach ($changes as $worker_id => $values) {
                $row = $rows->get((int) $worker_id);
                if (! $row) {
                    throw new DomainException('El trabajador no pertenece a este Proyecto y periodo.');
                }
                if (! empty($values['deduction']) && ! $row['principal']) {
                    throw new DomainException('Los descuentos solo se editan en el Proyecto principal del trabajador.');
                }
                foreach ($values['entry']['day_amounts_patch'] ?? [] as $date => $amount) {
                    $day = $row['days'][$date] ?? null;
                    if (! $day || ! $day['payable'] || ! (WorkerAttendance::INCIDENTS[$day['incident']]['rh_can_change_day_value'] ?? false)) {
                        throw new DomainException('El día seleccionado ya no admite un importe manual.');
                    }
                }
                if (! empty($values['entry'])) {
                    $entry = $locked->entries()->firstOrNew(['worker_id' => $worker_id]);
                    $entry_values = $values['entry'];
                    if (array_key_exists('day_amounts_patch', $entry_values)) {
                        $day_amounts = $entry->day_amounts ?? [];
                        foreach ($entry_values['day_amounts_patch'] as $date => $amount) {
                            if ($amount === null) {
                                unset($day_amounts[$date]);
                            } else {
                                $day_amounts[$date] = $amount;
                            }
                        }
                        $entry_values['day_amounts'] = $day_amounts ?: null;
                        unset($entry_values['day_amounts_patch']);
                    }
                    $entry->fill($entry_values);
                    $entry->save();
                    if (array_key_exists('final_amount', $entry_values) || array_key_exists('final_reason', $entry_values)) {
                        $final_workers[] = (int) $worker_id;
                    }
                    if (array_key_exists('final_amount', $entry_values) && $entry_values['final_amount'] === null) {
                        $cleared_final_workers[] = (int) $worker_id;
                    }
                }
                if (! empty($values['deduction'])) {
                    PayrollWorkerDeduction::query()->updateOrCreate(
                        ['payroll_period_id' => $locked->payroll_period_id, 'worker_id' => $worker_id],
                        $values['deduction'],
                    );
                }
            }

            if ($final_workers !== []) {
                $updated = $this->reviewData($locked, include_amounts: true)['rows']->keyBy('worker_id');
                foreach ($final_workers as $worker_id) {
                    $entry = $locked->entries()->where('worker_id', $worker_id)->firstOrFail();
                    $row = $updated->get($worker_id);
                    if ($entry->final_amount === null) {
                        // Quitar el salario final borra su motivo; capturar solo el motivo lo conserva
                        // para que el salario pueda escribirse después en otra celda.
                        $entry->final_base = null;
                        if (in_array((int) $worker_id, $cleared_final_workers, true)) {
                            $entry->final_reason = null;
                        }
                    } else {
                        if (abs((int) round(((float) $entry->final_amount - $row['proposed_amount']) * 100)) > 5000
                            && blank($entry->final_reason)) {
                            throw \Illuminate\Validation\ValidationException::withMessages([
                                "final_reason.{$worker_id}" => 'Indica el motivo cuando la diferencia supera $50.',
                            ]);
                        }
                        $entry->final_base = $row['proposed_amount'];
                    }
                    $entry->save();
                }
            }
        }, 3);
    }

    public function saveReviewEntry(PayrollProject $project, int $worker_id, array $values): \App\Models\PayrollEntry
    {
        return DB::transaction(function () use ($project, $worker_id, $values) {
            $locked = PayrollProject::query()->lockForUpdate()->findOrFail($project->id);
            if ($locked->status !== 'open') {
                throw new DomainException('El Proyecto ya no está abierto para revisión.');
            }

            return $locked->entries()->updateOrCreate(['worker_id' => $worker_id], $values);
        }, 3);
    }

    public function snapshot(array $data): array
    {
        return $data['rows']->keyBy('worker_id')->map(fn ($row) => [
            'name' => $row['name'], 'incentive' => $row['incentive'],
            'days' => array_map(fn ($day) => array_intersect_key($day, array_flip(['site_id', 'incident', 'overtime', 'late', 'changed_by', 'reason'])), $row['days']),
        ])->all();
    }

    public function reviewChanges(PayrollProject $project, ?array $after = null): array
    {
        $before = $project->review_snapshot ?? [];
        $after ??= $this->snapshot($this->reviewData($project));
        $changes = [];
        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $id) {
            $old = $before[$id] ?? null;
            $new = $after[$id] ?? null;
            $name = $new['name'] ?? $old['name'];
            if ($old === null || $new === null) {
                $changes[] = $name.' · '.($old === null ? 'Se agregó a la nómina' : 'Ya no pertenece a esta nómina');
                continue;
            }
            if ($old['incentive'] !== $new['incentive']) {
                $changes[] = $name.' · Incentivo: '.($old['incentive'] ?? '—').' → '.($new['incentive'] ?? '—');
            }
            foreach ($new['days'] as $date => $day) {
                $previous = $old['days'][$date] ?? [];
                $label = fn (?string $code): string => $code === null ? '—' : (WorkerAttendance::INCIDENTS[$code]['label'] ?? $code);
                $day_label = Carbon::parse($date)->format('d/m/Y');
                if (($previous['incident'] ?? null) !== $day['incident'] || ($previous['site_id'] ?? null) !== $day['site_id']) {
                    $changes[] = "{$name} · {$day_label} · ".$label($previous['incident'] ?? null).' → '.$label($day['incident'] ?? null)
                        .($day['changed_by'] ? " · {$day['changed_by']}" : '').($day['reason'] ? " · {$day['reason']}" : '');
                }
                if ((float) ($previous['overtime'] ?? 0) !== (float) $day['overtime'] || (float) ($previous['late'] ?? 0) !== (float) $day['late']) {
                    $changes[] = "{$name} · {$day_label} · HE: ".($previous['overtime'] ?? 0)." → {$day['overtime']}"
                        .($day['late'] > ($previous['late'] ?? 0) ? ' · HE fuera de plazo aprobada por RH' : '');
                }
            }
        }

        return $changes;
    }

    public function filterRows(\Illuminate\Support\Collection $rows, array $filters): \Illuminate\Support\Collection
    {
        $search = mb_strtolower(trim($filters['q'] ?? ''));

        return $rows
            ->when(filled($filters['site_id'] ?? null), fn ($rows) => $rows->filter(fn ($row) => in_array((int) $filters['site_id'], $row['site_ids'], true)))
            ->when(filled($filters['worker_group_id'] ?? null), fn ($rows) => $rows->where('worker_group_id', (int) $filters['worker_group_id']))
            ->when($search !== '', fn ($rows) => $rows->filter(
                fn ($row) => str_contains(mb_strtolower(implode(' ', array_filter([$row['name'], $row['nickname']]))), $search)
            ))->values();
    }

    public function dayLabel(array $day): string
    {
        $label = match (true) {
            $day['other_project'] => $day['site'],
            $day['missing'] => 'Sin captura',
            default => WorkerAttendance::INCIDENTS[$day['incident']]['abbreviation'] ?? '—',
        };

        if ($day['deferred']) {
            $label = 'Se paga la semana siguiente'.($label !== '—' ? " · {$label}" : '');
        } elseif ($day['carried']) {
            $label .= ' · sem. ant.';
        }

        return $label.($day['overtime'] > 0 ? ' · '.$day['overtime'].' HE' : '').($day['pending'] ? ' · Corrección pendiente' : '');
    }

    private function fallbackProject(\Illuminate\Support\Collection $adjustments): ?int
    {
        return $adjustments->first(fn (PayrollAdjustment $item) => $item->originProject !== null)?->originProject->project_id;
    }

    private function amounts(array $row, Worker $worker, ?\App\Models\PayrollEntry $entry, ?PayrollWorkerDeduction $deduction, Carbon $period, \Illuminate\Support\Collection $adjustments, array $sundays): array
    {
        $adjustment_cents = $adjustments->sum(fn (PayrollAdjustment $item) => (int) round((float) $item->amount * 100));
        $row += [
            'adjustments' => $adjustment_cents / 100,
            'adjustment_details' => $adjustments->map(fn (PayrollAdjustment $item) => [
                'id' => $item->id, 'amount' => $item->amount, 'concept' => $item->concept, 'reason' => $item->reason,
                'origin' => $item->originPeriod->start_date->format('d/m/Y').'–'.$item->originPeriod->end_date->format('d/m/Y'),
            ])->values()->all(),
        ];
        $salary = $worker->salaries->first()?->weekly_salary;
        if ($salary === null && $adjustments->isNotEmpty() && ! in_array(true, array_column($row['days'], 'paid'), true)) {
            $salary = 0;
        }
        if ($salary === null) {
            $overrides = [
                'reimbursement' => $deduction?->reimbursement, 'material' => $deduction?->material,
                'loan' => $deduction?->loan, 'alimony' => $deduction?->alimony, 'infonavit' => $deduction?->infonavit,
                'savings' => $deduction?->savings, 'other' => $deduction?->other,
                'reimbursement_concept' => $deduction?->reimbursement_concept, 'other_concept' => $deduction?->other_concept,
            ];

            return $row + [
                'day_amounts' => array_fill_keys(array_keys($row['days']), 0),
                'day_amount_overrides' => $entry?->day_amounts ?? [],
                'days_paid' => 0, 'overtime_rate' => 0, 'overtime_rate_override' => $entry?->overtime_rate,
                'overtime_amount' => 0, 'incentive_amount' => 0, 'alimony' => (float) ($deduction?->alimony ?? 0),
                'infonavit' => (float) ($deduction?->infonavit ?? 0), 'material' => (float) ($deduction?->material ?? 0),
                'other' => (float) ($deduction?->other ?? 0), 'reimbursement' => (float) ($deduction?->reimbursement ?? 0),
                'loan' => (float) ($deduction?->loan ?? 0), 'savings' => (float) ($deduction?->savings ?? 0),
                'savings_payout' => 0, 'deduction_overrides' => $overrides,
                'final_amount_override' => $entry?->final_amount, 'final_reason' => $entry?->final_reason,
                'weekly_salary' => null, 'incomplete' => ['No hay sueldo registrado para este periodo.'],
                'proposed_amount' => null, 'final_amount' => null, 'final_base' => $entry?->final_base,
                'proposal_changed' => false,
            ];
        }
        $settings = PayrollSetting::current();
        $daily = (float) $salary / 7;
        $plain_days = 0;
        $worked = 0;
        $paid_days = 0;
        $notes = [];
        $day_amounts = [];
        foreach ($row['days'] as $date => $day) {
            $incident = $day['incident'];
            $definition = WorkerAttendance::INCIDENTS[$incident] ?? [];
            if (! $day['paid']) {
                $day_amounts[$date] = 0;
                continue;
            }
            $paid_days++;
            $worked += (int) $definition['counts_as_worked'];
            $override = $definition['rh_can_change_day_value'] ? ($entry?->day_amounts[$date] ?? null) : null;
            $value = $daily;
            if (str_starts_with($incident, 'day_off_')) {
                $percentage = $settings->{$incident.'_pct'};
                if ($percentage === null && $override === null) {
                    $notes[] = "{$date}: % por definir";
                }
                $value *= ($percentage ?? 100) / 100;
            } elseif ($incident === 'attendance' && isset($sundays[$date])) {
                $value = $salary / $settings->sunday_divisor + $settings->sunday_bonus;
            }
            if ($override === null && $value === $daily) {
                // Reparte los centavos de forma acumulada: 7 días normales suman exactamente el sueldo semanal.
                $plain_days++;
                $day_amounts[$date] = (int) round($salary * 100 * $plain_days / 7) - (int) round($salary * 100 * ($plain_days - 1) / 7);
            } else {
                $day_amounts[$date] = (int) round(($override ?? $value) * 100);
            }
        }
        $rate = (float) ($entry?->overtime_rate ?? ($daily / 8 * 2));
        $overtime = (int) round($row['approved_overtime'] * $rate * 100);
        $incentive = (int) round($daily * $worked * config('payroll.incentive_rates.incentive.'.($row['incentive'] ?? 'NA'), 0) * 100);
        $deduction = $row['principal'] ? $deduction : null;
        $standing = $row['principal'] ? $worker->standingDeductions->keyBy('type') : collect();
        $cents = fn ($value) => (int) round((float) $value * 100);
        $alimony = $cents($deduction?->alimony ?? $standing->get('alimony')?->weekly_amount);
        $infonavit = $cents($deduction?->infonavit ?? $standing->get('infonavit')?->weekly_amount);
        $reimbursement = $cents($deduction?->reimbursement);
        $material = $cents($deduction?->material);
        $other = $cents($deduction?->other);
        $available = array_sum($day_amounts) + $overtime + $incentive + $adjustment_cents + $reimbursement - $material - $alimony - $infonavit - $other;
        $loan_due = $row['principal'] ? $worker->loans->sum(fn ($loan) => min($cents($loan->installment), max(0, $cents($loan->amount) - $cents($loan->applied_before)))) : 0;
        $loan_balance = $row['principal'] ? $worker->loans->sum(fn ($loan) => max(0, $loan->balanceInCents())) : 0;
        $loan = $deduction?->loan !== null ? $cents($deduction->loan) : min($loan_due, max(0, $available));
        $savings = $row['principal'] ? app(SavingsMovementService::class)->payrollAmounts(
            $worker, $period, $available - $loan, $deduction?->savings === null ? null : $cents($deduction->savings), preloaded: true,
        ) : ['contribution_cents' => 0, 'payout_cents' => 0, 'payout_reason' => null];
        if (($deduction?->loan === null && $loan < $loan_due)
            || ($savings['payout_reason'] === null && $savings['contribution_cents'] < $cents($deduction?->savings ?? $standing->get('savings')?->weekly_amount))) {
            $notes[] = 'El resto se recorre.';
        }


        $proposed = $available - $loan - $savings['contribution_cents'] + $savings['payout_cents'];
        $final = $entry?->final_amount === null ? $proposed : $cents($entry->final_amount);
        $difference = $final - $proposed;
        $final_base = $entry?->final_base === null ? null : $cents($entry->final_base);
        $incomplete = [];
        if ($other !== 0 && blank($deduction?->other_concept)) {
            $incomplete[] = 'Descuento sin concepto';
        }
        if ($reimbursement !== 0 && blank($deduction?->reimbursement_concept)) {
            $incomplete[] = 'Reembolso o extra sin descripción';
        }
        if ($deduction?->loan !== null && $loan > $loan_balance) {
            $incomplete[] = 'El abono de préstamo supera el saldo pendiente';
        }
        if (abs($difference) > 5000 && blank($entry?->final_reason)) {
            $incomplete[] = 'Falta motivo de la diferencia del salario final';
        }
        if ($final < 0) {
            $notes[] = 'Salario final negativo.';
        }

        return $row + [
            'weekly_salary' => (float) $salary, 'day_amounts' => array_map(fn ($amount) => $amount / 100, $day_amounts),
            'day_amount_overrides' => $entry?->day_amounts ?? [], 'days_paid' => $paid_days,
            'overtime_rate' => $rate, 'overtime_rate_override' => $entry?->overtime_rate,
            'overtime_amount' => $overtime / 100, 'incentive_amount' => $incentive / 100,
            'alimony' => $alimony / 100, 'infonavit' => $infonavit / 100, 'material' => $material / 100,
            'other' => $other / 100, 'reimbursement' => $reimbursement / 100, 'loan' => $loan / 100,
            'savings' => $savings['contribution_cents'] / 100, 'savings_payout' => $savings['payout_cents'] / 100,
            'savings_payout_reason' => $savings['payout_reason'], 'proposed_amount' => $proposed / 100,
            'final_amount' => $final / 100, 'difference' => $difference / 100, 'notes' => $notes, 'incomplete' => $incomplete,
            'final_base' => $final_base === null ? null : $final_base / 100,
            'final_amount_override' => $entry?->final_amount, 'final_reason' => $entry?->final_reason,
            'deduction_overrides' => [
                'reimbursement' => $deduction?->reimbursement, 'material' => $deduction?->material,
                'loan' => $deduction?->loan, 'alimony' => $deduction?->alimony, 'infonavit' => $deduction?->infonavit,
                'savings' => $deduction?->savings, 'other' => $deduction?->other,
                'reimbursement_concept' => $deduction?->reimbursement_concept, 'other_concept' => $deduction?->other_concept,
            ],
            'proposal_changed' => $entry?->final_amount !== null && $final_base !== null && $final_base !== $proposed,
        ];
    }
}