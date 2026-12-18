<?php

namespace App\Livewire\HumanResources;

use App\Models\PayrollProject;
use App\Models\User;
use App\Services\PayrollProjectCalculator;
use DomainException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class PayrollProjectReview extends Component
{
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    #[Locked]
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
        $this->authorizeReviewEdit();
        $project = $this->payrollProject();
        abort_unless($project->status === 'open', 403);
        $calculator = app(PayrollProjectCalculator::class);
        $data = $calculator->reviewData($project);
        $row = $data['rows']->firstWhere('worker_id', $worker_id);
        abort_unless($row, 404);
        $field = "hours.{$worker_id}";
        $validated = validator(['hours' => [$worker_id => $hours === '' ? null : $hours]], [
            $field => ['nullable', 'numeric', 'min:0', 'max:'.($row['registered_overtime'] - $row['late_overtime']), 'decimal:0,2'],
        ])->validate();
        try {
            $calculator->saveReviewEntry($project, $worker_id, [
                'overtime_approved_hours' => $validated['hours'][$worker_id],
            ]);
        } catch (DomainException $exception) {
            $this->dispatch('flash', type: 'error', message: $exception->getMessage());

            return;
        }
        $this->resetErrorBag($field);
        $this->dispatch('flash', type: 'success', message: 'Horas extra aprobadas actualizadas.');
    }

    public function saveIncentive(int $worker_id, string $letter): void
    {
        $this->authorizeReviewEdit();
        $field = "letter.{$worker_id}";
        $validated = validator(['letter' => [$worker_id => $letter === '' ? null : $letter]], [$field => ['nullable', 'in:A,B,C,D,NA']])->validate();
        $project = $this->payrollProject();
        abort_unless($project->status === 'open', 403);
        $calculator = app(PayrollProjectCalculator::class);
        $data = $calculator->reviewData($project);
        $row = $data['rows']->firstWhere('worker_id', $worker_id);
        abort_unless($row, 404);
        if ($row['approved_overtime'] > 0) {
            $this->addError($field, 'El incentivo queda en N/A porque hay horas extra aprobadas.');

            return;
        }
        try {
            $calculator->saveReviewEntry($project, $worker_id, ['incentive_letter' => $validated['letter'][$worker_id]]);
        } catch (DomainException $exception) {
            $this->dispatch('flash', type: 'error', message: $exception->getMessage());

            return;
        }
        $this->resetErrorBag($field);
        $this->dispatch('flash', type: 'success', message: 'Incentivo actualizado.');
    }

    public function render(): View
    {
        $actor = auth()->user();
        abort_unless($actor instanceof User && $actor->canAny(['hr_payroll_review.view', 'hr_payroll.view']), 403);
        $payrollProject = $this->payrollProject();
        $calculator = app(PayrollProjectCalculator::class);
        $data = $calculator->reviewData($payrollProject);
        $rows = $calculator->filterRows($data['rows'], ['site_id' => $this->site_id, 'worker_group_id' => $this->worker_group_id, 'q' => $this->q]);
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
        $site_reviews = $payrollProject->sites_reviewed ?? [];
        $reviewers = User::query()->whereIn('id', array_column($site_reviews, 'by'))->pluck('name', 'id');
        $blocked = match (true) {
            $payrollProject->status !== 'open' => 'El Proyecto ya no está abierto para revisión.',
            ! $data['period_ended'] => 'El periodo aún no cierra: las HE se reciben hasta el '.$data['deadline']->format('d/m H:i').'.',
            $data['rows']->isEmpty() => 'El Proyecto no tiene trabajadores en este periodo.',
            $data['sites']->pluck('id')->diff(array_keys($site_reviews))->isNotEmpty()
                => 'Para revisar el Proyecto marca cada Obra como revisada. Faltan: '
                    .$data['sites']->whereNotIn('id', array_keys($site_reviews))->pluck('name')->implode(', ').'.',
            default => null,
        };

        // Resumen como el prototipo v6: lo que el Revisor necesita ver antes de marcar el Proyecto.
        $summary = [
            'workers' => $rows->count(),
            'missing_days' => $rows->sum(fn (array $row) => collect($row['days'])->where('missing', true)->count()),
            'registered_overtime' => $rows->sum('registered_overtime'),
            'approved_overtime' => $rows->sum('approved_overtime'),
        ];

        return view('livewire.human-resources.payroll-project-review', [
            'summary' => $summary,
            'payrollProject' => $payrollProject,
            'rows' => $paginator,
            'sites' => $data['sites'],
            'dates' => $data['dates'],
            'carried_dates' => $data['carried_dates'],
            'deferred_dates' => $data['deferred_dates'],
            'groups' => $groups,
            'period_ended' => $data['period_ended'],
            'site_reviews' => $site_reviews,
            'reviewers' => $reviewers,
            'blocked' => $blocked,
            'can_review' => $payrollProject->status === 'open' && $actor->can('hr_payroll_review.update'),
        ]);
    }

    private function authorizeReviewEdit(): void
    {
        $actor = auth()->user();
        abort_unless($actor instanceof User && $actor->can('hr_payroll_review.update'), 403);
    }

    private function payrollProject(): PayrollProject
    {
        return PayrollProject::query()->with(['project', 'payrollPeriod'])
            ->findOrFail($this->payroll_project_id);
    }
}
