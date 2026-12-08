<?php

namespace App\Services;

use App\Models\AttendanceCorrection;
use App\Models\AttendanceDayRelease;
use App\Models\AttendanceUnlock;
use App\Models\ProjectWork;
use App\Models\RestRequest;
use App\Models\User;
use App\Models\Worker;
use App\Models\WorkerAssignment;
use App\Models\WorkerAttendance;
use App\Models\WorkerSupport;
use App\Models\WorkerVacation;
use Carbon\Carbon;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class AttendanceCorrectionService
{
    public function __construct(
        private readonly DailyAttendanceService $attendance,
        private readonly WorkerAssignmentService $assignments,
        private readonly NotificationService $notification,
    ) {}

    public function request(
        Worker $worker,
        ProjectWork $work,
        string $type,
        array $dates,
        string $newIncident,
        string $reason,
        User $actor,
    ): AttendanceCorrection {
        abort_unless($actor->can('hr_corrections.create'), 403);
        abort_unless(ProjectWork::query()->visibleTo($actor, 'hr_corrections', 'create')->whereKey($work->id)->exists(), 403);

        return DB::transaction(function () use ($worker, $work, $type, $dates, $newIncident, $reason, $actor): AttendanceCorrection {
            $worker = Worker::query()->lockForUpdate()->findOrFail($worker->id);
            $dates = collect($dates)->unique()->sort()->values()->all();
            if (! in_array($type, ['change', 'retro'], true) || $dates === []) {
                throw new DomainException('El tipo de corrección o las fechas no son válidos.');
            }
            if ($type === 'retro' && ! in_array($worker->status, ['active', 'pre_registered'], true)) {
                throw new DomainException('Solo se puede solicitar una retroactiva para un trabajador activo o en pre-registro.');
            }
            if ($type === 'change' && count($dates) !== 1) {
                throw new DomainException('Una corrección de captura debe corresponder a un solo día.');
            }
            if (! isset(WorkerAttendance::INCIDENTS[$newIncident])) {
                throw new DomainException('Selecciona una incidencia válida.');
            }

            foreach ($dates as $date) {
                if (! Carbon::hasFormat($date, 'Y-m-d') || $date > today()->toDateString()) {
                    throw new DomainException('Las fechas deben ser válidas y no pueden ser futuras.');
                }
                if ($type === 'retro' && $date >= today()->toDateString()) {
                    throw new DomainException('Una captura retroactiva debe ser de un día anterior a hoy.');
                }
                if ($this->hasPending($worker->id, $date)) {
                    throw new DomainException('Ya hay una corrección pendiente para esa persona y fecha.');
                }
                if (! $this->incidentAllowed($worker, $date, $newIncident)) {
                    throw new DomainException('La incidencia no está permitida para esta persona en la fecha seleccionada.');
                }

                if ($type === 'change') {
                    if (! $this->assignedTo($worker->id, $work->id, $date)) {
                        throw new DomainException('La persona no estaba asignada a esta Obra en esa fecha.');
                    }
                    $existing = WorkerAttendance::query()->where('worker_id', $worker->id)->whereDate('date', $date)->first();
                    if (! $this->isClosed($work, $date)
                        && ! ($existing && ! $existing->voided_at && $existing->project_work_id !== $work->id)
                        && ! $this->hasRejectedRest($worker->id, $date)) {
                        throw new DomainException('Solo se pueden solicitar correcciones de días cerrados o bloqueados.');
                    }
                } else {
                    if ($this->assignedTo($worker->id, $work->id, $date)) {
                        throw new DomainException('La persona sí estaba asignada a esta Obra en una de las fechas seleccionadas.');
                    }
                    $existing = WorkerAttendance::query()->where('worker_id', $worker->id)->whereDate('date', $date)
                        ->where('project_work_id', $work->id)->whereNull('voided_at')->exists();
                    if ($existing) {
                        throw new DomainException('Ya existe una captura activa de esta persona en la Obra y fecha seleccionadas.');
                    }
                }
            }

            $current = $type === 'change'
                ? WorkerAttendance::query()->where('worker_id', $worker->id)->whereDate('date', $dates[0])->whereNull('voided_at')->first()
                : null;
            $correction = AttendanceCorrection::create([
                'type' => $type,
                'worker_id' => $worker->id,
                'project_work_id' => $work->id,
                'dates' => $dates,
                'current_incident' => $current?->incident,
                'new_incident' => $newIncident,
                'reason' => trim($reason),
                'requested_by_user_id' => $actor->id,
                'status' => 'pending',
            ]);
            $this->audit(
                $correction,
                $actor,
                'create',
                "Corrección de {$this->workerName($worker)} en {$work->name}, ".$this->formatDates($dates).': '
                    .$this->incidentLabel($current?->incident).' → '.$this->incidentLabel($newIncident).' (pendiente) · Motivo: '.trim($reason),
            );

            return $correction;
        }, 3);
    }

    public function requestForFieldRegistration(
        Worker $worker,
        ProjectWork $work,
        array $dates,
        User $actor,
    ): AttendanceCorrection {
        return DB::transaction(function () use ($worker, $work, $dates, $actor): AttendanceCorrection {
            $worker = Worker::query()->lockForUpdate()->findOrFail($worker->id);
            $dates = collect($dates)->unique()->sort()->values()->all();
            if ($dates === [] || ! in_array($worker->status, ['active', 'pre_registered'], true)) {
                throw new DomainException('No se puede crear la corrección retroactiva del alta.');
            }

            foreach ($dates as $date) {
                if (! Carbon::hasFormat($date, 'Y-m-d') || $date >= today()->toDateString()
                    || ! $this->assignedTo($worker->id, $work->id, $date)
                    || $this->hasPending($worker->id, $date)) {
                    throw new DomainException('No se pudo crear la corrección retroactiva para los días del alta.');
                }
            }

            $correction = AttendanceCorrection::create([
                'type' => 'retro',
                'worker_id' => $worker->id,
                'project_work_id' => $work->id,
                'dates' => $dates,
                'new_incident' => 'attendance',
                'reason' => 'Alta en obra',
                'requested_by_user_id' => $actor->id,
                'status' => 'pending',
            ]);
            $this->audit(
                $correction,
                $actor,
                'create',
                "Corrección retroactiva de {$this->workerName($worker)} en {$work->name}, ".$this->formatDates($dates)
                    .': Sin captura → Asistencia (pendiente) · Motivo: Alta en obra',
            );

            return $correction;
        }, 3);
    }

    /**
     * @return list<AttendanceCorrection>
     */
    public function rejectPendingForFieldRegistration(Worker $worker, string $reason, User $actor): array
    {
        return DB::transaction(function () use ($worker, $reason, $actor): array {
            $corrections = AttendanceCorrection::query()->pending()
                ->where('worker_id', $worker->id)->lockForUpdate()->get();
            $resolved = [];
            foreach ($corrections as $correction) {
                $correction->update([
                    'status' => 'rejected',
                    'resolved_by_user_id' => $actor->id,
                    'resolved_at' => now(),
                    'resolution' => "Alta en obra rechazada: {$reason}",
                ]);
                $this->audit(
                    $correction,
                    $actor,
                    'update',
                    "Corrección de {$this->workerName($worker)}: Pendiente → Rechazada · Motivo: rechazo del alta en obra · Resolución RH: {$reason}",
                );
                $resolved[] = $correction->fresh(['worker', 'projectWork', 'requestedBy', 'resolvedBy']);
            }

            if ($resolved !== []) {
                $this->notifyRequesters($resolved, $actor);
            }

            return $resolved;
        }, 3);
    }

    public function resolve(AttendanceCorrection $correction, string $action, string $resolution, User $actor): AttendanceCorrection
    {
        abort_unless($actor->can('hr_corrections.authorize'), 403);
        abort_unless($correction->isVisibleTo($actor, 'hr_corrections', 'authorize'), 404);

        return DB::transaction(function () use ($correction, $action, $resolution, $actor): AttendanceCorrection {
            Worker::query()->lockForUpdate()->findOrFail($correction->worker_id);
            $correction = AttendanceCorrection::query()->lockForUpdate()->findOrFail($correction->id);
            if ($correction->status !== 'pending') {
                throw new DomainException('La corrección ya fue resuelta.');
            }
            if (! in_array($action, ['approved', 'rejected'], true) || blank($resolution)) {
                throw new DomainException('Selecciona una resolución e indica el motivo de RH.');
            }

            if ($action === 'approved') {
                $this->applyCorrection($correction, $actor, $resolution);
            }

            $correction->update([
                'status' => $action,
                'resolved_by_user_id' => $actor->id,
                'resolved_at' => now(),
                'resolution' => trim($resolution),
            ]);
            if ($action === 'approved' && $correction->dates) {
                app(PayrollAdjustmentService::class)->autoAdjust(
                    $correction->worker_id, min($correction->dates), max($correction->dates), $resolution, $actor, $correction->dates,
                );
            }
            $this->audit(
                $correction,
                $actor,
                'update',
                "Corrección de {$this->workerName($correction->worker)} en {$correction->projectWork->name}, "
                    .$this->formatDates($correction->dates ?? []).': '
                    .$this->incidentLabel($correction->current_incident).' → '
                    .$this->incidentLabel($action === 'approved' ? $correction->new_incident : $correction->current_incident)
                    ." · Estado: Pendiente → ".($action === 'approved' ? 'Aprobada' : 'Rechazada')
                    ." · Motivo: {$correction->reason} · Resolución RH: {$resolution}",
            );

            return $correction->fresh(['worker', 'projectWork', 'requestedBy', 'resolvedBy']);
        }, 3);
    }

    /**
     * @param  list<AttendanceCorrection>  $corrections
     */
    public function notifyRequesters(array $corrections, User $actor): void
    {
        foreach (collect($corrections)->groupBy('requested_by_user_id') as $user_id => $items) {
            $messages = [];
            foreach ($items->groupBy('status') as $status => $group) {
                $label = $status === 'approved' ? 'aprobada' : 'rechazada';
                $messages[] = $group->map(fn (AttendanceCorrection $correction): string => "Corrección {$label}: "
                    ."{$this->workerName($correction->worker)} ".$this->formatShortDates($correction->dates ?? [])
                    .($status === 'rejected' ? ". Motivo de RH: {$correction->resolution}." : '.'))
                    ->implode(' ');
            }
            $this->notification->sendToRecipients([
                'type' => 'AttendanceCorrection',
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
        if ($user->can('hr_corrections.authorize')) {
            $pending = AttendanceCorrection::query()->visibleTo($user, 'hr_corrections', 'authorize')->pending()->count();
            if ($pending > 0) {
                $notices[] = "{$pending} corrección(es) de asistencia por resolver en la bandeja.";
            }
        }
        if ($user->can('hr_corrections.create')) {
            $recent = AttendanceCorrection::query()->where('requested_by_user_id', $user->id)
                ->whereIn('status', ['approved', 'rejected'])->where('resolved_at', '>=', now()->subDays(2))
                ->with('worker')->latest('resolved_at')->get();
            foreach ($recent as $correction) {
                $label = $correction->status === 'approved' ? 'aprobada' : 'rechazada';
                $notice = "Corrección {$label}: {$this->workerName($correction->worker)} ".$this->formatShortDates($correction->dates ?? []);
                $notices[] = $correction->status === 'rejected' && filled($correction->resolution)
                    ? "{$notice}. Motivo de RH: {$correction->resolution}."
                    : "{$notice}.";
            }
        }

        return $notices;
    }

    public function hasPending(int $workerId, string $date): bool
    {
        return AttendanceCorrection::query()->pending()->where('worker_id', $workerId)->whereJsonContains('dates', $date)->exists();
    }

    private function applyCorrection(AttendanceCorrection $correction, User $actor, string $resolution): void
    {
        $dates = $correction->dates ?? [];
        if ($correction->type === 'retro') {
            $firstDate = $dates[0];
            if (! $this->assignedTo($correction->worker_id, $correction->project_work_id, $firstDate)) {
                $this->assignments->assignForCorrection(
                    $correction->worker,
                    $correction->project_work_id,
                    $firstDate,
                    $actor,
                );
            }
        }

        $work = $correction->projectWork;
        foreach ($dates as $date) {
            if ($correction->type === 'retro' && ! $this->assignedTo($correction->worker_id, $work->id, $date)) {
                throw new DomainException('No existe una asignación vigente para la persona en una de las fechas.');
            }

            $worker = $correction->worker;
            $day = Carbon::parse($date);
            $attendance = WorkerAttendance::query()->where('worker_id', $worker->id)->whereDate('date', $date)->lockForUpdate()->first();
            $wasWorked = $attendance && ! $attendance->voided_at
                && (WorkerAttendance::INCIDENTS[$attendance->incident]['counts_as_worked'] ?? false);
            $beforeIncident = $attendance && ! $attendance->voided_at ? $attendance->incident : null;
            $isChange = $attendance !== null;
            $groupId = WorkerAssignment::query()->where('worker_id', $worker->id)->where('project_work_id', $work->id)
                ->where('status', '!=', 'voided')->whereDate('start_date', '<=', $date)
                ->where(fn (Builder $query) => $query->whereNull('end_date')->orWhereDate('end_date', '>=', $date))
                ->latest('start_date')->value('worker_group_id');
            $attendance ??= new WorkerAttendance([
                'worker_id' => $worker->id,
                'date' => $date,
                'week_number' => $day->isoWeek(),
                'year' => $day->isoWeekYear(),
            ]);
            $reason = "Solicitada por {$correction->requestedBy->name}: {$correction->reason}. Aprobó RH: {$resolution}";
            if ($isChange) {
                $attendance->fill([
                    'changed_by_user_id' => $actor->id,
                    'changed_at' => now(),
                    'change_reason' => $reason,
                ]);
            } else {
                $attendance->fill([
                    'captured_by_user_id' => $actor->id,
                    'captured_at' => now(),
                    'change_reason' => $reason,
                ]);
            }
            $attendance->fill([
                'worker_group_id' => $groupId,
                'incident' => $correction->new_incident,
                'project_work_id' => $work->id,
                'source' => 'correction',
                'voided_at' => null,
                'voided_by_user_id' => null,
                'void_reason' => null,
            ])->save();

            if ($wasWorked && ! (WorkerAttendance::INCIDENTS[$correction->new_incident]['counts_as_worked'] ?? false)) {
                $this->attendance->removeSupports(
                    WorkerSupport::query()->where('worker_id', $worker->id)->whereDate('date', $date),
                    $actor,
                    "Incidencia corregida a {$correction->new_incident}",
                );
            }

            $this->audit(
                $attendance,
                $actor,
                $isChange ? 'update' : 'create',
                "Incidencia de {$this->workerName($worker)} en {$work->name}, {$day->format('d/m/Y')}: "
                    .$this->incidentLabel($beforeIncident).' → '.$this->incidentLabel($correction->new_incident)
                    ." · Motivo: {$correction->reason} · Resolución RH: {$resolution}",
            );
        }
    }

    private function incidentAllowed(Worker $worker, string $date, string $incident): bool
    {
        $hasRest = RestRequest::query()->where('worker_id', $worker->id)->where('status', 'approved')
            ->whereJsonContains('approved_dates', $date)->exists();
        if ($hasRest) {
            return in_array($incident, ['rest', 'rest_worked'], true);
        }
        $hasVacation = WorkerVacation::query()->where('worker_id', $worker->id)->where('status', 'approved')
            ->whereDate('start_date', '<=', $date)->whereDate('end_date', '>=', $date)->exists();
        if ($hasVacation) {
            return in_array($incident, ['vacation', 'vacation_worked'], true);
        }
        if ($this->hasRejectedRest($worker->id, $date)) {
            return $incident === 'absence';
        }
        return in_array($incident, DailyAttendanceService::NORMAL_INCIDENTS, true);
    }

    private function hasRejectedRest(int $workerId, string $date): bool
    {
        return RestRequest::query()->where('worker_id', $workerId)->where('status', 'rejected')
            ->whereJsonContains('rejected_dates', $date)->exists();
    }

    private function assignedTo(int $workerId, int $workId, string $date): bool
    {
        return WorkerAssignment::query()->where('worker_id', $workerId)->where('project_work_id', $workId)
            ->where('status', '!=', 'voided')->whereDate('start_date', '<=', $date)
            ->where(fn (Builder $query) => $query->whereNull('end_date')->orWhereDate('end_date', '>=', $date))
            ->exists();
    }

    private function isClosed(ProjectWork $work, string $date): bool
    {
        $release = AttendanceDayRelease::query()->where('project_work_id', $work->id)->whereDate('date', $date)->first();
        $unlock = AttendanceUnlock::query()->active()->where('project_work_id', $work->id)->whereDate('date', $date)->latest('id')->first();

        return ! $this->attendance->isEditable($date, $release, $unlock);
    }

    private function formatDates(array $dates): string
    {
        return collect($dates)->map(fn (string $date): string => Carbon::parse($date)->format('d/m/Y'))->implode(', ');
    }

    private function formatShortDates(array $dates): string
    {
        return collect($dates)->map(fn (string $date): string => Carbon::parse($date)->format('d/m'))->implode(', ');
    }

    private function workerName(Worker $worker): string
    {
        return trim("{$worker->first_name} {$worker->last_name}");
    }

    private function incidentLabel(?string $incident): string
    {
        return $incident === null
            ? 'Sin captura'
            : (WorkerAttendance::INCIDENTS[$incident]['label'] ?? $incident);
    }

    private function audit(AttendanceCorrection|WorkerAttendance $model, User $actor, string $action, string $data): void
    {
        $this->notification->send([
            'type' => class_basename($model),
            'action_by' => $actor->id,
            'model_action' => $action,
            'model_id' => $model->id,
            'data' => $data,
        ]);
    }
}
