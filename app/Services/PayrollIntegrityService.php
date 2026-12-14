<?php

namespace App\Services;

use App\Models\PayrollPeriod;
use App\Models\PayrollProject;
use App\Models\SavingsMovement;
use App\Models\WorkerLoan;
use App\Models\WorkerLoanMovement;
use Illuminate\Support\Collection;

class PayrollIntegrityService
{
    public function verify(): array
    {
        $periods = PayrollPeriod::query()->orderBy('start_date')->get([
            'id', 'start_date', 'end_date', 'status', 'authorized_amount', 'dispersion', 'dispersion_checksum',
        ]);
        $closed = PayrollProject::query()->where('status', 'closed')
            ->with('project:id,name')->orderBy('id')->get();
        $periods_by_id = $periods->keyBy('id');
        $closed_keys = $closed->mapWithKeys(fn (PayrollProject $project) => [
            $periods_by_id->get($project->payroll_period_id)?->start_date->toDateString().'|'.$project->project_id => true,
        ]);

        return [
            'Préstamos' => $this->loans($closed_keys),
            'Caja de ahorro' => $this->savings($closed_keys),
            'Nómina cerrada' => $this->frozenPayroll($closed, $periods_by_id),
            'Autorizaciones' => $this->authorizations($periods->whereIn('status', ['authorized', 'paid']), $closed->groupBy('payroll_period_id')),
        ];
    }

    private function loans(Collection $closed_keys): array
    {
        $loans = WorkerLoan::query()->orderBy('id')->get(['id', 'amount'])->keyBy('id');
        $movements = WorkerLoanMovement::query()->orderBy('id')->get()->keyBy('id');
        $issues = [];
        $reversed = $this->reversals($movements, 'worker_loan_id', ['installment'], $issues);
        $payments = [];
        foreach ($movements as $movement) {
            if ($movement->type !== 'installment' || isset($reversed[$movement->id])) {
                continue;
            }
            $loan_id = $movement->worker_loan_id;
            if (! $loans->has($loan_id)) {
                $issues[] = "Abono #{$movement->id}: no existe el préstamo #{$loan_id}.";
            }
            $payments[$loan_id] = ($payments[$loan_id] ?? 0) + PayrollDispersionService::cents($movement->amount);
            if (! $closed_keys->has($movement->period_start?->toDateString().'|'.$movement->project_id)) {
                $issues[] = "Préstamo #{$loan_id}, abono #{$movement->id}: no pertenece a un Proyecto cerrado de su periodo.";
            }
        }
        foreach ($loans as $loan) {
            $balance = PayrollDispersionService::cents($loan->amount) - ($payments[$loan->id] ?? 0);
            if ($balance < 0) {
                $issues[] = "Préstamo #{$loan->id}: saldo negativo (".$this->money($balance).').';
            }
        }

        return ['summary' => "{$loans->count()} préstamo(s): saldo reconstruido desde sus movimientos.", 'issues' => $issues];
    }

    private function savings(Collection $closed_keys): array
    {
        $movements = SavingsMovement::query()->orderBy('id')->get()->keyBy('id');
        $issues = [];
        $reversed = $this->reversals($movements, 'worker_id', ['opening', 'contribution', 'payout'], $issues);
        $balances = [];
        foreach ($movements as $movement) {
            $worker_id = $movement->worker_id;
            $balances[$worker_id] ??= 0;
            if ($movement->type === 'reversal' || isset($reversed[$movement->id])) {
                continue;
            }
            if (! in_array($movement->type, ['opening', 'contribution', 'payout'], true)) {
                $issues[] = "Trabajador #{$worker_id}, movimiento #{$movement->id}: tipo de movimiento no válido.";
                continue;
            }
            $amount = PayrollDispersionService::cents($movement->amount);
            $balances[$worker_id] += $movement->type === 'payout' ? -$amount : $amount;
            if ($movement->type !== 'opening' && ! $closed_keys->has($movement->period_start?->toDateString().'|'.$movement->project_id)) {
                $issues[] = "Trabajador #{$worker_id}, movimiento #{$movement->id}: no pertenece a un Proyecto cerrado de su periodo.";
            }
        }
        foreach ($balances as $worker_id => $balance) {
            if ($balance < 0) {
                $issues[] = "Trabajador #{$worker_id}: saldo de caja negativo (".$this->money($balance).').';
            }
        }

        return ['summary' => count($balances).' persona(s): saldo de caja reconstruido desde sus movimientos.', 'issues' => $issues];
    }

