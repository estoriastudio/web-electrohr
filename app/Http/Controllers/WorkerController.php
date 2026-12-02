<?php

namespace App\Http\Controllers;

use App\Exports\WorkerExport;
use App\Imports\WorkerPayrollImport;
use App\Imports\WorkerTerminationImport;
use App\Models\PositionCategory;
use App\Models\PayrollPeriod;
use App\Models\Worker;
use App\Services\AccessMatrix;
use App\Services\DailyAttendanceService;
use App\Services\FieldRegistrationService;
use App\Services\NotificationService;
use App\Services\WorkerMergeService;
use App\Services\WorkerTerminationService;
use App\Services\RestRequestService;
use App\Services\WorkerVacationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Carbon\Carbon;
use Maatwebsite\Excel\Facades\Excel;

class WorkerController extends Controller
{
    public function __construct(private NotificationService $notification) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'section' => ['nullable', 'in:active,pre_registered,terminated'],
            'status' => ['nullable', 'in:active,pre_registered,terminated'],
            'project_work_id' => ['nullable', 'integer', 'exists:project_works,id'],
            'registration_origin' => ['nullable', 'in:field,rh'],
            'file_incomplete' => ['nullable', 'in:0,1'],
        ]);
        $search = trim($filters['search'] ?? '');
        $section = $filters['section'] ?? $filters['status'] ?? 'active';
        $projectWorkId = $filters['project_work_id'] ?? '';
        $registrationOrigin = $filters['registration_origin'] ?? '';
        $fileIncomplete = $filters['file_incomplete'] ?? '';
        $sections = ['active', 'pre_registered', 'terminated'];

        if (! in_array($section, $sections, true)) {
            $section = 'active';
        }

        $user = Auth::user();
        $canSeeAmounts = $user->can('hr_amounts.view');
        $statusCounts = Worker::query()
            ->visibleTo($user, 'hr_workers')
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');
        $workerStats = [
            'total' => $statusCounts->sum(),
            'active' => (int) ($statusCounts['active'] ?? 0),
            'pre_registered' => (int) ($statusCounts['pre_registered'] ?? 0),
            'terminated' => (int) ($statusCounts['terminated'] ?? 0),
            'without_project' => Worker::query()->visibleTo($user, 'hr_workers')->whereDoesntHave('currentAssignment')->count(),
        ];

        $workers = Worker::query()
            ->visibleTo($user, 'hr_workers')
            ->with([
                'projectWork',
                'positionCategory',
                'fieldProjectWork',
                'fieldRegisteredBy',
                'currentAssignment.projectWork',
                'currentAssignment.pendingReleaseRequest',
                'groups' => fn ($query) => $query->wherePivotNull('left_at')->with('projectWork'),
            ])
            ->when($search, function ($query) use ($search, $canSeeAmounts) {
                $query->where(function ($workerQuery) use ($search, $canSeeAmounts) {
                    $workerQuery->where('nss', 'like', "%{$search}%")
                        ->orWhere('curp', 'like', "%{$search}%")
                        ->orWhere('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('nickname', 'like', "%{$search}%")
                        ->orWhereHas('positionCategory', fn ($categoryQuery) => $categoryQuery->where('name', 'like', "%{$search}%"));

                    if ($canSeeAmounts) {
                        $workerQuery->orWhere('employee_code', 'like', "%{$search}%");
                    }

                    $workerQuery->orWhereHas('groups', function ($groupQuery) use ($search) {
                        $groupQuery->whereNull('worker_group_members.left_at')
                            ->where('worker_groups.name', 'like', "%{$search}%");
                    });
                });
            })
            ->where('status', $section)
            ->when($projectWorkId, fn ($query) => $query->whereHas('currentAssignment', fn ($assignmentQuery) => $assignmentQuery
                ->where('worker_assignments.project_work_id', $projectWorkId)))
            ->when($registrationOrigin === 'field', fn ($query) => $query->whereNotNull('field_registered_at'))
            ->when($registrationOrigin === 'rh', fn ($query) => $query->whereNull('field_registered_at'))
            ->when($fileIncomplete !== '', fn ($query) => $query->where('file_incomplete', (bool) (int) $fileIncomplete))
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->paginate(25)
            ->withQueryString();

        $projectWorks = $this->visibleProjectWorks('hr_workers')->orderBy('name')->get();
        $positionCategories = PositionCategory::query()->where('active', true)->orderBy('name')->get();

        $canExport = app(AccessMatrix::class)->hasFullScope($user, 'hr_workers');
        $release_work_ids = $user->can('hr_release_requests.create') ? $user->assignedProjectWorkIds() : [];

        return view('human_resources.workers.index', compact(
            'canExport',
            'workers',
            'projectWorks',
            'search',
            'section',
            'projectWorkId',
            'registrationOrigin',
            'fileIncomplete',
            'workerStats',
            'positionCategories',
            'release_work_ids',
        ));
    }

    public function create(): RedirectResponse
    {
        return redirect()->route('human_resources.workers.index');
    }

    public function export()
    {
        abort_unless(app(AccessMatrix::class)->hasFullScope(Auth::user(), 'hr_workers'), 403);

        return Excel::download(new WorkerExport(Auth::user()->can('hr_amounts.view')), 'trabajadores.xlsx');
    }

    public function importPayroll(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:10240',
        ]);
        DB::connection()->disableQueryLog();

        $import = new WorkerPayrollImport;
        Excel::import($import, $request->file('file'));
        $summary = $import->summary();

        $this->notification->send([
            'type' => 'Worker',
            'action_by' => Auth::id(),
            'model_action' => 'update',
            'model_id' => 'import-payroll',
            'data' => "importó Nómina: {$summary['created']} creados, {$summary['updated']} actualizados y {$summary['skipped']} omitidos.",
        ]);

        return redirect()->route('human_resources.workers.index')
            ->with('success', "Nómina importada: {$summary['created']} creados, {$summary['updated']} actualizados y {$summary['skipped']} omitidos.");
    }

    public function importTerminations(Request $request, WorkerTerminationService $terminationService): RedirectResponse
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:10240',
        ]);
        DB::connection()->disableQueryLog();

        $import = new WorkerTerminationImport($terminationService);
        Excel::import($import, $request->file('file'));
        $summary = $import->summary();

        $this->notification->send([
            'type' => 'WorkerTermination',
            'action_by' => Auth::id(),
            'model_action' => 'create',
            'model_id' => 'import-terminations',
            'data' => "importó Bajas: {$summary['created']} registradas y {$summary['skipped']} omitidas.",
        ]);

        return redirect()->route('human_resources.worker-terminations.index')
            ->with('success', "Bajas importadas: {$summary['created']} registradas y {$summary['skipped']} omitidas.");
    }

    public function store(Request $request): RedirectResponse
    {
        $worker = Worker::create($this->validatedData($request));
        $this->syncProfilePhoto($request, $worker);

        $this->notify($worker, 'create', "creó al trabajador {$worker->first_name} {$worker->last_name}.");

        return redirect()->route('human_resources.workers.index')
            ->with('success', 'Trabajador creado correctamente.');
    }

    public function registerInField(Request $request, DailyAttendanceService $attendance, FieldRegistrationService $registrations): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($registrations->canRegister($actor), 403);
        $periodStart = PayrollPeriod::query()->where('status', 'open')
            ->whereDate('start_date', '<=', today())->whereDate('end_date', '>=', today())
            ->orderByDesc('start_date')->value('start_date');
        $minimumStart = $periodStart
            ? Carbon::parse($periodStart)->toDateString()
            : today()->startOfWeek(Carbon::FRIDAY)->toDateString();
        $request->merge([
            'nss' => preg_replace('/[\s-]+/', '', (string) $request->input('nss')) ?? '',
            'curp' => strtoupper(trim((string) $request->input('curp'))),
        ]);
        $data = $request->validate([
            'project_work_id' => ['required', 'integer', 'exists:project_works,id'],
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'nickname' => ['required', 'string', 'max:255'],
            'position_category_id' => ['required', 'integer', 'exists:position_categories,id'],
            'worker_group_id' => ['nullable', 'integer', 'exists:worker_groups,id'],
            'field_start_date' => ['required', 'date_format:Y-m-d', "after_or_equal:{$minimumStart}", 'before_or_equal:today'],
            'agreed_weekly_salary' => ['required', 'numeric', 'min:0'],
            'nss' => ['required', 'digits:11'],
            'curp' => ['required', 'regex:/^[A-Z0-9]{18}$/'],
        ], [], [
            'project_work_id' => 'Obra',
            'first_name' => 'nombre',
            'last_name' => 'apellidos',
            'nickname' => 'apodo',
            'position_category_id' => 'cargo',
            'worker_group_id' => 'cuadrilla',
            'field_start_date' => 'fecha de inicio',
            'agreed_weekly_salary' => 'sueldo acordado',
            'nss' => 'NSS',
            'curp' => 'CURP',
        ]);

        try {
            $work = $attendance->works($actor, 'create')->findOrFail($data['project_work_id']);
            $registrations->register($data, $work, $actor);
        } catch (DomainException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Alta en obra registrada. La asignación provisional ya está disponible para captura.');
    }

    public function completeFieldRegistration(Request $request, Worker $worker, FieldRegistrationService $registrations): RedirectResponse
    {
        $data = [];
        if ($request->user()->can('hr_amounts.view')) {
            $data = $request->validate([
                'employee_code' => ['nullable', 'string', 'max:255', Rule::unique('workers', 'employee_code')->ignore($worker->id)],
                'weekly_salary' => ['required', 'numeric', 'min:0'],
            ], [], ['employee_code' => 'cuenta', 'weekly_salary' => 'sueldo oficial']);
        }

        try {
            $registrations->complete($worker, $data, $request->user());
        } catch (DomainException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()->route('human_resources.worker-assignments.index', ['tab' => 'altas'])
            ->with('success', 'Alta en obra completada y trabajador activado.');
    }

    public function rejectFieldRegistration(Request $request, Worker $worker, FieldRegistrationService $registrations): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']], [], ['reason' => 'motivo']);
        try {
            $registrations->reject($worker, $data['reason'], $request->user());
        } catch (DomainException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()->route('human_resources.worker-assignments.index', ['tab' => 'altas'])
            ->with('success', 'Alta rechazada; se anularon las asignaciones y correcciones pendientes.');
    }

    public function mergeFieldRegistration(Request $request, Worker $worker, WorkerMergeService $merges): RedirectResponse
    {
        $data = $request->validate([
            'existing_worker_id' => ['required', 'integer', 'exists:workers,id'],
        ], [], ['existing_worker_id' => 'trabajador existente']);
        $existing = Worker::query()->findOrFail($data['existing_worker_id']);

        try {
            $merges->merge($worker, $existing, $request->user());
        } catch (DomainException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()->route('human_resources.worker-assignments.index', ['tab' => 'altas'])
            ->with('success', 'Registros fusionados correctamente.');
    }

    public function show(Worker $worker, RestRequestService $rests, WorkerVacationService $vacations): View
    {
        $this->authorizeAccess($worker, 'hr_workers');
        $canManageWorker = $this->canManageWorkers();
        $relations = [
            'positionCategory',
            'fieldProjectWork',
            'fieldRegisteredBy',
            'currentAssignment.projectWork',
            'currentAssignment.pendingReleaseRequest',
            'file',
            'dc3s',
            'groups',
            'terminations.projectWork',
            'terminations.positionCategory',
            'vacations' => fn ($query) => $query->orderByDesc('start_date'),
        ];

        $worker->load($relations);
        $can_report_release = Auth::user()->can('hr_release_requests.create')
            && $worker->status !== 'terminated'
            && in_array($worker->currentAssignment?->project_work_id, Auth::user()->assignedProjectWorkIds(), true);
        $can_propose_rest = Auth::user()->can('hr_rest_requests.create')
            && $worker->status !== 'terminated'
            && in_array($worker->currentAssignment?->project_work_id, Auth::user()->assignedProjectWorkIds(), true);
        $last_rest = $can_propose_rest ? $rests->lastRest($worker) : null;
        $vacation_days = Auth::user()->can('hr_vacations.create') ? $vacations->daysInYear($worker) : null;

        return view('human_resources.workers.show', compact('worker', 'canManageWorker', 'can_report_release', 'can_propose_rest', 'last_rest', 'vacation_days'));
    }

    public function edit(Worker $worker): View
    {
        $positionCategories = PositionCategory::query()
            ->where(fn ($query) => $query->where('active', true)->orWhere('id', $worker->position_category_id))
            ->orderBy('name')
            ->get();

        return view('human_resources.workers.edit', compact('worker', 'positionCategories'));
    }

    public function update(Request $request, Worker $worker): RedirectResponse
    {
        $worker->update($this->validatedData($request, $worker));
        $this->syncProfilePhoto($request, $worker);

        $this->notify($worker, 'update', "actualizó la información del trabajador {$worker->first_name} {$worker->last_name}.");

        return redirect()->route('human_resources.workers.show', $worker)
            ->with('success', 'Trabajador actualizado correctamente.');
    }

    public function destroy(Worker $worker): RedirectResponse
    {
        $name = "{$worker->first_name} {$worker->last_name}";
        $worker->delete();

        $this->notify($worker, 'destroy', "eliminó al trabajador {$name}.");

        return redirect()->route('human_resources.workers.index')
            ->with('success', 'Trabajador eliminado correctamente.');
    }

    public function preRegister(Worker $worker): RedirectResponse
    {
        $worker->update(['status' => 'pre_registered']);

        $this->notify($worker, 'update', "cambió a pre-registro al trabajador {$worker->first_name} {$worker->last_name}.");

        return redirect()->route('human_resources.workers.show', $worker)
            ->with('success', 'Trabajador marcado como pre-registrado.');
    }

    public function activate(Worker $worker): RedirectResponse
    {
        if ($worker->status === 'pre_registered' && $worker->field_registered_at) {
            return redirect()->route('human_resources.worker-assignments.index', ['tab' => 'altas'])
                ->with('error', 'Completa esta alta desde la pestaña Altas en obra.');
        }
        if ($worker->status === 'terminated') {
            return redirect()->route('human_resources.workers.show', $worker)
                ->with('error', 'No se puede activar a un trabajador dado de baja.');
        }

        $isFileComplete = $worker->file?->isComplete() ?? false;

        if (! $isFileComplete && ! Auth::user()?->can('hr_workers.update')) {
            return redirect()->route('human_resources.workers.show', $worker)
                ->with('error', 'No se puede dar de alta hasta que el expediente esté completo.');
        }

        $worker->update(['status' => 'active', 'file_incomplete' => ! $isFileComplete]);

        $action = $isFileComplete ? 'dio de alta' : 'dio de alta sin expediente completo';
        $this->notify($worker, 'update', "{$action} al trabajador {$worker->first_name} {$worker->last_name}.");

        return redirect()->route('human_resources.workers.show', $worker)
            ->with('success', $isFileComplete
                ? 'Trabajador dado de alta correctamente.'
                : 'Trabajador dado de alta sin expediente completo.');
    }

    public function reactivate(Worker $worker): RedirectResponse
    {
        if ($worker->status !== 'terminated') {
            return redirect()->route('human_resources.workers.show', $worker)
                ->with('error', 'Solo se puede reactivar a un trabajador dado de baja.');
        }

        $worker->update(['status' => 'active']);

        $this->notify($worker, 'update', "reactivó al trabajador {$worker->first_name} {$worker->last_name}.");

        return redirect()->route('human_resources.workers.show', $worker)
            ->with('success', 'Trabajador reactivado y dado de alta correctamente.');
    }

    public function profilePhoto(Worker $worker): mixed
    {
        $this->authorizeAccess($worker, 'hr_workers');
        $path = $worker->profile_photo_path;

        abort_unless($path && Storage::disk('s3')->exists($path), 404);

        return Storage::disk('s3')->response($path);
    }

    private function validatedData(Request $request, ?Worker $worker = null): array
    {
        $canExcludeAmounts = $worker !== null && ! Auth::user()->can('hr_amounts.view');
        if (filled($request->input('curp'))) {
            $request->merge(['curp' => strtoupper(trim($request->input('curp')))]);
        }
        $curpRule = Rule::unique('workers', 'curp')
            ->where(fn ($query) => $query->where('status', '!=', 'merged'));
        if ($worker) {
            $curpRule->ignore($worker->id);
        }
        $data = $request->validate([
            'employee_code' => $canExcludeAmounts ? 'exclude' : [
                'nullable',
                'string',
                'max:255',
            ],
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'nickname' => 'nullable|string|max:255',
            'rfc' => 'nullable|string|max:20',
            'curp' => ['nullable', 'string', 'max:18', $curpRule],
            'birth_date' => 'nullable|date',
            'hire_date' => 'required|date',
            'position_category_id' => 'nullable|exists:position_categories,id',
            'weekly_salary' => $canExcludeAmounts ? 'exclude' : 'required|numeric|min:0',
            'payment_type' => 'required|in:salaried',
            'profile_photo' => 'nullable|image|mimes:jpg,jpeg,png|max:10240',
            'is_dc5' => 'nullable|boolean',
            'emergency_contact_name' => 'nullable|string|max:255',
            'emergency_contact_phone' => 'nullable|string|max:50',
            'nss' => [
                'required',
                'string',
                'max:50',
                Rule::unique('workers', 'nss')->ignore($worker?->id),
            ],
            'field_registered_by_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'field_registered_at' => ['nullable', 'date'],
            'field_project_work_id' => ['nullable', 'integer', 'exists:project_works,id'],
            'field_start_date' => ['nullable', 'date'],
            'agreed_weekly_salary' => ['nullable', 'numeric', 'min:0'],
            'file_incomplete' => ['nullable', 'boolean'],
            'merged_into_worker_id' => ['nullable', 'integer', 'exists:workers,id'],
            'notes' => 'nullable|string|max:1000',
        ]);

        unset(
            $data['profile_photo'],
            $data['field_registered_by_user_id'],
            $data['field_registered_at'],
            $data['field_project_work_id'],
            $data['field_start_date'],
            $data['agreed_weekly_salary'],
            $data['file_incomplete'],
            $data['merged_into_worker_id'],
        );
        if (filled($data['curp'] ?? null)) {
            $data['curp'] = strtoupper($data['curp']);
        }

        return $data + [
            'status' => $worker?->status ?? 'pre_registered',
            'is_dc5' => $request->boolean('is_dc5'),
        ];
    }

    private function syncProfilePhoto(Request $request, Worker $worker): void
    {
        if (! $request->hasFile('profile_photo')) {
            return;
        }

        $path = $request->file('profile_photo')->store("worker-profile-photos/{$worker->id}", 's3');

        if (! $path) {
            throw new \RuntimeException('No se pudo almacenar la fotografía de perfil.');
        }

        $previousPath = $worker->profile_photo_path;
        $worker->update(['profile_photo_path' => $path]);

        if ($previousPath) {
            Storage::disk('s3')->delete($previousPath);
        }
    }

    private function canManageWorkers(): bool
    {
        return Auth::user()->can('hr_workers.update');
    }

    private function notify(object $model, string $action, string $data): void
    {
        $this->notification->send([
            'type' => class_basename($model),
            'action_by' => Auth::id(),
            'model_action' => $action,
            'model_id' => $model->id,
            'data' => $data,
        ]);
    }
}
