<?php

namespace App\Services;

use App\Models\PayrollPeriod;
use App\Models\ProjectWork;
use App\Models\StaffRequest;
use App\Models\StaffRequestLine;
use App\Models\User;
use App\Models\Worker;
use App\Models\WorkerAssignment;
use App\Models\WorkerGroup;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class StaffRequestService
{
    public function __construct(
        private readonly NotificationService $notification,
        private readonly WorkerAssignmentService $assignmentService,
    ) {}

    /**
     * @return array{Carbon, Carbon}
     */
    public function currentPeriodBounds(): array
    {
        $today = today();
        $period = PayrollPeriod::query()
            ->where('status', 'open')
            ->whereDate('start_date', '<=', $today)
            ->whereDate('end_date', '>=', $today)
            ->orderByDesc('start_date')
            ->first();

        if ($period) {
            return [$period->start_date->copy()->startOfDay(), $period->end_date->copy()->startOfDay()];
        }

        $start = $today->copy()->startOfWeek(Carbon::FRIDAY)->startOfDay();

        return [$start, $start->copy()->addDays(6)];
    }

    public function ensureDraft(User $actor, ProjectWork $projectWork, ?string $startDate = null): StaffRequest
    {
        return DB::transaction(function () use ($actor, $projectWork, $startDate): StaffRequest {
            User::query()->lockForUpdate()->findOrFail($actor->id);
            ProjectWork::query()->lockForUpdate()->findOrFail($projectWork->id);

            $draft = StaffRequest::query()
                ->where('requested_by_user_id', $actor->id)
                ->where('project_work_id', $projectWork->id)
                ->where('status', 'draft')
                ->lockForUpdate()
                ->first();

            if ($draft) {
                if ($startDate && $draft->start_date?->toDateString() !== $startDate) {
                    $this->assertDateInCurrentPeriod($startDate);
                    $draft->update(['start_date' => $startDate]);
                    $this->audit($draft, $actor, 'update', 'actualizó la fecha de inicio del borrador');
                }

                return $draft;
            }

            if ($startDate) {
                $this->assertDateInCurrentPeriod($startDate);
            }

            $draft = StaffRequest::create([
                'project_work_id' => $projectWork->id,
                'requested_by_user_id' => $actor->id,
                'start_date' => $startDate,
                'status' => 'draft',
            ]);
            $this->audit($draft, $actor, 'create', 'creó un borrador de solicitud de personal');

            return $draft;
        });
    }

    /**
     * @param  list<int>  $workerIds
     */
    public function addWorkers(
        StaffRequest $staffRequest,
        array $workerIds,
        User $actor,
        ?int $workerGroupId = null,
    ): StaffRequest {
        return DB::transaction(function () use ($staffRequest, $workerIds, $actor, $workerGroupId): StaffRequest {
            $staffRequest = StaffRequest::query()->lockForUpdate()->findOrFail($staffRequest->id);
            $this->assertDraftOwner($staffRequest, $actor);

            $group = null;
            if ($workerGroupId) {
                $group = WorkerGroup::query()->where('status', 'active')->findOrFail($workerGroupId);
            }

            $workers = Worker::query()
                ->whereIn('id', array_values(array_unique($workerIds)))
                ->whereIn('status', ['active', 'pre_registered'])
                ->with(['currentAssignment', 'groups' => fn ($query) => $query->wherePivotNull('left_at')])
                ->get()
                ->keyBy('id');

            if ($workers->count() !== count(array_unique($workerIds))) {
                throw new DomainException('Selecciona únicamente trabajadores activos o en pre-registro.');
            }

            foreach ($workerIds as $workerId) {
                /** @var Worker $worker */
                $worker = $workers->get($workerId);
                if ($worker->currentAssignment?->project_work_id === $staffRequest->project_work_id) {
                    throw new DomainException("{$worker->first_name} {$worker->last_name} ya está en esta Obra.");
                }
            }

            $added = 0;
            foreach ($workerIds as $workerId) {
                /** @var Worker $worker */
                $worker = $workers->get($workerId);
                $line = $staffRequest->lines()->where('worker_id', $worker->id)->first();
                $groupId = $group?->id ?? $worker->groups->first()?->id;

                if ($line?->status === 'pending') {
                    continue;
                }

                if ($line) {
                    $line->update([
                        'worker_group_id' => $groupId,
                        'status' => 'pending',
                        'effective_date' => null,
                        'worker_assignment_id' => null,
                        'resolved_by_user_id' => null,
                        'resolved_at' => null,
                        'resolution' => null,
                    ]);
                } else {
                    $staffRequest->lines()->create([
                        'worker_id' => $worker->id,
                        'worker_group_id' => $groupId,
                        'status' => 'pending',
                    ]);
                }

                $added++;
            }

            if ($added > 0) {
                $this->audit($staffRequest, $actor, 'update', "agregó {$added} trabajador(es) al borrador");
            }

            return $staffRequest->load('lines.worker');
        });
    }

    public function removeDraftLine(StaffRequestLine $line, User $actor): void
    {
        DB::transaction(function () use ($line, $actor): void {
            $line = StaffRequestLine::query()->lockForUpdate()->findOrFail($line->id);
            $staffRequest = StaffRequest::query()->lockForUpdate()->findOrFail($line->staff_request_id);
            $this->assertDraftOwner($staffRequest, $actor);

            if ($line->status !== 'pending') {
                throw new DomainException('Solo puedes quitar personas pendientes del borrador.');
            }

            $line->update(['status' => 'withdrawn']);
            $this->audit($staffRequest, $actor, 'update', 'quitó una persona del borrador');
        });
    }

    public function updateDraft(StaffRequest $staffRequest, string $startDate, User $actor): StaffRequest
    {
        return DB::transaction(function () use ($staffRequest, $startDate, $actor): StaffRequest {
            $staffRequest = StaffRequest::query()->lockForUpdate()->findOrFail($staffRequest->id);
            $this->assertDraftOwner($staffRequest, $actor);
            $this->assertDateInCurrentPeriod($startDate);
            $staffRequest->update(['start_date' => $startDate]);
            $this->audit($staffRequest, $actor, 'update', 'actualizó el borrador de solicitud de personal');

            return $staffRequest;
        });
    }

    public function send(StaffRequest $staffRequest, User $actor): StaffRequest
    {
        return DB::transaction(function () use ($staffRequest, $actor): StaffRequest {
            $staffRequest = StaffRequest::query()->lockForUpdate()->findOrFail($staffRequest->id);
            $this->assertDraftOwner($staffRequest, $actor);

            if (! $staffRequest->lines()->where('status', 'pending')->exists()) {
                throw new DomainException('Agrega al menos una persona antes de enviar la solicitud.');
            }
            if (! $staffRequest->start_date) {
                throw new DomainException('Selecciona la fecha a partir de la que necesitas al personal.');
            }

            $this->assertDateInCurrentPeriod($staffRequest->start_date->toDateString());
            $staffRequest->update(['status' => 'sent', 'sent_at' => now()]);
            $this->audit($staffRequest, $actor, 'update', 'envió una solicitud de personal a RH');

            return $staffRequest;
        });
    }

    public function withdraw(StaffRequestLine $line, User $actor): void
    {
        DB::transaction(function () use ($line, $actor): void {
            $line = StaffRequestLine::query()->lockForUpdate()->findOrFail($line->id);
            $staffRequest = StaffRequest::query()->lockForUpdate()->findOrFail($line->staff_request_id);
            $this->assertRequestOwner($staffRequest, $actor);

            if ($staffRequest->status !== 'sent' || $line->status !== 'pending') {
                throw new DomainException('Solo puedes retirar una persona que siga pendiente en una solicitud enviada.');
            }

            $line->update([
                'status' => 'withdrawn',
                'resolved_by_user_id' => $actor->id,
                'resolved_at' => now(),
                'resolution' => 'Retirada por el solicitante',
            ]);
            $this->closeWhenResolved($staffRequest);
            $this->audit($staffRequest, $actor, 'update', 'retiró una persona de la solicitud');
        });
    }

    public function deleteDraft(StaffRequest $staffRequest, User $actor): void
    {
        DB::transaction(function () use ($staffRequest, $actor): void {
            $staffRequest = StaffRequest::query()->lockForUpdate()->findOrFail($staffRequest->id);
            $this->assertDraftOwner($staffRequest, $actor);
            $this->audit($staffRequest, $actor, 'destroy', 'eliminó un borrador de solicitud de personal');
            $staffRequest->delete();
        });
    }

    /**
     * @return array{approved: int, conflicts: int}
     */
    public function approveRequest(StaffRequest $staffRequest, User $actor): array
    {
        return DB::transaction(function () use ($staffRequest, $actor): array {
            $staffRequest = StaffRequest::query()->lockForUpdate()->findOrFail($staffRequest->id);
            $this->assertSent($staffRequest);

            $lines = $staffRequest->lines()
                ->where('status', 'pending')
                ->with(['worker.currentAssignment.projectWork.project', 'worker.projectWork.project', 'staffRequest.projectWork.project'])
                ->orderBy('worker_id')
                ->lockForUpdate()
                ->get();
            $resolved = collect();
            $approved = 0;

            foreach ($lines as $line) {
                if ($this->hasConflict($line)) {
                    continue;
                }

                $assignment = $line->worker->currentAssignment;
                $resolution = 'Visto bueno';
                $effectiveDate = $this->effectiveDate($staffRequest, $line->worker, $staffRequest->project_work_id);

                if ($assignment?->project_work_id === $staffRequest->project_work_id) {
                    $effectiveDate = $assignment->start_date->toDateString();
                    $resolution = 'Ya estaba en esta Obra';
                } else {
                    $assignment = $this->assignmentService->assign(
                        $line->worker,
                        $staffRequest->project_work_id,
                        $effectiveDate,
                        $actor,
                        'request',
                    );
                }

                $line->update([
                    'status' => 'approved',
                    'effective_date' => $effectiveDate,
                    'worker_assignment_id' => $assignment->id,
                    'resolved_by_user_id' => $actor->id,
                    'resolved_at' => now(),
                    'resolution' => $resolution,
                ]);
                $resolved->push($line->fresh(['staffRequest.projectWork', 'worker']));
                $approved++;
            }

            $this->closeWhenResolved($staffRequest);
            if ($resolved->isNotEmpty()) {
                $this->audit($staffRequest, $actor, 'update', "dio visto bueno a {$approved} persona(s)");
            }

            $pendingConflicts = $staffRequest->lines()
                ->where('status', 'pending')
                ->with(['staffRequest.projectWork', 'worker.currentAssignment.projectWork.project'])
                ->get()
                ->filter(fn (StaffRequestLine $line) => $this->hasConflict($line));
            $this->sendResultNotifications($resolved, $actor, $pendingConflicts);

            return ['approved' => $approved, 'conflicts' => $pendingConflicts->count()];
        });
    }

    public function rejectLine(StaffRequestLine $line, string $reason, User $actor): void
    {
        DB::transaction(function () use ($line, $reason, $actor): void {
            $line = StaffRequestLine::query()->lockForUpdate()->findOrFail($line->id);
            $staffRequest = StaffRequest::query()->lockForUpdate()->findOrFail($line->staff_request_id);
            $this->assertSent($staffRequest);

            if ($line->status !== 'pending') {
                throw new DomainException('La persona ya fue resuelta.');
            }

            $line->update([
                'status' => 'rejected',
                'resolved_by_user_id' => $actor->id,
                'resolved_at' => now(),
                'resolution' => $reason,
            ]);
            $this->closeWhenResolved($staffRequest);
            $this->audit($staffRequest, $actor, 'update', 'rechazó una persona de la solicitud');
            $this->sendResultNotifications(
                collect([$line->fresh(['staffRequest.projectWork', 'worker'])]),
                $actor,
            );
        });
    }

    public function rejectRequest(StaffRequest $staffRequest, string $reason, User $actor): int
    {
        return DB::transaction(function () use ($staffRequest, $reason, $actor): int {
            $staffRequest = StaffRequest::query()->lockForUpdate()->findOrFail($staffRequest->id);
            $this->assertSent($staffRequest);
            $lines = $staffRequest->lines()->where('status', 'pending')->lockForUpdate()->get();

            foreach ($lines as $line) {
                $line->update([
                    'status' => 'rejected',
                    'resolved_by_user_id' => $actor->id,
                    'resolved_at' => now(),
                    'resolution' => $reason,
                ]);
            }

            $this->closeWhenResolved($staffRequest);
            if ($lines->isNotEmpty()) {
                $this->audit($staffRequest, $actor, 'update', "rechazó {$lines->count()} persona(s) de la solicitud");
                $this->sendResultNotifications(
                    $lines->map(fn (StaffRequestLine $line) => $line->fresh(['staffRequest.projectWork', 'worker'])),
                    $actor,
                );
            }

            return $lines->count();
        });
    }

    public function resolveConflict(
        StaffRequestLine $line,
        string $resolution,
        ?int $targetProjectWorkId,
        ?string $startDate,
        User $actor,
    ): void {
        DB::transaction(function () use ($line, $resolution, $targetProjectWorkId, $startDate, $actor): void {
            $line = StaffRequestLine::query()->lockForUpdate()->findOrFail($line->id);
            $staffRequest = StaffRequest::query()->lockForUpdate()->findOrFail($line->staff_request_id);
            $this->assertSent($staffRequest);

            if ($line->status !== 'pending' || ! $this->hasConflict($line)) {
                throw new DomainException('El conflicto ya no está pendiente. Actualiza la bandeja.');
            }

            $pendingLines = StaffRequestLine::query()
                ->where('worker_id', $line->worker_id)
                ->where('status', 'pending')
                ->whereHas('staffRequest', fn ($query) => $query->where('status', 'sent'))
                ->with(['staffRequest.projectWork.project', 'worker.currentAssignment.projectWork.project'])
                ->lockForUpdate()
                ->get();
            $worker = $line->worker()->with('currentAssignment.projectWork.project')->firstOrFail();
            $current = $worker->currentAssignment;
            $changed = collect();
            $destination = null;
            $assignment = null;

            if ($resolution === 'leave') {
                $destination = $current?->projectWork;
                $description = $destination
                    ? "Resuelto por RH: se queda en {$this->workLabel($destination)}"
                    : 'Resuelto por RH: se queda sin asignación';

                foreach ($pendingLines as $pendingLine) {
                    $pendingLine->update([
                        'status' => 'rejected',
                        'resolved_by_user_id' => $actor->id,
                        'resolved_at' => now(),
                        'resolution' => $description,
                    ]);
                    $changed->push($pendingLine->fresh(['staffRequest.projectWork', 'worker']));
                }
            } elseif (in_array($resolution, ['assign_here', 'other_work'], true)) {
                if ($resolution === 'assign_here') {
                    $destination = $staffRequest->projectWork()->with('project')->firstOrFail();
                    $effectiveDate = $this->effectiveDate($staffRequest, $worker, $destination->id);
                } else {
                    if (! $targetProjectWorkId || ! $startDate) {
                        throw new DomainException('Selecciona la Obra destino y la fecha de inicio.');
                    }
                    $destination = ProjectWork::query()->with('project')->findOrFail($targetProjectWorkId);
                    $effectiveDate = $startDate;
                }

                if ($current?->project_work_id === $destination->id) {
                    $assignment = $current;
                    $effectiveDate = $current->start_date->toDateString();
                } elseif ($current) {
                    $assignment = $this->assignmentService->reassign(
                        $current,
                        $destination->id,
                        $effectiveDate,
                        $actor,
                        'request',
                    );
                } else {
                    $assignment = $this->assignmentService->assign(
                        $worker,
                        $destination->id,
                        $effectiveDate,
                        $actor,
                        'request',
                    );
                }

                $description = "Resuelto por RH: asignado a {$this->workLabel($destination)}";
                $line->update([
                    'status' => 'approved',
                    'effective_date' => $effectiveDate,
                    'worker_assignment_id' => $assignment->id,
                    'resolved_by_user_id' => $actor->id,
                    'resolved_at' => now(),
                    'resolution' => $description,
                ]);
                $changed->push($line->fresh(['staffRequest.projectWork', 'worker']));

                foreach ($pendingLines->where('id', '!=', $line->id) as $pendingLine) {
                    $pendingLine->update([
                        'status' => 'rejected',
                        'resolved_by_user_id' => $actor->id,
                        'resolved_at' => now(),
                        'resolution' => $description,
                    ]);
                    $changed->push($pendingLine->fresh(['staffRequest.projectWork', 'worker']));
                }
            } else {
                throw new DomainException('La resolución del conflicto no es válida.');
            }

            $touchedRequests = $changed->pluck('staff_request_id')->unique();
            foreach ($touchedRequests as $requestId) {
                $touchedRequest = StaffRequest::query()->findOrFail($requestId);
                $this->closeWhenResolved($touchedRequest);
                $this->audit($touchedRequest, $actor, 'update', 'resolvió un conflicto de solicitud de personal');
            }

            $this->sendResultNotifications($changed, $actor);
        });
    }

    /**
     * Return every pending line for workers whose sent requests conflict.
     *
     * @param  Collection<int, StaffRequestLine>  $lines
     * @return list<int>
     */
    public function conflictLineIds(Collection $lines): array
    {
        $conflictIds = [];

        foreach ($lines->groupBy('worker_id') as $workerLines) {
            /** @var StaffRequestLine $firstLine */
            $firstLine = $workerLines->first();
            $currentWorkId = $firstLine->worker?->currentAssignment?->project_work_id;
            $requestedWorkIds = $workerLines
                ->map(fn (StaffRequestLine $item) => (int) $item->staffRequest->project_work_id)
                ->unique();
            $conflicted = $requestedWorkIds->count() > 1
                || ($currentWorkId && $requestedWorkIds->contains(fn ($workId) => $workId !== (int) $currentWorkId));

            if ($conflicted) {
                array_push($conflictIds, ...$workerLines->pluck('id')->all());
            }
        }

        return $conflictIds;
    }

    private function hasConflict(StaffRequestLine $line): bool
    {
        $request = $line->staffRequest;
        $currentAssignment = WorkerAssignment::query()
            ->where('worker_id', $line->worker_id)
            ->where('status', 'active')
            ->whereNull('end_date')
            ->first();

        if ($currentAssignment && $currentAssignment->project_work_id !== $request->project_work_id) {
            return true;
        }

        return StaffRequestLine::query()
            ->where('worker_id', $line->worker_id)
            ->where('id', '!=', $line->id)
            ->where('status', 'pending')
            ->whereHas('staffRequest', fn ($requests) => $requests
                ->where('status', 'sent')
                ->where('project_work_id', '!=', $request->project_work_id))
            ->exists();
    }

    private function effectiveDate(StaffRequest $staffRequest, Worker $worker, int $projectWorkId): string
    {
        $requestedDate = $staffRequest->start_date?->toDateString() ?? today()->toDateString();
        $minimum = $this->assignmentService->minStartDate($worker, $projectWorkId)->toDateString();

        return max($requestedDate, $minimum);
    }

    private function assertDateInCurrentPeriod(string $date): void
    {
        $value = Carbon::parse($date)->startOfDay();
        [$start, $end] = $this->currentPeriodBounds();

        if ($value->lt($start) || $value->gt($end)) {
            throw new DomainException(sprintf(
                'La fecha debe estar dentro del periodo de nómina en curso (%s a %s).',
                $start->format('d/m'),
                $end->format('d/m'),
            ));
        }
    }

    private function assertDraftOwner(StaffRequest $staffRequest, User $actor): void
    {
        $this->assertRequestOwner($staffRequest, $actor);

        if ($staffRequest->status !== 'draft') {
            throw new DomainException('Solo se puede editar un borrador.');
        }
    }

    private function assertRequestOwner(StaffRequest $staffRequest, User $actor): void
    {
        if ((int) $staffRequest->requested_by_user_id !== (int) $actor->id) {
            throw new DomainException('Solo quien inició la solicitud puede modificarla.');
        }
    }

    private function assertSent(StaffRequest $staffRequest): void
    {
        if ($staffRequest->status !== 'sent') {
            throw new DomainException('La solicitud ya fue cerrada o no se ha enviado.');
        }
    }

    private function closeWhenResolved(StaffRequest $staffRequest): void
    {
        if ($staffRequest->status === 'sent' && ! $staffRequest->lines()->where('status', 'pending')->exists()) {
            $staffRequest->update(['status' => 'closed']);
        }
    }

    /**
     * @param  iterable<StaffRequestLine>  $changedLines
     * @param  iterable<StaffRequestLine>  $pendingConflicts
     */
    private function sendResultNotifications(iterable $changedLines, User $actor, iterable $pendingConflicts = []): void
    {
        $lines = collect($changedLines)
            ->merge(collect($pendingConflicts))
            ->unique('id')
            ->values();

        if ($lines->isEmpty()) {
            return;
        }

        $lines->each(fn (StaffRequestLine $line) => $line->loadMissing('staffRequest.projectWork.project'));
        foreach ($lines->groupBy(fn (StaffRequestLine $line) => $line->staffRequest->requested_by_user_id) as $requesterId => $requesterLines) {
            $parts = [];
            foreach ($requesterLines->groupBy('staff_request_id') as $requestLines) {
                /** @var StaffRequestLine $firstLine */
                $firstLine = $requestLines->first();
                $staffRequest = $firstLine->staffRequest;
                $work = $this->workLabel($staffRequest->projectWork);
                $approved = $requestLines->where('status', 'approved');
                $rejected = $requestLines->where('status', 'rejected');
                $pending = $requestLines->where('status', 'pending');
                $summary = "Solicitud #{$staffRequest->id} · {$work}: ";
                $outcomes = [];

                if ($approved->isNotEmpty()) {
                    $dates = $approved->pluck('effective_date')->filter()->map(
                        fn ($date) => Carbon::parse($date)->format('d/m'),
                    )->unique()->implode(', ');
                    $outcomes[] = "{$approved->count()} aprobada(s) desde {$dates}";
                }
                foreach ($rejected->groupBy('resolution') as $reason => $reasonLines) {
                    $outcomes[] = "{$reasonLines->count()} rechazada(s) ({$reason})";
                }
                if ($pending->isNotEmpty()) {
                    $outcomes[] = "{$pending->count()} en Conflictos";
                }

                $parts[] = $summary.implode(', ', $outcomes);
            }

            $firstRequest = $requesterLines->first()->staffRequest;
            $this->notification->sendToRecipients([
                'type' => 'StaffRequest',
                'action_by' => $actor->id,
                'model_action' => 'update',
                'model_id' => $firstRequest->id,
                'data' => implode('; ', $parts),
            ], [(int) $requesterId]);
        }
    }

    private function audit(StaffRequest $staffRequest, User $actor, string $action, string $description): void
    {
        $staffRequest->loadMissing('projectWork.project');
        $this->notification->send([
            'type' => 'StaffRequest',
            'action_by' => $actor->id,
            'model_action' => $action,
            'model_id' => $staffRequest->id,
            'data' => sprintf(
                '%s la solicitud de personal para %s / %s (#%s)',
                ucfirst($description),
                $staffRequest->projectWork->project?->name ?? 'Proyecto',
                $staffRequest->projectWork->name,
                $staffRequest->id,
            ),
        ]);
    }

    private function workLabel(ProjectWork $projectWork): string
    {
        $projectWork->loadMissing('project');

        return "{$projectWork->project?->name} / {$projectWork->name}";
    }
}
