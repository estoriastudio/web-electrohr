<?php

namespace App\Livewire\HumanResources;

use App\Services\PayrollLaborCostReport;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class PayrollLaborCostTable extends Component
{
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    #[Url]
    public string $manager = '';

    #[Url]
    public string $project = '';

    #[Url]
    public string $site = '';

    #[Url]
    public string $group = 'project';

    #[Url]
    public string $sort = 'total';

    #[Url]
    public string $direction = 'desc';

    public function updated(string $property): void
    {
        if (in_array($property, ['from', 'to', 'manager', 'project', 'site', 'group', 'sort', 'direction'], true)) {
            $this->resetPage();
        }
    }

    public function sortBy(string $column): void
    {
        abort_unless($column === 'name' || array_key_exists($column, PayrollLaborCostReport::COLUMNS), 422);
        $this->direction = $this->sort === $column && $this->direction === 'desc' ? 'asc' : 'desc';
        $this->sort = $column;
        $this->resetPage();
    }

    public function render(PayrollLaborCostReport $report): View
    {
        $user = auth()->user();
        abort_unless($user?->can('hr_reports.view') && $user->can('hr_amounts.view'), 403);
        $data = $report->data($this->validate(PayrollLaborCostReport::rules()));
        $this->from = (string) $data['from']?->id;
        $this->to = (string) $data['to']?->id;
        $page = $this->getPage();
        $data['page_rows'] = new LengthAwarePaginator(
            $data['rows']->forPage($page, 25)->values(), $data['rows']->count(), 25, $page,
            ['path' => route('human_resources.payroll.costs'), 'query' => $data['filters']],
        );

        return view('livewire.human-resources.payroll-labor-cost-table', $data);
    }
}
