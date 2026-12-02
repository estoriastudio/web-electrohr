<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\ProjectWork;
use App\Models\User;
use App\Services\NotificationService;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ProjectWorkController extends Controller
{
    public function __construct(private NotificationService $notification) {}

    /** Las obras se listan dentro de cada proyecto; la ruta /obras lleva al listado de proyectos. */
    public function index(): RedirectResponse
    {
        return redirect()->route('projects.index');
    }

    public function create(): RedirectResponse
    {
        return redirect()->route('projects.index');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'project_id' => 'required|exists:projects,id',
            'name' => 'required|string|max:255',
            'supervisor_user_id' => 'nullable|exists:users,id',
            'resident_user_id' => 'nullable|exists:users,id',
            'contract_number' => 'nullable|string|max:255',
            'contract_start_date' => 'nullable|date',
            'contract_end_date' => 'nullable|date|after_or_equal:contract_start_date',
            'contract_value' => 'nullable|string|max:255',
            ...$this->captureSupervisorRules(),
        ]);
        $capture_supervisor_ids = Arr::pull($validated, 'capture_supervisor_ids') ?? [];
        if ($capture_supervisor_ids !== []) {
            Gate::authorize('projects.update');
        }
        $this->ensureEngineerResponsibles($validated);

        $project = Project::findOrFail($validated['project_id']);
        $work = DB::transaction(function () use ($validated, $project, $capture_supervisor_ids) {
            $work = ProjectWork::create(array_merge($validated, [
                'currency' => $project->currency,
                'status' => 'active',
            ]));
            $this->syncCaptureSupervisors($work, $capture_supervisor_ids);

            return $work;
        });

        $this->notification->send([
            'type' => 'ProjectWork',
            'action_by' => Auth::id(),
            'model_action' => 'create',
            'model_id' => $work->id,
            'data' => 'creó la obra "'.$work->name.'".',
        ]);

        return redirect()->route('projects.show', $validated['project_id'])
            ->with('success', 'Obra "'.$work->name.'" creada correctamente.');
    }

    public function show(ProjectWork $projectWork): View
    {
        $this->authorizeAccess($projectWork, 'projects');

        $projectWork->load([
            'project',
            'supervisorUser',
            'residentUser',
            'captureSupervisors' => fn ($users) => $users->orderBy('name'),
            'purchaseOrders' => function ($q) {
                $q->with('supplier')
                    ->withCount('milestones')
                    ->latest();
            },
        ]);

        return view('project_works.show', compact('projectWork'));
    }

    public function edit(ProjectWork $projectWork): View
    {
        $engineers = User::projectStaff()->orderBy('name')->get(['id', 'name']);
        $projectWork->load('captureSupervisors');

        return view('project_works.edit', compact('projectWork', 'engineers'));
    }

    public function update(Request $request, ProjectWork $projectWork): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'status' => 'required|in:active,inactive',
            'supervisor_user_id' => 'nullable|exists:users,id',
            'resident_user_id' => 'nullable|exists:users,id',
            'contract_number' => 'nullable|string|max:255',
            'contract_start_date' => 'nullable|date',
            'contract_end_date' => 'nullable|date|after_or_equal:contract_start_date',
            'contract_value' => 'nullable|string|max:255',
            'currency' => 'nullable|string|max:10',
            ...$this->captureSupervisorRules($projectWork->is_office),
        ], [
            'capture_supervisor_ids.prohibited' => 'La Oficina no tiene supervisores de captura.',
        ]);
        $capture_supervisor_ids = Arr::pull($validated, 'capture_supervisor_ids') ?? [];
        $this->ensureEngineerResponsibles($validated);

        DB::transaction(function () use ($projectWork, $validated, $capture_supervisor_ids) {
            $projectWork->update($validated);
            if (! $projectWork->is_office) {
                $this->syncCaptureSupervisors($projectWork, $capture_supervisor_ids);
            }
        });

        $this->notification->send([
            'type' => 'ProjectWork',
            'action_by' => Auth::id(),
            'model_action' => 'update',
            'model_id' => $projectWork->id,
            'data' => 'actualizó la obra "'.$projectWork->name.'".',
        ]);

        return redirect()->route('project_works.show', $projectWork)
            ->with('success', 'Obra actualizada correctamente.');
    }

    public function destroy(ProjectWork $projectWork): RedirectResponse
    {
        $projectId = $projectWork->project_id;
        $name = $projectWork->name;

        $projectWork->delete();

        $this->notification->send([
            'type' => 'ProjectWork',
            'action_by' => Auth::id(),
            'model_action' => 'destroy',
            'model_id' => $projectWork->id,
            'data' => 'eliminó la obra "'.$name.'".',
        ]);

        return redirect()->route('projects.show', $projectId)
            ->with('success', 'Obra eliminada correctamente.');
    }

    private function ensureEngineerResponsibles(array $data): void
    {
        foreach (['supervisor_user_id', 'resident_user_id'] as $field) {
            if (! filled($data[$field] ?? null)) {
                continue;
            }

            if (! User::projectStaff()->whereKey($data[$field])->exists()) {
                throw ValidationException::withMessages([
                    $field => 'Selecciona un usuario con rol Gerente de Proyecto o Supervisor.',
                ]);
            }
        }
    }

    private function captureSupervisorRules(bool $is_office = false): array
    {
        return [
            'capture_supervisor_ids' => ['nullable', 'array', Rule::prohibitedIf($is_office)],
            'capture_supervisor_ids.*' => ['bail', 'required', 'integer', function (string $attribute, mixed $value, Closure $fail): void {
                if (! User::projectStaff()->whereKey($value)->exists()) {
                    $fail('Selecciona usuarios con rol Gerente de Proyecto o Supervisor.');
                }
            }],
        ];
    }

    private function syncCaptureSupervisors(ProjectWork $work, array $selected_ids): void
    {
        $work->captureSupervisors()->sync(array_merge($selected_ids, array_filter([
            $work->supervisor_user_id,
            $work->resident_user_id,
        ])));
    }
}
