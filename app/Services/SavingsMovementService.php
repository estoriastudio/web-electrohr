<?php

namespace App\Services;

use App\Models\PayrollPeriod;
use App\Models\SavingsMovement;
use App\Models\Worker;
use App\Models\WorkerTermination;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Support\Facades\DB;

class SavingsMovementService
{
    public function balance(Worker $worker): float
    {
        $movements = SavingsMovement::query()
            ->where('worker_id', $worker->id)
            ->whereIn('type', ['opening', 'contribution', 'payout'])
            ->whereNotExists(fn ($query) => $query->selectRaw('1')
                ->from('savings_movements as reversals')
                ->whereColumn('reversals.reverses_movement_id', 'savings_movements.id'))
            ->get(['type', 'amount']);

        $balanceInCents = $movements->sum(fn (SavingsMovement $movement): int => (int) round(
            (float) $movement->amount * 100
        ) * ($movement->type === 'payout' ? -1 : 1));

        return $balanceInCents / 100;
    }

    public function recordTerminationPayout(Worker $worker, CarbonInterface $date, ?int $userId): ?SavingsMovement
    {
        $balance = $this->balance($worker);
        if ($balance <= 0) {
            return null;
        }

        if ($userId === null) {
            throw new DomainException('No se puede registrar la devolución de caja sin un usuario responsable.');
        }

        $period = PayrollPeriod::query()
            ->whereDate('start_date', '<=', $date->toDateString())
            ->whereDate('end_date', '>=', $date->toDateString())
            ->orderByDesc('start_date')
            ->first();

        if (! $period) {
            throw new DomainException('No existe un periodo de nómina para registrar la devolución de caja por baja.');
        }

        $alreadyRecorded = SavingsMovement::query()
            ->where('worker_id', $worker->id)
            ->whereDate('period_start', $period->start_date)
            ->where('type', 'payout')
            ->where('payout_reason', 'Devolución por baja')
            ->whereNotExists(fn ($query) => $query->selectRaw('1')
                ->from('savings_movements as reversals')
                ->whereColumn('reversals.reverses_movement_id', 'savings_movements.id'))
            ->exists();

        if ($alreadyRecorded) {
            return null;
        }

        return SavingsMovement::query()->create([
            'worker_id' => $worker->id,
            'period_start' => $period->start_date,
            'project_id' => null,
            'type' => 'payout',
            'amount' => $balance,
            'payout_reason' => 'Devolución por baja',
            'reverses_movement_id' => null,
            'user_id' => $userId,
        ]);
    }

    public function reverseTerminationPayout(WorkerTermination $termination, int $userId): void
    {
        DB::transaction(function () use ($termination, $userId): void {
            $period = PayrollPeriod::query()
                ->whereDate('start_date', '<=', $termination->termination_date->toDateString())
                ->whereDate('end_date', '>=', $termination->termination_date->toDateString())
                ->orderByDesc('start_date')
                ->first();

            if (! $period) {
                return;
            }

            $payout = SavingsMovement::query()
                ->where('worker_id', $termination->worker_id)
                ->whereDate('period_start', $period->start_date)
                ->where('type', 'payout')
                ->where('payout_reason', 'Devolución por baja')
                ->whereNotExists(fn ($query) => $query->selectRaw('1')
                    ->from('savings_movements as reversals')
                    ->whereColumn('reversals.reverses_movement_id', 'savings_movements.id'))
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if (! $payout) {
                return;
            }

            SavingsMovement::query()->create([
                'worker_id' => $payout->worker_id,
                'period_start' => $payout->period_start,
                'project_id' => $payout->project_id,
                'type' => 'reversal',
                'amount' => $payout->amount,
                'payout_reason' => null,
                'reverses_movement_id' => $payout->id,
                'user_id' => $userId,
            ]);
        }, 3);
    }
}
