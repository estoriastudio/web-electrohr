<?php

namespace App\Services;

use App\Models\OvertimeDayRelease;
use App\Models\PayrollSetting;
use App\Models\ProjectWork;
use App\Models\User;
use App\Models\Worker;
use App\Models\WorkerAttendance;
use App\Models\WorkerOvertime;
use App\Models\WorkerSupport;
use Carbon\Carbon;
use Closure;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class WorkerOvertimeService
{
    public function __construct(
        private readonly DailyAttendanceService $attendance,
        private readonly NotificationService $notification,
    ) {}

    public function deadline(): Carbon
    {
        return today()->setHour(PayrollSetting::current()->overtime_deadline_hour);
    }

    public static function fieldHoursRules(): array
    {
        return ['bail', 'required', 'numeric', 'between:0,12', 'multiple_of:0.5', function (string $attribute, mixed $value, Closure $fail): void {
            if ((float) $value === 0.5) {
                $fail('El mínimo de captura es 1 hora; usa 0 para borrar una captura de campo.');
            }
        }];
    }

    public function captures(ProjectWork $work, string $date): Builder
    {
        return WorkerOvertime::query()->active()->where('project_work_id', $work->id)->whereDate('date', $date);
    }

    public function workedIncidents(): array
    {
        return array_keys(array_filter(WorkerAttendance::INCIDENTS, fn (array $incident) => $incident['counts_as_worked']));
    }

    public function protectedWorkers(ProjectWork $work, string $date): Builder
    {
        return WorkerOvertime::query()->active()->whereDate('date', $date)->where(fn (Builder $query) => $query
            ->where('source', '!=', WorkerOvertime::SOURCE_FIELD)->orWhere('project_work_id', '!=', $work->id))->select('worker_id');
    }

    public function canView(User $actor, ProjectWork $work): bool
    {
        return ! $work->is_office && $actor->can('hr_overtime.view') && $work->isVisibleTo($actor, 'hr_overtime');
    }

    public function canCapture(User $actor, ProjectWork $work): bool
    {
        return $this->canView($actor, $work)
            && (($actor->can('hr_overtime.create') && $work->isVisibleTo($actor, 'hr_overtime', 'create'))
                || ($actor->can('hr_overtime.update') && $work->isVisibleTo($actor, 'hr_overtime', 'update')));
    }

    public function notices(User $actor): array
    {
        if (! $actor->can('hr_attendances.view') || ! $actor->can('hr_overtime.view') || ! $actor->canAny(['hr_overtime.create', 'hr_overtime.update'])) {
            return [];
        }
        $deadline = $this->deadline();
        if (now()->gte($deadline)) {
            return [];
        }
        $released = OvertimeDayRelease::query()->select('project_work_id')->whereDate('date', $deadline->copy()->subDay()->toDateString());
        $time = $deadline->format('H:i');
        $works = $this->attendance->works($actor)->visibleTo($actor, 'hr_overtime')->where('is_office', false)
            ->whereNotIn('id', $released)->where(function (Builder $query) use ($actor): void {
                foreach (['create', 'update'] as $action) {
                    if ($actor->can("hr_overtime.{$action}")) {
                        $query->orWhere(fn (Builder $scoped) => $scoped->visibleTo($actor, 'hr_overtime', $action));
                    }
                }
            });

        return $works->orderBy('name')->pluck('name')->map(fn (string $name) => "{$name}: las HE de ayer se capturan hasta hoy a las {$time}; después se solicitan a RH por persona.")->all();
    }

    public function closedReason(ProjectWork $work, string $date, Carbon $deadline): ?string
    {
        $time = $deadline->format('H:i');
        if ($date !== $deadline->copy()->subDay()->toDateString()) {
            return "Solo se capturan las HE del día anterior, hasta las {$time}. Después se solicitan a RH por persona.";
        }

        $release = $this->releases($work, $date)->with('releasedBy')->first();
        if ($release) {
            return "HE liberadas por {$release->releasedBy->name}";
        }

        return now()->gte($deadline)
            ? "Las HE de ayer se cerraron hoy a las {$time}. Solicítalas a RH por persona."
            : null;
    }

    public function capture(ProjectWork $work, string $date, array $worker_ids, float $hours, ?int $charge, User $actor, bool $bulk = false): int
    {
        validator(['hours' => $hours], ['hours' => self::fieldHoursRules()], [], ['hours' => 'horas extra'])->validate();

        return DB::transaction(function () use ($work, $date, $worker_ids, $hours, $charge, $actor, $bulk): int {
            Worker::query()->whereKey($worker_ids)->orderBy('id')->lockForUpdate()->get(['id']);
            $this->lockWindow($work, $date, $actor);

            $workers = $this->attendance->roster($work, $date)->whereKey($worker_ids)->get(['id', 'first_name', 'last_name']);
            if ($workers->count() !== count($worker_ids)) {
                throw new DomainException('Selecciona únicamente personas del padrón de esta Obra y fecha.');
            }

            $incidents = $this->incidents($work, $date)->whereIn('worker_id', $worker_ids)->pluck('incident', 'worker_id');
            $existing = WorkerOvertime::query()->active()->whereDate('date', $date)->whereIn('worker_id', $worker_ids)->get()->keyBy('worker_id');
            $supports = WorkerSupport::query()->whereDate('date', $date)->where('from_project_work_id', $work->id)
                ->whereIn('worker_id', $worker_ids)->pluck('to_project_work_id', 'worker_id');
            $changed = [];
            foreach ($workers as $worker) {
                $this->requireWorked($incidents->get($worker->id));
                $entry = $existing->get($worker->id);
                if ($entry && ($entry->source !== WorkerOvertime::SOURCE_FIELD || $entry->project_work_id !== $work->id)) {
                    throw new DomainException("Las HE de {$worker->first_name} {$worker->last_name} no se pueden cambiar desde esta Obra.");
                }

                $support = $supports->get($worker->id);
                $destination = $bulk ? ($entry?->charge_project_work_id === $support ? $support : null) : $charge;
                $id = $this->persist($entry, $work, $date, $worker->id, $hours, $destination, $support, $actor, WorkerOvertime::SOURCE_FIELD);
                if ($id !== null) {
                    $changed[] = $id;
                }
            }

            $count = count($changed);
            if ($bulk && $count) {
                $day = Carbon::parse($date)->format('d/m');
                $this->audit(WorkerOvertime::class, $changed[0], $actor, $hours === 0.0 ? 'destroy' : 'update',
                    "HE aplicadas en bloque: {$hours} h a {$count} trabajador(es) · {$work->name} {$day}");
            }

            return $count;
        }, 3);
    }

    public function captureForHr(ProjectWork $work, string $date, int $worker_id, float $hours, ?int $charge, string $reason, User $actor): void
    {
        abort_unless($this->canView($actor, $work) && $actor->can('hr_overtime.update') && $work->isVisibleTo($actor, 'hr_overtime', 'update'), 403);
        $data = validator(['date' => $date, 'hours' => $hours, 'change_reason' => trim($reason)], [
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'hours' => ['required', 'numeric', 'between:0,16', 'decimal:0,2'],
            'change_reason' => ['required', 'string', 'max:500'],
        ], [], ['date' => 'fecha', 'hours' => 'horas extra', 'change_reason' => 'motivo'])->validate();

        DB::transaction(function () use ($work, $date, $worker_id, $hours, $charge, $actor, $data): void {
            Worker::query()->lockForUpdate()->findOrFail($worker_id);
            ProjectWork::query()->lockForUpdate()->findOrFail($work->id);
            $this->requireWorked($this->incidents($work, $date)->where('worker_id', $worker_id)->value('incident'));
            $entry = WorkerOvertime::query()->active()->where('worker_id', $worker_id)->whereDate('date', $date)->first();
            if ($entry && ($entry->project_work_id !== $work->id || ($hours === 0.0 && $entry->source !== WorkerOvertime::SOURCE_FIELD))) {
                throw new DomainException('Esta captura de horas extra no se puede borrar o mover desde esta Obra.');
            }
            $support = WorkerSupport::query()->where('worker_id', $worker_id)->whereDate('date', $date)
                ->where('from_project_work_id', $work->id)->value('to_project_work_id');

            $this->persist($entry, $work, $date, $worker_id, $hours, $charge, $support, $actor, WorkerOvertime::SOURCE_HR, $data['change_reason']);
            app(PayrollAdjustmentService::class)->autoAdjust($worker_id, $date, $date, $data['change_reason'], $actor);
        }, 3);
    }

    public function release(ProjectWork $work, string $date, User $actor): void
    {
        DB::transaction(function () use ($work, $date, $actor): void {
            $this->lockWindow($work, $date, $actor);
            $release = $this->releases($work, $date)->create([
                'project_work_id' => $work->id, 'date' => $date, 'released_by_user_id' => $actor->id, 'released_at' => now(),
            ]);
            $this->audit(OvertimeDayRelease::class, $release->id, $actor, 'create', "liberó las horas extra de {$work->name} del {$date}.");
        }, 3);
    }

    private function releases(ProjectWork $work, string $date): Builder
    {
        return OvertimeDayRelease::query()->where('project_work_id', $work->id)->whereDate('date', $date);
    }

    private function incidents(ProjectWork $work, string $date): Builder
    {
        return WorkerAttendance::query()->where('project_work_id', $work->id)->whereDate('date', $date)->whereNull('voided_at');
    }

    private function lockWindow(ProjectWork $work, string $date, User $actor): void
    {
        $work = ProjectWork::query()->lockForUpdate()->findOrFail($work->id);
        abort_unless($actor->can('hr_attendances.view') && $this->canCapture($actor, $work)
            && $this->attendance->works($actor)->whereKey($work->id)->exists(), 403);
        if ($reason = $this->closedReason($work, $date, $this->deadline())) {
            throw new DomainException($reason);
        }
    }

    private function requireWorked(?string $incident): void
    {
        if (! (WorkerAttendance::INCIDENTS[$incident]['counts_as_worked'] ?? false)) {
            throw new DomainException('Solo se pueden registrar HE a personas con una incidencia trabajada en esta Obra y fecha.');
        }
    }

    private function persist(?WorkerOvertime $entry, ProjectWork $work, string $date, int $worker_id, float $hours, ?int $charge, ?int $support, User $actor, string $source, ?string $reason = null): ?int
    {
        $charge ??= $work->id;
        if ($charge !== $work->id && $charge !== $support) {
            throw new DomainException('Solo se pueden cargar las HE a la Obra del registro o a la que se apoyó ese día.');
        }

        $before = $entry ? $this->formatHours((float) $entry->hours).' h' : 'Sin captura';
        $after = $hours === 0.0 ? 'Sin captura' : $this->formatHours($hours).' h';
        $auditReason = trim((string) $reason) ?: ($source === WorkerOvertime::SOURCE_FIELD ? 'Captura de obra' : 'Sin motivo registrado');
        $worker = Worker::query()->find($worker_id);
        $name = $worker ? trim("{$worker->first_name} {$worker->last_name}") : "trabajador #{$worker_id}";
        $details = "HE de {$name} · {$work->name} ".Carbon::parse($date)->format('d/m/Y').": {$before} → {$after} · Motivo: {$auditReason}";
        if ($hours === 0.0) {
            if ($entry) {
                $entry->delete();
                $this->audit(WorkerOvertime::class, $entry->id, $actor, 'destroy', $details);
            }

            return $entry?->id;
        }

        $action = $entry ? 'update' : 'create';
        $entry ??= new WorkerOvertime(['worker_id' => $worker_id, 'date' => $date, 'project_work_id' => $work->id]);
        $entry->fill(['hours' => $hours, 'charge_project_work_id' => $charge, 'source' => $source, 'change_reason' => $reason]);
        if (! $entry->isDirty()) {
            return null;
        }
        $entry->fill(['captured_by_user_id' => $actor->id, 'captured_at' => now()])->save();
        $this->audit(WorkerOvertime::class, $entry->id, $actor, $action, $details);

        return $entry->id;
    }

    private function audit(string $type, int $id, User $actor, string $action, string $data): void
    {
        $this->notification->send([
            'type' => class_basename($type), 'action_by' => $actor->id, 'model_action' => $action, 'model_id' => $id, 'data' => $data,
        ]);
    }

    private function formatHours(float $hours): string
    {
        return rtrim(rtrim(number_format($hours, 2, '.', ''), '0'), '.');
    }
}
