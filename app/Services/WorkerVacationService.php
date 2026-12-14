<?php

namespace App\Services;

use App\Models\ProjectWork;
use App\Models\RestRequest;
use App\Models\User;
use App\Models\Worker;
use App\Models\WorkerAttendance;
use App\Models\WorkerAssignment;
use App\Models\WorkerVacation;
use Carbon\Carbon;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class WorkerVacationService
{
    public function __construct(private readonly NotificationService $notification) {}

    public function requestOnWork(ProjectWork $work, array $worker_ids, string $start_date, string $end_date, ?string $notes, User $actor): array
    {
        abort_unless($actor->can('hr_vacations.create'), 403);
        abort_unless(ProjectWork::query()->visibleTo($actor, 'hr_vacations', 'create')->whereKey($work->id)->exists(), 403);
        $errors = collect();
        $created = 0;
        foreach (array_unique(array_map('intval', $worker_ids)) as $worker_id) {
            $worker = Worker::query()->find($worker_id);
            if (! $worker) {
                $errors->push("Trabajador {$worker_id}: no existe.");

                continue;
            }

            try {
                DB::transaction(function () use ($worker, $work, $start_date, $end_date, $notes, $actor): void {
                    Worker::query()->lockForUpdate()->findOrFail($worker->id);
                    $this->assertAssignedForPeriod($worker, $work, $start_date, $end_date);
                    $this->assertPeriodAvailable($worker, $start_date, $end_date);
                    $vacation = $this->create($worker, $start_date, $end_date, $notes, $actor);
                    $this->audit($vacation, $actor, 'create', "solicitó vacaciones de {$this->name($worker)} en {$work->name}: {$this->period($vacation)}.");
                }, 3);
                $created++;
            } catch (DomainException $exception) {
                $errors->push("{$this->name($worker)}: {$exception->getMessage()}");
            }
        }

        return compact('created', 'errors');
    }

    public function register(Worker $worker, string $start_date, string $end_date, ?string $notes, User $actor): WorkerVacation
    {
        abort_unless($actor->can('hr_vacations.create') && $actor->hasFullAccessScope('hr_vacations', 'create'), 403);

        return DB::transaction(function () use ($worker, $start_date, $end_date, $notes, $actor): WorkerVacation {
            Worker::query()->lockForUpdate()->findOrFail($worker->id);
            $this->assertPeriodAvailable($worker, $start_date, $end_date);
            $vacation = $this->create($worker, $start_date, $end_date, $notes, $actor);
            $this->audit($vacation, $actor, 'create', "registró la solicitud de vacaciones de {$this->name($worker)}: {$this->period($vacation)}.");

            return $vacation;
        }, 3);
    }

    public function issue(WorkerVacation $vacation): ?string
    {
        if ($vacation->start_date->lt(today())) {
            return 'La fecha de inicio ya pasó; se rechaza o se vuelve a solicitar.';
        }

        $worker = $vacation->worker;
        $overlap = WorkerVacation::query()->where('worker_id', $worker->id)
            ->whereKeyNot($vacation->id)->whereIn('status', ['requested', 'approved'])
            ->whereDate('start_date', '<=', $vacation->end_date)
            ->whereDate('end_date', '>=', $vacation->start_date)->exists();
        if ($overlap) {
            return 'Se traslapa con otra solicitud o vacaciones aprobadas.';
        }
        if (WorkerAttendance::query()->where('worker_id', $worker->id)->whereNull('voided_at')
            ->whereBetween('date', [$vacation->start_date, $vacation->end_date])->exists()) {
            return 'Hay un día capturado dentro del periodo.';
        }
        if ($this->hasApprovedRest($worker, $vacation->start_date->toDateString(), $vacation->end_date->toDateString())) {
            return 'Hay un descanso aprobado dentro del periodo.';
        }

        return null;
    }

    public function resolve(WorkerVacation $vacation, string $action, ?string $resolution, User $actor): WorkerVacation
    {
        return DB::transaction(function () use ($vacation, $action, $resolution, $actor): WorkerVacation {
            Worker::query()->lockForUpdate()->findOrFail($vacation->worker_id);
            $vacation = WorkerVacation::query()->lockForUpdate()->findOrFail($vacation->id);
            if ($vacation->status !== 'requested') {
                throw new DomainException('Solo se pueden resolver solicitudes pendientes.');
            }
            if (! in_array($action, ['approved', 'rejected'], true)) {
                throw new DomainException('La resolución no es válida.');
            }
            if ($action === 'rejected' && blank($resolution)) {
                throw new DomainException('Indica el motivo del rechazo.');
            }
            if ($action === 'approved' && ($issue = $this->issue($vacation))) {
                throw new DomainException($issue);
            }

            $vacation->update([
                'status' => $action,
                'resolved_by_user_id' => $actor->id,
                'resolved_at' => now(),
                'resolution' => $action === 'rejected' ? trim((string) $resolution) : null,
            ]);
            $label = $action === 'approved' ? 'aprobó' : 'rechazó';
            $this->audit($vacation, $actor, 'update', "{$label} vacaciones de {$this->name($vacation->worker)}: {$this->period($vacation)}."
                .($action === 'rejected' ? ' Motivo: '.trim((string) $resolution).'.' : ''));

            return $vacation->fresh(['worker', 'requestedBy', 'resolvedBy']);
        }, 3);
    }

    public function cancel(WorkerVacation $vacation, string $resolution, User $actor): WorkerVacation
    {
        return DB::transaction(function () use ($vacation, $resolution, $actor): WorkerVacation {
            Worker::query()->lockForUpdate()->findOrFail($vacation->worker_id);
            $vacation = WorkerVacation::query()->lockForUpdate()->findOrFail($vacation->id);
            if ($vacation->status !== 'approved' || $vacation->start_date->lte(today())) {
                throw new DomainException('Solo se pueden cancelar vacaciones aprobadas que aún no empiezan.');
            }
            if (blank($resolution)) {
                throw new DomainException('Indica el motivo de la cancelación.');
            }

            $vacation->update([
                'status' => 'cancelled',
                'resolved_by_user_id' => $actor->id,
                'resolved_at' => now(),
                'resolution' => trim($resolution),
            ]);
            $this->audit($vacation, $actor, 'update', "canceló vacaciones de {$this->name($vacation->worker)}: {$this->period($vacation)}. Motivo: ".trim($resolution).'.');

            return $vacation->fresh(['worker', 'requestedBy', 'resolvedBy']);
        }, 3);
    }

    public function notifyRequesters(array $vacations, User $actor): void
    {
        foreach (collect($vacations)->groupBy('requested_by_user_id') as $user_id => $items) {
            if (! $user_id) {
                continue;
            }
            $messages = [];
            foreach ($items->groupBy('status') as $status => $group) {
                $label = $status === 'approved' ? 'aprobados' : 'rechazados';
                $entries = $group->map(fn (WorkerVacation $vacation): string => "{$this->name($vacation->worker)} ({$this->period($vacation)})"
                    .($status === 'rejected' && filled($vacation->resolution) ? ". Motivo: {$vacation->resolution}" : ''))
                    ->implode('; ');
                $messages[] = "Periodos de vacaciones {$label} (".$group->count()."): {$entries}.";
            }
            $this->notification->sendToRecipients([
                'type' => 'WorkerVacation',
                'action_by' => $actor->id,
                'model_action' => 'update',
                'model_id' => $items->first()->id,
                'data' => implode(' ', $messages),
            ], [(int) $user_id]);
        }
    }

    public function notices(User $user): array
    {
        $notices = [];
        if ($user->can('hr_vacations.authorize')) {
            $pending = WorkerVacation::query()->visibleTo($user, 'hr_vacations', 'authorize')->where('status', 'requested')->count();
            if ($pending > 0) {
                $notices[] = "{$pending} solicitud(es) de vacaciones por aprobar en la bandeja.";
            }
        }

        if ($user->can('hr_vacations.create')) {
            $resolved = WorkerVacation::query()->where('requested_by_user_id', $user->id)
                ->whereIn('status', ['approved', 'rejected'])->where('resolved_at', '>=', now()->subDays(2))
                ->with('worker')->latest('resolved_at')->get();
            foreach ($resolved->groupBy('status') as $status => $items) {
                $label = $status === 'approved' ? 'aprobados' : 'rechazados';
                $entries = $items->map(fn (WorkerVacation $vacation): string => "{$this->name($vacation->worker)} ({$this->period($vacation)})"
                    .($status === 'rejected' && filled($vacation->resolution) ? ". Motivo: {$vacation->resolution}" : ''))
                    ->implode('; ');
                $notices[] = "Periodos de vacaciones {$label} (".$items->count()."): {$entries}.";
            }
        }

        return $notices;
    }

    public function daysInYear(Worker $worker, ?int $year = null): array
    {
        $year ??= today()->year;
        $startOfYear = Carbon::create($year, 1, 1)->toDateString();
        $endOfYear = Carbon::create($year, 12, 31)->toDateString();
        $days = ['taken' => 0, 'scheduled' => 0, 'pending' => 0];
        $vacations = $worker->vacations()->whereIn('status', ['requested', 'approved'])
            ->whereDate('start_date', '<=', $endOfYear)->whereDate('end_date', '>=', $startOfYear)->get();

        foreach ($vacations as $vacation) {
            $start = $vacation->start_date->max(Carbon::parse($startOfYear));
            $end = $vacation->end_date->min(Carbon::parse($endOfYear));
            for ($day = $start->copy(); $day->lte($end); $day->addDay()) {
                $key = $vacation->status === 'requested'
                    ? 'pending'
                    : ($day->toDateString() <= today()->toDateString() ? 'taken' : 'scheduled');
                $days[$key]++;
            }
        }

        return $days;
    }

    private function create(Worker $worker, string $start_date, string $end_date, ?string $notes, User $actor): WorkerVacation
    {
        return WorkerVacation::create([
            'worker_id' => $worker->id,
            'start_date' => $start_date,
            'end_date' => $end_date,
            'total_days' => (int) Carbon::parse($start_date)->diffInDays(Carbon::parse($end_date)) + 1,
            'request_date' => today()->toDateString(),
            'status' => 'requested',
            'notes' => $notes,
            'requested_by_user_id' => $actor->id,
        ]);
    }

    private function assertAssignedForPeriod(Worker $worker, ProjectWork $work, string $start_date, string $end_date): void
    {
        if ($worker->status === 'terminated' || ! WorkerAssignment::query()->where('worker_id', $worker->id)
            ->where('project_work_id', $work->id)->where('status', 'active')
            ->whereDate('start_date', '<=', $start_date)
            ->where(fn (Builder $query) => $query->whereNull('end_date')->orWhereDate('end_date', '>=', $end_date))->exists()) {
            throw new DomainException('La persona no está asignada a esta Obra durante todo el periodo.');
        }
    }

    private function assertPeriodAvailable(Worker $worker, string $start_date, string $end_date): void
    {
        if (in_array($worker->status, ['terminated', 'merged'], true)) {
            throw new DomainException('No se pueden registrar vacaciones para una persona dada de baja.');
        }
        if ($start_date < today()->toDateString()) {
            throw new DomainException('Solo se registran vacaciones de hoy en adelante; los días pasados se corrigen con una solicitud de corrección.');
        }
        if ($end_date < $start_date) {
            throw new DomainException('La fecha de fin debe ser igual o posterior al inicio.');
        }
        if (WorkerVacation::query()->where('worker_id', $worker->id)->whereIn('status', ['requested', 'approved'])
            ->whereDate('start_date', '<=', $end_date)->whereDate('end_date', '>=', $start_date)->exists()) {
            throw new DomainException('Se traslapa con otra solicitud o vacaciones aprobadas.');
        }
        if (WorkerAttendance::query()->where('worker_id', $worker->id)->whereNull('voided_at')
            ->whereBetween('date', [$start_date, $end_date])->exists()) {
            throw new DomainException('Hay un día capturado dentro del periodo.');
        }
        if ($this->hasApprovedRest($worker, $start_date, $end_date)) {
            throw new DomainException('Hay un descanso aprobado dentro del periodo.');
        }
    }

    private function hasApprovedRest(Worker $worker, string $start_date, string $end_date): bool
    {
        return RestRequest::query()->where('worker_id', $worker->id)->where('status', 'approved')->get()
            ->flatMap(fn (RestRequest $request): Collection => collect($request->approved_dates ?? []))
            ->contains(fn (string $date): bool => $date >= $start_date && $date <= $end_date);
    }

    private function audit(WorkerVacation $vacation, User $actor, string $action, string $data): void
    {
        $this->notification->send([
            'type' => 'WorkerVacation',
            'action_by' => $actor->id,
            'model_action' => $action,
            'model_id' => $vacation->id,
            'data' => $data,
        ]);
    }

    private function name(Worker $worker): string
    {
        return trim("{$worker->first_name} {$worker->last_name}");
    }

    private function period(WorkerVacation $vacation): string
    {
        return $vacation->start_date->format('d/m/Y').' al '.$vacation->end_date->format('d/m/Y');
    }
}
