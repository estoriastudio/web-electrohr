<?php

namespace App\Services;

use App\Models\AttendanceBulkCapture;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceDayRelease;
use App\Models\AttendanceUnlock;
use App\Models\Incentive;
use App\Models\PayrollPeriod;
use App\Models\RestRequest;
use App\Models\ProjectWork;
use App\Models\User;
use App\Models\Worker;
use App\Models\WorkerAssignment;
use App\Models\WorkerAttendance;
use App\Models\WorkerSupport;
use App\Models\WorkerVacation;
use Carbon\Carbon;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;

class DailyAttendanceService
{
    public const NORMAL_INCIDENTS = ['attendance', 'absence', 'sick_leave', 'day_off_a', 'day_off_b', 'day_off_c'];

    public const RATES = ['A', 'B', 'C', 'D', 'NA'];

    public function __construct(private readonly NotificationService $notification) {}

    public function works(User $actor, string $action = 'view'): Builder
    {
        $works = ProjectWork::query()->visibleTo($actor, 'hr_attendances', $action);

        if ($actor->hasFullAccessScope('hr_attendances', $action)) {
            return $works;
        }

        $is_manager = $actor->hasRole(app(AccessMatrix::class)->roleName('GER'));

        return $works->where('is_office', false)->where(fn (Builder $query) => $query
            ->whereHas('captureSupervisors', fn (Builder $users) => $users->whereKey($actor->id))
            ->when($is_manager, fn (Builder $query) => $query
                ->orWhereHas('project', fn (Builder $projects) => $projects->where('manager_user_id', $actor->id))));
    }

    public function roster(ProjectWork $work, string $date): Builder
    {
        return Worker::query()->whereHas('assignments', fn ($query) => $query
            ->where('project_work_id', $work->id)->where('status', '!=', 'voided')
            ->where('start_date', '<=', $date)
            ->where(fn ($query) => $query->whereNull('end_date')->orWhere('end_date', '>=', $date)));
    }

    public function groupsOn(Builder|BelongsToMany $groups, string $date): Builder|BelongsToMany
    {
        return $groups->whereDate('worker_group_members.joined_at', '<=', $date)
            ->where(fn ($query) => $query->whereNull('worker_group_members.left_at')->orWhereDate('worker_group_members.left_at', '>', $date));
    }

    public function period(string $date): ?PayrollPeriod
    {
        return PayrollPeriod::query()->where('start_date', '<=', $date)->where('end_date', '>=', $date)
            ->latest('start_date')->first();
    }

    public function incentiveDay(string $date): bool
    {
        return $this->isLastPaidDate($date, $this->period($date));
    }

    private function isLastPaidDate(string $date, ?PayrollPeriod $period): bool
    {
        return $period?->early_cutoff_date !== null
            ? $period->early_cutoff_date->isSameDay($date)
            : Carbon::parse($date)->isThursday();
    }

    public function releases(ProjectWork $work, string $date): Builder
    {
        return AttendanceDayRelease::query()->where('project_work_id', $work->id)->where('date', $date);
    }

    public function unlocks(ProjectWork $work, string $date): Builder
    {
        return AttendanceUnlock::query()->where('project_work_id', $work->id)->where('date', $date);
    }

    public function isEditable(string $date, ?AttendanceDayRelease $release, ?AttendanceUnlock $unlock): bool
    {
        $today = today()->toDateString();

        return $date <= $today && ! $this->isAuthorized($date)
            && ($date === $today ? ($release === null || $unlock !== null) : $unlock !== null);
    }

    public function canCapture(User $actor, ProjectWork $work): bool
    {
        foreach (['create', 'update'] as $action) {
            if ($actor->can("hr_attendances.{$action}") && $this->works($actor, $action)->whereKey($work->id)->exists()) {
                return true;
            }
        }

        return false;
    }

