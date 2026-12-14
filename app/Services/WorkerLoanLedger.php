<?php

namespace App\Services;

use App\Models\Worker;
use App\Models\WorkerLoan;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class WorkerLoanLedger
{
    public function dueInCents(Worker $worker, CarbonInterface $period, int $available_cents): int
    {
        $due = 0;

        foreach ($this->eligibleLoans($worker, $period)->get() as $loan) {
            $prior = $loan->appliedInstallments()->whereDate('period_start', '<', $period->toDateString())->sum('amount');
            $balance = $this->cents($loan->amount) - $this->cents($prior);
            $due += min($this->cents($loan->installment), max(0, $balance));
        }

        return min($due, max(0, $available_cents));
    }

    public function recordInstallments(Worker $worker, CarbonInterface $period, int $project_id, int $applied_cents, int $user_id): void
    {
        if ($applied_cents < 0) {
            throw new DomainException('El abono aplicado no puede ser negativo.');
        }

        DB::transaction(function () use ($worker, $period, $project_id, $applied_cents, $user_id): void {
            Worker::query()->lockForUpdate()->findOrFail($worker->id);
            $loans = $this->eligibleLoans($worker, $period)->lockForUpdate()->get();
            $date = $period->toDateString();

            if ($worker->loans()->whereHas('appliedInstallments', fn ($query) => $query->whereDate('period_start', $date))->exists()) {
                throw new DomainException('Ya se registraron abonos de este trabajador en el periodo.');
            }

            foreach ($loans as $loan) {
                $amount = min($applied_cents, $loan->balanceInCents());
                if ($amount <= 0) {
                    continue;
                }

                $loan->movements()->create([
                    'type' => 'installment', 'period_start' => $date, 'project_id' => $project_id,
                    'amount' => $amount / 100, 'user_id' => $user_id,
                ]);
                $applied_cents -= $amount;
            }

            if ($applied_cents > 0) {
                throw new DomainException('El abono aplicado supera los saldos de los préstamos elegibles.');
            }
        }, 3);
    }

    public function reverseInstallments(CarbonInterface $period, int $project_id, string $reason, int $user_id): void
    {
        $date = $period->toDateString();
        $for_project = fn ($query) => $query->where('project_id', $project_id)->whereDate('period_start', $date);

        DB::transaction(function () use ($for_project, $date, $project_id, $reason, $user_id): void {
            $loans = WorkerLoan::query()->whereHas('appliedInstallments', $for_project)->orderBy('id')->lockForUpdate()->get();

            foreach ($loans as $loan) {
                foreach ($for_project($loan->appliedInstallments())->lockForUpdate()->get() as $installment) {
                    $loan->movements()->create([
                        'type' => 'reversal', 'period_start' => $date, 'project_id' => $project_id,
                        'amount' => $installment->amount, 'reverses_movement_id' => $installment->id,
                        'reason' => $reason, 'user_id' => $user_id,
                    ]);
                }
            }
        }, 3);
    }

    private function eligibleLoans(Worker $worker, CarbonInterface $period): HasMany
    {
        return $worker->loans()->where('status', 'active')
            ->whereDate('first_installment_period_start', '<=', $period->toDateString())
            ->orderBy('id');
    }

    private function cents(string|float|int $amount): int
    {
        return (int) round((float) $amount * 100);
    }
}
