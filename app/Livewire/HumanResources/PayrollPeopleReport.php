<?php

namespace App\Livewire\HumanResources;

use App\Services\PayrollPeopleReportService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class PayrollPeopleReport extends Component
{
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    #[Url(as: 'period')]
    public int $periodId = 0;

    #[Url(as: 'project')]
    public string $projectId = '';

    #[Url(as: 'site')]
    public string $siteId = '';

    #[Url(as: 'worker_group')]
    public string $workerGroupId = '';

    #[Url(as: 'q')]
    public string $search = '';

    public function mount(int $defaultPeriodId = 0): void
    {
        abort_unless(auth()->user()?->can('hr_reports.view') && auth()->user()?->can('hr_amounts.view'), 403);
        if ($this->periodId === 0) {
            $this->periodId = $defaultPeriodId;
        }
    }

    public function updated(string $property): void
    {
        if ($property === 'periodId') {
            $this->projectId = '';
            $this->siteId = '';
            $this->workerGroupId = '';
        }
        if (in_array($property, ['periodId', 'projectId', 'siteId', 'workerGroupId', 'search'], true)) {
            $this->resetPage();
        }
    }

    public function render(PayrollPeopleReportService $report): View
    {
        abort_unless(auth()->user()?->can('hr_reports.view') && auth()->user()?->can('hr_amounts.view'), 403);
        $data = $report->data($this->periodId, [
            'project' => $this->projectId,
            'site' => $this->siteId,
            'worker_group' => $this->workerGroupId,
            'q' => $this->search,
        ]);
        $page = $this->getPage();
        $data['worker_page'] = new LengthAwarePaginator(
            $data['workers']->forPage($page, 25)->values(),
            $data['workers']->count(),
            25,
            $page,
            ['path' => request()->url(), 'query' => request()->query(), 'pageName' => $this->getPageName()],
        );

        return view('livewire.human-resources.payroll-people-report', $data);
    }
}