    public function rosterWithDay(ProjectWork $work, string $date): Builder
    {
        return $this->roster($work, $date)->with([
            'groups' => fn ($groups) => $this->groupsOn($groups, $date)->orderBy('worker_groups.id'),
            'attendances' => fn ($query) => $query->where('date', $date)->with('projectWork'),
            'vacations' => fn ($query) => $query->where('status', 'approved')
                ->where('start_date', '<=', $date)->where('end_date', '>=', $date),
            'attendanceCorrections' => fn ($query) => $query->pending()->whereJsonContains('dates', $date),
            'restRequests' => fn ($query) => $query->where(function ($requests) use ($date): void {
                $requests->where(fn ($approved) => $approved->where('status', 'approved')->whereJsonContains('approved_dates', $date))
                    ->orWhere(fn ($rejected) => $rejected->where('status', 'rejected')->whereJsonContains('rejected_dates', $date));
            }),
        ]);
    }

    public function allowedIncidents(Worker $worker): array
    {
        if ($worker->restRequests->contains('status', 'approved')) {
            return ['rest', 'rest_worked'];
        }
        if ($worker->vacations->isNotEmpty()) {
            return ['vacation', 'vacation_worked'];
        }
        if ($worker->restRequests->contains('status', 'rejected')) {
            return ['absence'];
        }

        return self::NORMAL_INCIDENTS;
    }

    public function recordedIncident(Worker $worker, ProjectWork $work): ?string
    {
        $attendance = $worker->attendances->first();
        if ($attendance && ! $attendance->voided_at && $attendance->project_work_id === $work->id && $attendance->incident) {
            return $attendance->incident;
        }

        if ($worker->restRequests->contains('status', 'approved')) {
            return 'rest';
        }
        if ($worker->vacations->isNotEmpty()) {
            return 'vacation';
        }
        if ($worker->restRequests->contains('status', 'rejected')) {
            return 'absence';
        }

        return null;
    }

    public function blockingReason(Worker $worker, ProjectWork $work, ?string $date = null): ?string
    {
        $date ??= $worker->attendances->first()?->date?->toDateString();
        if ($date && $this->hasPendingCorrection($worker, $date)) {
            return 'Hay una corrección pendiente de resolver por RH.';
        }

        $attendance = $worker->attendances->first();
        if ($attendance?->project_work_id !== null && $attendance->project_work_id !== $work->id && ! $attendance->voided_at) {
            return "Ya lo registró {$attendance->projectWork->name} ese día. Si es un error, solicita corrección.";
        }

        return null;
    }

    public function rates(string $date, iterable $worker_ids): Builder
    {
        return Incentive::query()->whereIn('worker_id', $worker_ids)->where('category', 'incentive')
            ->where('incentive_date', $date)->where('status', 'active');
    }

    public function capture(ProjectWork $work, string $date, array $worker_ids, string $incident, ?string $reason, User $actor, bool $bulk = false): array
    {
        return DB::transaction(function () use ($work, $date, $worker_ids, $incident, $reason, $actor, $bulk): array {
            $unlock = $this->lockForCapture($work, $date, $actor, $worker_ids);
            $workers = $this->rosterWithDay($work, $date)->whereKey($worker_ids)->get();
            if ($workers->count() !== count($worker_ids)) {
                throw new DomainException('Selecciona únicamente personas del padrón de esta Obra y fecha.');
            }

            $applied = 0;
            $skipped = [];
            foreach ($workers as $worker) {
                try {
                    $applied += (int) $this->saveIncident($worker, $work, $date, $incident, $reason, $actor, $unlock);
                } catch (DomainException $exception) {
                    if (! $bulk) {
                        throw $exception;
                    }
                    $message = $exception->getMessage();
                    $skipped[$message] = ($skipped[$message] ?? 0) + 1;
                }
            }

            if ($bulk) {
                AttendanceBulkCapture::create([
                    'project_work_id' => $work->id, 'date' => $date, 'incident' => $incident,
                    'applied_count' => $applied, 'roster_count' => $this->roster($work, $date)->count(), 'user_id' => $actor->id,
                ]);
            }

            return ['applied' => $applied, 'skipped' => $skipped];
        }, 3);
    }

