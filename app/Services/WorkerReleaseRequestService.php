<?php

namespace App\Services;

use App\Models\User;
use App\Models\Worker;
use App\Models\WorkerAttendance;
use App\Models\WorkerReleaseRequest;
use Carbon\Carbon;
use DomainException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class WorkerReleaseRequestService
{
    public function __construct(
        private readonly NotificationService $notification,
        private readonly WorkerAssignmentService $assignments,
        private readonly WorkerTerminationService $terminations,
    ) {}

    public function report(int $worker_id, array $data, User $actor): WorkerReleaseRequest
    {
        return DB::transaction(function () use ($worker_id, $data, $actor): WorkerReleaseRequest {
            if (empty($data['last_day'])) {
                throw new DomainException('Indica el último día en la Obra.');
            }
            $last_day = Carbon::parse($data['last_day'])->startOfDay();
            if ($last_day->gt(today())) {
                throw new DomainException('El último día no puede ser futuro.');
            }

            $worker = Worker::query()->lockForUpdate()->find($worker_id);
            $assignment = $worker?->currentAssignment;
            if (! $assignment || $worker->status === 'terminated') {
                throw new DomainException('No tiene asignación vigente.');
            }
            if (! in_array($assignment->project_work_id, $actor->assignedProjectWorkIds(), true)) {
                throw new DomainException('No está en una de tus Obras.');
            }
            if ($last_day->lt($assignment->start_date)) {
                throw new DomainException('El último día no puede ser anterior a su llegada.');
            }
            if ($assignment->pendingReleaseRequest()->exists()) {
                throw new DomainException('Ya tiene una salida pendiente en RH.');
            }

            $release = WorkerReleaseRequest::create([
                'worker_id' => $worker->id,
                'worker_assignment_id' => $assignment->id,
                'project_work_id' => $assignment->project_work_id,
                'last_day' => $last_day,
                'reason' => $data['reason'],
                'note' => $data['note'] ?? null,
                'requested_by_user_id' => $actor->id,
                'status' => 'pending',
            ]);
            $release->setRelation('worker', $worker);
            $this->audit($release, $actor, 'create', 'avisó la salida de Obra de');

            return $release;
        });
    }

    public function closeDate(WorkerReleaseRequest $release): Carbon
    {
        $attendance = WorkerAttendance::query()->where('worker_id', $release->worker_id)
            ->whereDate('date', '>', $release->last_day);

        if (Schema::hasColumn('worker_attendances', 'voided_at')) {
            $attendance->whereNull('voided_at');
        }
        if (Schema::hasColumn('worker_attendances', 'project_work_id')) {
            $attendance->where('project_work_id', $release->project_work_id);
        } else {
            $attendance->whereHas('workerGroup', fn ($query) => $query->where('project_work_id', $release->project_work_id));
        }
        $last_capture = $attendance->max('date');

        return $last_capture ? Carbon::parse($last_capture)->startOfDay() : $release->last_day;
    }

    /**
     * @param Collection<int, WorkerReleaseRequest> $releases
     */
    public function resolve(Collection $releases, string $action, array $data, User $actor): void
    {
        DB::transaction(function () use ($releases, $action, $data, $actor): void {
            $resolved = new Collection;
            foreach ($releases->sortBy('worker_id') as $release) {
                $worker = Worker::query()->withTrashed()->lockForUpdate()->findOrFail($release->worker_id);
                $release = WorkerReleaseRequest::query()->lockForUpdate()->findOrFail($release->id);
                $release->setRelation('worker', $worker);
                if (! $release->isActionable()) {
                    throw new DomainException("El aviso de {$worker->first_name} {$worker->last_name} ya no está pendiente de resolución.");
                }

                $resolution = match ($action) {
                    'reassigned' => $this->reassign($release, $data, $actor),
                    'terminated' => $this->terminate($release, $data, $actor),
                    'unassigned' => $this->unassign($release),
                    'rejected' => $data['resolution'],
                    default => throw new DomainException('La resolución no está permitida.'),
                };
                $release->update([
                    'status' => $action,
                    'resolution' => $resolution,
                    'resolved_by_user_id' => $actor->id,
                    'resolved_at' => now(),
                ]);
                $this->audit($release, $actor, 'update', 'resolvió la salida de Obra de');
                $resolved->push($release);
            }

            foreach ($resolved->groupBy('requested_by_user_id') as $requester_id => $group) {
                $this->notification->sendToRecipients([
                    'type' => 'WorkerReleaseRequest',
                    'action_by' => $actor->id,
                    'model_action' => 'update',
                    'model_id' => $group->first()->id,
                    'data' => self::resultSummary($group),
                ], [(int) $requester_id]);
            }
        });
    }

    public static function resultSummary(Collection $releases): string
    {
        $items = $releases->groupBy('status')->flatten(1)->map(function (WorkerReleaseRequest $release): string {
            $result = WorkerReleaseRequest::STATUSES[$release->status];

            return "{$release->worker->first_name} {$release->worker->last_name}: {$result}"
                .($release->resolution ? " ({$release->resolution})" : '');
        });

        return 'Salidas de Obra resueltas por RH ('.$releases->count().'): '.$items->implode('; ');
    }

    private function reassign(WorkerReleaseRequest $release, array $data, User $actor): string
    {
        $assignment = $this->assignments->reassign($release->worker->currentAssignment, (int) $data['project_work_id'], $data['start_date'], $actor);

        return "{$assignment->projectWork->name}, desde {$assignment->start_date->format('d/m/Y')}";
    }

    private function terminate(WorkerReleaseRequest $release, array $data, User $actor): string
    {
        $reason = $data['termination_reason'] ?? WorkerReleaseRequest::REASONS[$release->reason];
        $termination = $this->terminations->terminateAndCloseAssignment($release->worker, [
            'worker_assignment_id' => $release->worker_assignment_id,
            'project_work_id' => $release->project_work_id,
            'termination_date' => $this->closeDate($release)->toDateString(),
            'termination_type' => $data['termination_type'],
            'reason' => $reason,
        ]);
        $this->notification->send([
            'type' => 'WorkerTermination',
            'action_by' => $actor->id,
            'model_action' => 'create',
            'model_id' => $termination->id,
            'data' => "registró la baja de {$release->worker->first_name} {$release->worker->last_name}.",
        ]);

        return $reason;
    }

    private function unassign(WorkerReleaseRequest $release): string
    {
        $date = $this->closeDate($release);
        $this->assignments->closeForRelease($release->worker->currentAssignment, $date, 'Salida de Obra');

        return 'Cierre: '.$date->format('d/m/Y');
    }

    private function audit(WorkerReleaseRequest $release, User $actor, string $action, string $description): void
    {
        $this->notification->send([
            'type' => 'WorkerReleaseRequest',
            'action_by' => $actor->id,
            'model_action' => $action,
            'model_id' => $release->id,
            'data' => "{$description} {$release->worker->first_name} {$release->worker->last_name} ({$release->projectWork->name}).",
        ]);
    }
}
