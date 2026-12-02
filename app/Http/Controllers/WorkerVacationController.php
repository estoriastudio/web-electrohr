<?php

namespace App\Http\Controllers;

use App\Models\ProjectWork;
use App\Models\Worker;
use App\Models\WorkerVacation;
use App\Services\NotificationService;
use App\Services\WorkerVacationService;
use Carbon\Carbon;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class WorkerVacationController extends Controller
{
    public function __construct(private NotificationService $notification) {}

    public function index(WorkerVacationService $vacations): View
    {
        $today = Carbon::today();
        $user = Auth::user();
        $visible = fn () => WorkerVacation::query()->visibleTo($user, 'hr_vacations');
        $summary = [
            'requested' => $visible()->where('status', 'requested')->count(),
            'approved' => $visible()->where('status', 'approved')->whereDate('start_date', '>', $today)->count(),
            'taken' => $visible()->where('status', 'approved')->whereDate('start_date', '<=', $today)->count(),
            'cancelled' => $visible()->where('status', 'cancelled')->count(),
            'away_today' => $visible()->where('status', 'approved')
                ->whereDate('start_date', '<=', $today)->whereDate('end_date', '>=', $today)
                ->distinct('worker_id')->count('worker_id'),
        ];
        $upcomingVacations = $visible()->with(['worker.currentAssignment.projectWork', 'requestedBy', 'resolvedBy'])
            ->whereIn('status', ['requested', 'approved'])
            ->whereDate('end_date', '>=', $today)
            ->orderBy('start_date')->limit(25)->get();
        $workers = Worker::query()->visibleTo($user, 'hr_vacations', 'view')
            ->whereIn('status', ['pre_registered', 'active'])->orderBy('last_name')->orderBy('first_name')->get();

        return view('human_resources.vacations.index', compact('summary', 'upcomingVacations', 'today', 'workers', 'vacations'));
    }

    public function create(): RedirectResponse
    {
        return redirect()->route('human_resources.worker-vacations.index');
    }

    public function store(Request $request, WorkerVacationService $vacations): RedirectResponse
    {
        $data = $request->validate([
            'worker_id' => ['nullable', 'required_without:worker_ids', 'integer', 'exists:workers,id'],
            'worker_ids' => ['nullable', 'required_without:worker_id', 'array', 'min:1'],
            'worker_ids.*' => ['required', 'integer', 'distinct', 'exists:workers,id'],
            'project_work_id' => ['nullable', 'required_with:worker_ids', 'integer', 'exists:project_works,id'],
            'request_date' => ['nullable', 'date'],
            'start_date' => ['required', 'date', 'after_or_equal:today'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'return_to_worker' => ['nullable', 'boolean'],
            'return_to_workers' => ['nullable', 'boolean'],
            'requested_by_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'resolved_by_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'resolved_at' => ['nullable', 'date'],
            'resolution' => ['nullable', 'string', 'max:500'],
        ]);
        if (! empty($data['worker_ids'])) {
            $work = ProjectWork::query()->visibleTo($request->user(), 'hr_vacations', 'create')->findOrFail($data['project_work_id']);
            $result = $vacations->requestOnWork($work, $data['worker_ids'], $data['start_date'], $data['end_date'], $data['notes'] ?? null, $request->user());
            if ($result['created'] === 0) {
                return back()->withInput()->with('error', 'No se creó ninguna solicitud. '.$result['errors']->implode(' '));
            }

            $redirect = ! empty($data['return_to_workers'])
                ? back()->with('success', "Se solicitaron vacaciones para {$result['created']} trabajador(es).")
                : redirect()->route('human_resources.worker-vacations.index')
                    ->with('success', "Se solicitaron vacaciones para {$result['created']} trabajador(es).");
            if ($result['errors']->isNotEmpty()) {
                $redirect->with('info', 'No se aplicó a: '.$result['errors']->implode(' '));
            }

            return $redirect;
        }

        $worker = Worker::query()->visibleTo($request->user(), 'hr_vacations', 'create')->findOrFail($data['worker_id']);
        if ($request->user()->hasFullAccessScope('hr_vacations', 'create')) {
            try {
                $vacations->register($worker, $data['start_date'], $data['end_date'], $data['notes'] ?? null, $request->user());
            } catch (DomainException $exception) {
                return back()->withInput()->with('error', $exception->getMessage());
            }
        } else {
            $work = $worker->currentAssignment?->projectWork;
            abort_unless($work, 403);
            $result = $vacations->requestOnWork($work, [$worker->id], $data['start_date'], $data['end_date'], $data['notes'] ?? null, $request->user());
            if ($result['created'] === 0) {
                return back()->withInput()->with('error', $result['errors']->implode(' '));
            }
        }

        $redirect = ! empty($data['return_to_worker'])
            ? redirect()->route('human_resources.workers.show', $worker)
            : redirect()->route('human_resources.worker-vacations.index');

        return $redirect->with('success', 'Solicitud de vacaciones creada correctamente.');
    }

    public function resolve(Request $request, WorkerVacationService $vacations): RedirectResponse
    {
        $data = $request->validate([
            'vacation_ids' => ['required', 'array', 'min:1'],
            'vacation_ids.*' => ['required', 'integer', 'distinct', 'exists:worker_vacations,id'],
            'action' => ['required', 'in:approved,rejected'],
            'resolution' => ['required_if:action,rejected', 'nullable', 'string', 'max:500'],
        ]);
        $visible = WorkerVacation::query()->visibleTo($request->user(), 'hr_vacations', 'authorize');
        $applied = [];
        $errors = [];
        foreach ($data['vacation_ids'] as $id) {
            $vacation = (clone $visible)->with('worker')->find($id);
            if (! $vacation) {
                $errors[] = "Solicitud {$id}: no está disponible.";

                continue;
            }
            try {
                $applied[] = $vacations->resolve($vacation, $data['action'], $data['resolution'] ?? null, $request->user());
            } catch (DomainException $exception) {
                $errors[] = "{$vacation->worker->first_name} {$vacation->worker->last_name}: {$exception->getMessage()}";
            }
        }
        if ($applied === []) {
            return back()->withInput()->with('error', 'No se resolvió ninguna solicitud. '.implode(' ', $errors));
        }

        $vacations->notifyRequesters($applied, $request->user());
        $redirect = redirect()->route('human_resources.worker-assignments.index', ['tab' => 'vacations'])
            ->with('success', 'Se resolvieron '.count($applied).' solicitud(es) de vacaciones.');
        if ($errors !== []) {
            $redirect->with('info', 'No se aplicó a: '.implode(' ', $errors));
        }

        return $redirect;
    }

    public function show(WorkerVacation $workerVacation): View
    {
        $this->authorizeAccess($workerVacation, 'hr_vacations');
        $workerVacation->load(['worker.projectWork', 'requestedBy', 'resolvedBy']);

        return view('human_resources.vacations.show', compact('workerVacation'));
    }

    public function edit(WorkerVacation $workerVacation): View|RedirectResponse
    {
        if ($workerVacation->status !== 'requested') {
            return redirect()->route('human_resources.worker-vacations.show', $workerVacation)
                ->with('error', 'Solo se pueden editar solicitudes pendientes.');
        }
        $workers = Worker::query()->visibleTo(Auth::user(), 'hr_vacations', 'update')
            ->whereIn('status', ['pre_registered', 'active'])->orderBy('last_name')->orderBy('first_name')->get();
        $workerVacation->load(['requestedBy', 'resolvedBy']);

        return view('human_resources.vacations.edit', compact('workerVacation', 'workers'));
    }

    public function update(Request $request, WorkerVacation $workerVacation, WorkerVacationService $vacations): RedirectResponse
    {
        $this->authorizeAccess($workerVacation, 'hr_vacations');
        if ($workerVacation->status !== 'requested') {
            return back()->with('error', 'Solo se pueden editar solicitudes pendientes.');
        }
        $data = $request->validate([
            'worker_id' => ['required', 'exists:workers,id'],
            'start_date' => ['required', 'date', 'after_or_equal:today'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'request_date' => ['required', 'date'],
            'status' => ['required', 'in:requested'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'resolution' => ['nullable', 'string', 'max:500'],
            'requested_by_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'resolved_by_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'resolved_at' => ['nullable', 'date'],
        ]);
        $workerVacation->fill([
            'worker_id' => $data['worker_id'],
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'],
            'request_date' => $data['request_date'],
            'total_days' => (int) Carbon::parse($data['start_date'])->diffInDays(Carbon::parse($data['end_date'])) + 1,
            'notes' => $data['notes'] ?? null,
        ]);
        $workerVacation->setRelation('worker', Worker::query()->findOrFail($data['worker_id']));
        if ($issue = $vacations->issue($workerVacation)) {
            return back()->withInput()->with('error', $issue);
        }
        $workerVacation->save();
        $this->notify($workerVacation, 'update', "actualizó la solicitud de vacaciones de {$workerVacation->worker->first_name} {$workerVacation->worker->last_name}.");

        return redirect()->route('human_resources.worker-vacations.show', $workerVacation)
            ->with('success', 'Solicitud de vacaciones actualizada correctamente.');
    }

    public function destroy(Request $request, WorkerVacation $workerVacation): RedirectResponse
    {
        $workerVacation->loadMissing('worker');
        $name = "{$workerVacation->worker->first_name} {$workerVacation->worker->last_name}";
        $workerVacation->delete();
        $this->notify($workerVacation, 'destroy', "eliminó las vacaciones de {$name}.");

        if ($request->boolean('return_to_worker')) {
            return redirect()->route('human_resources.workers.show', $workerVacation->worker_id)
                ->with('success', 'Vacaciones eliminadas correctamente.');
        }

        return redirect()->route('human_resources.worker-vacations.index')
            ->with('success', 'Vacaciones eliminadas correctamente.');
    }

    public function approve(Request $request, WorkerVacation $workerVacation, WorkerVacationService $vacations): RedirectResponse
    {
        try {
            $resolved = $vacations->resolve($workerVacation, 'approved', null, $request->user());
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }
        $vacations->notifyRequesters([$resolved], $request->user());
        $redirect = $request->boolean('return_to_worker')
            ? redirect()->route('human_resources.workers.show', $workerVacation->worker_id)
            : redirect()->route('human_resources.worker-vacations.show', $workerVacation);

        return $redirect->with('success', 'Vacaciones aprobadas correctamente.');
    }

    public function cancel(Request $request, WorkerVacation $workerVacation, WorkerVacationService $vacations): RedirectResponse
    {
        $data = $request->validate(['resolution' => ['required', 'string', 'max:500']]);
        try {
            $vacations->cancel($workerVacation, $data['resolution'], $request->user());
        } catch (DomainException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }
        $redirect = $request->boolean('return_to_worker')
            ? redirect()->route('human_resources.workers.show', $workerVacation->worker_id)
            : redirect()->route('human_resources.worker-vacations.show', $workerVacation);

        return $redirect->with('success', 'Vacaciones canceladas correctamente.');
    }

    private function notify(WorkerVacation $vacation, string $action, string $data): void
    {
        $this->notification->send([
            'type' => 'WorkerVacation',
            'action_by' => Auth::id(),
            'model_action' => $action,
            'model_id' => $vacation->id,
            'data' => $data,
        ]);
    }
}