    public function captureGeneral(string $date, array $worker_ids, string $incident, ?string $reason, User $actor, bool $bulk = false): array
    {
        abort_unless($actor->can('hr_attendances.update') && $actor->hasFullAccessScope('hr_attendances', 'update'), 403);
        validator([
            'date' => $date,
            'worker_ids' => $worker_ids,
            'incident' => $incident,
            'reason' => $reason,
        ], [
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'worker_ids' => ['required', 'array', 'min:1', 'max:200'],
            'worker_ids.*' => ['required', 'integer', 'distinct', 'exists:workers,id'],
            'incident' => ['required', 'in:'.implode(',', array_keys(WorkerAttendance::INCIDENTS))],
            'reason' => ['nullable', 'string', 'max:500'],
        ], [], [
            'date' => 'fecha',
            'worker_ids' => 'personas',
            'incident' => 'incidencia',
            'reason' => 'motivo',
        ])->validate();

        return DB::transaction(function () use ($date, $worker_ids, $incident, $reason, $actor, $bulk): array {
            $ids = array_values(array_unique(array_map('intval', $worker_ids)));
            $workers = Worker::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get();
            if ($workers->count() !== count($ids)) {
                throw new DomainException('Selecciona únicamente personas vigentes del padrón.');
            }

            $applied = 0;
            $skipped = [];
            $skippedPeople = [];
            $firstAttendance = null;
            $appliedPeople = [];
            foreach ($workers as $worker) {
                $before = WorkerAttendance::query()->where('worker_id', $worker->id)->whereDate('date', $date)
                    ->whereNull('voided_at')->latest('id')->value('incident');
                try {
                    $attendance = $this->saveGeneralIncident($worker, $date, $incident, trim((string) $reason), $actor);
                } catch (DomainException $exception) {
                    if (! $bulk) {
                        throw $exception;
                    }

                    $message = $exception->getMessage();
                    $skipped[$message] = ($skipped[$message] ?? 0) + 1;
                    $skippedPeople[] = "{$worker->first_name} {$worker->last_name}: {$message}";

                    continue;
                }
                if ($attendance) {
                    $applied++;
                    $firstAttendance ??= $attendance;
                    $appliedPeople[] = "{$worker->first_name} {$worker->last_name} ("
                        .(WorkerAttendance::INCIDENTS[$before]['label'] ?? 'Sin captura').' → '.WorkerAttendance::INCIDENTS[$incident]['label'].')';
                    app(PayrollAdjustmentService::class)->autoAdjust(
                        $worker->id, $date, $date, trim((string) $reason) ?: 'Captura general de RH.', $actor,
                    );
                }
            }

            if ($applied > 0 || $skippedPeople !== []) {
                $label = WorkerAttendance::INCIDENTS[$incident]['label'];
                $day = Carbon::parse($date)->format('d/m');
                $auditReason = trim((string) $reason) ?: 'Sin motivo';
                $details = "Captura general de RH: {$label} a {$applied} trabajador(es) · {$day} · motivo: {$auditReason}";
                if ($appliedPeople !== []) {
                    $details .= ' · '.implode('; ', $appliedPeople);
                }
                if ($skippedPeople !== []) {
                    $details .= ' · No aplicados: '.implode('; ', $skippedPeople);
                }
                $this->notification->send([
                    'type' => 'WorkerAttendance',
                    'action_by' => $actor->id,
                    'model_action' => $firstAttendance?->wasRecentlyCreated ? 'create' : 'update',
                    'model_id' => $firstAttendance?->id ?? $ids[0],
                    'data' => $details,
                ]);
            }

            return ['applied' => $applied, 'skipped' => $skipped];
        }, 3);
    }

