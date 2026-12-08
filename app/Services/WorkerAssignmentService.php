<?php

namespace App\Services;

use App\Models\PayrollPeriod;
use App\Models\ProjectWork;
use App\Models\User;
use App\Models\Worker;
use App\Models\WorkerAssignment;
use App\Models\WorkerAttendance;
use App\Models\WorkerGroupMember;
use App\Models\WorkerOvertime;
use App\Models\WorkerSupport;
use Carbon\Carbon;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class WorkerAssignmentService
{
    private const SOURCES = ['request', 'reassignment', 'retroactive', 'field_registration', 'office'];

    /** Falso mientras RH resuelve el propio aviso de salida: ese flujo registra su resultado. */
    private bool $sync_releases = true;

    public function __construct(
        private readonly NotificationService $notification,
        private readonly DailyAttendanceService $daily_attendance,
    ) {}

    public function assign(
        Worker $worker,
        int $projectWorkId,
        string $startDate,
        User $actor,
        string $source = 'request',
        bool $isProvisional = false,
    ): WorkerAssignment {
        return DB::transaction(function () use ($worker, $projectWorkId, $startDate, $actor, $source, $isProvisional) {
            $worker = Worker::query()->lockForUpdate()->findOrFail($worker->id);
            $this->ensureAssignable($worker);

            if ($this->currentAssignment($worker)) {
                throw new DomainException('El trabajador ya tiene una Obra asignada.');
            }

            $projectWork = ProjectWork::query()->findOrFail($projectWorkId);
            $start = Carbon::parse($startDate)->startOfDay();
            $this->assertStartDateAllowed($worker, $projectWorkId, $start);

            $assignment = $this->newAssignment($worker, $projectWork, $start, $actor, $source, null, $isProvisional);
            $this->activatePreRegisteredWorker($worker, $isProvisional);
            $this->syncWorkerProjectWork($worker);
            $reason = $source === 'field_registration' ? 'Alta en obra' : 'Asignación RH';
            $this->notify($assignment, $actor, 'create', 'Sin asignación', $this->workLabel($projectWork), $start, $reason, 'asignó a');

            return $assignment;
        });
    }

    public function reassign(
        WorkerAssignment $assignment,
        int $projectWorkId,
        string $startDate,
        User $actor,
        string $source = 'reassignment',
    ): WorkerAssignment {
        return DB::transaction(function () use ($assignment, $projectWorkId, $startDate, $actor, $source) {
            $worker = Worker::query()->lockForUpdate()->findOrFail($assignment->worker_id);
            $previous = WorkerAssignment::query()->lockForUpdate()->findOrFail($assignment->id);
            $current = $this->currentAssignment($worker);
            $this->ensureAssignable($worker);

            if ($previous->status !== 'active' || ! $current || $current->id !== $previous->id) {
                throw new DomainException('Solo se puede reasignar una asignación vigente.');
            }

            if ($previous->project_work_id === $projectWorkId) {
                throw new DomainException('Ya está asignado a esa Obra.');
            }

            $projectWork = ProjectWork::query()->findOrFail($projectWorkId);
            $start = Carbon::parse($startDate)->startOfDay();
            $this->assertStartDateAllowed($worker, $projectWorkId, $start);

            $before = $this->workLabel($previous->projectWork);
            $this->closePrevious($previous, $start, $source === 'request' ? 'Solicitud de personal' : 'Reasignación de RH');
            $newAssignment = $this->newAssignment(
                $worker,
                $projectWork,
                $start,
                $actor,
                $source,
                $previous,
                false,
            );
            $this->syncWorkerProjectWork($worker);
            $reason = $source === 'request' ? 'Solicitud de personal' : 'Reasignación de RH';
            $verb = $source === 'request' ? 'reasignó por solicitud a' : 'reasignó a';
            $this->notify($newAssignment, $actor, 'update', $before, $this->workLabel($projectWork), $start, $reason, $verb);

            return $newAssignment;
        });
    }

    public function assignForCorrection(Worker $worker, int $projectWorkId, string $startDate, User $actor): WorkerAssignment
    {
        return DB::transaction(function () use ($worker, $projectWorkId, $startDate, $actor): WorkerAssignment {
            $worker = Worker::query()->lockForUpdate()->findOrFail($worker->id);
            $this->ensureAssignable($worker);
            $start = Carbon::parse($startDate)->startOfDay();
            $current = $this->currentAssignment($worker);

            if ($current?->project_work_id === $projectWorkId && $current->start_date->lte($start)) {
                return $current;
            }
            if ($current && $start->lt($current->start_date)) {
                throw new DomainException('La retroactiva no puede iniciar antes de la asignación vigente.');
            }

            $projectWork = ProjectWork::query()->findOrFail($projectWorkId);
            $previous = $current ?? WorkerAssignment::query()->where('worker_id', $worker->id)
                ->where('project_work_id', '!=', $projectWorkId)->where('status', 'closed')
                ->whereDate('start_date', '<=', $start)
                ->where(fn (Builder $query) => $query->whereNull('end_date')->orWhereDate('end_date', '>=', $start))
                ->latest('start_date')->lockForUpdate()->first();
            $before = $previous ? $this->workLabel($previous->projectWork) : 'Sin asignación';
            if ($previous) {
                $this->closePrevious($previous, $start, 'Corrección retroactiva');
            }

            $assignment = $this->newAssignment($worker, $projectWork, $start, $actor, 'retroactive', $previous, false);
            $this->activatePreRegisteredWorker($worker, false);
            $this->syncWorkerProjectWork($worker);
            $this->notify($assignment, $actor, $previous ? 'update' : 'create', $before, $this->workLabel($projectWork), $start, 'Corrección retroactiva', 'reasignó a');

            return $assignment;
        }, 3);
    }

    public function closeForRelease(WorkerAssignment $assignment, Carbon $end_date, string $reason): void
    {
        DB::transaction(function () use ($assignment, $end_date, $reason): void {
            $worker = Worker::query()->lockForUpdate()->findOrFail($assignment->worker_id);
            $current = $this->currentAssignment($worker);

            if ($current?->id !== $assignment->id || $worker->status === 'terminated') {
                throw new DomainException('La asignación ya no está vigente.');
            }

            $current->update(['status' => 'closed', 'end_date' => $end_date, 'closed_reason' => $reason]);
            $this->syncWorkerProjectWork($worker);
        });
    }

    public function restoreAfterTermination(WorkerAssignment $assignment): void
    {
        DB::transaction(function () use ($assignment): void {
            $worker = Worker::query()->lockForUpdate()->findOrFail($assignment->worker_id);
            $assignment = WorkerAssignment::query()->lockForUpdate()->findOrFail($assignment->id);

            if ($assignment->status !== 'closed' || ! str_starts_with((string) $assignment->closed_reason, 'Baja (')) {
                throw new DomainException('La asignación no fue cerrada por una baja.');
            }
            if ($this->currentAssignment($worker)) {
                throw new DomainException('El trabajador ya tiene otra asignación vigente.');
            }

            $assignment->update([
                'status' => 'active',
                'end_date' => null,
                'closed_reason' => null,
            ]);
            $this->syncWorkerProjectWork($worker);
        });
    }

    public function void(WorkerAssignment $assignment, string $reason, User $actor): void
    {
        DB::transaction(function () use ($assignment, $reason, $actor): void {
            $worker = Worker::query()->lockForUpdate()->findOrFail($assignment->worker_id);
            $assignment = WorkerAssignment::query()->lockForUpdate()->findOrFail($assignment->id);

            if (! in_array($assignment->status, ['active', 'closed'], true)) {
                throw new DomainException('La asignación ya está anulada.');
            }
            if ($assignment->status === 'active' && $this->currentAssignment($worker)?->id !== $assignment->id) {
                throw new DomainException('La asignación vigente del trabajador cambió. Actualiza la bandeja e inténtalo de nuevo.');
            }

            $this->voidCapturedRecords($assignment, $reason, $actor);
            $before = $this->workLabel($assignment->projectWork);
            $assignment->update([
                'status' => 'voided',
                'voided_by_user_id' => $actor->id,
                'voided_at' => now(),
                'void_reason' => $reason,
            ]);

            if (! $this->currentAssignment($worker) && $assignment->replaced_assignment_id) {
                $replaced = WorkerAssignment::query()
                    ->lockForUpdate()
                    ->find($assignment->replaced_assignment_id);

                if ($replaced && $replaced->status === 'closed') {
                    $replaced->update([
                        'status' => 'active',
                        'end_date' => null,
                        'closed_reason' => null,
                    ]);
                }
            }

            $this->syncWorkerProjectWork($worker);
            $after = $this->currentAssignment($worker);
            $this->notify(
                $assignment,
                $actor,
                'update',
                $before,
                $after ? $this->workLabel($after->projectWork) : 'Sin asignación',
                $after?->start_date ?? $assignment->start_date,
                $reason,
                'anuló la asignación de',
            );
            app(PayrollAdjustmentService::class)->autoAdjust(
                $worker->id, $assignment->start_date->toDateString(),
                $assignment->end_date?->toDateString() ?? today()->toDateString(), $reason, $actor,
            );
        }, 3);
    }

    public function addToOffice(Worker $worker, User $actor): WorkerAssignment
    {
        return DB::transaction(function () use ($worker, $actor) {
            $worker = Worker::query()->lockForUpdate()->findOrFail($worker->id);
            $this->ensureAssignable($worker);
            $office = ProjectWork::query()->where('is_office', true)->orderBy('id')->firstOrFail();
            $previous = $this->currentAssignment($worker);

            if ($previous?->project_work_id === $office->id) {
                throw new DomainException('El trabajador ya está asignado a Oficina.');
            }

            $start = today()->startOfDay();
            $this->assertStartDateAllowed($worker, $office->id, $start);
            $before = $previous ? $this->workLabel($previous->projectWork) : 'Sin asignación';

            if ($previous) {
                $this->closePrevious($previous, $start, 'Reasignación a Oficina');
            }

            $assignment = $this->newAssignment($worker, $office, $start, $actor, 'office', $previous, false);
            $this->activatePreRegisteredWorker($worker, false);
            $this->syncWorkerProjectWork($worker);
            $this->notify($assignment, $actor, $previous ? 'update' : 'create', $before, $this->workLabel($office), $start, 'Incorporación a Oficina', 'asignó a');

            return $assignment;
        });
    }

    public function removeFromOffice(Worker $worker, User $actor): void
    {
        DB::transaction(function () use ($worker, $actor): void {
            $worker = Worker::query()->lockForUpdate()->findOrFail($worker->id);
            $assignment = $this->currentAssignment($worker);

            if (! $assignment || ! $assignment->projectWork->is_office) {
                throw new DomainException('El trabajador no tiene una asignación vigente en Oficina.');
            }

            $before = $this->workLabel($assignment->projectWork);
            $end = today()->startOfDay();

            if ($end->lt($assignment->start_date)) {
                $end = $assignment->start_date->copy();
            }

            $assignment->update([
                'status' => 'closed',
                'end_date' => $end,
                'closed_reason' => 'Salida de Oficina',
            ]);
            $this->syncWorkerProjectWork($worker);
            $this->notify($assignment, $actor, 'update', $before, 'Sin asignación', $end, 'Salida de Oficina', 'retiró de Oficina a');
        });
    }

    public function minStartDate(Worker $worker, int $projectWorkId): Carbon
    {
        $today = today();
        $periodStart = PayrollPeriod::query()
            ->where('status', 'open')
            ->whereDate('start_date', '<=', $today)
            ->whereDate('end_date', '>=', $today)
            ->orderByDesc('start_date')
            ->value('start_date');

        $minimum = $periodStart
            ? Carbon::parse($periodStart)->startOfDay()
            : $today->copy()->startOfWeek(Carbon::FRIDAY)->startOfDay();

        $attendanceQuery = WorkerAttendance::query()->where('worker_id', $worker->id);

        if (Schema::hasColumn('worker_attendances', 'voided_at')) {
            $attendanceQuery->whereNull('voided_at');
        }

        if (Schema::hasColumn('worker_attendances', 'project_work_id')) {
            $attendanceQuery->whereNotNull('project_work_id')->where('project_work_id', '!=', $projectWorkId);
        } else {
            $attendanceQuery->whereHas('workerGroup', fn (Builder $group) => $group->where('project_work_id', '!=', $projectWorkId));
        }

        $lastCapturedDate = $attendanceQuery->max('date');

        if ($lastCapturedDate) {
            $afterLastCapture = Carbon::parse($lastCapturedDate)->addDay()->startOfDay();
            if ($afterLastCapture->gt($minimum)) {
                $minimum = $afterLastCapture;
            }
        }

        return $minimum;
    }

    public function capturedDays(WorkerAssignment $assignment): int
    {
        if (! Schema::hasColumn('worker_attendances', 'project_work_id')
            || ! Schema::hasColumn('worker_attendances', 'voided_at')) {
            return 0;
        }

        $query = WorkerAttendance::query()
            ->where('worker_id', $assignment->worker_id)
            ->where('project_work_id', $assignment->project_work_id)
            ->whereDate('date', '>=', $assignment->start_date)
            ->when($assignment->end_date, fn (Builder $attendance) => $attendance->whereDate('date', '<=', $assignment->end_date));
        $query->whereNull('voided_at');

        return $query->distinct('date')->count('date');
    }

    private function newAssignment(
        Worker $worker,
        ProjectWork $projectWork,
        Carbon $startDate,
        User $actor,
        string $source,
        ?WorkerAssignment $replacedAssignment,
        bool $isProvisional,
    ): WorkerAssignment {
        if (! in_array($source, self::SOURCES, true)) {
            throw new DomainException('El origen de la asignación no es válido.');
        }

        $workerGroupId = WorkerGroupMember::query()
            ->where('worker_group_members.worker_id', $worker->id)
            ->whereDate('worker_group_members.joined_at', '<=', $startDate)
            ->where(fn (Builder $query) => $query->whereNull('worker_group_members.left_at')
                ->orWhereDate('worker_group_members.left_at', '>', $startDate))
            ->orderByDesc('worker_group_members.joined_at')
            ->value('worker_group_members.worker_group_id');

        $assignment = WorkerAssignment::create([
            'worker_id' => $worker->id,
            'project_work_id' => $projectWork->id,
            'worker_group_id' => $workerGroupId,
            'start_date' => $startDate,
            'status' => 'active',
            'is_provisional' => $isProvisional,
            'source' => $source,
            'replaced_assignment_id' => $replacedAssignment?->id,
            'approved_by_user_id' => $actor->id,
            'approved_at' => now(),
        ]);
        $this->daily_attendance->grantForAssignment($projectWork, $worker, $startDate);

        return $assignment;
    }

    public function withoutReleaseSync(callable $callback): mixed
    {
        $this->sync_releases = false;
        try {
            return $callback();
        } finally {
            $this->sync_releases = true;
        }
    }

    private function closePrevious(WorkerAssignment $assignment, Carbon $newStartDate, string $reason): void
    {
        $endDate = $newStartDate->copy()->subDay();

        if ($endDate->lt($assignment->start_date)) {
            $endDate = $assignment->start_date->copy();
        }

        $assignment->update([
            'status' => 'closed',
            'end_date' => $endDate,
            'closed_reason' => $reason,
        ]);

        if (! $this->sync_releases) {
            return;
        }
        // Un aviso de salida pendiente de esa asignación queda resuelto: la persona ya se movió por otra vía.
        $releases = \App\Models\WorkerReleaseRequest::query()->where('worker_assignment_id', $assignment->id)
            ->where('status', 'pending')->with('worker')->lockForUpdate()->get();
        foreach ($releases as $release) {
            $release->update([
                'status' => 'moved', 'resolution' => "Ya se movió por otra vía ({$reason})",
                'resolved_by_user_id' => auth()->id(), 'resolved_at' => now(),
            ]);
        }
        foreach ($releases->groupBy('requested_by_user_id') as $requester_id => $group) {
            $this->notification->sendToRecipients([
                'type' => 'WorkerReleaseRequest', 'action_by' => auth()->id(), 'model_action' => 'update',
                'model_id' => $group->first()->id, 'data' => WorkerReleaseRequestService::resultSummary($group),
            ], [(int) $requester_id]);
        }
    }

    private function assertStartDateAllowed(Worker $worker, int $projectWorkId, Carbon $startDate): void
    {
        $minimum = $this->minStartDate($worker, $projectWorkId);

        if ($startDate->lt($minimum)) {
            throw new DomainException(sprintf(
                'La fecha no puede ser anterior al %s (semana activa y días ya capturados en otra Obra).',
                $minimum->format('d/m'),
            ));
        }
    }

    private function ensureAssignable(Worker $worker): void
    {
        if (! in_array($worker->status, ['active', 'pre_registered'], true)) {
            throw new DomainException('Solo se puede asignar a trabajadores activos o en pre-registro.');
        }
    }

    private function activatePreRegisteredWorker(Worker $worker, bool $isProvisional): void
    {
        if ($worker->status === 'pre_registered' && ! $isProvisional) {
            $worker->update(['status' => 'active']);
        }
    }

    private function currentAssignment(Worker $worker): ?WorkerAssignment
    {
        return WorkerAssignment::query()
            ->where('worker_id', $worker->id)
            ->where('status', 'active')
            ->whereNull('end_date')
            ->with('projectWork.project')
            ->first();
    }

    private function syncWorkerProjectWork(Worker $worker): void
    {
        $projectWorkId = $this->currentAssignment($worker)?->project_work_id;
        $worker->update(['project_work_id' => $projectWorkId]);
    }

    private function voidCapturedRecords(WorkerAssignment $assignment, string $reason, User $actor): void
    {
        if (Schema::hasColumn('worker_attendances', 'project_work_id')
            && Schema::hasColumn('worker_attendances', 'voided_at')) {
            $attendance = WorkerAttendance::query()
                ->where('worker_id', $assignment->worker_id)
                ->where('project_work_id', $assignment->project_work_id)
                ->whereDate('date', '>=', $assignment->start_date)
                ->when($assignment->end_date, fn (Builder $query) => $query->whereDate('date', '<=', $assignment->end_date))
                ->whereNull('voided_at');
            if (Schema::hasTable('worker_supports')) {
                $supports = WorkerSupport::query()->where('worker_id', $assignment->worker_id)
                    ->where('from_project_work_id', $assignment->project_work_id)->whereIn('date', (clone $attendance)->select('date'));
                $this->daily_attendance->removeSupports($supports, $actor, "Asignación anulada: {$reason}");
            }
            $updates = ['voided_at' => now()];
            if (Schema::hasColumn('worker_attendances', 'voided_by_user_id')) {
                $updates['voided_by_user_id'] = $actor->id;
            }
            if (Schema::hasColumn('worker_attendances', 'void_reason')) {
                $updates['void_reason'] = $reason;
            }
            $attendance->update($updates);
        }

        if (Schema::hasTable('worker_overtimes')) {
            if (! Schema::hasColumn('worker_overtimes', 'voided_at')
                || ! Schema::hasColumn('worker_overtimes', 'voided_by_user_id')) {
                throw new DomainException('La tabla de horas extra no tiene los campos necesarios para anular sus registros.');
            }

            $overtimes = WorkerOvertime::query()->active()
                ->where('worker_id', $assignment->worker_id)
                ->where('project_work_id', $assignment->project_work_id)
                ->whereDate('date', '>=', $assignment->start_date)
                ->when($assignment->end_date, fn ($query) => $query->whereDate('date', '<=', $assignment->end_date))
                ->get();
            $voided_at = now();
            foreach ($overtimes as $overtime) {
                $overtime->update(['voided_at' => $voided_at, 'voided_by_user_id' => $actor->id]);
                $this->notification->send([
                    'type' => 'WorkerOvertime', 'action_by' => $actor->id, 'model_action' => 'update', 'model_id' => $overtime->id,
                    'data' => "anuló las HE del {$overtime->date->format('d/m/Y')} por asignación anulada. Motivo: {$reason}",
                ]);
            }
        }
    }

    private function workLabel(ProjectWork $projectWork): string
    {
        $projectWork->loadMissing('project');

        return "{$projectWork->project?->name} / {$projectWork->name}";
    }

    private function notify(
        WorkerAssignment $assignment,
        User $actor,
        string $action,
        string $before,
        string $after,
        Carbon $date,
        string $reason,
        string $verb,
    ): void {
        $this->notification->send([
            'type' => 'WorkerAssignment',
            'action_by' => $actor->id,
            'model_action' => $action,
            'model_id' => $assignment->id,
            'data' => sprintf(
                '%s %s: %s → %s desde %s. Motivo: %s.',
                $verb,
                trim("{$assignment->worker->first_name} {$assignment->worker->last_name}"),
                $before,
                $after,
                $date->format('d/m'),
                $reason,
            ),
        ]);
    }
}
