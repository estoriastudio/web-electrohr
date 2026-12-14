<?php

namespace App\Services;

use App\Models\Payee;
use App\Models\PayrollEntry;
use App\Models\PayrollPeriod;
use App\Models\PayrollProject;
use App\Models\Worker;
use App\Models\WorkerLoan;
use DomainException;
use Illuminate\Support\Collection;

class PayrollDispersionService
{
    public function __construct(private readonly PayrollProjectCalculator $calculator) {}

    public function projects(PayrollPeriod $period): Collection
    {
        $authorized = in_array($period->status, ['authorized', 'paid'], true);

        return PayrollProject::query()->where('payroll_period_id', $period->id)
            ->with(['project.manager', 'entries' => fn ($query) => $query->whereNotNull('frozen_row'), 'closedBy'])
            ->orderBy('id')->get()->map(function (PayrollProject $project) use ($period, $authorized): array {
                $project->setRelation('payrollPeriod', $period);
                $closed = $project->status === 'closed';
                $live = $closed || $authorized ? null : $this->calculator->reviewData($project, true);
                $rows = $live['rows'] ?? $project->entries->pluck('frozen_row');
                $sites = $live ? $live['sites']->modelKeys() : $rows->pluck('site_ids')->flatten()->unique()->values();
                $missing = collect($sites)->diff(array_keys($project->sites_reviewed ?? []));
                $proposed = $rows->sum(fn (array $row) => self::cents($row['proposed_amount'] ?? 0));
                $total = $closed ? self::cents($project->frozen_total ?? 0)
                    : $rows->sum(fn (array $row) => self::cents($row['final_amount'] ?? 0));

                return [
                    'project' => $project, 'rows' => $rows, 'workers' => $rows->count(),
                    'sites' => count($sites), 'reviewed' => count($sites) - $missing->count(),
                    'proposed' => $proposed, 'total' => $total, 'difference' => $total - $proposed,
                    'status' => $project->status === 'reviewed' && $project->returned_comment !== null
                        ? 'Devuelto a RH jefe'
                        : ($project->status === 'open' ? 'En revisión del Revisor' : PayrollProject::STATUS_LABELS[$project->status]),
                    'changes' => $project->review_snapshot === null ? []
                        : $this->calculator->reviewChanges($project, $this->calculator->snapshot(['rows' => $rows])),
                ];
            });
    }

    public function blocked(PayrollPeriod $period, Collection $projects): ?string
    {
        if (in_array($period->status, ['authorized', 'paid'], true)) {
            return 'El periodo ya está autorizado.';
        }
        $with_people = $projects->where('workers', '>', 0);
        if ($with_people->isEmpty()) {
            return 'No hay Proyectos con personal para autorizar.';
        }
        foreach ($with_people as $item) {
            if ($item['project']->status !== 'closed') {
                return 'Proyecto '.$item['project']->project->name.' · '.$item['status'].'.';
            }
            if ($item['reviewed'] !== $item['sites']) {
                return 'Hay Obras pendientes de revisión en '.$item['project']->project->name.'.';
            }
        }

        return $period->status === 'closed' ? null : 'El periodo aún no está cerrado.';
    }