    private function saveGeneralIncident(Worker $worker, string $date, string $incident, string $reason, User $actor): ?WorkerAttendance
    {
        $attendance = WorkerAttendance::query()->where('worker_id', $worker->id)->whereDate('date', $date)->latest('id')->first();
        $assignment = WorkerAssignment::query()
            ->where('worker_id', $worker->id)
            ->where('status', '!=', 'voided')
            ->whereDate('start_date', '<=', $date)
            ->where(fn (Builder $query) => $query->whereNull('end_date')->orWhereDate('end_date', '>=', $date))
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->first();

        $projectWorkId = $attendance && ! $attendance->voided_at
            ? $attendance->project_work_id
            : $assignment?->project_work_id;
        if (! $projectWorkId) {
            throw new DomainException('No tiene asignación ese día: asígnalo primero.');
        }

        $work = ProjectWork::query()->findOrFail($projectWorkId);
        $blocked = WorkerVacation::query()
            ->where('worker_id', $worker->id)
            ->where('status', 'approved')
            ->whereDate('start_date', '<=', $date)
            ->whereDate('end_date', '>=', $date)
            ->exists()
            || RestRequest::query()->where('worker_id', $worker->id)
                ->where(function (Builder $query) use ($date): void {
                    $query->where(fn (Builder $approved) => $approved->where('status', 'approved')->whereJsonContains('approved_dates', $date))
                        ->orWhere(fn (Builder $rejected) => $rejected->where('status', 'rejected')->whereJsonContains('rejected_dates', $date));
                })->exists();
        $forced = $date !== today()->toDateString() || $blocked || $reason !== '';

        if ($forced && $reason === '') {
            throw new DomainException('Es un día pasado o bloqueado: usa Corregir… con el motivo.');
        }

        $allowedIncidents = $forced ? array_keys(WorkerAttendance::INCIDENTS) : self::NORMAL_INCIDENTS;
        if (! in_array($incident, $allowedIncidents, true)) {
            throw new DomainException('La incidencia no está permitida para esta persona en la fecha seleccionada.');
        }

        if ($attendance && ! $attendance->voided_at && $attendance->incident === $incident) {
            return null;
        }

        $isChange = $attendance && ($attendance->incident !== null || $attendance->voided_at !== null);
        if ($isChange && $reason === '') {
            throw new DomainException('Indica el motivo del cambio de incidencia.');
        }

        $day = Carbon::parse($date);
        $attendance ??= new WorkerAttendance([
            'worker_id' => $worker->id,
            'date' => $date,
            'week_number' => $day->isoWeek(),
            'year' => $day->isoWeekYear(),
        ]);
        $attendance->fill([
            'incident' => $incident,
            'project_work_id' => $work->id,
            'worker_group_id' => $assignment?->worker_group_id,
            'source' => 'hr',
            'voided_at' => null,
            'voided_by_user_id' => null,
            'void_reason' => null,
        ]);
        if ($isChange) {
            $attendance->fill([
                'changed_by_user_id' => $actor->id,
                'changed_at' => now(),
                'change_reason' => "Corrección directa de RH: {$reason}",
            ]);
        } else {
            $attendance->fill([
                'captured_by_user_id' => $actor->id,
                'captured_at' => now(),
                'change_reason' => $forced ? "Corrección directa de RH: {$reason}" : null,
            ]);
        }
        $attendance->save();

        if (! (WorkerAttendance::INCIDENTS[$incident]['counts_as_worked'] ?? false)) {
            $this->removeSupports(
                WorkerSupport::query()->where('worker_id', $worker->id)->whereDate('date', $date),
                $actor,
                'Cambio de incidencia desde la captura general de RH.'
            );
        }

        return $attendance;
    }