    private function reversals(Collection $movements, string $owner, array $types, array &$issues): array
    {
        $reversed = [];
        foreach ($movements->where('type', 'reversal') as $reversal) {
            $original = $movements->get($reversal->reverses_movement_id);
            if (! $original || (int) $original->{$owner} !== (int) $reversal->{$owner} || ! in_array($original->type, $types, true)) {
                $issues[] = "Reversa #{$reversal->id}: no apunta a un movimiento original válido del mismo titular.";
                continue;
            }
            $reversed[$original->id] = true;
        }

        return $reversed;
    }

    private function frozenPayroll(Collection $closed, Collection $periods): array
    {
        $issues = [];
        foreach ($closed->chunk(250) as $projects) {
            $projects->load(['entries' => fn ($query) => $query->whereNotNull('frozen_row')
                ->select('id', 'payroll_project_id', 'frozen_row')->orderBy('id')]);
            foreach ($projects as $project) {
                $label = ($periods->get($project->payroll_period_id)?->start_date->format('d/m/Y') ?? "Periodo #{$project->payroll_period_id}")
                    .' · '.($project->project?->name ?? "Proyecto #{$project->project_id}");
                $total = 0;
                $valid = true;
                foreach ($project->entries as $entry) {
                    // HR-040 freezes the row's final_amount as its contribution to frozen_total.
                    $amount = $entry->frozen_row['final_amount'] ?? null;
                    if (! is_numeric($amount)) {
                        $issues[] = "{$label}: la fila congelada #{$entry->id} no tiene un importe final válido.";
                        $valid = false;
                        continue;
                    }
                    $total += PayrollDispersionService::cents($amount);
                }
                if ($project->frozen_total === null) {
                    $issues[] = "{$label}: falta el total de la nómina cerrada.";
                } elseif ($valid && $total !== PayrollDispersionService::cents($project->frozen_total)) {
                    $issues[] = "{$label}: la suma de las filas (".$this->money($total).') no coincide con el total congelado ('
                        .$this->money(PayrollDispersionService::cents($project->frozen_total)).').';
                }
                $project->unsetRelation('entries');
            }
        }

        return ['summary' => "{$closed->count()} Proyecto(s) cerrado(s): las filas suman su total congelado.", 'issues' => $issues];
    }

    private function authorizations(Collection $periods, Collection $closed): array
    {
        $issues = [];
        foreach ($periods as $period) {
            $label = $period->start_date->format('d/m/Y').'–'.$period->end_date->format('d/m/Y');
            $projects = $closed->get($period->id, collect());
            $total = $projects->sum(fn (PayrollProject $project) => PayrollDispersionService::cents($project->frozen_total ?? 0));
            if ($period->authorized_amount === null) {
                $issues[] = "{$label}: falta el importe autorizado.";
            } elseif ($projects->isEmpty() || $projects->contains(fn (PayrollProject $project) => $project->frozen_total === null)) {
                $issues[] = "{$label}: no se puede reconstruir el total cerrado de sus Proyectos.";
            } elseif ($total !== PayrollDispersionService::cents($period->authorized_amount)) {
                $issues[] = "{$label}: el total cerrado (".$this->money($total).') difiere del autorizado ('
                    .$this->money(PayrollDispersionService::cents($period->authorized_amount)).').';
            }

            $dispersion = $period->dispersion;
            if (! $this->validDispersion($dispersion) || ! hash_equals($period->dispersion_checksum ?? '', PayrollDispersionService::checksum($dispersion))) {
                $issues[] = "{$label}: el archivo de dispersión no coincide con su suma de verificación.";
            }
        }

        return ['summary' => "{$periods->count()} periodo(s) autorizado(s): coinciden los totales y la suma de verificación.", 'issues' => $issues];
    }

    private function validDispersion(mixed $dispersion): bool
    {
        if (! is_array($dispersion)) {
            return false;
        }
        foreach (['bank', 'cash', 'problems'] as $bucket) {
            if (! is_array($dispersion[$bucket] ?? null)) {
                return false;
            }
            foreach ($dispersion[$bucket] as $line) {
                if (! is_array($line) || ! is_numeric($line['amount'] ?? null) || ! array_key_exists('account', $line)
                    || ($line['account'] !== null && ! is_string($line['account']))) {
                    return false;
                }
            }
        }

        return true;
    }

    private function money(int $cents): string
    {
        return '$'.number_format($cents / 100, 2);
    }
}
