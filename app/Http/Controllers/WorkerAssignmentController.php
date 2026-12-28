<?php

namespace App\Http\Controllers;

use App\Models\AttendanceCorrection;
use App\Models\LateOvertimeRequest;
use App\Models\PositionCategory;
use App\Models\ProjectWork;
use App\Models\RestRequest;
use App\Models\StaffRequest;
use App\Models\StaffRequestLine;
use App\Models\Worker;
use App\Models\WorkerVacation;
use App\Models\WorkerAssignment;
use App\Models\WorkerGroup;
use App\Models\WorkerReleaseRequest;
use App\Services\WorkerAssignmentService;
use App\Services\FieldRegistrationService;
use App\Services\RestRequestService;
use App\Services\StaffRequestService;
use App\Services\WorkerVacationService;
use App\Services\WorkerReleaseRequestService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class WorkerAssignmentController extends Controller
{
    public function index(Request $request, WorkerAssignmentService $assignmentService, StaffRequestService $staffRequestService, WorkerReleaseRequestService $release_service, RestRequestService $rest_service, WorkerVacationService $vacation_service, FieldRegistrationService $field_registrations_service): View|RedirectResponse
    {
        $user = Auth::user();
        $filters = $request->validate([
            'tab' => 'nullable|in:unassigned,history,pending,conflicts,releases,late_overtime,rests,vacations,altas,corrections',
            'state' => 'nullable|in:open,resolved',
            'search' => 'nullable|string|max:255',
            'project_id' => 'nullable|exists:projects,id',
            'project_work_id' => 'nullable|exists:project_works,id',
            'worker_group_id' => 'nullable|exists:worker_groups,id',
            'status' => 'nullable|in:active,closed,voided',
            'correction_type' => 'nullable|in:change,retro',
            'position_category_id' => 'nullable|exists:position_categories,id',
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date|after_or_equal:date_from',
            'release_reason' => 'nullable|in:moved,quit,other',
        ]);
        $tab = $filters['tab'] ?? 'unassigned';
        $state = $filters['state'] ?? 'open';
        // Las correcciones tenían su lugar dentro de Conflictos: quien solo ve correcciones cae en la suya.
        if ($tab === 'conflicts' && ! $user->can('hr_staff_requests.view') && $user->canAny(['hr_corrections.view', 'hr_corrections.authorize'])) {
            return redirect()->route('human_resources.worker-assignments.index', ['tab' => 'corrections'] + $request->query());
        }
        abort_unless($user->can('hr_assignments.view')
            || ($tab === 'conflicts' && $user->can('hr_staff_requests.view'))
            || ($tab === 'corrections' && $user->canAny(['hr_corrections.view', 'hr_corrections.authorize']))
            || ($tab === 'altas' && $user->can('hr_workers.update')), 403);
        abort_if($tab === 'pending' && ! $user->can('hr_staff_requests.view'), 403);
        abort_if($tab === 'conflicts' && ! $user->can('hr_staff_requests.view'), 403);
        abort_if($tab === 'corrections' && ! $user->canAny(['hr_corrections.view', 'hr_corrections.authorize']), 403);
        abort_if($tab === 'releases' && ! $user->can('hr_release_requests.view'), 403);
        abort_if($tab === 'late_overtime' && ! $user->can('hr_overtime.view'), 403);
        abort_if($tab === 'rests' && ! $user->canAny(['hr_rest_requests.view', 'hr_rest_requests.authorize']), 403);
        abort_if($tab === 'vacations' && ! $user->canAny(['hr_vacations.view', 'hr_vacations.authorize']), 403);
        abort_if($tab === 'altas' && ! $user->can('hr_workers.update'), 403);

        $search = trim($filters['search'] ?? '');
        $projectId = $filters['project_id'] ?? '';
        $projectWorkId = $filters['project_work_id'] ?? '';
        $workerGroupId = $filters['worker_group_id'] ?? '';
        $status = $filters['status'] ?? '';
        $positionCategoryId = $filters['position_category_id'] ?? '';
        $dateFrom = $filters['date_from'] ?? '';
        $dateTo = $filters['date_to'] ?? '';
        $correctionType = $filters['correction_type'] ?? '';

        $projectWorks = $this->visibleProjectWorks('hr_assignments', $user->can('hr_assignments.update') ? 'update' : 'view')
            ->with('project')
            ->orderBy('name')
            ->get();
        $projects = $projectWorks->pluck('project')->filter()->unique('id')->sortBy('name')->values();
        $workerGroups = WorkerGroup::query()
            ->visibleTo(Auth::user(), 'hr_worker_groups')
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

        $historyCount = WorkerAssignment::query()->visibleTo($user, 'hr_assignments')
            ->whereHas('worker')->count();
        $historyQuery = WorkerAssignment::query()
            ->visibleTo($user, 'hr_assignments')
            ->whereHas('worker')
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
        $correctionCount = 0;
        $corrections = null;
        $correctionProjects = collect();
        $correctionProjectWorks = collect();
        $field_registration_count = 0;
        $field_registration_rows = null;
        $field_registration_days_left = [];
        $field_registration_matches = [];
        if ($user->can('hr_workers.update')) {
            $field_registration_query = Worker::query()->where('status', 'pre_registered')
                ->whereNotNull('field_registered_at');
            $field_registration_count = (clone $field_registration_query)->count();
            if ($tab === 'altas') {
                $field_registration_rows = $field_registration_query
                    ->with(['fieldRegisteredBy', 'fieldProjectWork.project', 'positionCategory'])
                    ->when($search !== '', fn ($query) => $query->where(function ($workers) use ($search): void {
                        $workers->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")
                            ->orWhere('nickname', 'like', "%{$search}%")
                            ->orWhere('nss', 'like', "%{$search}%");
                    }))
                    ->when($projectId, fn ($query) => $query->whereHas('fieldProjectWork', fn ($works) => $works->where('project_id', $projectId)))
                    ->when($projectWorkId, fn ($query) => $query->where('field_project_work_id', $projectWorkId))
                    ->orderBy('field_registered_at')->orderBy('last_name')
                    ->paginate(25, ['*'], 'field_registrations_page')->withQueryString();
                foreach ($field_registration_rows as $worker) {
                    $field_registration_days_left[$worker->id] = $field_registrations_service->daysLeft($worker);
                    $hasNss = filled($worker->nss);
                    $hasCurp = filled($worker->curp);
                    $matches = $hasNss || $hasCurp
                        ? Worker::query()->where('id', '!=', $worker->id)->where(function ($query) use ($worker, $hasNss): void {
                            if ($hasNss) {
                                $nss = preg_replace('/[\s-]+/', '', $worker->nss) ?? '';
                                $query->whereRaw("REPLACE(REPLACE(nss, '-', ''), ' ', '') = ?", [$nss]);
                            }
                            if (filled($worker->curp)) {
                                $hasNss
                                    ? $query->orWhereRaw('UPPER(curp) = ?', [strtoupper($worker->curp)])
                                    : $query->whereRaw('UPPER(curp) = ?', [strtoupper($worker->curp)]);
                            }
                        })->orderBy('last_name')->orderBy('first_name')->get()
                        : collect();
                    $nss_match_id = session('field_registration_nss_match', [])[$worker->id] ?? null;
                    if ($nss_match_id && ! $matches->contains('id', $nss_match_id)) {
                        $nss_match = Worker::query()->find($nss_match_id);
                        if ($nss_match) {
                            $matches->push($nss_match);
                        }
                    }
                    $field_registration_matches[$worker->id] = $matches;
                }
            }
        }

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

            // "Resueltas" son las solicitudes que ya no tienen personas pendientes.
            $listedRequests = $tab === 'pending' && $state === 'resolved'
                ? StaffRequest::query()->visibleTo($user, 'hr_staff_requests')->whereNotIn('status', ['draft', 'sent'])
                : clone $sentRequestsQuery;
            $pendingRequests = $listedRequests
                ->with(['projectWork.project', 'requestedBy'])
                ->withCount([
                    'lines as approved_lines_count' => fn ($lines) => $lines->where('status', 'approved'),
                    'lines as rejected_lines_count' => fn ($lines) => $lines->where('status', 'rejected'),
                ])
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
        if ($user->canAny(['hr_corrections.view', 'hr_corrections.authorize'])) {
            $correction_action = $user->can('hr_corrections.authorize') ? 'authorize' : 'view';
            $correctionProjectWorks = $this->visibleProjectWorks('hr_corrections', $correction_action)
                ->with('project')->orderBy('name')->get();
            $correctionProjects = $correctionProjectWorks->pluck('project')->filter()->unique('id')->sortBy('name')->values();
            $correction_query = AttendanceCorrection::query()->visibleTo($user, 'hr_corrections', $correction_action);
            $correctionCount = (clone $correction_query)->pending()->count();
            if ($tab === 'corrections') {
                $corrections = $correction_query->with(['worker', 'projectWork.project', 'requestedBy', 'resolvedBy'])
                    ->where('status', $state === 'resolved' ? '!=' : '=', 'pending')
                    ->when($correctionType !== '', fn ($query) => $query->where('type', $correctionType))
                    ->when($projectId, fn ($query) => $query->whereHas('projectWork', fn ($works) => $works->where('project_id', $projectId)))
                    ->when($projectWorkId, fn ($query) => $query->where('project_work_id', $projectWorkId))
                    ->when($search !== '', fn ($query) => $query->whereHas('worker', function ($workers) use ($search): void {
                        foreach (str($search)->squish()->explode(' ') as $term) {
                            $workers->where(fn ($names) => $names->where('first_name', 'like', "%{$term}%")
                                ->orWhere('last_name', 'like', "%{$term}%")->orWhere('nickname', 'like', "%{$term}%"));
                        }
                    }))
                    ->latest('id')->paginate(25, ['*'], 'corrections_page')->withQueryString();
            }
        }
        $lastAssignments = WorkerAssignment::query()
            ->whereIn('worker_id', $unassignedWorkers->getCollection()->modelKeys())
            ->where('status', 'closed')
            ->with('projectWork')
            ->orderByDesc('end_date')->orderByDesc('id')
            ->get()->unique('worker_id')->keyBy('worker_id');
        $assignments->getCollection()->each(function (WorkerAssignment $assignment) use ($assignmentService): void {
            $assignment->setAttribute('captured_days', $assignmentService->capturedDays($assignment));
        });
        $release_count = 0;
        $releases = null;
        $release_close_dates = [];
        $release_reason = $filters['release_reason'] ?? '';
        if ($user->can('hr_release_requests.view')) {
            $release_query = WorkerReleaseRequest::query()->visibleTo($user, 'hr_release_requests');
            $release_count = (clone $release_query)->actionable()->count();

            if ($tab === 'releases') {
                if ($state === 'resolved') {
                    $release_query->whereNotIn('worker_release_requests.id', (clone $release_query)->actionable()->select('worker_release_requests.id'));
                } else {
                    $release_query->actionable();
                }

                $releases = $release_query->with(['worker.currentAssignment', 'projectWork.project', 'requestedBy', 'resolvedBy'])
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

        $late_count = 0;
        $late_requests = null;
        if ($user->can('hr_overtime.view')) {
            $late_query = LateOvertimeRequest::query()->visibleTo($user, 'hr_overtime');
            $late_count = (clone $late_query)->pending()->count();

            if ($tab === 'late_overtime') {
                $late_requests = $late_query->with(['worker', 'projectWork.project', 'requestedBy', 'resolvedBy'])
                    ->when($projectId, fn ($query) => $query->whereHas('projectWork', fn ($works) => $works->where('project_id', $projectId)))
                    ->when($projectWorkId, fn ($query) => $query->where('project_work_id', $projectWorkId))
                    ->when($search !== '', fn ($query) => $query->whereHas('worker', function ($workers) use ($search): void {
                        foreach (str($search)->squish()->explode(' ') as $term) {
                            $workers->where(fn ($names) => $names->where('first_name', 'like', "%{$term}%")
                                ->orWhere('last_name', 'like', "%{$term}%")->orWhere('nickname', 'like', "%{$term}%"));
                        }
                    }))
                    ->where('status', $state === 'resolved' ? '!=' : '=', 'pending')
                    ->latest('id')
                    ->paginate(25, ['*'], 'late_page')->withQueryString();
            }
        }

        $rest_count = 0;
        $rest_requests = null;
        $rest_groups = null;
        $rest_expired = [];
        $rest_approvable = [];
        $rest_last = [];
        if ($user->canAny(['hr_rest_requests.view', 'hr_rest_requests.authorize'])) {
            $rest_action = $user->can('hr_rest_requests.authorize') ? 'authorize' : 'view';
            $rest_query = RestRequest::query()->visibleTo($user, 'hr_rest_requests', $rest_action);
            foreach ((clone $rest_query)->pending()->with('worker')->get() as $rest) {
                $rest_approvable[$rest->id] = $rest_service->approvableDates($rest);
            }
            // Sin días por aprobar ya no hay nada que decidir: pasa a "Resueltas" como vencida.
            $expired_ids = array_keys(array_filter($rest_approvable, fn (array $dates): bool => $dates === []));
            $rest_count = count($rest_approvable) - count($expired_ids);

            if ($tab === 'rests') {
                $rest_query->with(['worker', 'projectWork.project', 'proposedBy', 'resolvedBy'])
                    ->when($projectId, fn ($query) => $query->whereHas('projectWork', fn ($works) => $works->where('project_id', $projectId)))
                    ->when($projectWorkId, fn ($query) => $query->where('project_work_id', $projectWorkId))
                    ->when($search !== '', fn ($query) => $query->whereHas('worker', function ($workers) use ($search): void {
                        foreach (str($search)->squish()->explode(' ') as $term) {
                            $workers->where(fn ($names) => $names->where('first_name', 'like', "%{$term}%")
                                ->orWhere('last_name', 'like', "%{$term}%")->orWhere('nickname', 'like', "%{$term}%"));
                        }
                    }));

                if ($state === 'resolved') {
                    $rest_requests = $rest_query
                        ->where(fn ($query) => $query->where('status', '!=', 'pending')->orWhereIn('rest_requests.id', $expired_ids))
                        ->latest('id')->paginate(25, ['*'], 'rests_page')->withQueryString();
                    foreach ($rest_requests as $rest) {
                        $rest_expired[$rest->id] = $rest->status === 'pending';
                    }
                } else {
                    // Una propuesta es la misma Obra, la misma persona que propone y los mismos días.
                    $groups = $rest_query->pending()->whereNotIn('rest_requests.id', $expired_ids)->latest('id')->get()
                        ->groupBy(fn (RestRequest $rest) => implode('|', [$rest->project_work_id, $rest->proposed_by_user_id, implode(',', $rest->dates ?? [])]))
                        ->values();
                    $page = max(1, $request->integer('rests_page', 1));
                    $rest_groups = (new LengthAwarePaginator($groups->forPage($page, 10)->values(), $groups->count(), 10, $page, [
                        'path' => $request->url(), 'pageName' => 'rests_page',
                    ]))->appends($request->except('rests_page'));
                    foreach ($rest_groups as $group) {
                        foreach ($group as $rest) {
                            $rest_last[$rest->id] = $rest_service->lastRest($rest->worker);
                        }
                    }
                }
            }
        }

        $vacation_count = 0;
        $vacation_requests = null;
        $vacation_issues = [];
        $vacation_days = [];
        if ($user->canAny(['hr_vacations.view', 'hr_vacations.authorize'])) {
            $vacation_action = $user->can('hr_vacations.authorize') ? 'authorize' : 'view';
            $vacation_query = WorkerVacation::query()->visibleTo($user, 'hr_vacations', $vacation_action);
            $vacation_count = (clone $vacation_query)->where('status', 'requested')->count();
            if ($tab === 'vacations') {
                $vacation_requests = $vacation_query->with(['worker.assignments.projectWork.project', 'requestedBy', 'resolvedBy'])
                    ->whereIn('status', $state === 'resolved' ? ['approved', 'rejected', 'cancelled'] : ['requested'])
                    ->when($projectId, fn ($query) => $query->whereHas('worker.assignments', fn ($assignments) => $assignments
                        ->whereHas('projectWork', fn ($works) => $works->where('project_id', $projectId))
                        ->whereColumn('worker_assignments.start_date', '<=', 'worker_vacations.end_date')
                        ->where(fn ($period) => $period->whereNull('worker_assignments.end_date')
                            ->orWhereColumn('worker_assignments.end_date', '>=', 'worker_vacations.start_date'))))
                    ->when($projectWorkId, fn ($query) => $query->whereHas('worker.assignments', fn ($assignments) => $assignments
                        ->where('project_work_id', $projectWorkId)
                        ->whereColumn('worker_assignments.start_date', '<=', 'worker_vacations.end_date')
                        ->where(fn ($period) => $period->whereNull('worker_assignments.end_date')
                            ->orWhereColumn('worker_assignments.end_date', '>=', 'worker_vacations.start_date'))))
                    ->when($search !== '', fn ($query) => $query->whereHas('worker', function ($workers) use ($search): void {
                        foreach (str($search)->squish()->explode(' ') as $term) {
                            $workers->where(fn ($names) => $names->where('first_name', 'like', "%{$term}%")
                                ->orWhere('last_name', 'like', "%{$term}%")->orWhere('nickname', 'like', "%{$term}%"));
                        }
                    }))
                    ->latest('id')->paginate(25, ['*'], 'vacations_page')->withQueryString();
                foreach ($vacation_requests as $vacation) {
                    $vacation_issues[$vacation->id] = $vacation->status === 'requested' ? $vacation_service->issue($vacation) : null;
                    $vacation_days[$vacation->id] = $vacation_service->daysInYear($vacation->worker);
                }
            }
        }

        return view('human_resources.worker-assignments.index', compact(
            'assignments',
            'dateFrom',
            'dateTo',
            'historyCount',
            'late_count',
            'late_requests',
            'positionCategories',
            'positionCategoryId',
            'pendingCount',
            'pendingRequests',
            'conflictCount',
            'conflictWorkers',
            'correctionCount',
            'corrections',
            'correctionProjects',
            'correctionProjectWorks',
            'correctionType',
            'field_registration_count',
            'field_registration_rows',
            'field_registration_days_left',
            'field_registration_matches',
            'projectId',
            'projectWorkId',
            'projectWorks',
            'projects',
            'release_close_dates',
            'release_count',
            'release_reason',
            'releases',
            'rest_count',
            'lastAssignments',
            'rest_approvable',
            'rest_expired',
            'rest_groups',
            'rest_last',
            'rest_requests',
            'rest_service',
            'search',
            'state',
            'status',
            'tab',
            'unassignedCount',
            'unassignedWorkers',
            'vacation_count',
            'vacation_days',
            'vacation_issues',
            'vacation_requests',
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

        // Incongruencias asigna sin salir de su lista.
        $redirect = $request->input('return_to') === 'controls'
            ? back()
            : redirect()->route('human_resources.worker-assignments.index', ['tab' => 'unassigned']);

        return $redirect->with('success', 'Trabajador asignado correctamente.');
    }

    public function assignMany(Request $request, WorkerAssignmentService $assignmentService): RedirectResponse
    {
        $data = $request->validate([
            'worker_ids' => ['required', 'array', 'min:1'],
            'worker_ids.*' => [
                'required', 'integer', 'distinct',
                Rule::exists('workers', 'id')->where(fn ($query) => $query->whereIn('status', ['active', 'pre_registered'])),
            ],
            'project_work_id' => 'required|exists:project_works,id',
            'start_date' => 'required|date',
        ], [], [
            'worker_ids' => 'personas seleccionadas',
            'project_work_id' => 'Obra',
            'start_date' => 'fecha de inicio',
        ]);
        $projectWork = $this->visibleProjectWorks('hr_assignments', 'update')->findOrFail($data['project_work_id']);
        $assigned = 0;
        $errors = [];

        foreach (Worker::query()->findMany($data['worker_ids']) as $worker) {
            try {
                $assignmentService->assign($worker, $projectWork->id, $data['start_date'], Auth::user());
                $assigned++;
            } catch (DomainException $exception) {
                $errors[] = "{$worker->first_name} {$worker->last_name}: {$exception->getMessage()}";
            }
        }

        if ($assigned === 0) {
            return back()->with('error', 'No se asignó a nadie. '.implode(' ', $errors));
        }

        $redirect = back()->with('success', "Se asignaron {$assigned} persona(s) a {$projectWork->name}.");

        return $errors === [] ? $redirect : $redirect->with('info', 'No se asignó a: '.implode(' ', $errors));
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