    private function saveIncident(Worker $worker, ProjectWork $work, string $date, string $incident, ?string $reason, User $actor, ?AttendanceUnlock $unlock): bool
    {
        if ($blocked = $this->blockingReason($worker, $work, $date)) {
            throw new DomainException($blocked);
        }
        if (! in_array($incident, $this->allowedIncidents($worker), true)) {
            throw new DomainException('La incidencia no está permitida para esta persona en la fecha seleccionada.');
        }

        $previous = $worker->attendances->first();
        if ($previous && ! $previous->voided_at && $previous->incident === $incident && $previous->project_work_id === $work->id) {
            return false;
        }

        $late = $unlock !== null && $date !== today()->toDateString();
        $reason = $late ? $unlock->reason.($reason ? " · {$reason}" : '') : $reason;
        $reason ??= $previous?->voided_at ? $previous->void_reason : null;
        $is_change = $previous && ($previous->incident !== null || $previous->voided_at !== null);
        abort_unless($this->works($actor, $is_change ? 'update' : 'create')->whereKey($work->id)->exists(), 403);
        if ($is_change && blank($reason)) {
            throw new DomainException('Indica el motivo del cambio de incidencia.');
        }

        $day = Carbon::parse($date);
        $attendance = $previous ?? new WorkerAttendance([
            'worker_id' => $worker->id, 'date' => $date, 'week_number' => $day->isoWeek(), 'year' => $day->isoWeekYear(),
        ]);
        if ($is_change) {
            $old_work = $attendance->projectWork?->name ?? 'Sin Obra';
            $old_label = WorkerAttendance::INCIDENTS[$attendance->incident]['label'] ?? 'Sin incidencia';
            $attendance->fill(['changed_by_user_id' => $actor->id, 'changed_at' => now(), 'change_reason' => $reason]);
        } else {
            $attendance->fill(['captured_by_user_id' => $actor->id, 'captured_at' => now(), 'change_reason' => $late ? $reason : null]);
        }
        $attendance->fill([
            'incident' => $incident, 'project_work_id' => $work->id, 'worker_group_id' => $worker->groups->first()?->id,
            'source' => $late ? 'retro' : ($actor->hasFullAccessScope('hr_attendances', 'update') ? 'hr' : 'field'),
            'voided_at' => null, 'voided_by_user_id' => null, 'void_reason' => null,
        ])->save();
        $label = WorkerAttendance::INCIDENTS[$incident]['label'];
        $prefix = $late ? 'Captura fuera de plazo: ' : '';
        $person = "{$worker->first_name} {$worker->last_name}";
        $entry = "{$day->format('d/m')} {$work->name}: {$label}";
        if ($is_change) {
            $entry = "{$day->format('d/m')} {$old_work}: {$old_label} → {$work->name}: {$label}";
        }
        $this->audit($attendance, $actor, $is_change ? 'update' : 'create', "{$prefix}{$person} · {$entry}".($reason ? ". Motivo: {$reason}" : ''));

        if (! WorkerAttendance::INCIDENTS[$incident]['counts_as_worked']) {
            $supports = WorkerSupport::query()->where('worker_id', $worker->id)->where('date', $date);
            $this->removeSupports($supports, $actor, "Cambio de incidencia a {$label}.");
        }

        return true;
    }

    public function removeSupports(Builder $supports, User $actor, string $reason): void
    {
        foreach ($supports->with(['worker', 'fromProjectWork'])->get() as $support) {
            $support->delete();
            $person = "{$support->worker->first_name} {$support->worker->last_name}";
            $date = $support->date->format('d/m/Y');
            $this->audit($support, $actor, 'destroy', "eliminó el apoyo de {$person} de {$support->fromProjectWork->name} del {$date}. {$reason}");
        }
    }

