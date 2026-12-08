<?php

namespace App\Services;

use App\Models\PayrollPeriod;
use App\Models\PayrollProject;
use App\Models\PayrollSetting;
use App\Models\Project;
use App\Models\ProjectWork;
use App\Models\WorkerOvertime;
use App\Models\WorkerSupport;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PayrollLaborCostReport
{
    public const GROUPS = ['manager' => 'Gerente', 'project' => 'Proyecto', 'site' => 'Obra'];

    public const COLUMNS = [
        'workers' => 'Personal', 'days' => 'Días pagados', 'own' => 'Costo propio',
        'received' => 'Apoyos recibidos', 'sent' => 'Apoyos enviados', 'overtime' => 'Horas extra',
        'incentive' => 'Incentivo', 'adjustments' => 'Ajustes', 'difference' => 'Diferencia', 'total' => 'Total',
    ];

    public function __construct(private readonly PayrollProjectCalculator $calculator) {}

    public static function rules(): array
    {
        return [
            'from' => ['nullable', 'integer', 'min:1'],
            'to' => ['nullable', 'integer', 'min:1'],
            'manager' => ['nullable', 'integer', 'min:0'],
            'project' => ['nullable', 'integer', 'min:1'],
            'site' => ['nullable', 'integer', 'min:1'],
            'group' => ['nullable', Rule::in(array_keys(self::GROUPS))],
            'sort' => ['nullable', Rule::in(['name', ...array_keys(self::COLUMNS)])],
            'direction' => ['nullable', 'in:asc,desc'],
        ];
    }

    public function data(array $filters): array
    {
        $filters = array_filter($filters, fn ($value) => $value !== null && $value !== '');
        $periods = PayrollPeriod::query()->orderByDesc('start_date')->get()->keyBy('id');
        $default = null;
        if ($periods->isNotEmpty()) {
            $hour = PayrollSetting::current()->overtime_deadline_hour;
            $default = $periods->first(fn (PayrollPeriod $period) => now()->gte(
                ($period->early_cutoff_date ?? $period->end_date)->copy()->addDay()->setHour($hour)
            )) ?? $periods->first();
        }
        $from = $this->period($periods, $filters['from'] ?? null, $default, 'from');
        $to = $this->period($periods, $filters['to'] ?? null, $default, 'to');
        if ($from && $to && $from->start_date->gt($to->start_date)) {
            [$from, $to] = [$to, $from];
        }

        $group = $filters['group'] ?? 'project';
        $sort = $filters['sort'] ?? 'total';
        $direction = $filters['direction'] ?? 'desc';
        $projects = Project::query()->with('manager:id,name')->orderBy('name')->get(['id', 'name', 'manager_user_id'])->keyBy('id');
        $sites = ProjectWork::query()->orderBy('name')->get(['id', 'name', 'project_id', 'is_office'])->keyBy('id');
        $managers = $projects->mapWithKeys(fn (Project $project) => [
            $project->manager_user_id ?? 0 => $project->manager?->name ?? 'Sin Gerente',
        ])->sort(SORT_NATURAL | SORT_FLAG_CASE);
        foreach (['manager' => $managers, 'project' => $projects, 'site' => $sites] as $key => $options) {
            if (isset($filters[$key]) && ! $options->has((int) $filters[$key])) {
                throw ValidationException::withMessages([$key => 'La opción seleccionada no está disponible.']);
            }
        }

        $range = $from && $to ? $periods->filter(fn (PayrollPeriod $period) => $period->start_date->betweenIncluded($from->start_date, $to->start_date)) : collect();
        $payrolls = PayrollProject::query()->whereIn('payroll_period_id', $range->keys())->orderBy('id')->get();
        $payrolls->where('status', 'closed')->load(['entries' => fn ($query) => $query->whereNotNull('frozen_row')]);
        $costs = [];
        $legacy_supports = null;
        $legacy_overtime = null;

        foreach ($payrolls as $payroll) {
            $payroll->setRelation('payrollPeriod', $periods->get($payroll->payroll_period_id));
            foreach ($this->calculator->rows($payroll) as $row) {
                if (! array_key_exists('overtime_by_site', $row) && $legacy_supports === null) {
                    // Older snapshots have amounts but no allocation metadata.
                    $start = $from->start_date->copy()->subDays(6)->toDateString();
                    $end = $to->end_date->toDateString();
                    $legacy_supports = WorkerSupport::query()->whereBetween('date', [$start, $end])->get()
                        ->keyBy(fn (WorkerSupport $item) => $item->worker_id.'|'.$item->date->toDateString());
                    $legacy_overtime = WorkerOvertime::query()->active()->whereBetween('date', [$start, $end])->get()
                        ->groupBy(fn (WorkerOvertime $item) => $item->worker_id.'|'.$item->date->toDateString());
                }
                $this->addRow($costs, $row, (int) $payroll->project_id, $sites, $legacy_supports, $legacy_overtime);
            }
        }

        $groups = [];
        foreach ($costs as $cost) {
            $project = $projects->get($cost['project_id']);
            $manager = (int) ($project->manager_user_id ?? 0);
            if ((isset($filters['manager']) && $manager !== (int) $filters['manager'])
                || (isset($filters['project']) && $cost['project_id'] !== (int) $filters['project'])
                || (isset($filters['site']) && $cost['site_id'] !== (int) $filters['site'])) {
                continue;
            }

            $site = $sites->get($cost['site_id']);
            [$key, $name] = match ($group) {
                'manager' => [$manager, $managers->get($manager, 'Sin Gerente')],
                'project' => [$cost['project_id'], $project->name],
                'site' => [$cost['site_id'] ?? 'unassigned-'.$cost['project_id'], $site?->name ?? 'Sin Obra · '.$project->name],
            };
            $bucket = &$groups[$key];
            $bucket ??= ['key' => $key, 'name' => $name, 'indirect' => false, ...$this->emptyCosts()];
            $bucket['indirect'] = $bucket['indirect'] || ($site?->is_office ?? false);
            $bucket['workers'] += $cost['workers'];
            foreach (['days', 'own', 'received', 'sent', 'overtime', 'incentive', 'adjustments', 'difference'] as $column) {
                $bucket[$column] += $cost[$column];
            }
            unset($bucket);
        }
        $rows = collect($groups)->map(function (array $row): array {
            $row['workers'] = count($row['workers']);
            $row['total'] = $row['own'] + $row['received'] + $row['overtime'] + $row['incentive'] + $row['adjustments'] + $row['difference'];

            return $row;
        })->sort(function (array $a, array $b) use ($sort, $direction): int {
            $comparison = $sort === 'name' ? strnatcasecmp($a['name'], $b['name']) : $a[$sort] <=> $b[$sort];

            return ($direction === 'asc' ? $comparison : -$comparison)
                ?: strnatcasecmp($a['name'], $b['name']) ?: $a['key'] <=> $b['key'];
        })->values();

        return compact('periods', 'from', 'to', 'projects', 'sites', 'managers', 'rows', 'sort', 'direction') + [
            'group_label' => self::GROUPS[$group],
            'filters' => array_replace($filters, ['from' => $from?->id, 'to' => $to?->id, 'group' => $group, 'sort' => $sort, 'direction' => $direction]),
        ];
    }

    private function period(Collection $periods, int|string|null $id, ?PayrollPeriod $default, string $field): ?PayrollPeriod
    {
        return $id === null ? $default : ($periods->get((int) $id)
            ?? throw ValidationException::withMessages([$field => 'El periodo seleccionado no está disponible.']));
    }

    private function addRow(array &$costs, array $row, int $project_id, Collection $sites, ?Collection $supports, ?Collection $overtime): void
    {
        $worker_id = $row['worker_id'];
        $site_id = $row['cost_site_id'] ?? null;
        $has_cost_site = array_key_exists('cost_site_id', $row);
        $day_shares = [];
        $hour_shares = $row['overtime_by_site'] ?? [];
        foreach ($row['days'] as $date => $day) {
            if ($overtime && ! array_key_exists('overtime_by_site', $row) && ($day['overtime'] ?? 0) > 0) {
                foreach ($overtime->get($worker_id.'|'.$date, []) as $record) {
                    $charge = $record->charge_project_work_id ?? $record->project_work_id;
                    if ((int) $sites->get($charge)?->project_id === $project_id) {
                        $hour_shares[$charge] = ($hour_shares[$charge] ?? 0) + (float) $record->hours;
                    }
                }
            }
            if (! empty($day['other_project']) || ! empty($day['deferred']) || empty($day['site_id'])) {
                continue;
            }
            $origin = (int) $day['site_id'];
            if (! $has_cost_site && ! empty($day['incident'])) {
                $site_id = $origin;
            }
            if (empty($day['paid'])) {
                continue;
            }
            $amount = $this->cents($row['day_amounts'][$date] ?? 0);
            $bucket = &$this->bucket($costs, $sites, $origin, $project_id);
            $bucket['workers'][$worker_id] = true;
            $bucket['days']++;
            $support = $day['support'] ?? null;
            if (! array_key_exists('support', $day)) {
                $legacy = $supports?->get($worker_id.'|'.$date);
                if ($legacy && (int) $legacy->from_project_work_id === $origin) {
                    $support = ['site_id' => $legacy->to_project_work_id, 'fraction' => $legacy->fraction];
                }
            }
            $moved = match ($support['fraction'] ?? null) {
                'half' => (int) round($amount / 2),
                'full' => $amount,
                default => 0,
            };
            if ($moved !== 0) {
                $target = (int) $support['site_id'];
                $this->bucket($costs, $sites, $target, $project_id)['received'] += $moved;
                $bucket['sent'] += $moved;
                $day_shares[$target] = ($day_shares[$target] ?? 0) + $moved;
            }
            $bucket['own'] += $amount - $moved;
            $day_shares[$origin] = ($day_shares[$origin] ?? 0) + $amount - $moved;
            unset($bucket);
        }
        $site_id ??= $row['site_ids'][0] ?? null;
        foreach (['overtime' => [$row['overtime_amount'] ?? 0, $hour_shares], 'incentive' => [$row['incentive_amount'] ?? 0, $day_shares]] as $column => [$amount, $weights]) {
            $remaining = $this->cents($amount);
            if ($remaining === 0) {
                continue;
            }
            $weight = array_sum($weights);
            if ($weight === 0 || $weight === 0.0) {
                $this->bucket($costs, $sites, $site_id, $project_id)[$column] += $remaining;
                continue;
            }
            // Round cumulative shares so distributing a row never changes its total.
            $allocated = 0;
            $cumulative = 0;
            ksort($weights);
            foreach ($weights as $target => $share) {
                $cumulative += $share;
                $next = (int) round($remaining * $cumulative / $weight);
                if ($next !== $allocated) {
                    $this->bucket($costs, $sites, (int) $target, $project_id)[$column] += $next - $allocated;
                }
                $allocated = $next;
            }
        }
        $adjustments = $this->cents($row['adjustments'] ?? 0);
        $difference = $this->cents($row['difference'] ?? 0);
        if ($adjustments !== 0 || $difference !== 0) {
            $bucket = &$this->bucket($costs, $sites, $site_id, $project_id);
            $bucket['adjustments'] += $adjustments;
            $bucket['difference'] += $difference;
        }
    }

    private function &bucket(array &$costs, Collection $sites, ?int $site_id, int $project_id): array
    {
        $site = $sites->get($site_id);
        $site_id = $site?->id;
        $project_id = (int) ($site?->project_id ?? $project_id);
        $key = $site_id ?? 'unassigned-'.$project_id;
        $costs[$key] ??= ['site_id' => $site_id, 'project_id' => $project_id, ...$this->emptyCosts()];

        return $costs[$key];
    }

    private function emptyCosts(): array
    {
        return ['workers' => [], 'days' => 0, 'own' => 0, 'received' => 0, 'sent' => 0, 'overtime' => 0, 'incentive' => 0, 'adjustments' => 0, 'difference' => 0];
    }

    private function cents(int|float|string $amount): int
    {
        return (int) round((float) $amount * 100);
    }
}
