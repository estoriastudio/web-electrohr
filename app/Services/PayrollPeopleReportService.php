<?php

namespace App\Services;

use App\Models\PayrollPeriod;
use App\Models\PayrollProject;
use App\Models\ProjectWork;
use App\Models\Worker;
use App\Models\WorkerAttendance;
use App\Models\WorkerGroup;
use Illuminate\Support\Collection;

class PayrollPeopleReportService
{
    private const MONEY_FIELDS = [
        'proposed_amount' => 'proposed_cents',
        'final_amount' => 'final_cents',
        'difference' => 'difference_cents',
        'overtime_amount' => 'overtime_cents',
        'incentive_amount' => 'incentive_cents',
        'adjustments' => 'adjustments_cents',
        'reimbursement' => 'reimbursement_cents',
        'savings_payout' => 'savings_payout_cents',
        'loan' => 'loan_cents',
        'material' => 'material_cents',
        'alimony' => 'alimony_cents',
        'infonavit' => 'infonavit_cents',
        'savings' => 'savings_cents',
        'other' => 'other_cents',
    ];

    public function __construct(private readonly PayrollProjectCalculator $calculator) {}

    public function periods(): Collection
    {
        return PayrollPeriod::query()
            ->whereIn('id', PayrollProject::query()->select('payroll_period_id')->distinct())
            ->orderByDesc('start_date')->get(['id', 'start_date', 'end_date', 'status']);
    }