    public function saveRate(ProjectWork $work, string $date, int $worker_id, string $rate, User $actor): void
    {
        abort_unless($actor->can('hr_incentives.view') && $actor->canAny(['hr_incentives.create', 'hr_incentives.update']), 403);
        DB::transaction(function () use ($work, $date, $worker_id, $rate, $actor): void {
            $period = $this->lockPayrollPeriod($date);
            $this->lockForCapture($work, $date, $actor, [$worker_id]);
            if (! $this->isLastPaidDate($date, $period) || $work->is_office || ! in_array($rate, self::RATES, true)) {
                throw new DomainException('El incentivo solo se captura en el último día del periodo y fuera de Oficina.');
            }
            $this->roster($work, $date)->whereKey($worker_id)->firstOrFail();
            $this->persistRate($date, $worker_id, $rate, $work, $actor);
        }, 3);
    }

    public function saveSupport(ProjectWork $work, string $date, int $worker_id, ?int $destination, ?string $fraction, User $actor): void
    {
        DB::transaction(function () use ($work, $date, $worker_id, $destination, $fraction, $actor): void {
            $this->lockForCapture($work, $date, $actor, [$worker_id]);
            $worker = $this->rosterWithDay($work, $date)->whereKey($worker_id)->firstOrFail();
            $support = WorkerSupport::query()->where('worker_id', $worker_id)->where('date', $date)
                ->where('from_project_work_id', $work->id)->first();
            if ($destination === null) {
                if (! $support) {
                    throw new DomainException('La persona no tiene un apoyo en esta Obra y fecha.');
                }
                $support->delete();
                $action = 'destroy';
            } else {
                $attendance = $worker->attendances->first();
                if (! $attendance || $attendance->voided_at || $attendance->project_work_id !== $work->id
                    || ! (WorkerAttendance::INCIDENTS[$attendance->incident]['counts_as_worked'] ?? false)) {
                    throw new DomainException('Solo se puede registrar apoyo con una incidencia trabajada en esta Obra.');
                }
                if ($destination === $work->id || ! in_array($fraction, ['half', 'full'], true)
                    || ! ProjectWork::query()->where('status', 'active')->whereKey($destination)->exists()) {
                    throw new DomainException('Selecciona otra Obra activa y Medio día o Día completo.');
                }
                $action = $support ? 'update' : 'create';
                $support ??= new WorkerSupport(['worker_id' => $worker_id, 'date' => $date, 'from_project_work_id' => $work->id]);
                $support->fill(['to_project_work_id' => $destination, 'fraction' => $fraction, 'set_by_user_id' => $actor->id])->save();
            }
            $verb = ['create' => 'registró', 'update' => 'actualizó', 'destroy' => 'eliminó'][$action];
            $this->audit($support, $actor, $action, "{$verb} el apoyo de {$worker->first_name} {$worker->last_name}, {$work->name}, {$date}.");
        }, 3);
    }

    public function pendingCount(ProjectWork $work, string $date): int
    {
        return $this->rosterWithDay($work, $date)->get()->filter(fn (Worker $worker) => $this->isPending($worker, $work, $date))->count();
    }

