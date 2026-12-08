<?php

namespace App\Services;

use App\Models\PayrollSetting;
use App\Models\SavingsMovement;
use App\Models\Worker;
use App\Models\WorkerTermination;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Support\Facades\DB;

class SavingsMovementService
{
    public function balanceInCents(Worker $worker, ?CarbonInterface $before = null): int
    {
        $balance = $worker->savingsMovements()->effective()
            // El saldo inicial se captura en el periodo en curso, pero es dinero acumulado antes: cuenta desde ese periodo.
            ->when($before, fn ($query) => $query->where(fn ($inner) => $inner->whereDate('period_start', '<', $before->toDateString())
                ->orWhere(fn ($opening) => $opening->where('type', 'opening')->whereDate('period_start', '<=', $before->toDateString()))))
            ->selectRaw("coalesce(sum(case when type = 'payout' then -amount else amount end), 0) as balance")
            ->first()->balance;

        return (int) round($balance * 100);
    }

    public function nextAnnualPayout(CarbonInterface $from): Carbon
    {
        [$month, $day] = array_map('intval', explode('-', PayrollSetting::current()->savings_payout_day));
        for ($year = $from->year; $year <= $from->year + 8; $year++) {
            if (checkdate($month, $day, $year)) {
                $candidate = Carbon::createMidnightDate($year, $month, $day);
                if ($candidate->toDateString() >= $from->toDateString()) {
                    return $candidate;
                }
            }
        }

        throw new DomainException('La fecha anual de devolución de caja no es válida.');
    }

    public function payrollAmounts(Worker $worker, CarbonInterface $period, int $available_cents, ?int $override_cents = null, bool $preloaded = false): array
    {
        $end = $period->copy()->addDays(6)->toDateString();
        $termination = $preloaded
            ? $worker->terminations->contains(fn ($termination) => $termination->cancelled_at === null && ! str_contains($termination->notes ?? '', 'Cancelación de baja: '))
            : $worker->terminations()->whereNull('cancelled_at')
            ->where(fn ($query) => $query->whereNull('notes')->orWhere('notes', 'not like', '%Cancelación de baja: %'))
            ->whereDate('termination_date', '>=', $period->toDateString())->whereDate('termination_date', '<=', $end)->exists();
        $reason = match (true) {
            $termination => 'Devolución por baja',
            $this->nextAnnualPayout($period)->toDateString() <= $end => 'Devolución anual',
            default => null,
        };

        $existing = $preloaded
            ? $worker->savingsMovements->first(fn ($movement) => $movement->type === 'payout' && $movement->period_start->isSameDay($period))
            : $worker->savingsMovements()->effective()->where('type', 'payout')->whereDate('period_start', $period->toDateString())->first();
        if ($existing || $reason !== null) {
            $balance = match (true) {
                $existing !== null => (int) round($existing->amount * 100),
                $preloaded => $worker->savingsMovements->filter(fn ($movement) => $movement->period_start->lt($period)
                    || ($movement->type === 'opening' && $movement->period_start->lte($period)))
                    ->sum(fn ($movement) => (int) round($movement->amount * 100) * ($movement->type === 'payout' ? -1 : 1)),
                default => $this->balanceInCents($worker, $period),
            };
            return [
                'contribution_cents' => 0,
                'payout_cents' => max(0, $balance),
                'payout_reason' => $existing?->payout_reason ?? $reason,
            ];
        }

        $weekly = $preloaded ? $worker->standingDeductions->firstWhere('type', 'savings')?->weekly_amount
            : $worker->standingDeductions()->forPeriod($period)->where('type', 'savings')->value('weekly_amount');

        return [
            'contribution_cents' => max(0, min($override_cents ?? (int) round($weekly * 100), $available_cents)),
            'payout_cents' => 0, 'payout_reason' => null,
        ];
    }

    public function recordPayroll(Worker $worker, CarbonInterface $period, int $project_id, int $available_cents, ?int $override_cents, int $user_id): array
    {
        return DB::transaction(function () use ($worker, $period, $project_id, $available_cents, $override_cents, $user_id): array {
            $worker = Worker::query()->lockForUpdate()->findOrFail($worker->id);
            $amounts = $this->payrollAmounts($worker, $period, $available_cents, $override_cents);
            $existing = $worker->savingsMovements()->effective()->whereDate('period_start', $period->toDateString())
                ->whereIn('type', ['payout', 'contribution'])->first();

            if ($existing) {
                if ($existing->type === 'payout' && $existing->project_id === null) {
                    return $amounts;
                }
                throw new DomainException('Ya se registró un movimiento de nómina de caja para este trabajador y periodo.');
            }

            $payout = $amounts['payout_cents'] > 0;
            $cents = $payout ? $amounts['payout_cents'] : $amounts['contribution_cents'];
            if ($cents > 0) {
                $worker->savingsMovements()->create([
                    'type' => $payout ? 'payout' : 'contribution', 'amount' => $cents / 100,
                    'period_start' => $period->toDateString(), 'project_id' => $project_id, 'user_id' => $user_id,
                    'payout_reason' => $amounts['payout_reason'],
                ]);
            }

            return $amounts;
        }, 3);
    }

    public function reversePayroll(CarbonInterface $period, int $project_id, string $reason, int $user_id): void
    {
        DB::transaction(function () use ($period, $project_id, $reason, $user_id): void {
            $movements = SavingsMovement::query()->effective()->whereDate('period_start', $period->toDateString())
                ->where('project_id', $project_id)->whereIn('type', ['payout', 'contribution'])->orderBy('id')->lockForUpdate()->get();
            foreach ($movements as $movement) {
                $this->reverse($movement, $reason, $user_id);
            }
        }, 3);
    }

    public function reverseTerminationPayout(WorkerTermination $termination, int $user_id): void
    {
        $period = $termination->termination_date->copy()->startOfWeek(Carbon::FRIDAY);
        $movements = SavingsMovement::query()->effective()->where('worker_id', $termination->worker_id)
            ->whereDate('period_start', $period->toDateString())->where('payout_reason', 'Devolución por baja')
            ->whereNull('project_id')->lockForUpdate()->get();
        foreach ($movements as $movement) {
            $this->reverse($movement, 'Cancelación de baja', $user_id);
        }
    }

    private function reverse(SavingsMovement $movement, string $reason, int $user_id): void
    {
        SavingsMovement::create([
            'worker_id' => $movement->worker_id, 'period_start' => $movement->period_start,
            'project_id' => $movement->project_id, 'type' => 'reversal', 'amount' => $movement->amount,
            'reverses_movement_id' => $movement->id, 'reason' => $reason, 'user_id' => $user_id,
        ]);
    }
}
