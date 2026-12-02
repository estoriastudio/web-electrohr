<?php

namespace App\Services;

use App\Models\AttendanceBulkCapture;
use App\Models\AttendanceCorrection;
use App\Models\PayrollPeriod;
use App\Models\StaffRequestLine;
use App\Models\Worker;
use App\Models\WorkerAttendance;
use App\Models\WorkerOvertime;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class AttendanceControlsService
{
    public function inconsistencies(string $search = ''): Collection
    {
        return $this->unassignedWorkers($search)
            ->concat($this->multipleRequestWorkers($search))
            ->concat($this->pendingCorrections($search))
            ->sortBy(fn (array $row) => mb_strtolower($row['worker']->last_name.' '.$row['worker']->first_name))
            ->values();
    }

    public function inconsistencyCount(): int
    {
        return array_sum($this->inconsistencyCounts());
    }

    public function inconsistencyCounts(): array
    {
        return [
            'unassigned' => Worker::query()
                ->where('status', 'active')
                ->whereDoesntHave('currentAssignment')
                ->count(),
            'multiple_requests' => $this->multipleRequestWorkers('')->count(),
            'pending_correction' => AttendanceCorrection::query()->where('status', 'pending')->count(),
        ];
    }

    public function weeklyAlerts(PayrollPeriod $period): Collection
    {
        $start = $period->start_date->toDateString();
        $end = $period->end_date->toDateString();
        $workedIncidents = collect(WorkerAttendance::INCIDENTS)
            ->filter(fn (array $incident) => $incident['counts_as_worked'])
            ->keys()
            ->all();
        $workedDays = WorkerAttendance::query()
            ->whereNull('voided_at')
            ->whereBetween('date', [$start, $end])
            ->whereIn('incident', $workedIncidents)
            ->with('worker')
            ->get(['id', 'worker_id', 'date', 'incident'])
            ->groupBy('worker_id');
        $overtimeDays = WorkerOvertime::query()
            ->active()
            ->whereBetween('date', [$start, $end])
            ->where('hours', '>', 0)
            ->get(['worker_id', 'date'])
            ->groupBy('worker_id')
            ->map(fn (Collection $rows) => $rows->pluck('date')->map(fn (Carbon $date) => $date->toDateString())->unique()->values());
        $alerts = collect();

        foreach ($workedDays as $workerId => $rows) {
            $worker = $rows->first()->worker;
            if (! $worker) {
                continue;
            }

            $dates = $rows->pluck('date')->map(fn (Carbon $date) => $date->toDateString())->unique()->values();
            $workerOvertimeDays = $overtimeDays->get($workerId, collect());
            if ($dates->count() >= 4 && $dates->every(fn (string $date) => $workerOvertimeDays->contains($date))) {
                $alerts->push([
                    'key' => 'OT-'.$workerId,
                    'title' => 'Horas extra todos los días trabajados',
                    'subject' => "{$worker->first_name} {$worker->last_name}",
                    'detail' => $dates->count().' días trabajados; tiene horas extra en cada uno.',
                ]);
            }

            if ($dates->count() === 7) {
                $alerts->push([
                    'key' => '77-'.$workerId,
                    'title' => '7 de 7 días trabajados',
                    'subject' => "{$worker->first_name} {$worker->last_name}",
                    'detail' => 'Tiene incidencia trabajada en los siete días del periodo.',
                ]);
            }
        }

        AttendanceCorrection::query()
            ->whereBetween('created_at', [$period->start_date->startOfDay(), $period->end_date->endOfDay()])
            ->with('requestedBy')
            ->get()
            ->groupBy('requested_by_user_id')
            ->each(function (Collection $corrections, int|string $userId) use ($alerts): void {
                if ($corrections->count() < 3) {
                    return;
                }

                $user = $corrections->first()->requestedBy;
                $alerts->push([
                    'key' => 'CR-'.$userId,
                    'title' => 'Muchas solicitudes de corrección',
                    'subject' => $user?->name ?? 'Usuario eliminado',
                    'detail' => $corrections->count().' solicitudes de corrección en el periodo.',
                ]);
            });

        AttendanceBulkCapture::query()
            ->where('incident', 'attendance')
            ->where('roster_count', '>', 0)
            ->whereColumn('applied_count', 'roster_count')
            ->whereBetween('date', [$start, $end])
            ->with('user')
            ->get()
            ->groupBy('user_id')
            ->each(function (Collection $captures, int|string $userId) use ($alerts): void {
                $dates = $captures->pluck('date')->map(fn (Carbon $date) => $date->toDateString())->unique();
                if ($dates->count() < 3) {
                    return;
                }

                $alerts->push([
                    'key' => 'BK-'.$userId,
                    'title' => '100 % Asistencia en bloque',
                    'subject' => $captures->first()->user?->name ?? 'Usuario eliminado',
                    'detail' => 'Aplicó Asistencia en bloque a todo el padrón en '.$dates->count().' días.',
                ]);
            });

        return $alerts->sortBy(fn (array $alert) => $alert['title'].' '.$alert['subject'])->values();
    }

    public function sampleCandidates(PayrollPeriod $period): Collection
    {
        $workedIncidents = collect(WorkerAttendance::INCIDENTS)
            ->filter(fn (array $incident) => $incident['counts_as_worked'])
            ->keys()
            ->all();

        return WorkerAttendance::query()
            ->whereNull('voided_at')
            ->whereBetween('date', [$period->start_date->toDateString(), $period->end_date->toDateString()])
            ->whereDate('date', '<', today())
            ->whereIn('incident', $workedIncidents)
            ->whereHas('projectWork', fn (Builder $works) => $works->where('is_office', false))
            ->with(['worker', 'projectWork'])
            ->get();
    }

    private function unassignedWorkers(string $search): Collection
    {
        return Worker::query()
            ->where('status', 'active')
            ->whereDoesntHave('currentAssignment')
            ->when($search !== '', fn (Builder $query) => $this->filterWorkerName($query, $search))
            ->with('positionCategory')
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get()
            ->map(fn (Worker $worker) => [
                'type' => 'unassigned',
                'type_label' => 'Activo sin asignación',
                'worker' => $worker,
                'detail' => 'No tiene asignación vigente.',
                'action_label' => 'Asignar',
                'action_url' => route('human_resources.worker-assignments.index', [
                    'tab' => 'unassigned',
                    'search' => "{$worker->first_name} {$worker->last_name}",
                ]),
            ]);
    }

    private function multipleRequestWorkers(string $search): Collection
    {
        $lines = StaffRequestLine::query()
            ->where('status', 'pending')
            ->whereHas('staffRequest', fn (Builder $requests) => $requests->where('status', 'sent'))
            ->when($search !== '', fn (Builder $query) => $query->whereHas('worker', fn (Builder $workers) => $this->filterWorkerName($workers, $search)))
            ->with(['worker.currentAssignment.projectWork', 'staffRequest.projectWork'])
            ->get()
            ->groupBy('worker_id');

        return $lines->map(function (Collection $workerLines): ?array {
            $worker = $workerLines->first()->worker;
            if (! $worker) {
                return null;
            }

            $works = $workerLines->map(fn (StaffRequestLine $line) => $line->staffRequest->projectWork)
                ->filter()
                ->unique('id')
                ->values();
            $currentWork = $worker->currentAssignment?->projectWork;
            $hasConflictingRequest = $works->count() > 1
                || ($currentWork && $works->contains(fn ($work) => $work->id !== $currentWork->id));
            if (! $hasConflictingRequest) {
                return null;
            }

            $requestWorkIds = $works->pluck('id')->all();
            $workNames = $works->map(fn ($work) => 'pedido por '.$work->name)->implode(' · ');
            $currentLabel = $currentWork ? 'vigente en '.$currentWork->name : 'sin asignación vigente';

            return [
                'type' => 'multiple_requests',
                'type_label' => 'Solicitado por más de una Obra',
                'worker' => $worker,
                'detail' => $currentLabel.' · '.$workNames,
                'action_label' => 'Asignar aquí',
                'action_url' => route('human_resources.worker-assignments.index', [
                    'tab' => 'conflicts',
                    'project_work_id' => $requestWorkIds[0] ?? '',
                ]),
            ];
        })->filter()->values();
    }

    private function pendingCorrections(string $search): Collection
    {
        return AttendanceCorrection::query()
            ->where('status', 'pending')
            ->when($search !== '', fn (Builder $query) => $query->whereHas('worker', fn (Builder $workers) => $this->filterWorkerName($workers, $search)))
            ->with(['worker', 'projectWork', 'requestedBy'])
            ->latest('created_at')
            ->get()
            ->map(function (AttendanceCorrection $correction): array {
                $incidentLabel = fn (?string $incident) => WorkerAttendance::INCIDENTS[$incident]['label'] ?? 'Sin captura';
                $dates = collect($correction->dates ?? [])
                    ->map(fn (string $date) => Carbon::parse($date)->format('d/m'))
                    ->implode(', ');
                $currentIncident = $incidentLabel($correction->current_incident);
                $newIncident = $incidentLabel($correction->new_incident);
                $requester = $correction->requestedBy?->name ?? 'Usuario eliminado';

                return [
                    'type' => 'pending_correction',
                    'type_label' => 'Corrección pendiente',
                    'worker' => $correction->worker,
                    'detail' => "{$dates}: {$currentIncident} → {$newIncident} · Pidió {$requester}: {$correction->reason}",
                    'action_label' => 'Aprobar o rechazar',
                    'action_url' => route('human_resources.worker-assignments.index', ['tab' => 'conflicts']),
                ];
            });
    }

    private function filterWorkerName(Builder $query, string $search): Builder
    {
        return $query->where(function (Builder $workers) use ($search): void {
            $workers->where('first_name', 'like', '%'.$search.'%')
                ->orWhere('last_name', 'like', '%'.$search.'%')
                ->orWhere('nickname', 'like', '%'.$search.'%');
        });
    }
}
