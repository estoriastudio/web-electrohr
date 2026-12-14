<?php

namespace App\Livewire\HumanResources;

use App\Models\ProjectWork;
use App\Models\StaffRequest;
use App\Models\StaffRequestLine;
use App\Models\Worker;
use App\Models\WorkerGroup;
use App\Services\AccessMatrix;
use App\Services\StaffRequestService;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class StaffRequestWorkspace extends Component
{
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    #[Url(as: 'project_work_id')]
    public string $projectWorkId = '';

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $workerGroupId = '';

    #[Url]
    public string $positionCategoryId = '';

    #[Url]
    public string $situation = '';

    #[Url]
    public string $locationId = '';

    public string $startDate = '';

    /** @var list<string> */
    public array $selectedWorkerIds = [];

    public int $workerLimit = 100;

    public function mount(?string $projectWorkId = null): void
    {
        $this->projectWorkId = $projectWorkId ?? (string) request()->query('project_work_id', '');
        $this->startDate = today()->toDateString();
    }

    public function updatedProjectWorkId(): void
    {
        $this->selectedWorkerIds = [];
        $this->workerLimit = 100;
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->workerLimit = 100;
        $this->resetPage();
    }

    public function updatedWorkerGroupId(): void
    {
        $this->workerLimit = 100;
        $this->resetPage();
    }

    public function updatedPositionCategoryId(): void
    {
        $this->workerLimit = 100;
        $this->resetPage();
    }

    public function updatedSituation(): void
    {
        $this->workerLimit = 100;
        $this->resetPage();
    }

    public function updatedLocationId(): void
    {
        $this->workerLimit = 100;
        $this->resetPage();
    }

    public function addSelectedWorkers(StaffRequestService $staffRequestService): void
    {
        $this->validate([
            'projectWorkId' => 'required|integer',
            'startDate' => 'required|date',
            'selectedWorkerIds' => 'required|array|min:1',
            'selectedWorkerIds.*' => 'required|integer|exists:workers,id',
        ]);

        try {
            $projectWork = $this->accessibleProjectWorks()->findOrFail($this->projectWorkId);
            $staffRequest = $staffRequestService->ensureDraft(Auth::user(), $projectWork, $this->startDate);
            $staffRequestService->addWorkers(
                $staffRequest,
                array_map('intval', $this->selectedWorkerIds),
                Auth::user(),
            );
            $this->selectedWorkerIds = [];
            $this->dispatch('flash', type: 'success', message: 'Se agregó personal al borrador.');
        } catch (DomainException $exception) {
            $this->dispatch('flash', type: 'error', message: $exception->getMessage());
        }
    }

    public function addSelectedGroup(StaffRequestService $staffRequestService): void
    {
        $this->validate([
            'projectWorkId' => 'required|integer',
            'startDate' => 'required|date',
            'workerGroupId' => 'required|integer|exists:worker_groups,id',
        ]);

        try {
            $projectWork = $this->accessibleProjectWorks()->findOrFail($this->projectWorkId);
            $group = WorkerGroup::query()
                ->where('status', 'active')
                ->with(['activeMembers' => fn ($workers) => $workers
                    ->whereIn('status', ['active', 'pre_registered'])
                    ->with('currentAssignment')])
                ->findOrFail($this->workerGroupId);
            $workerIds = $group->activeMembers
                ->reject(fn (Worker $worker) => $worker->currentAssignment?->project_work_id === (int) $this->projectWorkId)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();

            if ($workerIds === []) {
                throw new DomainException('La cuadrilla no tiene trabajadores activos o en pre-registro.');
            }

            $staffRequest = $staffRequestService->ensureDraft(Auth::user(), $projectWork, $this->startDate);
            $staffRequestService->addWorkers($staffRequest, $workerIds, Auth::user(), $group->id);
            $this->dispatch('flash', type: 'success', message: 'Se agregó la cuadrilla al borrador.');
        } catch (DomainException $exception) {
            $this->dispatch('flash', type: 'error', message: $exception->getMessage());
        }
    }

    public function removeDraftLine(int $lineId, StaffRequestService $staffRequestService): void
    {
        $line = StaffRequestLine::query()
            ->whereHas('staffRequest', fn ($query) => $query
                ->where('requested_by_user_id', Auth::id())
                ->where('project_work_id', $this->projectWorkId)
                ->where('status', 'draft'))
            ->findOrFail($lineId);

        try {
            $staffRequestService->removeDraftLine($line, Auth::user());
            $this->dispatch('flash', type: 'success', message: 'Se quitó a la persona del borrador.');
        } catch (DomainException $exception) {
            $this->dispatch('flash', type: 'error', message: $exception->getMessage());
        }
    }

    public function sendDraft(StaffRequestService $staffRequestService): void
    {
        $staffRequest = $this->draftRequest();

        if (! $staffRequest) {
            $this->dispatch('flash', type: 'error', message: 'No hay un borrador de solicitud para esta Obra.');

            return;
        }

        try {
            $staffRequestService->updateDraft($staffRequest, $this->startDate, Auth::user());
            $staffRequestService->send($staffRequest, Auth::user());
            $this->dispatch('flash', type: 'success', message: 'La solicitud se envió a RH.');
        } catch (DomainException $exception) {
            $this->dispatch('flash', type: 'error', message: $exception->getMessage());
        }
    }

    public function discardDraft(StaffRequestService $staffRequestService): void
    {
        $staffRequest = $this->draftRequest();

        if (! $staffRequest) {
            return;
        }

        try {
            $staffRequestService->deleteDraft($staffRequest, Auth::user());
            $this->dispatch('flash', type: 'success', message: 'Se descartó el borrador.');
        } catch (DomainException $exception) {
            $this->dispatch('flash', type: 'error', message: $exception->getMessage());
        }
    }

    public function withdrawLine(int $lineId, StaffRequestService $staffRequestService): void
    {
        $line = StaffRequestLine::query()
            ->whereHas('staffRequest', fn ($query) => $query->where('requested_by_user_id', Auth::id()))
            ->findOrFail($lineId);

        try {
            $staffRequestService->withdraw($line, Auth::user());
            $this->dispatch('flash', type: 'success', message: 'Se retiró a la persona de la solicitud.');
        } catch (DomainException $exception) {
            $this->dispatch('flash', type: 'error', message: $exception->getMessage());
        }
    }

    public function loadMoreWorkers(): void
    {
        $this->workerLimit += 100;
    }

    public function render()
    {
        $projectWorks = $this->accessibleProjectWorks()->with('project')->orderBy('name')->get();
        if ($this->projectWorkId !== '' && ! $projectWorks->contains('id', (int) $this->projectWorkId)) {
            abort(403);
        }

        [$periodStart, $periodEnd] = app(StaffRequestService::class)->currentPeriodBounds();
        $selectedWork = $projectWorks->firstWhere('id', (int) $this->projectWorkId);
        $workerGroups = WorkerGroup::query()->where('status', 'active')->orderBy('name')->get();
        $positionCategories = \App\Models\PositionCategory::query()->where('active', true)->orderBy('name')->get();
        $locations = ProjectWork::query()->with('project')->where('status', 'active')->orderBy('name')->get();
        $draft = $selectedWork ? $this->draftRequest()?->load(['lines' => fn ($lines) => $lines
            ->where('status', 'pending')->with(['worker.positionCategory', 'workerGroup'])]) : null;

        if ($draft?->start_date) {
            $this->startDate = $draft->start_date->toDateString();
        }

        $workerQuery = Worker::query()
            ->whereIn('status', ['active', 'pre_registered'])
            ->with([
                'positionCategory',
                'currentAssignment.projectWork.project',
                'groups' => fn ($groups) => $groups->wherePivotNull('left_at'),
            ])
            ->when($this->search !== '', fn ($query) => $query->where(fn ($workers) => $workers
                ->where('first_name', 'like', '%'.$this->search.'%')
                ->orWhere('last_name', 'like', '%'.$this->search.'%')
                ->orWhere('nickname', 'like', '%'.$this->search.'%')))
            ->when($this->positionCategoryId !== '', fn ($query) => $query->where('position_category_id', $this->positionCategoryId))
            ->when($this->workerGroupId !== '', fn ($query) => $query->whereHas('groups', fn ($groups) => $groups
                ->whereNull('worker_group_members.left_at')
                ->where('worker_groups.id', $this->workerGroupId)))
            ->when($this->locationId !== '', fn ($query) => $query->whereHas('currentAssignment', fn ($assignment) => $assignment
                ->where('project_work_id', $this->locationId)));

        if ($selectedWork && $this->situation !== '') {
            $otherRequest = fn (Builder $query) => $query->whereHas('staffRequestLines', fn ($lines) => $lines
                ->where('status', 'pending')
                ->whereHas('staffRequest', fn ($requests) => $requests
                    ->where('status', 'sent')
                    ->where('project_work_id', '!=', $selectedWork->id)));

            $workerQuery->when($this->situation === 'pre_registered', fn ($query) => $query->where('status', 'pre_registered'))
                ->when($this->situation === 'same_work', fn ($query) => $query->whereHas('currentAssignment', fn ($assignment) => $assignment->where('project_work_id', $selectedWork->id)))
                ->when($this->situation === 'assigned', fn ($query) => $query->whereHas('currentAssignment', fn ($assignment) => $assignment->where('project_work_id', '!=', $selectedWork->id)))
                ->when($this->situation === 'requested', fn ($query) => $query->where('status', 'active')->whereDoesntHave('currentAssignment')->where($otherRequest))
                ->when($this->situation === 'unassigned', fn ($query) => $query->where('status', 'active')->whereDoesntHave('currentAssignment')->whereDoesntHave('staffRequestLines', fn ($lines) => $lines
                    ->where('status', 'pending')
                    ->whereHas('staffRequest', fn ($requests) => $requests
                        ->where('status', 'sent')
                        ->where('project_work_id', '!=', $selectedWork->id))));
        }

        $workerCount = (clone $workerQuery)->count();
        $workers = $selectedWork
            ? $workerQuery->orderBy('last_name')->orderBy('first_name')->limit($this->workerLimit)->get()
            : collect();
        $requestingWorks = collect();

        if ($workers->isNotEmpty()) {
            $requestingWorks = StaffRequestLine::query()
                ->whereIn('worker_id', $workers->pluck('id'))
                ->where('status', 'pending')
                ->whereHas('staffRequest', fn ($requests) => $requests
                    ->where('status', 'sent')
                    ->when($selectedWork, fn ($query) => $query->where('project_work_id', '!=', $selectedWork->id)))
                ->with('staffRequest.projectWork.project')
                ->get()
                ->groupBy('worker_id');
        }

        $situations = $workers->mapWithKeys(function (Worker $worker) use ($selectedWork, $requestingWorks): array {
            $current = $worker->currentAssignment;
            $otherRequests = $requestingWorks->get($worker->id, collect())
                ->map(fn (StaffRequestLine $line) => $line->staffRequest->projectWork?->name)
                ->filter()
                ->unique()
                ->values();

            if ($current?->project_work_id === $selectedWork?->id) {
                return [$worker->id => ['label' => 'Ya está en esta Obra', 'disabled' => true]];
            }
            if ($worker->status === 'pre_registered') {
                return [$worker->id => ['label' => 'Pre-registro', 'disabled' => false]];
            }
            if ($current) {
                return [$worker->id => ['label' => 'Asignado en '.$current->projectWork->name, 'disabled' => false]];
            }
            if ($otherRequests->isNotEmpty()) {
                return [$worker->id => ['label' => 'Solicitado por '.$otherRequests->implode(', '), 'disabled' => false]];
            }

            return [$worker->id => ['label' => 'Sin asignación', 'disabled' => false]];
        });

        $sentRequests = StaffRequest::query()
            ->where('requested_by_user_id', Auth::id())
            ->whereIn('status', ['sent', 'closed'])
            ->with(['projectWork.project', 'lines.worker'])
            ->withCount(['lines as pending_lines_count' => fn ($lines) => $lines->where('status', 'pending')])
            ->latest('sent_at')
            ->paginate(25);
        $assignedWorkIds = Auth::user()->assignedProjectWorkIds();
        $requestedAwayCount = DB::table('staff_request_lines')
            ->join('staff_requests', 'staff_requests.id', '=', 'staff_request_lines.staff_request_id')
            ->join('worker_assignments', function ($join) {
                $join->on('worker_assignments.worker_id', '=', 'staff_request_lines.worker_id')
                    ->where('worker_assignments.status', 'active')
                    ->whereNull('worker_assignments.end_date');
            })
            ->whereIn('worker_assignments.project_work_id', $assignedWorkIds)
            ->whereColumn('staff_requests.project_work_id', '!=', 'worker_assignments.project_work_id')
            ->where('staff_requests.status', 'sent')
            ->where('staff_request_lines.status', 'pending')
            ->distinct()
            ->count('staff_request_lines.worker_id');

        return view('livewire.human-resources.staff-request-workspace', compact(
            'draft',
            'locations',
            'positionCategories',
            'periodEnd',
            'periodStart',
            'projectWorks',
            'requestedAwayCount',
            'requestingWorks',
            'selectedWork',
            'sentRequests',
            'situations',
            'workerCount',
            'workerGroups',
            'workers',
        ));
    }

    private function accessibleProjectWorks(): Builder
    {
        $user = Auth::user();
        $scopes = app(AccessMatrix::class)->scopesFor($user, 'hr_staff_requests', 'create');
        $query = ProjectWork::query()->where('status', 'active');

        if (in_array(AccessMatrix::ALL, $scopes, true)) {
            return $query;
        }

        return $query->whereIn('project_works.id', $scopes === [] ? [] : $user->assignedProjectWorkIds());
    }

    private function draftRequest(): ?StaffRequest
    {
        if ($this->projectWorkId === '') {
            return null;
        }

        return StaffRequest::query()
            ->where('requested_by_user_id', Auth::id())
            ->where('project_work_id', $this->projectWorkId)
            ->where('status', 'draft')
            ->first();
    }
}
