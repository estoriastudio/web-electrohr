<?php

namespace App\Services;

use App\Models\PayrollAdjustment;
use App\Models\PayrollAdjustmentCompensation;
use App\Models\PayrollEntry;
use App\Models\PayrollPeriod;
use App\Models\PayrollProject;
use App\Models\ProjectWork;
use App\Models\User;
use App\Models\Worker;
use App\Models\WorkerAssignment;
use App\Models\WorkerAttendance;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PayrollAdjustmentService
{
    private const NO_TARGET = 'No hay un periodo abierto posterior donde aplicar el ajuste.';

    public function __construct(
        private readonly PayrollProjectCalculator $calculator,
        private readonly NotificationService $notification,
    ) {}

    public function autoAdjust(int $worker_id, string $start, string $end, string $reason, User $actor, ?array $changed_dates = null): void
    {
        if ($start > $end) {
            return;
        }
        $periods = PayrollPeriod::query()
            ->whereDate('end_date', '>=', $start)
            ->whereDate('start_date', '<=', Carbon::parse($end)->addDays(6)->toDateString())
            ->orderBy('start_date')->get();

        foreach ($periods as $period) {
            $dates = $this->calculator->schedule($period)['pay_dates'];
            if (! ($changed_dates === null
                ? array_filter($dates, fn ($date) => $date >= $start && $date <= $end)
                : array_intersect($dates, $changed_dates))) {
                continue;
            }

            $projects = PayrollProject::query()->where('payroll_period_id', $period->id)
                ->where('status', 'closed')->orderBy('id')->lockForUpdate()->get();
            foreach ($projects as $project) {
                $entry = $project->entries()->where('worker_id', $worker_id)->lockForUpdate()->first()
                    ?? $project->entries()->make(['worker_id' => $worker_id]);
                $live = $this->calculator->reviewData($project, true, $worker_id)['rows']->first();
                $already_adjusted = $this->cents($entry->adjusted_amount ?? 0);
                $difference = $this->perceptions($live) - $this->perceptions($entry->frozen_row) - $already_adjusted;
                if ($difference === 0) {
                    continue;
                }

                $target = $this->target($worker_id, $period, $project);
                if ($target === null) {
                    $this->audit($project->id, $actor->id, 'PayrollProject', 'update',
                        self::NO_TARGET." Trabajador #{$worker_id}; origen {$period->start_date->toDateString()}.");

                    continue;
                }

                $this->record($target, $worker_id, $period->id, $project->id, $difference,
                    'Cambio posterior al cierre ('.$project->project->name.')', $reason, 'automatic', $actor->id);
                $entry->fill(['adjusted_amount' => ($already_adjusted + $difference) / 100])->save();
            }
        }
    }

    public function manual(PayrollPeriod $period, array $data, User $actor): void
    {
        DB::transaction(function () use ($period, $data, $actor): void {
            Worker::query()->lockForUpdate()->findOrFail($data['worker_id']);
            $origin = PayrollPeriod::query()->findOrFail($data['origin_payroll_period_id']);
            if ($origin->start_date->gte($period->start_date)) {
                throw new DomainException('El periodo de origen debe ser anterior al destino.');
            }

            $origin_project = $this->principal($origin, (int) $data['worker_id']);
            $destination = $this->eligible($period, (int) $data['worker_id'], $origin_project?->exists ? $origin_project->project_id : null);
            if ($destination === null) {
                throw new DomainException('La persona no tiene un Proyecto abierto en el periodo destino.');
            }

            $this->record($destination, (int) $data['worker_id'], $origin->id, $origin_project?->id,
                $this->cents($data['amount']), $data['concept'], $data['reason'], 'manual', $actor->id);
        }, 3);
    }

    public function compensateReopening(PayrollProject $project, string $reason, User $actor): void
    {
        $originals = PayrollAdjustment::query()->where('origin_payroll_project_id', $project->id)
            ->where('source', 'automatic')
            ->whereNotIn('id', PayrollAdjustmentCompensation::query()->select('original_adjustment_id'))
            ->whereNotIn('id', PayrollAdjustmentCompensation::query()->whereNotNull('applied_adjustment_id')->select('applied_adjustment_id'))
            ->orderBy('id')->get();

        foreach ($originals as $original) {
            $pending = PayrollAdjustmentCompensation::query()->create([
                'original_adjustment_id' => $original->id, 'reason' => $reason, 'created_by_user_id' => $actor->id,
            ]);
            $this->applyCompensation($pending->setRelation('originalAdjustment', $original));
        }
        $project->entries()->where('adjusted_amount', '!=', 0)->update(['adjusted_amount' => 0]);
    }

    public function applyPending(): void
    {
        PayrollAdjustmentCompensation::query()->whereNull('applied_adjustment_id')
            ->select('id')->eachById(function (PayrollAdjustmentCompensation $item): void {
                DB::transaction(function () use ($item): void {
                    $pending = PayrollAdjustmentCompensation::query()->lockForUpdate()->findOrFail($item->id);
                    if ($pending->applied_adjustment_id === null) {
                        $this->applyCompensation($pending, allow_original_target: false);
                    }
                }, 3);
            });
    }

    private function applyCompensation(PayrollAdjustmentCompensation $pending, bool $allow_original_target = true): void
    {
        $original = $pending->originalAdjustment;
        $project = $original->originProject;
        $original_target = $original->payrollPeriod;
        $target = $allow_original_target ? $this->eligible($original_target, $original->worker_id, $project->project_id) : null;
        $already_frozen = $target !== null && PayrollEntry::query()->where('worker_id', $original->worker_id)
            ->whereHas('payrollProject', fn ($query) => $query->where('payroll_period_id', $original_target->id)->where('status', 'closed'))
            ->whereNotNull('frozen_row')->get(['frozen_row'])
            ->contains(fn ($entry) => in_array($original->id, array_column($entry->frozen_row['adjustment_details'] ?? [], 'id'), true));
        if ($target === null || $already_frozen) {
            $target = $this->target($original->worker_id, $original_target, $project);
        }
        if ($target === null) {
            return;
        }

        $adjustment = $this->record($target, $original->worker_id, $original->origin_payroll_period_id, $project->id,
            -$this->cents($original->amount), 'Compensación por reapertura ('.$project->project->name.')',
            $pending->reason, 'automatic', $pending->created_by_user_id);
        $pending->update(['applied_adjustment_id' => $adjustment->id]);
    }

    private function target(int $worker_id, PayrollPeriod $after, PayrollProject $origin): ?PayrollProject
    {
        $periods = PayrollPeriod::query()->whereDate('start_date', '>', $after->start_date)
            ->whereNotIn('status', ['authorized', 'paid'])->orderBy('start_date')->get();
        foreach ($periods as $period) {
            if ($target = $this->eligible($period, $worker_id, $origin->project_id)) {
                return $target;
            }
        }

        return null;
    }

    private function eligible(PayrollPeriod $period, int $worker_id, ?int $fallback_project_id): ?PayrollProject
    {
        if (in_array($period->status, ['authorized', 'paid'], true)) {
            return null;
        }
        $project_id = $this->principal($period, $worker_id)?->project_id ?? $fallback_project_id;
        if ($project_id === null) {
            return null;
        }

        $project = PayrollProject::query()->where('payroll_period_id', $period->id)
            ->where('project_id', $project_id)->lockForUpdate()->first();
        $locked_period = PayrollPeriod::query()->lockForUpdate()->findOrFail($period->id);
        if (in_array($locked_period->status, ['authorized', 'paid'], true)
            || $project?->status === 'closed' || ($project === null && $locked_period->status === 'closed')) {
            return null;
        }

        return $project ?? PayrollProject::query()->firstOrCreate([
            'payroll_period_id' => $period->id, 'project_id' => $project_id,
        ]);
    }

    private function principal(PayrollPeriod $period, int $worker_id): ?PayrollProject
    {
        $schedule = $this->calculator->schedule($period);
        $start = $schedule['dates'][0];
        $end = $period->end_date->toDateString();
        $attendance = WorkerAttendance::query()->where('worker_id', $worker_id)->whereNull('voided_at')
            ->whereBetween('date', [$start, $end])->select('project_work_id');
        $assignments = WorkerAssignment::query()->where('worker_id', $worker_id)->where('status', '!=', 'voided')
            ->whereDate('start_date', '<=', $end)
            ->where(fn ($query) => $query->whereNull('end_date')->orWhereDate('end_date', '>=', $start))->select('project_work_id');
        $projects = PayrollProject::query()->where('payroll_period_id', $period->id)->get()->keyBy('project_id');
        $fallbacks = $period->adjustments()->where('worker_id', $worker_id)->whereNotNull('origin_payroll_project_id')
            ->with('originProject')->orderBy('id')->get()->pluck('originProject.project_id')->filter();
        $candidates = ProjectWork::query()
            ->where(fn ($query) => $query->whereIn('id', $attendance)->orWhereIn('id', $assignments))
            ->distinct()->pluck('project_id')->merge($fallbacks)->unique();

        foreach ($candidates as $project_id) {
            $project = $projects->get($project_id) ?? new PayrollProject(['project_id' => $project_id, 'payroll_period_id' => $period->id]);
            if ($this->calculator->reviewData($project->setRelation('payrollPeriod', $period), false, $worker_id)['rows']->contains('principal', true)) {
                return $project;
            }
        }

        return null;
    }

    private function perceptions(?array $row): int
    {
        return $this->cents(array_sum($row['day_amounts'] ?? []))
            + $this->cents($row['overtime_amount'] ?? 0)
            + $this->cents($row['incentive_amount'] ?? 0);
    }

    private function cents(int|float|string $amount): int
    {
        return (int) round((float) $amount * 100);
    }

    private function record(
        PayrollProject $target, int $worker_id, int $origin_period_id, ?int $origin_project_id,
        int $amount, string $concept, string $reason, string $source, int $actor_id,
    ): PayrollAdjustment {
        $adjustment = PayrollAdjustment::query()->create([
            'payroll_period_id' => $target->payroll_period_id, 'worker_id' => $worker_id,
            'origin_payroll_period_id' => $origin_period_id, 'origin_payroll_project_id' => $origin_project_id,
            'amount' => $amount / 100, 'concept' => mb_substr($concept, 0, 255), 'reason' => $reason, 'source' => $source,
            'created_by_user_id' => $actor_id,
        ]);
        $worker = \App\Models\Worker::withoutGlobalScope('exclude_merged')->withTrashed()->find($worker_id);
        $name = $worker ? trim("{$worker->first_name} {$worker->last_name}") : "trabajador #{$worker_id}";
        $amount_label = ((float) $adjustment->amount < 0 ? '-' : '').'$'.number_format(abs((float) $adjustment->amount), 2);
        $this->audit($adjustment->id, $actor_id, 'PayrollAdjustment', 'create',
            "registró el ajuste «{$concept}» para {$name} por {$amount_label}. Motivo: {$reason}");

        return $adjustment;
    }

    private function audit(int $id, int $actor_id, string $type, string $action, string $description): void
    {
        $this->notification->send([
            'type' => $type, 'action_by' => $actor_id, 'model_action' => $action, 'model_id' => $id, 'data' => $description,
        ]);
    }
}
