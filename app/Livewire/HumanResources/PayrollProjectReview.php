<?php

namespace App\Livewire\HumanResources;

use App\Models\PayrollProject;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\PayrollProjectCalculator;
use DomainException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class PayrollProjectReview extends Component
{
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    public int $payroll_project_id;

    #[Url]
    public string $site_id = '';

    #[Url]
    public string $worker_group_id = '';

    #[Url]
    public string $q = '';

    public function mount(int $payroll_project_id): void
    {
        $this->payroll_project_id = $payroll_project_id;
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['site_id', 'worker_group_id', 'q'], true)) {
            $this->resetPage();
        }
    }

    public function saveOvertime(int $worker_id, string $hours): void
    {
        $actor = $this->reviewer();
        $data = app(PayrollProjectCalculator::class)->reviewData($this->payrollProject());
        $row = $data['rows']->firstWhere('worker_id', $worker_id);
        abort_unless($row, 404);
        $validated = validator(['hours' => $hours], [
            'hours' => ['required', 'numeric', 'min:0', 'max:'.($row['registered_overtime'] - $row['late_overtime']), 'decimal:0,2'],
        ])->validate();
        $project = $this->payrollProject();
        abort_unless($project->status === 'open', 403);
        app(PayrollProjectCalculator::class)->saveReviewEntry($project, $worker_id, [
            'overtime_approved_hours' => $validated['hours'],
        ]);
        app(NotificationService::class)->send([
            'type' => 'PayrollEntry', 'action_by' => $actor->id, 'model_action' => 'update',
            'model_id' => $worker_id, 'data' => "ajustó las HE aprobadas de {$row['name']} en {$project->project->name}.",
        ]);
        $this->dispatch('flash', type: 'success', message: 'Horas extra aprobadas actualizadas.');
    }

    public function saveIncentive(int $worker_id, string $letter): void
    {
        $actor = $this->reviewer();
        $validated = validator(['letter' => $letter], ['letter' => ['required', 'in:A,B,C,D,NA']])->validate();
        $project = $this->payrollProject();
        abort_unless($project->status === 'open', 403);
        $data = app(PayrollProjectCalculator::class)->reviewData($project);
        $row = $data['rows']->firstWhere('worker_id', $worker_id);
        abort_unless($row, 404);
        $letter = $row['approved_overtime'] > 0 ? 'NA' : $validated['letter'];
        app(PayrollProjectCalculator::class)->saveReviewEntry($project, $worker_id, ['incentive_letter' => $letter]);
        app(NotificationService::class)->send([
            'type' => 'PayrollEntry', 'action_by' => $actor->id, 'model_action' => 'update',
            'model_id' => $worker_id, 'data' => "actualizó la letra de incentivo de {$row['name']} en {$project->project->name}.",
        ]);
        $this->dispatch('flash', type: 'success', message: 'Incentivo actualizado.');
    }

    public function render(): View
    {
        $actor = auth()->user();
        abort_unless($actor instanceof User && $actor->canAny(['hr_payroll_review.view', 'hr_payroll.view']), 403);
        $payrollProject = $this->payrollProject();
        $data = app(PayrollProjectCalculator::class)->reviewData($payrollProject);
        $rows = $data['rows']
            ->when($this->site_id !== '', fn ($items) => $items->filter(fn ($row) => in_array((int) $this->site_id, $row['site_ids'], true)))
            ->when($this->worker_group_id !== '', fn ($items) => $items->filter(fn ($row) => $row['worker_group_id'] === (int) $this->worker_group_id))
            ->when(trim($this->q) !== '', function ($items) {
                $search = mb_strtolower(trim($this->q));
                return $items->filter(fn ($row) => str_contains(mb_strtolower(implode(' ', array_filter([$row['name'], $row['nickname'], $row['position']])), $search));
            })->values();
        $page = $this->getPage();
        $paginator = new LengthAwarePaginator(
            $rows->forPage($page, 25)->values(),
            $rows->count(),
            25,
            $page,
            ['path' => request()->url(), 'query' => request()->query()],
        );
        $groups = $data['rows']->filter(fn ($row) => $row['worker_group_id'] !== null)
            ->unique('worker_group_id')->map(fn ($row) => ['id' => $row['worker_group_id'], 'name' => $row['worker_group']])
            ->sortBy('name')->values();

        return view('livewire.human-resources.payroll-project-review', [
            'payrollProject' => $payrollProject,
            'rows' => $paginator,
            'sites' => $data['sites'],
            'groups' => $groups,
            'period_ended' => $data['period_ended'],
            'site_reviews' => $payrollProject->sites_reviewed ?? [],
            'can_review' => $actor->can('hr_payroll_review.update'),
        ]);
    }

    private function reviewer(): User
    {
        $actor = auth()->user();
        abort_unless($actor instanceof User && $actor->can('hr_payroll_review.update'), 403);

        return $actor;
    }

    private function payrollProject(): PayrollProject
    {
        return PayrollProject::query()->with(['project', 'payrollPeriod'])
            ->findOrFail($this->payroll_project_id);
    }
}
