<?php

namespace App\Http\Controllers;

use App\Models\PositionCategory;
use App\Models\ProjectWork;
use App\Models\StaffRequest;
use App\Models\StaffRequestLine;
use App\Models\Worker;
use App\Models\WorkerAssignment;
use App\Models\WorkerGroup;
use App\Models\WorkerReleaseRequest;
use App\Services\WorkerAssignmentService;
use App\Services\StaffRequestService;
use App\Services\WorkerReleaseRequestService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class WorkerAssignmentController extends Controller
{
    public function index(Request $request, WorkerAssignmentService $assignmentService, StaffRequestService $staffRequestService, WorkerReleaseRequestService $release_service): View
    {
        $user = Auth::user();
        $filters = $request->validate([
            'tab' => 'nullable|in:unassigned,history,pending,conflicts,releases',
            'search' => 'nullable|string|max:255',
            'project_id' => 'nullable|exists:projects,id',
            'project_work_id' => 'nullable|exists:project_works,id',
            'worker_group_id' => 'nullable|exists:worker_groups,id',
            'status' => 'nullable|in:active,closed,voided',
            'position_category_id' => 'nullable|exists:position_categories,id',
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date|after_or_equal:date_from',
            'release_reason' => 'nullable|in:moved,quit,other',
        ]);
        $tab = $filters['tab'] ?? 'unassigned';
        abort_if(in_array($tab, ['pending', 'conflicts'], true) && ! $user->can('hr_staff_requests.view'), 403);
        abort_if($tab === 'releases' && ! $user->can('hr_release_requests.view'), 403);

        $search = trim($filters['search'] ?? '');
        $projectId = $filters['project_id'] ?? '';
        $projectWorkId = $filters['project_work_id'] ?? '';
        $workerGroupId = $filters['worker_group_id'] ?? '';
        $status = $filters['status'] ?? '';
        $positionCategoryId = $filters['position_category_id'] ?? '';
        $dateFrom = $filters['date_from'] ?? '';
        $dateTo = $filters['date_to'] ?? '';

        $projectWorks = $this->visibleProjectWorks('hr_assignments', $user->can('hr_assignments.update') ? 'update' : 'view')
            ->with('project')
            ->orderBy('name')
            ->get();
        $projects = $projectWorks->pluck('project')->filter()->unique('id')->sortBy('name')->values();
        $workerGroups = WorkerGroup::query()
            ->whereIn('project_work_id', $projectWorks->pluck('id'))
            ->with('projectWork')
            ->orderBy('name')
            ->get();
        $positionCategories = PositionCategory::query()->where('active', true)->orderBy('name')->get();

        $unassignedCount = Worker::query()
            ->visibleTo($user, 'hr_workers')
            ->where('status', 'active')
            ->whereDoesntHave('currentAssignment')
            ->count();
        $unassignedQuery = Worker::query()
            ->visibleTo($user, 'hr_workers')
            ->where('status', 'active')
            ->whereDoesntHave('currentAssignment')
            ->with(['positionCategory', 'groups' => fn ($query) => $query->wherePivotNull('left_at')->with('projectWork')])
            ->when($search, function ($query) use ($search) {
                $query->where(function ($workerQuery) use ($search) {
                    $workerQuery->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('nickname', 'like', "%{$search}%")
                        ->orWhereHas('positionCategory', fn ($position) => $position->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('groups', fn ($group) => $group
                            ->whereNull('worker_group_members.left_at')
                            ->where('worker_groups.name', 'like', "%{$search}%"));
                });
            })
            ->when($positionCategoryId, fn ($query) => $query->where('position_category_id', $positionCategoryId))
            ->when($workerGroupId, fn ($query) => $query->whereHas('groups', fn ($group) => $group
                ->whereNull('worker_group_members.left_at')
                ->where('worker_groups.id', $workerGroupId)));
        $unassignedWorkers = $unassignedQuery
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->paginate(25, ['*'], 'unassigned_page')
            ->withQueryString();

        $historyCount = WorkerAssignment::query()->visibleTo($user, 'hr_assignments')->count();
        $historyQuery = WorkerAssignment::query()
            ->visibleTo($user, 'hr_assignments')
            ->with(['worker', 'projectWork.project', 'workerGroup'])
            ->when($search, fn ($query) => $query->whereHas('worker', fn ($worker) => $worker
                ->where('first_name', 'like', "%{$search}%")
                ->orWhere('last_name', 'like', "%{$search}%")
                ->orWhere('nickname', 'like', "%{$search}%")))
            ->when($projectId, fn ($query) => $query->whereHas('projectWork.project', fn ($project) => $project->whereKey($projectId)))
            ->when($projectWorkId, fn ($query) => $query->where('project_work_id', $projectWorkId))
            ->when($workerGroupId, fn ($query) => $query->where('worker_group_id', $workerGroupId))
            ->when($status, fn ($query) => $query->where('status', $status))
            ->when($dateFrom, fn ($query) => $query->whereDate('start_date', '>=', $dateFrom))
            ->when($dateTo, fn ($query) => $query->whereDate('start_date', '<=', $dateTo));
        $assignments = $historyQuery
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->paginate(25, ['*'], 'history_page')
            ->withQueryString();
        $pendingCount = 0;
        $conflictCount = 0;
        $pendingRequests = StaffRequest::query()->whereRaw('1 = 0')->paginate(25, ['*'], 'requests_page');
        $conflictWorkers = collect();

        if ($user->can('hr_staff_requests.view')) {
            $sentRequestsQuery = StaffRequest::query()
                ->visibleTo($user, 'hr_staff_requests')
                ->where('status', 'sent');
            $pendingCount = (clone $sentRequestsQuery)->count();

            $pendingLineQuery = StaffRequestLine::query()
                ->where('status', 'pending')
                ->whereHas('staffRequest', fn ($query) => $query
                    ->visibleTo($user, 'hr_staff_requests')
                    ->where('status', 'sent'))
                ->with([
                    'staffRequest.projectWork.project',
                    'staffRequest.requestedBy',
                    'worker.currentAssignment.projectWork.project',
                ]);
            $allPendingLines = $pendingLineQuery->get();
            $conflictLineIds = $staffRequestService->conflictLineIds($allPendingLines);
            $conflictLines = $allPendingLines->whereIn('id', $conflictLineIds);
            $conflictCount = $conflictLines->groupBy('worker_id')->count();
            $conflictWorkers = $conflictLines->groupBy('worker_id')
                ->map(fn ($lines) => $lines->sortBy('staff_request_id')->values())
                ->values();

            if ($search !== '') {
                $conflictWorkers = $conflictWorkers->filter(function ($lines) use ($search): bool {
                    $worker = $lines->first()->worker;
                    $workerMatches = str_contains(mb_strtolower("{$worker->first_name} {$worker->last_name} {$worker->nickname}"), mb_strtolower($search));
                    $workMatches = $lines->contains(fn (StaffRequestLine $line) => str_contains(
                        mb_strtolower("{$line->staffRequest->projectWork->project?->name} {$line->staffRequest->projectWork->name} {$line->staffRequest->requestedBy->name}"),
                        mb_strtolower($search),
                    ));

                    return $workerMatches || $workMatches;
                })->values();
            }

            $pendingRequests = (clone $sentRequestsQuery)
                ->with(['projectWork.project', 'requestedBy'])
                ->withCount(['lines as pending_lines_count' => fn ($lines) => $lines->where('status', 'pending')])
                ->when($search, fn ($query) => $query->where(function ($requests) use ($search) {
                    $requests->whereHas('projectWork', fn ($works) => $works->where('name', 'like', "%{$search}%")
                        ->orWhereHas('project', fn ($projects) => $projects->where('name', 'like', "%{$search}%")))
                        ->orWhereHas('requestedBy', fn ($users) => $users->where('name', 'like', "%{$search}%"));
                }))
                ->orderByDesc('sent_at')
                ->paginate(25, ['*'], 'requests_page')
                ->withQueryString();
            $pendingRequests->getCollection()->each(function (StaffRequest $staffRequest) use ($conflictLines): void {
                $staffRequest->setAttribute(
                    'conflict_lines_count',
                    $conflictLines->where('staff_request_id', $staffRequest->id)->count(),
                );
            });
        }
        $assignments->getCollection()->each(function (WorkerAssignment $assignment) use ($assignmentService): void {
            $assignment->setAttribute('captured_days', $assignmentService->capturedDays($assignment));
        });
        $assignmentWorker = old('assignment_form') === 'assign' && old('worker_id')
            ? Worker::query()->find(old('worker_id'))
            : null;

        $release_count = 0;
        $releases = null;
        $release_close_dates = [];
        $release_reason = $filters['release_reason'] ?? '';
        if ($user->can('hr_release_requests.view')) {
            $release_query = WorkerReleaseRequest::query()->visibleTo($user, 'hr_release_requests');
            $release_count = (clone $release_query)->actionable()->count();

            if ($tab === 'releases') {
                $releases = $release_query->with(['worker.currentAssignment', 'projectWork.project', 'requestedBy'])
                    ->when($projectId, fn ($query) => $query->whereHas('projectWork', fn ($works) => $works->where('project_id', $projectId)))
                    ->when($projectWorkId, fn ($query) => $query->where('project_work_id', $projectWorkId))
                    ->when($release_reason, fn ($query) => $query->where('reason', $release_reason))
                    ->when($search !== '', fn ($query) => $query->whereHas('worker', function ($workers) use ($search): void {
                        foreach (str($search)->squish()->explode(' ') as $term) {
                            $workers->where(fn ($names) => $names->where('first_name', 'like', "%{$term}%")
                                ->orWhere('last_name', 'like', "%{$term}%")->orWhere('nickname', 'like', "%{$term}%"));
                        }
                    }))
                    ->latest('id')->paginate(25, ['*'], 'releases_page')->withQueryString();

                foreach ($releases as $release) {
                    if ($release->isActionable()) {
                        $release_close_dates[$release->id] = $release_service->closeDate($release);
                    }
                }
            }
        }

        return view('human_resources.worker-assignments.index', compact(
            'assignmentWorker',
            'assignments',
            'dateFrom',
            'dateTo',
            'historyCount',
            'positionCategories',
            'pendingCount',
            'pendingRequests',
            'conflictCount',
            'conflictWorkers',
            'projectId',
            'projectWorkId',
            'projectWorks',
            'projects',
            'release_close_dates',
            'release_count',
            'release_reason',
            'releases',
            'search',
            'status',
            'tab',
            'unassignedCount',
            'unassignedWorkers',
            'workerGroupId',
            'workerGroups',
        ));
    }

    public function create(): RedirectResponse
    {
        return redirect()->route('human_resources.worker-assignments.index');
    }

    public function assign(Request $request, WorkerAssignmentService $assignmentService): RedirectResponse
    {
        $data = $request->validate([
            'worker_id' => [
                'required',
                Rule::exists('workers', 'id')->where(fn ($query) => $query->whereIn('status', ['active', 'pre_registered'])),
            ],
            'project_work_id' => 'required|exists:project_works,id',
            'start_date' => 'required|date',
            'assignment_form' => 'required|in:assign',
        ]);
        $worker = Worker::query()->findOrFail($data['worker_id']);
        $projectWork = $this->visibleProjectWorks('hr_assignments', 'update')->findOrFail($data['project_work_id']);

        try {
            $assignmentService->assign($worker, $projectWork->id, $data['start_date'], Auth::user());
        } catch (DomainException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()->route('human_resources.worker-assignments.index', ['tab' => 'unassigned'])
            ->with('success', 'Trabajador asignado correctamente.');
    }

    public function reassign(Request $request, WorkerAssignment $workerAssignment, WorkerAssignmentService $assignmentService): RedirectResponse
    {
        $data = $request->validate([
            'project_work_id' => 'required|exists:project_works,id',
            'start_date' => 'required|date',
            'assignment_form' => 'required|in:reassign',
            'assignment_id' => ['required', Rule::in([$workerAssignment->id])],
        ]);
        $this->authorizeAccess($workerAssignment, 'hr_assignments', 'update');
        $projectWork = $this->visibleProjectWorks('hr_assignments', 'update')->findOrFail($data['project_work_id']);

        try {
            $assignmentService->reassign($workerAssignment, $projectWork->id, $data['start_date'], Auth::user());
        } catch (DomainException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()->route('human_resources.worker-assignments.index', ['tab' => 'history'])
            ->with('success', 'Trabajador reasignado correctamente.');
    }

    public function void(Request $request, WorkerAssignment $workerAssignment, WorkerAssignmentService $assignmentService): RedirectResponse
    {
        $data = $request->validate([
            'void_reason' => 'required|string|max:500',
            'assignment_form' => 'required|in:void',
            'assignment_id' => ['required', Rule::in([$workerAssignment->id])],
        ]);
        $this->authorizeAccess($workerAssignment, 'hr_assignments', 'update');

        try {
            $assignmentService->void($workerAssignment, $data['void_reason'], Auth::user());
        } catch (DomainException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()->route('human_resources.worker-assignments.index', ['tab' => 'history'])
            ->with('success', 'Asignación anulada correctamente.');
    }

    public function addToOffice(Worker $worker, WorkerAssignmentService $assignmentService): RedirectResponse
    {
        $this->authorizeAccess($worker, 'hr_assignments', 'update');

        try {
            $assignmentService->addToOffice($worker, Auth::user());
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()->route('human_resources.workers.show', $worker)
            ->with('success', 'Trabajador asignado a Oficina correctamente.');
    }

    public function removeFromOffice(Worker $worker, WorkerAssignmentService $assignmentService): RedirectResponse
    {
        $this->authorizeAccess($worker, 'hr_assignments', 'update');

        try {
            $assignmentService->removeFromOffice($worker, Auth::user());
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()->route('human_resources.workers.show', $worker)
            ->with('success', 'Trabajador retirado de Oficina correctamente.');
    }
}
