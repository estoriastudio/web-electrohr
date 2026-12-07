<?php

namespace App\Services;

use App\Models\PayrollPeriod;
use App\Models\RestRequest;
use App\Models\Worker;
use App\Models\WorkerAssignment;
use App\Models\WorkerAttendance;
use App\Models\WorkerReleaseRequest;
use App\Models\WorkerTermination;
use App\Models\WorkerVacation;
use App\Models\User;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class WorkerTerminationService
{
    public function __construct(
        private readonly WorkerAssignmentService $assignments,
        private readonly NotificationService $notification,
        private readonly SavingsMovementService $savings,
    ) {}

    public function terminate(Worker $worker, array $data): WorkerTermination
    {
        return DB::transaction(function () use ($worker, $data): WorkerTermination {
            $worker = Worker::query()->lockForUpdate()->findOrFail($worker->id);

            if ($worker->status === 'terminated') {
                throw new DomainException('El trabajador ya está dado de baja.');
            }

            $terminationDate = Carbon::parse($data['termination_date'])->startOfDay();
            $lastCapture = WorkerAttendance::query()
                ->where('worker_id', $worker->id)
                ->whereNull('voided_at')
                ->max('date');

            if ($lastCapture && Carbon::parse($lastCapture)->startOfDay()->gt($terminationDate)) {
                $lastCaptureDate = Carbon::parse($lastCapture);
                throw new DomainException(
                    'Tiene días capturados hasta el '.$lastCaptureDate->format('d/m').'; la baja no puede ser anterior.'
                );
            }

            $reason = trim((string) ($data['reason'] ?? ''));
            if ($reason === '') {
                $reason = [
                    'resignation' => 'Renuncia',
                    'dismissal' => 'Despido',
                    'rest' => 'Descanso',
                ][$data['termination_type']] ?? (string) $data['termination_type'];
            }
            $projectWorkId = $data['project_work_id'] ?? $worker->currentProjectWork()?->id;

            $termination = WorkerTermination::create([
                'worker_id' => $worker->id,
                'project_work_id' => $projectWorkId,
                'position_category_id' => $data['position_category_id'] ?? $worker->position_category_id,
                'salary' => $data['salary'] ?? $worker->weekly_salary,
                'termination_type' => $data['termination_type'],
                'reason' => $data['reason'] ?? null,
                'termination_date' => $terminationDate->toDateString(),
                'notes' => $data['notes'] ?? null,
            ]);

            $assignment = $worker->currentAssignment;
            if ($assignment instanceof WorkerAssignment) {
                $closeDate = $terminationDate->copy();
                if ($assignment->start_date->gt($closeDate)) {
                    $closeDate = $assignment->start_date->copy();
                }
                $this->assignments->closeForRelease($assignment, $closeDate, "Baja ({$reason})");
            }

            $this->cancelRestRequestsAfter($worker, $terminationDate);
            $this->cancelVacationsAfter($worker, $terminationDate);
            $this->savings->recordTerminationPayout($worker, $terminationDate, Auth::id() ?? ($data['user_id'] ?? null));
            $worker->update(['status' => 'terminated']);
            $this->markReleaseRequestsMoved($worker);

            return $termination;
        }, 3);
    }

    public function canCancelTermination(Worker $worker): bool
    {
        if ($worker->status !== 'terminated') {
            return false;
        }

        $termination = $this->latestTermination($worker);

        return $termination !== null && $this->isInCurrentOrPreviousPayrollPeriod($termination);
    }

    public function cancelTermination(Worker $worker, string $reason, User $actor): WorkerTermination
    {
        return DB::transaction(function () use ($worker, $reason, $actor): WorkerTermination {
            $worker = Worker::query()->lockForUpdate()->findOrFail($worker->id);
            $termination = $this->latestTermination($worker, true);

            if (! $termination || ! $this->isInCurrentOrPreviousPayrollPeriod($termination)) {
                throw new DomainException('Solo se puede cancelar una baja del periodo actual o del anterior.');
            }

            $reason = trim($reason);
            if ($reason === '') {
                throw new DomainException('El motivo de cancelación es obligatorio.');
            }

            $this->savings->reverseTerminationPayout($termination, $actor->id);
            $assignment = $this->assignmentClosedBy($worker, $termination);
            $worker->update(['status' => 'active']);

            if ($assignment) {
                $this->assignments->restoreAfterTermination($assignment);
            }

            $termination->update([
                'notes' => trim(implode("\n", array_filter([
                    $termination->notes,
                    'Cancelación de baja: '.$reason,
                ]))),
            ]);

            $this->notification->send([
                'type' => 'WorkerTermination',
                'action_by' => $actor->id,
                'model_action' => 'update',
                'model_id' => $termination->id,
                'data' => "Baja cancelada: {$worker->first_name} {$worker->last_name}. Revisa sus días sin captura.",
            ]);

            return $termination;
        }, 3);
    }

    public function rehire(Worker $worker, string $reason, User $actor): void
    {
        DB::transaction(function () use ($worker, $reason, $actor): void {
            $worker = Worker::query()->lockForUpdate()->findOrFail($worker->id);
            if ($worker->status !== 'terminated') {
                throw new DomainException('Solo se puede recontratar a un trabajador dado de baja.');
            }

            $reason = trim($reason);
            if ($reason === '') {
                throw new DomainException('El motivo de recontratación es obligatorio.');
            }

            $termination = $this->latestTermination($worker, true);
            $currentAssignment = $worker->currentAssignment;
            $worker->update(['status' => 'active', 'project_work_id' => null]);

            if ($currentAssignment instanceof WorkerAssignment) {
                $closeDate = today()->startOfDay();
                if ($currentAssignment->start_date->gt($closeDate)) {
                    $closeDate = $currentAssignment->start_date->copy();
                }
                $this->assignments->closeForRelease($currentAssignment, $closeDate, 'Recontratación sin asignación');
            }

            if ($termination) {
                $termination->update([
                    'notes' => trim(implode("\n", array_filter([
                        $termination->notes,
                        'Recontratación: '.$reason,
                    ]))),
                ]);
            }

            $this->notification->send([
                'type' => 'WorkerTermination',
                'action_by' => $actor->id,
                'model_action' => 'update',
                'model_id' => $termination?->id ?? $worker->id,
                'data' => "recontrató a {$worker->first_name} {$worker->last_name}.",
            ]);
        }, 3);
    }

    private function cancelRestRequestsAfter(Worker $worker, Carbon $terminationDate): void
    {
        $requests = RestRequest::query()
            ->where('worker_id', $worker->id)
            ->whereIn('status', ['pending', 'approved'])
            ->lockForUpdate()
            ->get();

        foreach ($requests as $request) {
            $dates = collect($request->status === 'approved'
                ? (! empty($request->approved_dates) ? $request->approved_dates : ($request->dates ?? []))
                : ($request->dates ?? []))
                ->map(fn ($date) => Carbon::parse($date)->toDateString())
                ->unique()
                ->values();
            $futureDates = $dates->filter(fn (string $date) => $date > $terminationDate->toDateString());

            if ($futureDates->isEmpty()) {
                continue;
            }

            $remainingDates = $dates->reject(fn (string $date) => $date > $terminationDate->toDateString())->values()->all();
            if ($remainingDates === []) {
                $request->update([
                    'status' => 'cancelled',
                    'resolution' => 'Cancelado por baja al '.$terminationDate->format('d/m'),
                    'resolved_by_user_id' => Auth::id(),
                    'resolved_at' => now(),
                ]);

                continue;
            }

            $request->update($request->status === 'approved'
                ? ['approved_dates' => $remainingDates]
                : ['dates' => $remainingDates]);
        }
    }

    private function cancelVacationsAfter(Worker $worker, Carbon $terminationDate): void
    {
        $vacations = WorkerVacation::query()
            ->where('worker_id', $worker->id)
            ->whereIn('status', ['requested', 'approved'])
            ->whereDate('end_date', '>', $terminationDate->toDateString())
            ->lockForUpdate()
            ->get();

        foreach ($vacations as $vacation) {
            if ($vacation->start_date->gt($terminationDate)) {
                $vacation->update([
                    'status' => 'cancelled',
                    'resolution' => 'Cancelada por baja al '.$terminationDate->format('d/m'),
                    'resolved_by_user_id' => Auth::id(),
                    'resolved_at' => now(),
                ]);

                continue;
            }

            $vacation->update([
                'end_date' => $terminationDate->toDateString(),
                'total_days' => $vacation->start_date->diffInDays($terminationDate) + 1,
            ]);
        }
    }

    private function markReleaseRequestsMoved(Worker $worker): void
    {
        WorkerReleaseRequest::query()
            ->where('worker_id', $worker->id)
            ->where('status', 'pending')
            ->lockForUpdate()
            ->get()
            ->each(fn (WorkerReleaseRequest $release) => $release->update([
                'status' => 'moved',
                'resolution' => 'Ya se movió por otra vía',
                'resolved_by_user_id' => Auth::id(),
                'resolved_at' => now(),
            ]));
    }

    private function assignmentClosedBy(Worker $worker, WorkerTermination $termination): ?WorkerAssignment
    {
        if (! $termination->project_work_id) {
            return null;
        }

        $assignment = WorkerAssignment::query()
            ->where('worker_id', $worker->id)
            ->where('project_work_id', $termination->project_work_id)
            ->where('status', 'closed')
            ->where('closed_reason', 'like', 'Baja (%')
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->first();

        if (! $assignment) {
            return null;
        }

        $latestAssignment = WorkerAssignment::query()
            ->where('worker_id', $worker->id)
            ->where('status', '!=', 'voided')
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->first();
        $expectedEndDate = Carbon::parse($termination->termination_date);
        if ($assignment->start_date->gt($expectedEndDate)) {
            $expectedEndDate = $assignment->start_date->copy();
        }

        return $latestAssignment?->id === $assignment->id
            && $assignment->end_date?->isSameDay($expectedEndDate)
                ? $assignment
                : null;
    }

    private function latestTermination(Worker $worker, bool $lock = false): ?WorkerTermination
    {
        $query = WorkerTermination::query()
            ->where('worker_id', $worker->id)
            ->orderByDesc('termination_date')
            ->orderByDesc('id');

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->first();
    }

    private function isInCurrentOrPreviousPayrollPeriod(WorkerTermination $termination): bool
    {
        $current = PayrollPeriod::query()
            ->where('status', 'open')
            ->whereDate('start_date', '<=', today())
            ->whereDate('end_date', '>=', today())
            ->orderByDesc('start_date')
            ->first();

        if (! $current) {
            return false;
        }

        $periods = [$current];
        $previous = PayrollPeriod::query()
            ->whereDate('end_date', '<', $current->start_date)
            ->orderByDesc('end_date')
            ->first();
        if ($previous) {
            $periods[] = $previous;
        }

        return collect($periods)->contains(
            fn (PayrollPeriod $period) => $termination->termination_date->betweenIncluded($period->start_date, $period->end_date)
        );
    }
}
