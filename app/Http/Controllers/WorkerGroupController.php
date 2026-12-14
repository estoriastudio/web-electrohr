<?php

namespace App\Http\Controllers;

use App\Models\Worker;
use App\Models\WorkerGroup;
use App\Services\NotificationService;
use App\Services\WorkerGroupMembershipService;
use Carbon\Carbon;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class WorkerGroupController extends Controller
{
    public function __construct(private NotificationService $notification) {}

    public function index(Request $request): View
    {
        $search = trim($request->input('search', ''));
        $status = $request->input('status', '');
        $workerGroups = WorkerGroup::query()
            ->visibleTo(Auth::user(), 'hr_worker_groups')
            ->withCount([
                'activeMembers',
                'activeMembers as dc3_covered_members_count' => fn ($query) => $query->has('dc3s'),
            ])
            ->when($search, fn ($query) => $query->where('name', 'like', "%{$search}%"))
            ->when($status, fn ($query) => $query->where('status', $status))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        return view('human_resources.worker-groups.index', compact('workerGroups', 'search', 'status'));
    }

    public function create(): RedirectResponse
    {
        return redirect()->route('human_resources.worker-groups.index');
    }

    public function store(Request $request): RedirectResponse
    {
        $workerGroup = WorkerGroup::create($this->validatedData($request));

        $this->notify($workerGroup, 'create', "creó la cuadrilla {$workerGroup->name}.");

        return redirect()->route('human_resources.worker-groups.index')
            ->with('success', 'Cuadrilla creada correctamente.');
    }

    public function show(WorkerGroup $workerGroup): View
    {
        $this->authorizeAccess($workerGroup, 'hr_worker_groups');
        $workerGroup->load('activeMembers.positionCategory');

        $canManageWorkerGroup = $workerGroup->isVisibleTo(Auth::user(), 'hr_worker_groups', 'update');

        return view('human_resources.worker-groups.show', compact('workerGroup', 'canManageWorkerGroup'));
    }

    public function edit(WorkerGroup $workerGroup): View
    {
        $this->authorizeAccess($workerGroup, 'hr_worker_groups', 'update');
        return view('human_resources.worker-groups.edit', compact('workerGroup'));
    }

    public function update(Request $request, WorkerGroup $workerGroup): RedirectResponse
    {
        $this->authorizeAccess($workerGroup, 'hr_worker_groups', 'update');
        $workerGroup->update($this->validatedData($request, $workerGroup));

        $this->notify($workerGroup, 'update', "actualizó la cuadrilla {$workerGroup->name}.");

        return redirect()->route('human_resources.worker-groups.show', $workerGroup)
            ->with('success', 'Cuadrilla actualizada correctamente.');
    }

    public function destroy(WorkerGroup $workerGroup): RedirectResponse
    {
        $this->authorizeAccess($workerGroup, 'hr_worker_groups', 'cancel');

        if ($workerGroup->activeMembers()->exists()) {
            return redirect()->route('human_resources.worker-groups.show', $workerGroup)
                ->with('error', 'No se puede eliminar una cuadrilla con integrantes activos.');
        }

        $name = $workerGroup->name;
        $workerGroup->delete();

        $this->notify($workerGroup, 'destroy', "eliminó la cuadrilla {$name}.");

        return redirect()->route('human_resources.worker-groups.index')
            ->with('success', 'Cuadrilla eliminada correctamente.');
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
            ->whereDoesntHave('groups', fn ($query) => $query
                ->whereNull('worker_group_members.left_at')
                ->where('worker_groups.id', $workerGroup->id))
            ->where(function ($query) use ($search) {
                $query->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('nss', 'like', "%{$search}%");
            })
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->limit(20)
            ->with([
                'positionCategory:id,name',
                'groups' => fn ($query) => $query->whereNull('worker_group_members.left_at'),
            ])
            ->get(['id', 'nss', 'first_name', 'last_name', 'position_category_id'])
            ->map(fn (Worker $worker) => [
                'id' => $worker->id,
                'nss' => $worker->nss,
                'first_name' => $worker->first_name,
                'last_name' => $worker->last_name,
                'position_category_name' => $worker->positionCategory?->name,
                'current_group_name' => $worker->groups->first()?->name,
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

        $previousGroupName = $worker->currentGroup()?->name;

        try {
            $membershipService->add($workerGroup, $worker, $data['joined_at']);
        } catch (DomainException $exception) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $exception->getMessage()], 422);
            }

            return redirect()->route('human_resources.worker-groups.show', $workerGroup)
                ->with('error', $exception->getMessage());
        }

        $message = $previousGroupName
            ? "movió a {$worker->first_name} {$worker->last_name} de la cuadrilla {$previousGroupName} a {$workerGroup->name}."
            : "agregó a {$worker->first_name} {$worker->last_name} a la cuadrilla {$workerGroup->name}.";
        $this->notify($workerGroup, 'update', $message);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $previousGroupName ? 'Integrante transferido correctamente.' : 'Integrante agregado correctamente.',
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
            ->with('success', $previousGroupName ? 'Integrante transferido correctamente.' : 'Integrante agregado correctamente.');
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

    private function validatedData(Request $request, ?WorkerGroup $workerGroup = null): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'status' => 'required|in:active,inactive',
            'notes' => 'nullable|string|max:1000',
        ];

        if ($request->input('status') === 'active') {
            $unique = Rule::unique('worker_groups', 'name')->where('status', 'active');
            if ($workerGroup) {
                $unique->ignore($workerGroup->id);
            }
            $rules['name'][] = $unique;
        }

        return $request->validate($rules);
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

}
