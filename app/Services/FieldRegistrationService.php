<?php

namespace App\Services;

use App\Models\AttendanceCorrection;
use App\Models\ProjectWork;
use App\Models\User;
use App\Models\Worker;
use App\Models\WorkerAssignment;
use App\Models\WorkerGroup;
use App\Models\WorkerSalary;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use DomainException;
use Illuminate\Support\Facades\DB;

class FieldRegistrationService
{
    public function __construct(
        private readonly WorkerAssignmentService $assignments,
        private readonly AttendanceCorrectionService $corrections,
        private readonly NotificationService $notification,
        private readonly AccessMatrix $access,
    ) {}

    public function canRegister(User $actor): bool
    {
        return $actor->can('hr_attendances.create')
            && $actor->hasAnyRole([$this->access->roleName('GER'), $this->access->roleName('SUP')]);
    }

    public function register(array $data, ProjectWork $work, User $actor): Worker
    {
        abort_unless($this->canRegister($actor), 403);

        return DB::transaction(function () use ($data, $work, $actor): Worker {
            $nss = preg_replace('/[\s-]+/', '', trim($data['nss'])) ?? '';
            $curp = strtoupper(trim($data['curp']));
            $duplicate = $this->identityMatch($nss, $curp);
            if ($duplicate) {
                $name = trim("{$duplicate->first_name} {$duplicate->last_name}");
                throw new DomainException("Ya existe {$name} (".($duplicate->nss ?: 'sin NSS').") con ese NSS o CURP: solicítalo en Solicitud de personal.");
            }

            $groupId = $data['worker_group_id'] ?? null;
            if ($groupId && ! WorkerGroup::query()->whereKey($groupId)->where('status', 'active')->exists()) {
                throw new DomainException('La cuadrilla seleccionada no está activa.');
            }

            $worker = \App\Models\WorkerSalary::saveWorker(new Worker([
                'first_name' => trim($data['first_name']),
                'last_name' => trim($data['last_name']),
                'nickname' => trim($data['nickname']),
                'position_category_id' => $data['position_category_id'],
                'hire_date' => $data['field_start_date'],
                'weekly_salary' => $data['agreed_weekly_salary'],
                'payment_type' => 'salaried',
                'status' => 'pre_registered',
                'nss' => $nss,
                'curp' => $curp,
                'field_registered_by_user_id' => $actor->id,
                'field_registered_at' => now(),
                'field_project_work_id' => $work->id,
                'field_start_date' => $data['field_start_date'],
                'agreed_weekly_salary' => $data['agreed_weekly_salary'],
            ]));

            if ($groupId) {
                DB::table('worker_group_members')->insert([
                    'worker_group_id' => $groupId,
                    'worker_id' => $worker->id,
                    'joined_at' => $data['field_start_date'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $this->assignments->assign($worker, $work->id, $data['field_start_date'], $actor, 'field_registration', true);

            // Si hoy ya se liberó la Obra, se reabre la captura 24 h para que la persona nueva no quede en Pendiente.
            $attendance = app(DailyAttendanceService::class);
            $today = today()->toDateString();
            if ($data['field_start_date'] <= $today && $attendance->releases($work, $today)->exists()
                && ! $attendance->unlocks($work, $today)->active()->exists()) {
                $attendance->grant($work, $today, "Automática: alta en obra de {$worker->first_name} {$worker->last_name} después de liberar el día", null);
            }

            if ($data['field_start_date'] < today()->toDateString()) {
                $dates = collect(CarbonPeriod::create($data['field_start_date'], today()->subDay()->toDateString()))
                    ->map(fn (Carbon $date): string => $date->toDateString())->all();
                $this->corrections->requestForFieldRegistration($worker, $work, $dates, $actor);
            }

            $this->notification->send([
                'type' => 'Worker',
                'action_by' => $actor->id,
                'model_action' => 'create',
                'model_id' => $worker->id,
                'data' => "registró en obra a {$worker->first_name} {$worker->last_name} en {$work->name}.",
            ]);

            return $worker->fresh();
        }, 3);
    }

    public function complete(Worker $worker, array $data, User $actor): Worker
    {
        return DB::transaction(function () use ($worker, $data, $actor): Worker {
            $worker = Worker::query()->lockForUpdate()->findOrFail($worker->id);
            if ($worker->status !== 'pre_registered' || ! $worker->field_registered_at) {
                throw new DomainException('Esta alta en obra ya fue resuelta.');
            }
            if (blank($worker->nss) || blank($worker->curp)) {
                throw new DomainException('El NSS y la CURP son obligatorios para completar esta alta.');
            }

            $assignment = WorkerAssignment::query()->where('worker_id', $worker->id)
                ->where('status', 'active')->where('is_provisional', true)->lockForUpdate()->first();
            if (! $assignment) {
                throw new DomainException('No se encontró la asignación provisional de esta alta.');
            }
            if ($this->identityMatch((string) $worker->nss, (string) $worker->curp, $worker->id)) {
                throw new DomainException('El NSS o CURP ya pertenece a otro trabajador; fusiona los registros antes de activar.');
            }

            $updates = ['status' => 'active'];
            if ($actor->can('hr_amounts.view')) {
                $updates['employee_code'] = $data['employee_code'] ?? null;
                $updates['weekly_salary'] = $data['weekly_salary'];
            }
            WorkerSalary::saveWorker($worker->fill($updates));
            $assignment->update(['is_provisional' => false]);
            if (isset($updates['weekly_salary']) && $worker->agreed_weekly_salary !== null
                && (float) $worker->weekly_salary !== (float) $worker->agreed_weekly_salary) {
                $start = $worker->field_start_date->toDateString();
                $first_period = $worker->field_start_date->copy()->startOfWeek(Carbon::FRIDAY)->toDateString();
                $next_period = today()->startOfWeek(Carbon::FRIDAY)->addWeek()->toDateString();
                $worker->salaries()->whereBetween('effective_period_start', [$first_period, $next_period])
                    ->where('weekly_salary', $worker->agreed_weekly_salary)
                    ->update(['weekly_salary' => $worker->weekly_salary]);
                $worker->salaries()->updateOrCreate(['effective_period_start' => $first_period], ['weekly_salary' => $worker->weekly_salary]);
                app(PayrollAdjustmentService::class)->autoAdjust(
                    $worker->id, $start, today()->toDateString(), 'Diferencia entre el sueldo oficial y el acordado al activar el alta en obra.', $actor,
                );
            }

            $this->notification->send([
                'type' => 'Worker',
                'action_by' => $actor->id,
                'model_action' => 'update',
                'model_id' => $worker->id,
                'data' => "completó y activó el alta en obra de {$worker->first_name} {$worker->last_name}.",
            ]);

            return $worker->fresh();
        }, 3);
    }

    public function reject(Worker $worker, string $reason, User $actor): Worker
    {
        return DB::transaction(function () use ($worker, $reason, $actor): Worker {
            $worker = Worker::query()->lockForUpdate()->findOrFail($worker->id);
            if ($worker->status !== 'pre_registered' || ! $worker->field_registered_at) {
                throw new DomainException('Esta alta en obra ya fue resuelta.');
            }

            $this->corrections->rejectPendingForFieldRegistration($worker, $reason, $actor);
            $assignments = WorkerAssignment::query()->where('worker_id', $worker->id)
                ->whereIn('status', ['active', 'closed'])->orderBy('id')->get();
            foreach ($assignments as $assignment) {
                $this->assignments->void($assignment, "Alta en obra rechazada: {$reason}", $actor);
            }

            $worker->update(['status' => 'terminated', 'project_work_id' => null]);
            $this->notification->send([
                'type' => 'Worker',
                'action_by' => $actor->id,
                'model_action' => 'update',
                'model_id' => $worker->id,
                'data' => "rechazó el alta en obra de {$worker->first_name} {$worker->last_name}. Motivo: {$reason}.",
            ]);

            return $worker->fresh();
        }, 3);
    }

    public function daysLeft(Worker $worker): int
    {
        return (int) today()->diffInDays($worker->field_registered_at->copy()->addDays(7)->startOfDay(), false);
    }

    public function notices(User $user): array
    {
        $notices = [];
        if ($this->canRegister($user)) {
            $registrations = Worker::query()->where('status', 'pre_registered')
                ->where('field_registered_by_user_id', $user->id)
                ->whereNotNull('field_registered_at')->get();
            foreach ($registrations as $worker) {
                $daysLeft = $this->daysLeft($worker);
                if ($daysLeft > 2) {
                    continue;
                }
                $name = trim("{$worker->first_name} {$worker->last_name}");
                $notices[] = $daysLeft >= 0
                    ? "Alta en obra de {$name}: quedan {$daysLeft} día(s) para completar sus datos."
                    : "Alta en obra de {$name}: venció hace ".abs($daysLeft).' día(s).';
            }
        }

        if ($user->can('hr_workers.update')) {
            $late = Worker::query()->where('status', 'pre_registered')
                ->whereNotNull('field_registered_at')
                ->where('field_registered_at', '<', now()->subDays(7))
                ->count();
            if ($late > 0) {
                $notices[] = "{$late} alta(s) en obra con más de 7 días sin completar.";
            }
        }

        return $notices;
    }

    private function identityMatch(?string $nss, ?string $curp, ?int $ignoreId = null): ?Worker
    {
        $nss = preg_replace('/[\s-]+/', '', (string) $nss) ?? '';
        $curp = strtoupper(trim((string) $curp));

        $match = Worker::withoutGlobalScope('exclude_merged')->withTrashed()
            ->where('status', '!=', 'merged')
            ->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->where(function ($query) use ($nss, $curp): void {
                $query->where(fn ($nssQuery) => $nss !== ''
                    ? $nssQuery->whereRaw("REPLACE(REPLACE(nss, '-', ''), ' ', '') = ?", [$nss])
                    : $nssQuery->whereRaw('1 = 0'))
                    ->orWhere(fn ($curpQuery) => $curp !== ''
                        ? $curpQuery->whereRaw('UPPER(curp) = ?', [$curp])
                        : $curpQuery->whereRaw('1 = 0'));
            })->first();
        if ($match || $nss === '') {
            return $match;
        }

        return Worker::withoutGlobalScope('exclude_merged')->withTrashed()
            ->where('status', 'merged')
            ->whereRaw("REPLACE(REPLACE(nss, '-', ''), ' ', '') = ?", [$nss])
            ->first();
    }
}
