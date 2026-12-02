<?php

namespace App\Services;

use App\Models\Worker;
use App\Models\WorkerAssignment;
use App\Models\WorkerTermination;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;

class WorkerTerminationService
{
    public function __construct(private readonly WorkerAssignmentService $assignments) {}

    public function terminateAndCloseAssignment(Worker $worker, array $data): WorkerTermination
    {
        return DB::transaction(function () use ($worker, $data): WorkerTermination {
            $worker = Worker::query()->lockForUpdate()->findOrFail($worker->id);
            $assignment = $worker->currentAssignment;

            if (! $assignment instanceof WorkerAssignment || $assignment->id !== $data['worker_assignment_id']) {
                throw new DomainException('La asignación ya no está vigente.');
            }

            $this->assignments->closeForRelease($assignment, Carbon::parse($data['termination_date']), "Baja ({$data['reason']})");

            return $this->terminate($worker, $data);
        });
    }

    public function terminate(Worker $worker, array $data): WorkerTermination
    {
        return DB::transaction(function () use ($worker, $data): WorkerTermination {
            $worker = Worker::query()->lockForUpdate()->findOrFail($worker->id);
            $projectWorkId = $data['project_work_id'] ?? $worker->currentProjectWork()?->id;

            $termination = WorkerTermination::create([
                'worker_id' => $worker->id,
                'project_work_id' => $projectWorkId,
                'position_category_id' => $data['position_category_id'] ?? $worker->position_category_id,
                'salary' => $data['salary'] ?? $worker->weekly_salary,
                'termination_type' => $data['termination_type'],
                'reason' => $data['reason'] ?? null,
                'termination_date' => $data['termination_date'],
                'notes' => $data['notes'] ?? null,
            ]);

            $worker->update(['status' => 'terminated']);

            return $termination;
        });
    }
}