    public function notices(User $actor): array
    {
        $today = today()->toDateString();
        $yesterday = today()->subDay()->toDateString();
        $late = now()->hour >= 18;
        $incentive_day = $this->incentiveDay($today);
        $notices = [];

        if ($late || $incentive_day) {
            $released = AttendanceDayRelease::query()->where('date', $today)->pluck('project_work_id');
            // Solo Obras con gente asignada hoy y que la persona puede capturar, en una consulta (no una por Obra).
            $capturable = collect(['create', 'update'])->filter(fn (string $action) => $actor->can("hr_attendances.{$action}"))
                ->flatMap(fn (string $action) => $this->works($actor, $action)->pluck('id'))->unique();
            $works = $this->works($actor)->where('status', 'active')->whereIn('id', $capturable)
                ->whereIn('id', WorkerAssignment::query()->select('project_work_id')->where('status', '!=', 'voided')
                    ->where('start_date', '<=', $today)->where(fn ($query) => $query->whereNull('end_date')->orWhere('end_date', '>=', $today))
                    ->whereIn('worker_id', Worker::query()->select('id')))
                ->orderBy('name')->get();
            foreach ($works as $work) {
                if ($late && ! $released->contains($work->id)) {
                    $pending = $this->pendingCount($work, $today);
                    $notices[] = $pending
                        ? "{$work->name}: captura incompleta ({$pending} pendiente(s))."
                        : "{$work->name}: día sin liberar.";
                }
                if ($incentive_day && ! $work->is_office) {
                    $notices[] = "{$work->name}: hoy es el último día pagado, define el incentivo semanal de cada trabajador.";
                }
            }
        }

        if ($actor->can('hr_attendances.authorize')) {
            $unreleased = $this->works($actor)
                ->whereNotIn('id', AttendanceDayRelease::query()->select('project_work_id')->where('date', $yesterday))
                ->whereIn('id', WorkerAssignment::query()->select('project_work_id')->where('status', '!=', 'voided')
                    ->where('start_date', '<=', $yesterday)->where(fn ($query) => $query->whereNull('end_date')->orWhere('end_date', '>=', $yesterday)))
                ->orderBy('name')->pluck('name');
            if ($unreleased->isNotEmpty()) {
                $notices[] = 'Obras sin liberar ayer: '.$unreleased->implode(', ').'.';
            }
        }

        return $notices;
    }

    private function lockPayrollPeriod(string $date): ?PayrollPeriod
    {
        return PayrollPeriod::query()
            ->whereDate('start_date', '<=', $date)
            ->whereDate('end_date', '>=', $date)
            ->latest('start_date')
            ->lockForUpdate()
            ->first();
    }

    public function isPending(Worker $worker, ProjectWork $work, string $date): bool
    {
        if ($this->hasPendingCorrection($worker, $date)) {
            return true;
        }

        return $this->blockingReason($worker, $work, $date) === null && $this->recordedIncident($worker, $work) === null;
    }

    private function hasPendingCorrection(Worker $worker, string $date): bool
    {
        if ($worker->relationLoaded('attendanceCorrections')) {
            return $worker->attendanceCorrections->contains(fn (AttendanceCorrection $correction): bool => $correction->status === 'pending'
                && in_array($date, $correction->dates ?? [], true));
        }

        return AttendanceCorrection::query()->pending()->where('worker_id', $worker->id)->whereJsonContains('dates', $date)->exists();
    }

    public function release(ProjectWork $work, string $date, User $actor): void
    {
        DB::transaction(function () use ($work, $date, $actor): void {
            $period = $this->lockPayrollPeriod($date);
            $this->lockForCapture($work, $date, $actor);
            $workers = $this->rosterWithDay($work, $date)->get();
            $pending = $workers->filter(fn (Worker $worker) => $this->isPending($worker, $work, $date))->count();
            if ($pending) {
                throw new DomainException("{$pending} trabajador(es) siguen en Pendiente.");
            }

            if ($this->isLastPaidDate($date, $period)) {
                if ($work->is_office) {
                    foreach ($workers as $worker) {
                        $this->persistRate($date, $worker->id, 'NA', $work, $actor);
                    }
                } else {
                    $rates = $this->rates($date, $workers->modelKeys())->whereIn('rate_type', self::RATES)->distinct()->count('worker_id');
                    $missing = $workers->count() - $rates;
                    if ($missing) {
                        throw new DomainException("Es el último día pagado: {$missing} trabajador(es) sin incentivo A, B, C, D o N/A.");
                    }
                }
            }

            $release = $this->releases($work, $date)->first();
            $action = $release ? 'update' : 'create';
            $release ??= new AttendanceDayRelease(['project_work_id' => $work->id, 'date' => $date]);
            $release->fill(['released_by_user_id' => $actor->id, 'released_at' => now()])->save();
            $this->audit($release, $actor, $action, "liberó incidencias de {$work->name} del {$date}.");
            foreach ($this->unlocks($work, $date)->active()->get() as $unlock) {
                $this->revoke($unlock, $actor);
            }
        }, 3);
    }

