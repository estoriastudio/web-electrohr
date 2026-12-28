<?php

namespace App\Http\Controllers;

use App\Exports\WorkerExport;
use App\Imports\WorkerPayrollImport;
use App\Imports\WorkerTerminationImport;
use App\Models\PositionCategory;
use App\Models\ProjectWork;
use App\Models\PayrollEntry;
use App\Models\PayrollPeriod;
use App\Models\Payee;
use App\Models\User;
use App\Models\Worker;
use App\Models\WorkerAssignment;
use App\Services\AccessMatrix;
use App\Services\DailyAttendanceService;
use App\Services\FieldRegistrationService;
use App\Services\NotificationService;
use App\Services\WorkerMergeService;
use App\Services\WorkerTerminationService;
use App\Services\RestRequestService;
use App\Services\StandingDeductionService;
use App\Services\WorkerDocumentPdfService;
use App\Services\WorkerVacationService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Carbon\Carbon;
use DomainException;
use Maatwebsite\Excel\Facades\Excel;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WorkerController extends Controller
{
    public function __construct(private NotificationService $notification) {}

    public function index(Request $request): View
    {
        $filters = $this->validatedListFilters($request);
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
        $isMyWorkers = ! app(AccessMatrix::class)->hasFullScope($user, 'hr_workers');
        if ($isMyWorkers) {
            $section = 'active';
        }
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
        ];
        $workDistribution = $this->workDistribution($user, $isMyWorkers);

        $workers = $this->filteredWorkersQuery($user, $filters, $isMyWorkers, $canSeeAmounts)
            ->paginate(25)
            ->withQueryString();
        $selectableGroups = $workers->getCollection()
            ->flatMap(fn (Worker $worker) => $worker->groups)
            ->unique('id')
            ->values();

        $projectWorks = $this->visibleProjectWorks('hr_workers')->orderBy('name')->get();
        $positionCategories = PositionCategory::query()->where('active', true)->orderBy('name')->get();

        $canExport = app(AccessMatrix::class)->hasFullScope($user, 'hr_workers');
        $release_work_ids = $user->can('hr_release_requests.create') ? $user->assignedProjectWorkIds() : [];
        $vacationProjectWorks = $user->can('hr_vacations.create')
            ? $this->visibleProjectWorks('hr_vacations', 'create')->orderBy('name')->get()
            : collect();
        $restProjectWorks = $user->can('hr_rest_requests.create')
            ? $this->visibleProjectWorks('hr_rest_requests', 'create')->orderBy('name')->get()
            : collect();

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
            'workDistribution',
            'release_work_ids',
            'isMyWorkers',
            'selectableGroups',
            'vacationProjectWorks',
            'restProjectWorks',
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

    public function exportDc3Pdf(Request $request, WorkerDocumentPdfService $pdfs): Response
    {
        $filters = $this->validatedListFilters($request);
        $user = Auth::user();
        $isMyWorkers = ! app(AccessMatrix::class)->hasFullScope($user, 'hr_workers');
        $workers = $this->filteredWorkersQuery($user, $filters, $isMyWorkers, $user->can('hr_amounts.view'))
            ->with(['dc3s', 'currentAssignment.projectWork'])
            ->get();
        $documents = $workers->flatMap(fn (Worker $worker) => $worker->dc3s->map(fn ($dc3) => [
            'label' => "{$worker->first_name} {$worker->last_name} · ".($dc3->course ?: $dc3->label),
            'path' => $dc3->file_path,
        ]));
        $contents = $pdfs->build($documents, 'No hay constancias DC3 en la lista filtrada.');

        return response($contents, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="dc3-mi-personal.pdf"',
        ]);
    }

    public function exportDc3Csv(Request $request): StreamedResponse
    {
        $filters = $this->validatedListFilters($request);
        $user = Auth::user();
        $isMyWorkers = ! app(AccessMatrix::class)->hasFullScope($user, 'hr_workers');
        $workers = $this->filteredWorkersQuery($user, $filters, $isMyWorkers, $user->can('hr_amounts.view'))
            ->with(['dc3s', 'positionCategory', 'currentAssignment.projectWork'])
            ->get();

        return response()->streamDownload(function () use ($workers): void {
            $stream = fopen('php://output', 'w');
            if ($stream === false) {
                throw new RuntimeException('No se pudo abrir la salida CSV.');
            }

            if (fwrite($stream, "\xEF\xBB\xBF") === false
                || fputcsv($stream, ['Obra', 'NSS', 'Trabajador', 'Puesto', 'Curso', 'Área temática', 'Horas', 'Fecha', 'Vigencia', 'Vigente', 'Agente capacitador'], ',', '"', '\\') === false) {
                throw new RuntimeException('No se pudieron escribir los encabezados del CSV.');
            }

            foreach ($workers as $worker) {
                foreach ($worker->dc3s as $dc3) {
                    $written = fputcsv($stream, [
                        $this->safeCsvValue($worker->currentAssignment?->projectWork?->name),
                        $this->safeCsvValue($worker->nss),
                        $this->safeCsvValue("{$worker->first_name} {$worker->last_name}"),
                        $this->safeCsvValue($worker->positionCategory?->name),
                        $this->safeCsvValue($dc3->course),
                        $this->safeCsvValue($dc3->area),
                        $dc3->hours,
                        $dc3->issued_at?->format('Y-m-d'),
                        $dc3->valid_until?->format('Y-m-d'),
                        ! $dc3->valid_until || $dc3->valid_until->gte(today()) ? 'Sí' : 'No',
                        $this->safeCsvValue($dc3->provider),
                    ], ',', '"', '\\');
                    if ($written === false) {
                        throw new RuntimeException('No se pudo escribir una fila del CSV.');
                    }
                }
            }

            fclose($stream);
        }, 'dc3-mi-personal.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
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

        $redirect = redirect()->route('human_resources.worker-terminations.index')
            ->with('success', "Bajas importadas: {$summary['created']} registradas y {$summary['skipped']} omitidas.");
        if ($summary['issues'] !== []) {
            $redirect->with('info', 'Fechas omitidas: '.implode(' ', $summary['issues']));
        }

        return $redirect;
    }

    public function store(Request $request, StandingDeductionService $deductions): RedirectResponse
    {
        $standing = $this->validatedStandingDeductions($request);
        $worker = DB::transaction(function () use ($request, $standing, $deductions): Worker {
            $worker = \App\Models\WorkerSalary::saveWorker(new Worker($this->validatedData($request)));
            if ($standing !== null) {
                $deductions->apply($worker, $standing['amounts'], $standing['reason'] ?: 'Alta del trabajador', $request->user(), 'standing_reason');
            }

            return $worker;
        });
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
        $reopened = $attendance->releases($work, today()->toDateString())->exists();

        return back()->with('success', $reopened
            ? 'Alta en obra registrada. El día ya estaba liberado: se reabrió la captura de hoy por 24 horas para capturarla y volver a liberar.'
            : 'Alta en obra registrada. La asignación provisional ya está disponible para captura.');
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

        // Sin cuenta ni forma de pago, se pide en el momento (V6.13): abre "Forma de pago" en el perfil.
        $worker->refresh();
        if (blank($worker->employee_code) && ! $worker->latestPayoutMethod()->exists()
            && $request->user()->can('hr_amounts.view') && $request->user()->can('hr_loans.update')) {
            return redirect()->route('human_resources.workers.show', $worker)
                ->with('success', 'Alta en obra completada y trabajador activado. No tiene cuenta registrada: elige su forma de pago.')
                ->with('open_payout_method', $worker->id);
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

    public function show(
        Worker $worker,
        RestRequestService $rests,
        WorkerVacationService $vacations,
        WorkerTerminationService $terminations,
    ): View
    {
        $this->authorizeAccess($worker, 'hr_workers');
        $canManageWorker = $this->canManageWorkers();
        $canManageTerminations = Auth::user()->can('hr_terminations.create');
        $canCancelTermination = $canManageTerminations && $terminations->canCancelTermination($worker);
        $canViewAmounts = Auth::user()->can('hr_amounts.view');
        $canChangePayoutMethod = $canViewAmounts && Auth::user()->can('hr_loans.update');
        $can_view_loans = $canViewAmounts && Auth::user()->can('hr_loans.view');
        $can_create_loan = $can_view_loans && Auth::user()->can('hr_loans.create') && $worker->status === 'active';
        $relations = [
            'positionCategory',
            'fieldProjectWork',
            'fieldRegisteredBy',
            'currentAssignment.projectWork',
            'currentAssignment.pendingReleaseRequest',
            'file',
            'dc3s',
            'groups',
            'assignments.projectWork',
            'assignments.workerGroup',
            'terminations.projectWork',
            'terminations.positionCategory',
            'vacations' => fn ($query) => $query->orderByDesc('start_date'),
        ];

        if ($canViewAmounts) {
            $relations[] = 'payoutMethods.payee';
            $relations[] = 'payoutMethods.payeeWorker';
            $relations[] = 'payoutMethods.setBy';
            $relations[] = 'latestPayoutMethod.payee';
            $relations[] = 'latestPayoutMethod.payeeWorker';
        }

        if ($can_view_loans) {
            $relations['loans'] = fn ($query) => $query->withBalance()->latest('id');
            $relations['standingDeductions'] = fn ($query) => $query->with('createdBy')->latest('id');
        }

        $worker->load($relations);
        $deduction_period = today()->startOfWeek(Carbon::FRIDAY);
        $current_deductions = $can_view_loans
            ? $worker->standingDeductions()->forPeriod($deduction_period)->get()->keyBy('type')
            : collect();
        $activePayees = ($canChangePayoutMethod || $can_create_loan)
            ? Payee::query()->where('is_active', true)->orderBy('name')->get()
            : collect();
        $loan_workers = $can_create_loan
            ? Worker::query()->where('status', 'active')->orderBy('last_name')->orderBy('first_name')->get(['id', 'first_name', 'last_name'])
            : collect();
        $workersWithAccounts = $canChangePayoutMethod
            ? Worker::query()
                ->where('status', 'active')
                ->whereNotNull('employee_code')
                ->where('employee_code', '<>', '')
                ->orderBy('last_name')
                ->orderBy('first_name')
                ->get(['id', 'first_name', 'last_name', 'nickname', 'employee_code'])
            : collect();
        $can_report_release = Auth::user()->can('hr_release_requests.create')
            && $worker->status !== 'terminated'
            && in_array($worker->currentAssignment?->project_work_id, Auth::user()->assignedProjectWorkIds(), true);
        $can_propose_rest = Auth::user()->can('hr_rest_requests.create')
            && $worker->status !== 'terminated'
            && in_array($worker->currentAssignment?->project_work_id, Auth::user()->assignedProjectWorkIds(), true);
        $last_rest = Auth::user()->canAny(['hr_rest_requests.view', 'hr_rest_requests.create'])
            ? $rests->lastRest($worker)
            : null;
        $vacation_days = Auth::user()->canAny(['hr_vacations.view', 'hr_vacations.create'])
            ? $vacations->daysInYear($worker)
            : null;
        $receipt_periods = $canViewAmounts ? PayrollPeriod::query()->whereIn('status', ['authorized', 'paid'])
            ->whereIn('id', PayrollEntry::query()->join('payroll_projects', 'payroll_projects.id', '=', 'payroll_entries.payroll_project_id')
                ->where('payroll_entries.worker_id', $worker->id)->whereNotNull('payroll_entries.frozen_row')
                ->where('payroll_projects.status', 'closed')->select('payroll_projects.payroll_period_id'))
            ->orderByDesc('start_date')->get(['id', 'start_date', 'end_date']) : collect();

        return view('human_resources.workers.show', compact(
            'worker',
            'canManageWorker',
            'canManageTerminations',
            'canCancelTermination',
            'canViewAmounts',
            'canChangePayoutMethod',
            'can_view_loans',
            'current_deductions',
            'can_create_loan',
            'loan_workers',
            'activePayees',
            'workersWithAccounts',
            'can_report_release',
            'can_propose_rest',
            'last_rest',
            'vacation_days',
            'receipt_periods',
        ));
    }

    public function payrollReceipt(Worker $worker, PayrollPeriod $payrollPeriod): Response
    {
        $this->authorizeAccess($worker, 'hr_workers');
        abort_unless(Auth::user()->can('hr_amounts.view') && in_array($payrollPeriod->status, ['authorized', 'paid'], true), 404);
        $entries = PayrollEntry::query()->where('worker_id', $worker->id)->whereNotNull('frozen_row')
            ->whereHas('payrollProject', fn ($query) => $query->where('payroll_period_id', $payrollPeriod->id)->where('status', 'closed'))
            ->with('payrollProject.project')->orderBy('id')->get();
        abort_if($entries->isEmpty(), 404);

        return Pdf::loadView('human_resources.workers.payroll-receipt', ['period' => $payrollPeriod, 'entries' => $entries])
            ->download("recibo-{$worker->id}-{$payrollPeriod->start_date->toDateString()}.pdf");
    }

    public function edit(Worker $worker): View
    {
        $positionCategories = PositionCategory::query()
            ->where(fn ($query) => $query->where('active', true)->orWhere('id', $worker->position_category_id))
            ->orderBy('name')
            ->get();

        $standingAmounts = app(StandingDeductionService::class)->currentAmounts($worker);

        return view('human_resources.workers.edit', compact('worker', 'positionCategories', 'standingAmounts'));
    }

    public function update(Request $request, Worker $worker, StandingDeductionService $deductions): RedirectResponse
    {
        // Un alta en obra con un NSS que ya existe no se guarda: se ofrece fusionar en la bandeja (V6.9).
        if ($worker->status === 'pre_registered' && $worker->field_registered_at && filled($request->input('nss'))) {
            $match = $this->nssMatch((string) $request->input('nss'), $worker->id);
            if ($match) {
                return redirect()->route('human_resources.worker-assignments.index', ['tab' => 'altas'])
                    ->with('error', "No se guardaron los cambios: el NSS {$request->input('nss')} ya pertenece a {$match->first_name} {$match->last_name}. Si es la misma persona, fusiona los registros; si no, corrige el NSS.")
                    ->with('field_registration_nss_match', [$worker->id => $match->id]);
            }
        }

        $standing = $this->validatedStandingDeductions($request);
        DB::transaction(function () use ($request, $worker, $standing, $deductions): void {
            \App\Models\WorkerSalary::saveWorker($worker->fill($this->validatedData($request, $worker)));
            if ($standing !== null) {
                $deductions->apply($worker, $standing['amounts'], $standing['reason'], $request->user(), 'standing_reason');
            }
        });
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

    public function reactivate(Request $request, Worker $worker, WorkerTerminationService $terminations): RedirectResponse
    {
        $data = $request->validate(['reason' => 'required|string|max:1000']);

        try {
            $terminations->rehire($worker, $data['reason'], Auth::user());
        } catch (DomainException $exception) {
            return redirect()->route('human_resources.workers.show', $worker)
                ->with('error', $exception->getMessage());
        }

        return redirect()->route('human_resources.workers.show', $worker)
            ->with('success', 'Trabajador recontratado correctamente. Asígnalo desde Solicitud de personal o Asignar.');
    }

    public function cancelTermination(Request $request, Worker $worker, WorkerTerminationService $terminations): RedirectResponse
    {
        $data = $request->validate(['reason' => 'required|string|max:1000']);

        try {
            $terminations->cancelTermination($worker, $data['reason'], Auth::user());
        } catch (DomainException $exception) {
            return redirect()->route('human_resources.workers.show', $worker)
                ->with('error', $exception->getMessage());
        }

        return redirect()->route('human_resources.workers.show', $worker)
            ->with('success', 'Baja cancelada. Revisa los días sin captura y solicita nuevamente los días cancelados.');
    }

    public function profilePhoto(Worker $worker): mixed
    {
        $this->authorizeAccess($worker, 'hr_workers');
        $path = $worker->profile_photo_path;

        abort_unless($path && Storage::disk('s3')->exists($path), 404);

        return Storage::disk('s3')->response($path);
    }

    private function validatedListFilters(Request $request): array
    {
        return $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'section' => ['nullable', 'in:active,pre_registered,terminated'],
            'status' => ['nullable', 'in:active,pre_registered,terminated'],
            // "none" lista a quienes no tienen asignación vigente.
            'project_work_id' => $request->query('project_work_id') === 'none'
                ? ['nullable', 'in:none']
                : ['nullable', 'integer', 'exists:project_works,id'],
            'registration_origin' => ['nullable', 'in:field,rh'],
            'file_incomplete' => ['nullable', 'in:0,1'],
        ]);
    }

    private function filteredWorkersQuery(User $user, array $filters, bool $isMyWorkers, bool $canSeeAmounts): Builder
    {
        $section = $filters['section'] ?? $filters['status'] ?? 'active';
        $search = trim($filters['search'] ?? '');

        return Worker::query()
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
            ->when($search, function (Builder $query) use ($search, $canSeeAmounts): void {
                $query->where(function (Builder $workerQuery) use ($search, $canSeeAmounts): void {
                    $workerQuery->where('nss', 'like', "%{$search}%")
                        ->orWhere('curp', 'like', "%{$search}%")
                        ->orWhere('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('nickname', 'like', "%{$search}%")
                        ->orWhereHas('positionCategory', fn (Builder $categoryQuery) => $categoryQuery->where('name', 'like', "%{$search}%"));

                    if ($canSeeAmounts) {
                        $workerQuery->orWhere('employee_code', 'like', "%{$search}%");
                    }

                    $workerQuery->orWhereHas('groups', fn (Builder $groupQuery) => $groupQuery
                        ->whereNull('worker_group_members.left_at')
                        ->where('worker_groups.name', 'like', "%{$search}%"));
                });
            })
            ->when($isMyWorkers, fn (Builder $query) => $query
                ->where('status', '!=', 'terminated')
                ->whereHas('currentAssignment'))
            ->when(! $isMyWorkers, fn (Builder $query) => $query->where('status', $section))
            ->when($filters['project_work_id'] ?? null, fn (Builder $query, $projectWorkId) => $projectWorkId === 'none'
                ? $query->whereDoesntHave('currentAssignment')
                : $query->whereHas('currentAssignment', fn (Builder $assignments) => $assignments
                    ->where('worker_assignments.project_work_id', $projectWorkId)))
            ->when(($filters['registration_origin'] ?? '') === 'field', fn (Builder $query) => $query->whereNotNull('field_registered_at'))
            ->when(($filters['registration_origin'] ?? '') === 'rh', fn (Builder $query) => $query->whereNull('field_registered_at'))
            ->when(filled($filters['file_incomplete'] ?? null), fn (Builder $query) => $query
                ->where('file_incomplete', (bool) (int) $filters['file_incomplete']))
            ->orderBy('last_name')
            ->orderBy('first_name');
    }

    /**
     * Personal activo visible repartido por la Obra de su asignación vigente; al final, quienes no tienen.
     *
     * @return Collection<int, array{id: int|string, name: string, total: int}>
     */
    private function workDistribution(User $user, bool $isMyWorkers): Collection
    {
        $workers = Worker::query()
            ->visibleTo($user, 'hr_workers')
            ->when($isMyWorkers, fn (Builder $query) => $query->where('status', '!=', 'terminated')->whereHas('currentAssignment'))
            ->when(! $isMyWorkers, fn (Builder $query) => $query->where('status', 'active'));

        $totals = WorkerAssignment::query()
            ->where('status', 'active')
            ->whereNull('end_date')
            ->whereIn('worker_id', (clone $workers)->select('workers.id'))
            ->selectRaw('project_work_id, COUNT(DISTINCT worker_id) as total')
            ->groupBy('project_work_id')
            ->pluck('total', 'project_work_id');
        $names = ProjectWork::query()->whereKey($totals->keys())->pluck('name', 'id');

        $distribution = $totals
            ->map(fn ($total, $id) => ['id' => $id, 'name' => $names[$id] ?? 'Obra no disponible', 'total' => (int) $total])
            ->sortByDesc('total')
            ->values();
        $unassigned = (clone $workers)->whereDoesntHave('currentAssignment')->count();

        return $unassigned > 0
            ? $distribution->push(['id' => 'none', 'name' => 'Sin obra asignada', 'total' => $unassigned])
            : $distribution;
    }

    /** Busca el NSS sin importar guiones ni espacios, igual que la detección de duplicados del alta en obra. */
    private function nssMatch(string $nss, ?int $ignoreId = null): ?Worker
    {
        $normalized = preg_replace('/[\s-]+/', '', trim($nss)) ?? '';
        if ($normalized === '') {
            return null;
        }

        return Worker::withoutGlobalScope('exclude_merged')->withTrashed()
            ->when($ignoreId, fn (Builder $query) => $query->whereKeyNot($ignoreId))
            ->whereRaw("REPLACE(REPLACE(nss, '-', ''), ' ', '') = ?", [$normalized])
            ->orderByRaw("status = 'merged'")
            ->first();
    }

    private function safeCsvValue(?string $value): string
    {
        $value ??= '';

        return preg_match('/^[\x00-\x20]*[=+\-@]/', $value) === 1 ? "'".$value : $value;
    }

    /**
     * Descuentos fijos de Infonavit y pensión alimenticia capturados en el formulario del trabajador.
     * Solo para quien ve montos y administra descuentos (mismos permisos que Caja de ahorro).
     *
     * @return array{amounts: array<string, float>, reason: ?string}|null
     */
    private function validatedStandingDeductions(Request $request): ?array
    {
        $user = $request->user();
        if (! $user->can('hr_amounts.view') || ! $user->can('hr_loans.update') || ! $request->has('standing_deductions')) {
            return null;
        }
        $data = $request->validate([
            'standing_deductions.infonavit' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'standing_deductions.alimony' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'standing_reason' => ['nullable', 'string', 'max:500'],
        ], [], [
            'standing_deductions.infonavit' => 'descuento Infonavit',
            'standing_deductions.alimony' => 'descuento de pensión',
            'standing_reason' => 'motivo del cambio de descuentos',
        ]);

        return [
            'amounts' => [
                'infonavit' => (float) ($data['standing_deductions']['infonavit'] ?? 0),
                'alimony' => (float) ($data['standing_deductions']['alimony'] ?? 0),
            ],
            'reason' => $data['standing_reason'] ?? null,
        ];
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
                function (string $attribute, mixed $value, \Closure $fail) use ($worker): void {
                    $match = $this->nssMatch((string) $value, $worker?->id);
                    if ($match) {
                        $fail("El NSS ya pertenece a {$match->first_name} {$match->last_name}.");
                    }
                },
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
