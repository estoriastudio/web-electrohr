<?php

namespace App\Livewire\HumanResources;

use App\Models\AttendanceDayRelease;
use App\Models\Project;
use App\Models\ProjectWork;
use App\Models\PositionCategory;
use App\Models\RestRequest;
use App\Models\Worker;
use App\Models\WorkerAttendance;
use App\Models\WorkerGroup;
use App\Models\WorkerOvertime;
use App\Models\WorkerVacation;
use App\Services\DailyAttendanceService;
use App\Services\WorkerOvertimeService;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class GeneralAttendance extends Component
{
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    #[Url]
    public string $date = '';

    #[Url]
    public ?int $project_id = null;

    #[Url]
    public ?int $project_work_id = null;

    #[Url]
    public ?int $worker_group_id = null;

    #[Url]
    public ?int $position_category_id = null;

    #[Url]
    public string $state = '';

    #[Url]
    public string $q = '';

    public array $selected = [];

    public string $bulk_incident = '';

    public string $bulk_reason = '';

    public array $incidents = [];

    public array $reasons = [];

    public array $overtime_hours = [];

    public array $overtime_reasons = [];

    public function mount(array $filters = []): void
    {
        abort_unless(auth()->user()?->can('hr_attendances.update')
            && auth()->user()->hasFullAccessScope('hr_attendances', 'update'), 403);

        $this->date = $filters['date'] ?? $this->date ?: today()->toDateString();
        $this->project_id = isset($filters['project_id']) ? (int) $filters['project_id'] : $this->project_id;
        $this->project_work_id = isset($filters['project_work_id']) ? (int) $filters['project_work_id'] : $this->project_work_id;
        $this->worker_group_id = isset($filters['worker_group_id']) ? (int) $filters['worker_group_id'] : $this->worker_group_id;
        $this->position_category_id = isset($filters['position_category_id']) ? (int) $filters['position_category_id'] : $this->position_category_id;
        $this->state = $filters['state'] ?? $this->state;
        $this->q = $filters['q'] ?? $this->q;
    }

    public function updated(string $property): void
    {
        if (in_array($property, [
            'date', 'project_id', 'project_work_id', 'worker_group_id',
            'position_category_id', 'state', 'q',
        ], true)) {
            $this->resetPage();
            $this->reset('selected', 'bulk_incident', 'bulk_reason');
            $this->resetValidation();
        }
    }

    public function togglePageSelection(): void
    {
        $pageIds = $this->workersQuery()
            ->orderBy('last_name')->orderBy('first_name')->orderBy('id')
            ->paginate(25)->getCollection()->modelKeys();
        $selected = array_map('intval', $this->selected);

        if (array_diff($pageIds, $selected)) {
            $this->selected = array_values(array_unique([...$selected, ...$pageIds]));

            return;
        }

        $this->selected = array_values(array_diff($selected, $pageIds));
    }

    public function captureOne(int $workerId, DailyAttendanceService $attendance): void
    {
        $this->validate([
            "incidents.{$workerId}" => ['required', Rule::in(array_keys(WorkerAttendance::INCIDENTS))],
            "reasons.{$workerId}" => ['nullable', 'string', 'max:500'],
        ], [], [
            "incidents.{$workerId}" => 'incidencia',
            "reasons.{$workerId}" => 'motivo',
        ]);

        try {
            $result = $attendance->captureGeneral(
                $this->date,
                [$workerId],
                $this->incidents[$workerId],
                $this->reasons[$workerId] ?? null,
                auth()->user()
            );
            $this->flashCaptureResult($result, 'Se guardó la incidencia.');
        } catch (DomainException $exception) {
            $this->dispatch('flash', type: 'error', message: $exception->getMessage());
        }
    }

    public function captureSelected(DailyAttendanceService $attendance): void
    {
        $this->validate([
            'selected' => ['required', 'array', 'min:1', 'max:200'],
            'selected.*' => ['required', 'integer', 'distinct', 'exists:workers,id'],
            'bulk_incident' => ['required', Rule::in(array_keys(WorkerAttendance::INCIDENTS))],
            'bulk_reason' => ['nullable', 'string', 'max:500'],
        ], [], [
            'selected' => 'selección de trabajadores',
            'bulk_incident' => 'incidencia',
            'bulk_reason' => 'motivo',
        ]);

        try {
            $result = $attendance->captureGeneral(
                $this->date,
                array_map('intval', $this->selected),
                $this->bulk_incident,
                $this->bulk_reason ?: null,
                auth()->user(),
                true
            );
            $this->flashCaptureResult($result, 'Se aplicó la incidencia seleccionada.');
            $this->reset('selected', 'bulk_incident', 'bulk_reason');
        } catch (DomainException $exception) {
            $this->dispatch('flash', type: 'error', message: $exception->getMessage());
        }
    }

    public function captureOvertime(int $workerId, WorkerOvertimeService $overtime): void
    {
        $this->validate([
            "overtime_hours.{$workerId}" => ['required', 'numeric', 'between:0,16', 'decimal:0,2'],
            "overtime_reasons.{$workerId}" => ['required', 'string', 'max:500'],
        ], [], [
            "overtime_hours.{$workerId}" => 'horas extra',
            "overtime_reasons.{$workerId}" => 'motivo',
        ]);

        $worker = Worker::query()->with([
            'attendances' => fn ($query) => $query->whereDate('date', $this->date)->whereNull('voided_at')->latest('id'),
            'assignments' => fn ($query) => $query->where('status', '!=', 'voided')
                ->whereDate('start_date', '<=', $this->date)
                ->where(fn ($scope) => $scope->whereNull('end_date')->orWhereDate('end_date', '>=', $this->date))
                ->orderByDesc('start_date')->orderByDesc('id'),
        ])->findOrFail($workerId);
        $workId = $worker->attendances->first()?->project_work_id ?? $worker->assignments->first()?->project_work_id;
        if (! $workId) {
            $this->dispatch('flash', type: 'error', message: 'No tiene asignación ese día: asígnalo primero.');

            return;
        }

        try {
            $overtime->captureForHr(
                ProjectWork::query()->findOrFail($workId),
                $this->date,
                $workerId,
                (float) $this->overtime_hours[$workerId],
                null,
                $this->overtime_reasons[$workerId],
                auth()->user()
            );
            $this->dispatch('flash', type: 'success', message: 'Se guardaron las horas extra.');
        } catch (DomainException $exception) {
            $this->dispatch('flash', type: 'error', message: $exception->getMessage());
        }
    }

    private function flashCaptureResult(array $result, string $successMessage): void
    {
        $skipped = collect($result['skipped'])
            ->map(fn (int $count, string $message): string => "{$count}: {$message}")
            ->implode(' ');
        $type = $result['skipped'] ? ($result['applied'] > 0 ? 'info' : 'error') : 'success';
        $message = $result['applied'] > 0
            ? "{$successMessage} ({$result['applied']})."
            : 'No se aplicó ningún cambio.';
        if ($skipped !== '') {
            $message .= ' Omitidos: '.array_sum($result['skipped']).". {$skipped}";
        }

        $this->dispatch('flash', type: $type, message: $message);
    }

    public function render()
    {
        abort_unless(auth()->user()?->can('hr_attendances.update')
            && auth()->user()->hasFullAccessScope('hr_attendances', 'update'), 403);

        $dateIsValid = validator(['date' => $this->date], [
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
        ])->passes();

        $workers = $dateIsValid ? $this->workersQuery()->with([
            'positionCategory',
            'attendances' => fn ($query) => $query->whereDate('date', $this->date)
                ->with(['projectWork.project', 'workerGroup', 'capturedBy', 'changedBy'])->latest('id'),
            'assignments' => fn ($query) => $query->where('status', '!=', 'voided')
                ->whereDate('start_date', '<=', $this->date)
                ->where(fn ($scope) => $scope->whereNull('end_date')->orWhereDate('end_date', '>=', $this->date))
                ->with(['projectWork.project', 'workerGroup'])
                ->orderByDesc('start_date')->orderByDesc('id'),
            'vacations' => fn ($query) => $query->where('status', 'approved')
                ->whereDate('start_date', '<=', $this->date)->whereDate('end_date', '>=', $this->date),
            'restRequests' => fn ($query) => $query->where(function ($scope): void {
                $scope->where(fn ($approved) => $approved->where('status', 'approved')->whereJsonContains('approved_dates', $this->date))
                    ->orWhere(fn ($rejected) => $rejected->where('status', 'rejected')->whereJsonContains('rejected_dates', $this->date));
            }),
        ])->orderBy('last_name')->orderBy('first_name')->orderBy('id')->paginate(25) : null;

        $workerIds = $workers?->getCollection()->modelKeys() ?? [];
        $overtimes = WorkerOvertime::query()->active()->whereDate('date', $this->date)->whereIn('worker_id', $workerIds)
            ->with('capturedBy')->get()->keyBy('worker_id');
        foreach ($workers?->getCollection() ?? [] as $worker) {
            $attendance = $worker->attendances->first();
            if ($attendance?->voided_at) {
                $attendance = null;
            }
            $this->incidents[$worker->id] ??= $attendance?->incident ?? '';
            $this->reasons[$worker->id] ??= '';
            $this->overtime_hours[$worker->id] ??= $overtimes->get($worker->id)?->hours ?? '';
            $this->overtime_reasons[$worker->id] ??= '';
        }
        $incentives = auth()->user()->can('hr_incentives.view')
            ? \App\Models\Incentive::query()->whereIn('worker_id', $workerIds)->where('incentive_date', $this->date)
                ->where('category', 'incentive')->where('status', 'active')->pluck('rate_type', 'worker_id')
            : collect();

        $works = ProjectWork::query()->with('project')->orderBy('name')->get();
        $projects = Project::query()->orderBy('name')->get();
        $groups = WorkerGroup::query()->orderBy('name')->get();
        $positions = PositionCategory::query()->orderBy('name')->get();

        $releases = $this->project_work_id
            ? AttendanceDayRelease::query()->where('project_work_id', $this->project_work_id)->whereDate('date', $this->date)->first()
            : null;

        return view('livewire.human-resources.general-attendance', [
            'workers' => $workers,
            'works' => $works,
            'projects' => $projects,
            'groups' => $groups,
            'positions' => $positions,
            'overtimes' => $overtimes,
            'incentives' => $incentives,
            'showIncentive' => auth()->user()->can('hr_incentives.view'),
            'release' => $releases,
            'validDate' => $dateIsValid,
        ]);
    }

    private function workersQuery(): Builder
    {
        return Worker::query()
            ->where(function (Builder $query): void {
                $query->whereHas('assignments', fn (Builder $assignment) => $this->assignmentOnDate($assignment))
                    ->orWhereHas('attendances', fn (Builder $attendance) => $attendance->whereDate('date', $this->date));
            })
            ->when($this->project_id, fn (Builder $query) => $query->where(function (Builder $scope): void {
                $scope->whereHas('assignments', fn (Builder $assignment) => $this->assignmentOnDate($assignment)
                    ->whereHas('projectWork', fn (Builder $work) => $work->where('project_id', $this->project_id)))
                    ->orWhereHas('attendances', fn (Builder $attendance) => $attendance->whereDate('date', $this->date)
                        ->whereHas('projectWork', fn (Builder $work) => $work->where('project_id', $this->project_id)));
            }))
            ->when($this->project_work_id, fn (Builder $query) => $query->where(function (Builder $scope): void {
                $scope->whereHas('assignments', fn (Builder $assignment) => $this->assignmentOnDate($assignment)
                    ->where('project_work_id', $this->project_work_id))
                    ->orWhereHas('attendances', fn (Builder $attendance) => $attendance->whereDate('date', $this->date)
                        ->where('project_work_id', $this->project_work_id));
            }))
            ->when($this->worker_group_id, fn (Builder $query) => $query->where(function (Builder $scope): void {
                $scope->whereHas('assignments', fn (Builder $assignment) => $this->assignmentOnDate($assignment)
                    ->where('worker_group_id', $this->worker_group_id))
                    ->orWhereHas('attendances', fn (Builder $attendance) => $attendance->whereDate('date', $this->date)
                        ->where('worker_group_id', $this->worker_group_id));
            }))
            ->when($this->position_category_id, fn (Builder $query) => $query->where('position_category_id', $this->position_category_id))
            ->when($this->state === 'captured', fn (Builder $query) => $query->whereHas('attendances', fn (Builder $attendance) => $attendance
                ->whereDate('date', $this->date)->whereNull('voided_at')))
            ->when($this->state === 'pending', fn (Builder $query) => $query->whereDoesntHave('attendances', fn (Builder $attendance) => $attendance
                ->whereDate('date', $this->date)->whereNull('voided_at')))
            ->when($this->state === 'blocked', fn (Builder $query) => $query->where(function (Builder $scope): void {
                $scope->whereHas('vacations', fn (Builder $vacation) => $vacation->where('status', 'approved')
                    ->whereDate('start_date', '<=', $this->date)->whereDate('end_date', '>=', $this->date))
                    ->orWhereHas('restRequests', fn (Builder $rest) => $rest->where(function (Builder $dates): void {
                        $dates->where(fn (Builder $approved) => $approved->where('status', 'approved')->whereJsonContains('approved_dates', $this->date))
                            ->orWhere(fn (Builder $rejected) => $rejected->where('status', 'rejected')->whereJsonContains('rejected_dates', $this->date));
                    }));
            }))
            ->when(trim($this->q) !== '', fn (Builder $query) => $query->where(function (Builder $search): void {
                $term = '%'.trim($this->q).'%';
                $search->where('first_name', 'like', $term)->orWhere('last_name', 'like', $term)
                    ->orWhere('nickname', 'like', $term)->orWhere('employee_code', 'like', $term);
            }));
    }

    private function assignmentOnDate(Builder $query): Builder
    {
        return $query->where('status', '!=', 'voided')
            ->whereDate('start_date', '<=', $this->date)
            ->where(fn (Builder $scope) => $scope->whereNull('end_date')->orWhereDate('end_date', '>=', $this->date));
    }
}