    public function grant(ProjectWork $work, string $date, string $reason, ?User $actor): AttendanceUnlock
    {
        return DB::transaction(function () use ($work, $date, $reason, $actor): AttendanceUnlock {
            ProjectWork::query()->lockForUpdate()->findOrFail($work->id);
            if ($date > today()->toDateString() || $this->isAuthorized($date)) {
                throw new DomainException('No se puede habilitar una fecha futura ni un periodo autorizado o pagado.');
            }
            $now = now();
            $unlock = AttendanceUnlock::create([
                'project_work_id' => $work->id, 'date' => $date, 'reason' => $reason, 'granted_by_user_id' => $actor?->id,
                'granted_at' => $now, 'expires_at' => $now->copy()->addHours(24),
            ]);
            $this->audit($unlock, $actor, 'create', "habilitó la captura de {$work->name} del {$date}. Motivo: {$reason}");

            return $unlock;
        }, 3);
    }

    public function revoke(AttendanceUnlock $unlock, User $actor): void
    {
        DB::transaction(function () use ($unlock, $actor): void {
            ProjectWork::query()->lockForUpdate()->findOrFail($unlock->project_work_id);
            $unlock = AttendanceUnlock::query()->active()->find($unlock->id);
            if (! $unlock) {
                throw new DomainException('La habilitación ya no está vigente.');
            }
            $unlock->update(['revoked_at' => now(), 'revoked_by_user_id' => $actor->id]);
            $this->audit($unlock, $actor, 'update', "retiró la habilitación de {$unlock->projectWork->name} del {$unlock->date->toDateString()}.");
        }, 3);
    }

    public function grantForAssignment(ProjectWork $work, Worker $worker, Carbon $start): void
    {
        for ($date = $start->copy(); $date->lt(today()); $date->addDay()) {
            $value = $date->toDateString();
            if (! $this->isAuthorized($value)) {
                $this->grant($work, $value, "Automática: asignación desde el {$start->format('d/m')} de {$worker->first_name} {$worker->last_name}", null);
            }
        }
    }

    private function lockForCapture(ProjectWork $work, string $date, User $actor, array $worker_ids = []): ?AttendanceUnlock
    {
        if ($worker_ids !== []) {
            Worker::query()->whereKey($worker_ids)->orderBy('id')->lockForUpdate()->get(['id']);
        }
        ProjectWork::query()->lockForUpdate()->findOrFail($work->id);
        abort_unless($this->canCapture($actor, $work), 403);
        $unlock = $this->unlocks($work, $date)->active()->latest('id')->first();
        if (! $this->isEditable($date, $this->releases($work, $date)->first(), $unlock)) {
            throw new DomainException('El día es de solo consulta o ya fue liberado.');
        }

        return $unlock;
    }

    private function isAuthorized(string $date): bool
    {
        return in_array($this->period($date)?->status, ['authorized', 'paid'], true);
    }

    private function persistRate(string $date, int $worker_id, string $rate, ProjectWork $work, User $actor): void
    {
        $incentive = $this->rates($date, [$worker_id])->first();
        $action = $incentive ? 'update' : 'create';
        $incentive ??= new Incentive(['worker_id' => $worker_id, 'incentive_date' => $date, 'category' => 'incentive', 'status' => 'active']);
        $incentive->rate_type = $rate;
        $incentive->project_work_id = $work->id;
        if ($incentive->isDirty()) {
            $incentive->save();
            $this->audit($incentive, $actor, $action, "registró el incentivo semanal de un trabajador de {$work->name} del {$date}.");
        }
    }

    private function audit(Model $model, ?User $actor, string $action, string $data): void
    {
        $this->notification->send([
            'type' => class_basename($model), 'action_by' => $actor?->id, 'model_action' => $action, 'model_id' => $model->id, 'data' => $data,
        ]);
    }
}