    public function data(int $period_id, array $filters = []): array
    {
        $periods = $this->periods();
        $period = $period_id > 0 ? $periods->firstWhere('id', $period_id) : null;
        abort_if($period_id > 0 && $period === null, 404);
        if ($period === null) {
            return [
                'periods' => $periods, 'period' => null, 'projects' => collect(), 'sites' => collect(),
                'groups' => collect(), 'workers' => collect(), 'people_count' => 0, 'total_final_cents' => 0,
            ];
        }

        $projects = PayrollProject::query()->where('payroll_period_id', $period->id)
            ->with(['project:id,name', 'payrollPeriod'])->orderBy('id')->get();
        $project_rows = [];
        foreach ($projects as $payroll_project) {
            $rows = $this->calculator->rows($payroll_project);
            foreach ($rows as $row) {
                $paid_day = collect($row['days'] ?? [])->filter(
                    fn (array $day) => ($day['paid'] ?? false) && ! ($day['other_project'] ?? false) && ! empty($day['site_id'])
                )->last();
                $last_group_id = $paid_day !== null && array_key_exists('worker_group_id', $paid_day)
                    ? $paid_day['worker_group_id']
                    : ($row['worker_group_id'] ?? null);
                $project_rows[] = [
                    'worker_id' => (int) $row['worker_id'],
                    'project_id' => (int) $payroll_project->project_id,
                    'project_name' => $payroll_project->project->name,
                    'row' => $row,
                    'last_site_id' => $paid_day['site_id'] ?? null,
                    'last_group_id' => $last_group_id === null ? null : (int) $last_group_id,
                ];
            }
        }

        $project_rows = collect($project_rows);
        $worker_ids = $project_rows->pluck('worker_id')->unique()->all();
        $workers = Worker::query()->whereKey($worker_ids)->get(['id', 'nss'])->keyBy('id');
        $project_rows = $project_rows->filter(fn (array $item) => $workers->has($item['worker_id']))->values();

        $work_ids = $project_rows->flatMap(function (array $item): Collection {
            return collect($item['row']['site_ids'] ?? [])->merge(
                collect($item['row']['days'] ?? [])->pluck('site_id')
            );
        })->filter()->map(fn ($id) => (int) $id)->unique()->values();
        $work_names = ProjectWork::query()->whereKey($work_ids)->pluck('name', 'id');
        $group_ids = $project_rows->pluck('last_group_id')->filter()->unique()->values();
        $group_names = WorkerGroup::query()->whereKey($group_ids)->pluck('name', 'id');

        $project_options = $projects->map(fn (PayrollProject $item) => [
            'id' => (int) $item->project_id, 'name' => $item->project->name,
        ])->unique('id')->sortBy('name')->values();
        $site_options = $project_rows->pluck('last_site_id')->filter()->unique()->map(fn ($id) => [
            'id' => (int) $id, 'name' => $work_names->get($id, 'Obra'),
        ])->sortBy('name')->values();
        $group_options = $project_rows->pluck('last_group_id')->filter()->unique()->map(fn ($id) => [
            'id' => (int) $id, 'name' => $group_names->get($id, 'Sin cuadrilla'),
        ])->sortBy('name')->values();

        $search = mb_strtolower(trim((string) ($filters['q'] ?? '')));
        $filtered_rows = $project_rows
            ->when(filled($filters['project'] ?? null), fn (Collection $rows) => $rows
                ->where('project_id', (int) $filters['project']))
            ->when(filled($filters['site'] ?? null), fn (Collection $rows) => $rows
                ->where('last_site_id', (int) $filters['site']))
            ->when(filled($filters['worker_group'] ?? null), fn (Collection $rows) => $rows
                ->where('last_group_id', (int) $filters['worker_group']))
            ->when($search !== '', fn (Collection $rows) => $rows->filter(function (array $item) use ($search): bool {
                $row = $item['row'];

                return str_contains(mb_strtolower($row['name']), $search)
                    || str_contains(mb_strtolower($row['nickname'] ?? ''), $search);
            }));

        $people = $filtered_rows->groupBy('worker_id')->map(function (Collection $items, int|string $worker_id) use (
            $workers, $work_names, $group_names
        ): array {
            $first = $items->first()['row'];
            $project_details = $items->map(function (array $item) use ($work_names, $group_names): array {
                $row = $item['row'];
                $days = collect($row['days'] ?? [])->map(function (array $day, string $date) use ($row, $work_names): array {
                    $incident = $day['missing'] ?? false ? 'Sin captura'
                        : (($day['other_project'] ?? false) ? 'Otra Obra'
                            : (WorkerAttendance::INCIDENTS[$day['incident'] ?? '']['label'] ?? '—'));

                    return [
                        'date' => $date,
                        'site' => $work_names->get($day['site_id'] ?? null, '—'),
                        'incident' => $incident,
                        'hours' => (float) ($day['overtime'] ?? 0),
                        'amount_cents' => self::cents($row['day_amounts'][$date] ?? 0),
                    ];
                })->values();
                $site_ids = collect($row['site_ids'] ?? [])->map(fn ($id) => (int) $id)->unique();

                return [
                    'project' => $item['project_name'],
                    'group' => $row['worker_group'] ?? $group_names->get($item['last_group_id']),
                    'sites' => $site_ids->map(fn ($id) => $work_names->get($id))->filter()->unique()->values(),
                    'days' => $days,
                    'days_paid' => (int) ($row['days_paid'] ?? 0),
                    'approved_overtime' => (float) ($row['approved_overtime'] ?? 0),
                    'totals' => self::rowTotals($row),
                ];
            })->values();
            $totals = self::sumTotals($project_details);
            $groups = $project_details->pluck('group')->filter()->unique()->values();
            $sites = $project_details->flatMap(fn (array $detail) => $detail['sites'])->unique()->values();

            return [
                'worker_id' => (int) $worker_id,
                'name' => $first['name'],
                'nickname' => $first['nickname'] ?? null,
                'nss' => $workers->get($worker_id)?->nss,
                'position' => $first['position'] ?? null,
                'groups' => $groups,
                'sites' => $sites,
                'projects' => $project_details,
                'totals' => $totals,
            ];
        })->sortBy(fn (array $person) => mb_strtolower($person['name']))->values();

        return [
            'periods' => $periods, 'period' => $period, 'projects' => $project_options,
            'sites' => $site_options, 'groups' => $group_options, 'workers' => $people,
            'people_count' => $people->count(),
            'total_final_cents' => $people->sum(fn (array $person) => $person['totals']['final_cents']),
        ];
    }

    public static function cents(int|float|string|null $amount): int
    {
        return (int) round((float) ($amount ?? 0) * 100);
    }

    private static function rowTotals(array $row): array
    {
        $totals = [
            'days_amount_cents' => collect($row['day_amounts'] ?? [])->sum(fn ($amount) => self::cents($amount)),
            'days_paid' => (int) ($row['days_paid'] ?? 0),
            'overtime_hours' => (float) ($row['approved_overtime'] ?? 0),
        ];
        foreach (self::MONEY_FIELDS as $field => $key) {
            $totals[$key] = self::cents($row[$field] ?? 0);
        }

        return $totals;
    }

    private static function sumTotals(Collection $project_details): array
    {
        $keys = [
            'days_amount_cents', 'days_paid', 'overtime_hours',
            ...array_values(self::MONEY_FIELDS),
        ];
        $totals = [];
        foreach ($keys as $key) {
            $totals[$key] = $project_details->sum(fn (array $detail) => $detail['totals'][$key]);
        }

        return $totals;
    }
}