    public function snapshot(PayrollPeriod $period, Collection $projects): array
    {
        $rows = $projects->where('project.status', 'closed')->flatMap(fn ($item) => $item['rows'])->groupBy('worker_id');
        $loans = WorkerLoan::query()->where('source', 'module')->where('status', 'active')
            ->where('granted_period_start', $period->start_date->toDateString())
            ->with(['payee', 'worker.latestPayoutMethod.payee', 'worker.latestPayoutMethod.payeeWorker',
                'payeeWorker.latestPayoutMethod.payee', 'payeeWorker.latestPayoutMethod.payeeWorker'])
            ->orderBy('id')->get();
        $workers = Worker::withTrashed()->withoutGlobalScope('exclude_merged')->whereKey($rows->keys()->all())
            ->with(['latestPayoutMethod.payee', 'latestPayoutMethod.payeeWorker'])->get()->keyBy('id');
        $dispersion = ['bank' => [], 'cash' => [], 'problems' => []];
        foreach ($rows->sortKeys() as $id => $items) {
            $amount = $items->sum(fn (array $row) => self::cents($row['final_amount']));
            if ($amount === 0) {
                continue;
            }
            $name = $items->first()['name'];
            $payout = $amount < 0 ? ['bucket' => 'problems', 'name' => $name, 'account' => null, 'reason' => 'Salario final negativo']
                : $this->workerPayout($workers->get($id), $name);
            $dispersion[$payout['bucket']][] = $this->line($id, $name, $amount, 'Nómina', $payout);
        }
        foreach ($loans as $loan) {
            $name = $loan->worker->fullName();
            $payout = match ($loan->payee_type) {
                'payee' => $this->account($loan->payee, $name),
                'worker' => $this->workerPayout($loan->payeeWorker, $name),
                default => $this->workerPayout($loan->worker, $name),
            };
            $dispersion[$payout['bucket']][] = $this->line($loan->worker_id, $name, self::cents($loan->amount), "Préstamo {$loan->id}", $payout);
        }
        $authorized = $projects->where('project.status', 'closed')->sum('total');
        $loan_total = $loans->sum(fn (WorkerLoan $loan) => self::cents($loan->amount));
        $line_total = collect($dispersion)->flatten(1)->sum(fn ($line) => self::cents($line['amount']));
        if ($line_total !== $authorized + $loan_total) {
            throw new DomainException('Las líneas de dispersión no cuadran con la nómina cerrada y los préstamos.');
        }

        return [
            'authorized_amount' => $authorized / 100, 'loans_amount' => $loan_total / 100,
            'dispersion' => $dispersion, 'dispersion_checksum' => self::checksum($dispersion),
        ];
    }

    public function fiscalRows(PayrollPeriod $period): Collection
    {
        return PayrollEntry::query()->whereHas('payrollProject', fn ($query) => $query->where('payroll_period_id', $period->id)->where('status', 'closed'))
            ->whereNotNull('frozen_row')->with(['payrollProject.project', 'worker' => fn ($query) => $query->withTrashed()
                ->withoutGlobalScope('exclude_merged')->with('positionCategory')])->orderBy('worker_id')->orderBy('id')->get()->groupBy('worker_id');
    }

    public static function cents(int|float|string $amount): int
    {
        return (int) round((float) $amount * 100);
    }

    public static function checksum(array $dispersion): string
    {
        $lines = [];
        foreach (['bank', 'cash', 'problems'] as $bucket) {
            foreach ($dispersion[$bucket] as $line) {
                $lines[$bucket][] = [self::cents($line['amount']), $line['account']];
            }
        }

        return hash('sha256', json_encode($lines, JSON_THROW_ON_ERROR));
    }

    private function workerPayout(?Worker $worker, string $fallback): array
    {
        $method = $worker?->latestPayoutMethod;
        $name = $worker?->fullName() ?? $fallback;

        return match ($method?->method) {
            'cash' => ['bucket' => 'cash', 'name' => $name, 'account' => null],
            'payee' => $this->account($method->payee, $name),
            'worker' => $this->bank($method->payeeWorker?->fullName() ?? $name, $method->payeeWorker?->employee_code,
                $method->payeeWorker ? $method->payeeWorker->fullName().' no tiene cuenta registrada' : 'Sin cuenta registrada'),
            default => $this->bank($name, $worker?->employee_code, $method === null ? 'Sin forma de pago definida' : 'Sin cuenta registrada'),
        };
    }

    private function account(?Payee $payee, string $name): array
    {
        return $this->bank($payee?->name ?? $name, $payee?->bank_account, 'Sin cuenta registrada');
    }

    private function bank(string $name, ?string $account, string $problem): array
    {
        return filled($account) ? ['bucket' => 'bank', 'name' => $name, 'account' => $account]
            : ['bucket' => 'problems', 'name' => $name, 'account' => null, 'reason' => $problem];
    }

    private function line(int $id, string $worker, int $amount, string $concept, array $payout): array
    {
        return [
            'worker_id' => $id, 'worker' => $worker, 'name' => $payout['name'], 'account' => $payout['account'],
            'amount' => number_format($amount / 100, 2, '.', ''), 'concept' => $concept,
            ...(isset($payout['reason']) ? ['reason' => $payout['reason']] : []),
        ];
    }
}
