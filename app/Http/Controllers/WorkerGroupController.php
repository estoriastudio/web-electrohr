<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RequiresHrOffice;
use App\Models\WorkerGroup;
use App\Services\NotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class WorkerGroupController extends Controller
{
    use RequiresHrOffice;

    public function __construct(private NotificationService $notification) {}

    public function index(Request $request): View
    {
        $search = trim($request->input('search', ''));
        $status = $request->input('status', '');

        $workerGroups = WorkerGroup::query()
<<<<<<< HEAD
            ->withCount('workers')
            ->when($search, fn ($query) => $query->where('name', 'like', "%{$search}%"))
            ->when($status, fn ($query) => $query->where('status', $status))
=======
            ->visibleTo(Auth::user(), 'hr_worker_groups')
            ->with('projectWork')
            ->withCount([
                'activeMembers',
                'activeMembers as dc3_covered_members_count' => fn ($query) => $query->has('dc3s'),
            ])
            ->when($search, fn ($query) => $query->where('name', 'like', "%{$search}%"))
            ->when($status, fn ($query) => $query->where('status', $status))
            ->when($projectWorkId, fn ($query) => $query->where('project_work_id', $projectWorkId))
>>>>>>> b02b3155b425109467c5dce3d92a38c87544180e
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

<<<<<<< HEAD
        return view('human_resources.worker-groups.index', compact('workerGroups', 'search', 'status'));
=======
        $projectWorks = $this->visibleProjectWorks('hr_worker_groups')
            ->orderBy('name')
            ->get();
        $projects = Project::query()
            ->whereIn('id', $projectWorks->pluck('project_id'))
            ->orderBy('name')
            ->get();

        return view('human_resources.worker-groups.index', compact('workerGroups', 'projects', 'projectWorks', 'search', 'status', 'projectWorkId'));
>>>>>>> b02b3155b425109467c5dce3d92a38c87544180e
    }

    public function create(): RedirectResponse
    {
        return redirect()->route('human_resources.worker-groups.index');
    }

    public function store(Request $request): RedirectResponse
    {
        $workerGroup = WorkerGroup::create($this->validatedData($request, 'create'));

        $this->notify($workerGroup, 'create', "creó la cuadrilla {$workerGroup->name}.");

        return redirect()->route('human_resources.worker-groups.index')
            ->with('success', 'Cuadrilla creada correctamente.');
    }

<<<<<<< HEAD
    public function update(Request $request, WorkerGroup $workerGroup): RedirectResponse
    {
        $workerGroup->update($this->validatedData($request, $workerGroup));
=======
    public function show(WorkerGroup $workerGroup): View
    {
        $this->authorizeAccess($workerGroup, 'hr_worker_groups');
        $workerGroup->load(['projectWork', 'activeMembers.positionCategory', 'attendances.worker']);

        $attendanceDate = today()->toDateString();
        $attendanceSummary = [
            'date' => $attendanceDate,
            'assigned' => $workerGroup->activeMembers->count(),
            'present' => $workerGroup->attendances()->whereDate('date', $attendanceDate)->where('attended', true)->count(),
            'absent' => $workerGroup->attendances()->whereDate('date', $attendanceDate)->where('attended', false)->count(),
        ];
        $attendanceSummary['recorded'] = $attendanceSummary['present'] + $attendanceSummary['absent'];
        $attendanceSummary['pending'] = max(0, $attendanceSummary['assigned'] - $attendanceSummary['recorded']);
        $attendanceSummary['rate'] = $attendanceSummary['assigned'] > 0
            ? round(($attendanceSummary['present'] / $attendanceSummary['assigned']) * 100)
            : 0;

        $canManageWorkerGroup = $workerGroup->isVisibleTo(Auth::user(), 'hr_worker_groups', 'update');
        $projectWorks = $this->visibleProjectWorks('hr_worker_groups', 'update')
            ->orderBy('name')
            ->get();
        $projects = Project::query()
            ->whereIn('id', $projectWorks->pluck('project_id'))
            ->orderBy('name')
            ->get();

        return view('human_resources.worker-groups.show', compact('workerGroup', 'projects', 'projectWorks', 'canManageWorkerGroup', 'attendanceSummary'));
    }

    public function edit(WorkerGroup $workerGroup): View
    {
        $this->authorizeAccess($workerGroup, 'hr_worker_groups', 'update');
        $workerGroup->load('projectWork');
        $projectWorks = $this->visibleProjectWorks('hr_worker_groups', 'update')->orderBy('name')->get();
        $projects = Project::query()->whereIn('id', $projectWorks->pluck('project_id'))->orderBy('name')->get();

        return view('human_resources.worker-groups.edit', compact('workerGroup', 'projects', 'projectWorks'));
    }

    public function update(Request $request, WorkerGroup $workerGroup): RedirectResponse
    {
        $this->authorizeAccess($workerGroup, 'hr_worker_groups', 'update');
        $workerGroup->update($this->validatedData($request, 'update'));
>>>>>>> b02b3155b425109467c5dce3d92a38c87544180e

        $this->notify($workerGroup, 'update', "actualizó la cuadrilla {$workerGroup->name}.");

        return redirect()->route('human_resources.worker-groups.index')
            ->with('success', 'Cuadrilla actualizada correctamente.');
    }

    public function destroy(WorkerGroup $workerGroup): RedirectResponse
    {
<<<<<<< HEAD
        if ($workerGroup->workers()->exists()) {
            return redirect()->route('human_resources.worker-groups.index')
                ->with('error', 'No se puede eliminar una cuadrilla con trabajadores asignados.');
=======
        $this->authorizeAccess($workerGroup, 'hr_worker_groups', 'update');

        if ($workerGroup->activeMembers()->exists()) {
            return redirect()->route('human_resources.worker-groups.show', $workerGroup)
                ->with('error', 'No se puede eliminar una cuadrilla con integrantes activos.');
>>>>>>> b02b3155b425109467c5dce3d92a38c87544180e
        }

        $name = $workerGroup->name;
        $workerGroup->delete();

        $this->notify($workerGroup, 'destroy', "eliminó la cuadrilla {$name}.");

        return redirect()->route('human_resources.worker-groups.index')
            ->with('success', 'Cuadrilla eliminada correctamente.');
    }

    private function validatedData(Request $request, ?WorkerGroup $workerGroup = null): array
    {
<<<<<<< HEAD
        return $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('worker_groups', 'name')->ignore($workerGroup?->id),
            ],
            'status' => 'required|in:active,inactive',
            'notes' => 'nullable|string|max:1000',
        ]);
=======
        $this->authorizeAccess($workerGroup, 'hr_worker_groups', 'update');

        $data = $request->validate([
            'project_id' => 'required|exists:projects,id',
            'project_work_id' => 'required|exists:project_works,id',
        ]);

        $belongsToProject = ProjectWork::query()
            ->whereKey($data['project_work_id'])
            ->where('project_id', $data['project_id'])
            ->exists();

        if (! $belongsToProject) {
            throw ValidationException::withMessages([
                'project_work_id' => 'La obra seleccionada no pertenece al proyecto indicado.',
            ]);
        }

        $this->ensureProjectWorkAllowed((int) $data['project_work_id'], 'update');

        $relocationService->relocate($workerGroup, (int) $data['project_work_id']);

        $this->notify($workerGroup, 'update', "reubicó la cuadrilla {$workerGroup->name}.");

        return redirect()->route('human_resources.worker-groups.show', $workerGroup)
            ->with('success', 'Cuadrilla reubicada correctamente.');
    }

    public function searchEligibleMembers(Request $request, WorkerGroup $workerGroup): JsonResponse
    {
        $this->authorizeAccess($workerGroup, 'hr_worker_groups', 'update');
        $search = trim((string) $request->input('q', ''));

        if (mb_strlen($search) < 2) {
            return response()->json([]);
        }

        $workers = Worker::query()
            ->whereIn('status', ['pre_registered', 'active'])
            ->whereDoesntHave('groups', fn ($query) => $query->whereNull('worker_group_members.left_at'))
            ->where(function ($query) use ($search) {
                $query->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('nss', 'like', "%{$search}%");
            })
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->limit(20)
            ->with('positionCategory:id,name')
            ->get(['id', 'nss', 'first_name', 'last_name', 'position_category_id'])
            ->map(fn (Worker $worker) => [
                'id' => $worker->id,
                'nss' => $worker->nss,
                'first_name' => $worker->first_name,
                'last_name' => $worker->last_name,
                'position_category_name' => $worker->positionCategory?->name,
            ]);

        return response()->json($workers);
    }

    public function addMember(Request $request, WorkerGroup $workerGroup, WorkerGroupMembershipService $membershipService): RedirectResponse|JsonResponse
    {
        $this->authorizeAccess($workerGroup, 'hr_worker_groups', 'update');

        if ($workerGroup->status !== 'active') {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Solo se pueden agregar integrantes a cuadrillas activas.',
                ], 422);
            }

            return redirect()->route('human_resources.worker-groups.show', $workerGroup)
                ->with('error', 'Solo se pueden agregar integrantes a cuadrillas activas.');
        }

        $data = $request->validate([
            'worker_id' => 'required|exists:workers,id',
            'joined_at' => 'required|date',
        ]);
        $worker = Worker::findOrFail($data['worker_id']);

        try {
            $membershipService->add($workerGroup, $worker, $data['joined_at']);
        } catch (DomainException $exception) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $exception->getMessage()], 422);
            }

            return redirect()->route('human_resources.worker-groups.show', $workerGroup)
                ->with('error', $exception->getMessage());
        }

        $this->notify($workerGroup, 'update', "agregó a {$worker->first_name} {$worker->last_name} a la cuadrilla {$workerGroup->name}.");

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Integrante agregado correctamente.',
                'member' => [
                    'id' => $worker->id,
                    'first_name' => $worker->first_name,
                    'last_name' => $worker->last_name,
                    'position_category_name' => $worker->positionCategory?->name,
                    'joined_at' => Carbon::parse($data['joined_at'])->format('d/m/Y'),
                ],
            ], 201);
        }

        return redirect()->route('human_resources.worker-groups.show', $workerGroup)
            ->with('success', 'Integrante agregado correctamente.');
    }

    public function removeMember(Request $request, WorkerGroup $workerGroup, Worker $worker, WorkerGroupMembershipService $membershipService): RedirectResponse
    {
        $this->authorizeAccess($workerGroup, 'hr_worker_groups', 'update');

        $data = $request->validate([
            'left_at' => 'required|date',
        ]);

        try {
            $membershipService->remove($workerGroup, $worker, $data['left_at']);
        } catch (DomainException $exception) {
            return redirect()->route('human_resources.worker-groups.show', $workerGroup)
                ->with('error', $exception->getMessage());
        }

        $this->notify($workerGroup, 'update', "dio de baja a {$worker->first_name} {$worker->last_name} de la cuadrilla {$workerGroup->name}.");

        return redirect()->route('human_resources.worker-groups.show', $workerGroup)
            ->with('success', 'Integrante removido correctamente.');
    }

    private function validatedData(Request $request, string $action): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'project_id' => 'required|exists:projects,id',
            'project_work_id' => 'required|exists:project_works,id',
            'status' => 'required|in:active,inactive',
            'notes' => 'nullable|string|max:1000',
        ]);

        $belongsToProject = ProjectWork::query()
            ->whereKey($data['project_work_id'])
            ->where('project_id', $data['project_id'])
            ->exists();

        if (! $belongsToProject) {
            throw ValidationException::withMessages([
                'project_work_id' => 'La obra seleccionada no pertenece al proyecto indicado.',
            ]);
        }

        $this->ensureProjectWorkAllowed((int) $data['project_work_id'], $action);

        unset($data['project_id']);

        return $data;
>>>>>>> b02b3155b425109467c5dce3d92a38c87544180e
    }

    private function notify(WorkerGroup $workerGroup, string $action, string $data): void
    {
        $this->notification->send([
            'type' => 'WorkerGroup',
            'action_by' => Auth::id(),
            'model_action' => $action,
            'model_id' => $workerGroup->id,
            'data' => $data,
        ]);
    }
<<<<<<< HEAD
=======

    /** Con alcance por obra, solo puede crear o mover cuadrillas en obras a su cargo. */
    private function ensureProjectWorkAllowed(int $projectWorkId, string $action): void
    {
        if (! $this->visibleProjectWorks('hr_worker_groups', $action)->whereKey($projectWorkId)->exists()) {
            throw ValidationException::withMessages([
                'project_work_id' => 'No tienes acceso a la obra seleccionada.',
            ]);
        }
    }
>>>>>>> b02b3155b425109467c5dce3d92a38c87544180e
}
