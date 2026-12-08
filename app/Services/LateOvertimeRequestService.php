<?php

namespace App\Services;

use App\Models\LateOvertimeRequest;
use App\Models\ProjectWork;
use App\Models\User;
use App\Models\Worker;
use App\Models\WorkerAttendance;
use App\Models\WorkerOvertime;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class LateOvertimeRequestService
{
    public function __construct(
        private readonly DailyAttendanceService $attendance,
        private readonly WorkerOvertimeService $overtime,
        private readonly NotificationService $notification,
    ) {}

    public function canRequest(User $actor, ProjectWork $work): bool
    {
        return $actor->can('hr_overtime.create') && ! $actor->can('hr_overtime.authorize')
            && $work->isVisibleTo($actor, 'hr_overtime', 'create') && $this->overtime->canView($actor, $work)
            && $actor->can('hr_attendances.view') && $this->attendance->works($actor)->whereKey($work->id)->exists();
    }

    public function request(ProjectWork $work, int $worker_id, string $date, float $hours, string $reason, User $actor): LateOvertimeRequest
    {
        return DB::transaction(function () use ($work, $worker_id, $date, $hours, $reason, $actor): LateOvertimeRequest {
            $worker = Worker::query()->lockForUpdate()->findOrFail($worker_id);
            abort_unless($this->canRequest($actor, $work), 403);
            if ($hours < 1 || $hours > 16) {
                throw new DomainException('Captura las horas (de 1 a 16).');
            }
            if ($date >= today()->toDateString()) {
                throw new DomainException('Solo se pueden solicitar HE de días anteriores a hoy.');
            }
            if ($this->overtime->closedReason($work, $date, $this->overtime->deadline()) === null) {
                throw new DomainException('Las HE de ese día todavía se pueden capturar directamente.');
            }
            if (! $this->attendance->roster($work, $date)->whereKey($worker->id)->exists()) {
                throw new DomainException("{$this->name($worker)} no estaba en el padrón de esa Obra ese día.");
            }
            $this->requireWorked($work, $worker->id, $date);
            if (trim($reason) === '') {
                throw new DomainException('Indica el motivo de la solicitud.');
            }
            if (LateOvertimeRequest::query()->pending()->where('worker_id', $worker->id)->whereDate('date', $date)->exists()) {
                throw new DomainException("{$this->name($worker)} ya tiene una solicitud de HE pendiente para ese día.");
            }

            $late = LateOvertimeRequest::create([
                'worker_id' => $worker->id, 'project_work_id' => $work->id, 'date' => $date, 'hours' => $hours,
                'reason' => trim($reason), 'requested_by_user_id' => $actor->id, 'status' => 'pending',
            ]);
            $this->audit(
                $late,
                $actor,
                'create',
                "HE fuera de plazo de {$this->name($worker)} · {$work->name} {$late->date->format('d/m')}: Sin solicitud → Pendiente ({$this->hours($hours)} h) · Motivo: {$late->reason}",
            );

            return $late;
        }, 3);
    }

    public function resolve(int $id, string $action, ?string $note, User $actor): LateOvertimeRequest
    {
        return DB::transaction(function () use ($id, $action, $note, $actor): LateOvertimeRequest {
            $worker_id = LateOvertimeRequest::query()->whereKey($id)->value('worker_id');
            $worker = Worker::query()->withTrashed()->lockForUpdate()->findOrFail($worker_id);
            $late = LateOvertimeRequest::query()->with(['projectWork', 'requestedBy'])->lockForUpdate()->findOrFail($id);
            $late->setRelation('worker', $worker);
            if ($late->status !== 'pending') {
                throw new DomainException('La solicitud ya fue resuelta.');
            }

            $note = trim((string) $note) ?: null;
            $date = $late->date->toDateString();
            $label = "{$this->name($worker)} {$late->date->format('d/m')} · {$late->projectWork->name}";
            if ($action === 'approved') {
                $this->requireWorked($late->projectWork, $worker->id, $date);
                $entry = WorkerOvertime::query()->active()->where('worker_id', $worker->id)->whereDate('date', $date)->lockForUpdate()->first();
                $before = $entry ? (float) $entry->hours : 0.0;
                $charge = $entry && $entry->project_work_id === $late->project_work_id ? $entry->charge_project_work_id : $late->project_work_id;
                $entry ??= new WorkerOvertime(['worker_id' => $worker->id, 'date' => $date]);
                $entry->fill([
                    'project_work_id' => $late->project_work_id, 'charge_project_work_id' => $charge, 'hours' => $late->hours,
                    'source' => WorkerOvertime::SOURCE_LATE, 'captured_by_user_id' => $actor->id, 'captured_at' => now(),
                    'change_reason' => "Solicitada por {$late->requestedBy->name}: {$late->reason}. Aprobó RH".($note ? ": {$note}" : '.'),
                ])->save();
                app(PayrollAdjustmentService::class)->autoAdjust($worker->id, $date, $date, $note ?? $late->reason, $actor);
                $message = "HE fuera de plazo de {$label}: Pendiente → Aprobada; horas {$this->hours($before)} → {$this->hours((float) $late->hours)} h · Pidió: {$late->requestedBy?->name} · Motivo: {$late->reason}"
                    .($note ? " · Resolución RH: {$note}" : '');
            } elseif ($action === 'rejected' && $note !== null) {
                $message = "HE fuera de plazo de {$label}: Pendiente → Rechazada · Pidió: {$late->requestedBy?->name} · Motivo: {$late->reason} · Resolución RH: {$note}";
            } else {
                throw new DomainException('Indica el motivo del rechazo.');
            }

            $late->update(['status' => $action, 'resolved_by_user_id' => $actor->id, 'resolved_at' => now(), 'resolution' => $note]);
            $this->audit($late, $actor, 'update', $message);

            return $late;
        }, 3);
    }

    /**
     * @param  Collection<int, LateOvertimeRequest>  $resolved
     */
    public function notifyRequesters(Collection $resolved, User $actor): void
    {
        foreach ($resolved->groupBy('requested_by_user_id') as $requester_id => $group) {
            $this->notification->sendToRecipients([
                'type' => 'LateOvertimeRequest', 'action_by' => $actor->id, 'model_action' => 'update',
                'model_id' => $group->first()->id, 'data' => self::resultSummary($group),
            ], [(int) $requester_id]);
        }
    }

    public static function resultSummary(Collection $requests): string
    {
        $items = collect(array_keys(LateOvertimeRequest::STATUSES))->flatMap(fn (string $status) => $requests->where('status', $status))
            ->map(fn (LateOvertimeRequest $late): string => "{$late->worker->first_name} {$late->worker->last_name} {$late->date->format('d/m')}: "
            .mb_strtolower($late->statusLabel()).($late->resolution ? " ({$late->resolution})" : ''));

        return 'HE fuera de plazo resueltas por RH ('.$requests->count().'): '.$items->implode('; ');
    }

    public function notices(User $actor): array
    {
        $notices = [];
        if ($actor->can('hr_overtime.authorize')) {
            $pending = LateOvertimeRequest::query()->visibleTo($actor, 'hr_overtime', 'authorize')->pending()->count();
            if ($pending) {
                $notices[] = "{$pending} solicitud(es) de HE fuera de plazo por aprobar en la bandeja.";
            }
        }
        if ($actor->can('hr_overtime.create')) {
            $resolved = $this->recentlyResolved($actor);
            if ($resolved->isNotEmpty()) {
                $notices[] = self::resultSummary($resolved);
            }
        }

        return $notices;
    }

    public function recentlyResolved(User $actor): Collection
    {
        return LateOvertimeRequest::query()->where('requested_by_user_id', $actor->id)->where('status', '!=', 'pending')
            ->where('resolved_at', '>=', now()->subDays(2))->with('worker')->latest('resolved_at')->get();
    }

    private function requireWorked(ProjectWork $work, int $worker_id, string $date): void
    {
        $incident = WorkerAttendance::query()->where('project_work_id', $work->id)->where('worker_id', $worker_id)
            ->whereDate('date', $date)->whereNull('voided_at')->value('incident');
        if (! (WorkerAttendance::INCIDENTS[$incident]['counts_as_worked'] ?? false)) {
            throw new DomainException('Solo se pueden registrar HE a personas con una incidencia trabajada en esta Obra y fecha.');
        }
    }

    private function name(Worker $worker): string
    {
        return "{$worker->first_name} {$worker->last_name}";
    }

    private function hours(float $hours): string
    {
        return rtrim(rtrim(number_format($hours, 2, '.', ''), '0'), '.');
    }

    private function audit(LateOvertimeRequest $late, User $actor, string $action, string $data): void
    {
        $this->notification->send([
            'type' => 'LateOvertimeRequest', 'action_by' => $actor->id, 'model_action' => $action, 'model_id' => $late->id, 'data' => $data,
        ]);
    }
}
