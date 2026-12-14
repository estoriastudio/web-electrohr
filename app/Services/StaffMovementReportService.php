<?php

namespace App\Services;

use App\Models\Project;
use App\Models\PositionCategory;
use App\Models\ProjectWork;
use App\Models\Worker;
use App\Models\WorkerAssignment;
use App\Models\WorkerGroup;
use App\Models\WorkerTermination;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class StaffMovementReportService
{
    public function build(array $filters): array
    {
        $from = Carbon::parse($filters['from'])->startOfDay();
        $to = Carbon::parse($filters['to'])->endOfDay();
        $events = $this->events($from, $to, $filters);
        $buckets = $this->buckets($from, $to, $filters['period_by']);
        $events = $events->map(function (array $event) use ($filters): array {
            $event['bucket_key'] = $this->bucketKey($event['date'], $filters['period_by']);

            return $event;
        });
        $rows = $events->groupBy('row_key')->map(function (Collection $rowEvents, string $key) use ($buckets): array {
            $cells = [];
            $totals = ['hires' => 0, 'terminations' => 0, 'net' => 0];

            foreach ($buckets as $bucket) {
                $bucketEvents = $rowEvents->where('bucket_key', $bucket['key']);
                $hires = $bucketEvents->where('type', 'hire')->count();
                $terminations = $bucketEvents->where('type', 'termination')->count();
                $cells[$bucket['key']] = [
                    'hires' => $hires,
                    'terminations' => $terminations,
                    'net' => $hires - $terminations,
                ];
                $totals['hires'] += $hires;
                $totals['terminations'] += $terminations;
                $totals['net'] += $hires - $terminations;
            }

            return [
                'key' => $key,
                'label' => $rowEvents->first()['row_label'],
                'cells' => $cells,
                'totals' => $totals,
            ];
        })->sortBy(fn (array $row) => mb_strtolower($row['label']))->values();
        $columnTotals = [];
        foreach ($buckets as $bucket) {
            $hires = $events->where('bucket_key', $bucket['key'])->where('type', 'hire')->count();
            $terminations = $events->where('bucket_key', $bucket['key'])->where('type', 'termination')->count();
            $columnTotals[$bucket['key']] = [
                'hires' => $hires,
                'terminations' => $terminations,
                'net' => $hires - $terminations,
            ];
        }

        return [
            'events' => $events->sortByDesc('date')->values(),
            'buckets' => $buckets,
            'rows' => $rows,
            'column_totals' => $columnTotals,
            'totals' => [
                'hires' => $events->where('type', 'hire')->count(),
                'terminations' => $events->where('type', 'termination')->count(),
                'net' => $events->where('type', 'hire')->count() - $events->where('type', 'termination')->count(),
            ],
        ];
    }

    public function filterOptions(): array
    {
        return [
            'projects' => Project::query()->orderBy('name')->get(['id', 'name']),
            'projectWorks' => ProjectWork::query()->with('project')->orderBy('name')->get(['id', 'project_id', 'name']),
            'workerGroups' => WorkerGroup::query()->orderBy('name')->get(['id', 'name']),
            'positionCategories' => PositionCategory::query()->orderBy('name')->get(['id', 'name']),
        ];
    }

    private function events(Carbon $from, Carbon $to, array $filters): Collection
    {
        $events = collect();
        $workers = Worker::query()
            ->where(fn (Builder $query) => $query
                ->whereBetween('hire_date', [$from->toDateString(), $to->toDateString()])
                ->orWhereBetween('field_start_date', [$from->toDateString(), $to->toDateString()]))
            ->with([
                'positionCategory',
                'fieldProjectWork.project',
                'assignments' => fn (HasMany $assignments) => $assignments
                    ->whereDate('start_date', '<=', $to->toDateString())
                    ->where('status', '!=', 'voided')
                    ->orderByDesc('start_date')
                    ->orderByDesc('id'),
                'assignments.projectWork.project',
                'assignments.workerGroup',
                'groups',
            ])
            ->get();

        foreach ($workers as $worker) {
            $date = $worker->field_registered_at && $worker->field_start_date
                ? $worker->field_start_date
                : $worker->hire_date;
            if (! $date || $date->lt($from) || $date->gt($to)) {
                continue;
            }

            $assignment = $this->assignmentAt($worker->assignments, $date);
            $work = $assignment?->projectWork ?? ($worker->field_registered_at ? $worker->fieldProjectWork : null);
            $reason = $worker->field_registered_at ? 'Alta en obra' : 'Contratación';
            $event = $this->makeEvent('hire', $date, $worker, $work, $this->groupAt($worker, $date, $assignment), $worker->positionCategory, $reason, $filters);
            if ($event) {
                $events->push($event);
            }
        }

        $terminations = WorkerTermination::query()
            ->whereBetween('termination_date', [$from->toDateString(), $to->toDateString()])
            ->where(fn (Builder $query) => $query
                ->whereNull('notes')
                ->orWhere('notes', 'not like', '%Cancelación de baja:%'))
            ->with([
                'worker.positionCategory',
                'worker.assignments' => fn (HasMany $assignments) => $assignments
                    ->whereDate('start_date', '<=', $to->toDateString())
                    ->where('status', '!=', 'voided')
                    ->orderByDesc('start_date')
                    ->orderByDesc('id'),
                'worker.assignments.projectWork.project',
                'worker.assignments.workerGroup',
                'worker.groups',
                'positionCategory',
                'projectWork.project',
            ])
            ->get();

        foreach ($terminations as $termination) {
            $worker = $termination->worker;
            if (! $worker) {
                continue;
            }

            $date = $termination->termination_date;
            $assignment = $this->assignmentAt($worker->assignments, $date);
            $work = $assignment?->projectWork ?? $termination->projectWork;
            $category = $termination->positionCategory ?? $worker->positionCategory;
            $reason = trim((string) $termination->reason) ?: $this->terminationTypeLabel($termination->termination_type);
            $event = $this->makeEvent('termination', $date, $worker, $work, $this->groupAt($worker, $date, $assignment), $category, $reason, $filters);
            if ($event) {
                $events->push($event);
            }
        }

        return $events;
    }

    private function makeEvent(
        string $type,
        Carbon $date,
        Worker $worker,
        ?ProjectWork $work,
        ?WorkerGroup $group,
        ?PositionCategory $category,
        string $reason,
        array $filters,
    ): ?array {
        if (($filters['type'] !== 'all' && $filters['type'] !== $type)
            || ($filters['project_id'] && (int) $work?->project_id !== (int) $filters['project_id'])
            || ($filters['project_work_id'] && (int) $work?->id !== (int) $filters['project_work_id'])
            || ($filters['worker_group_id'] && (int) $group?->id !== (int) $filters['worker_group_id'])
            || ($filters['position_category_id'] && (int) $category?->id !== (int) $filters['position_category_id'])
            || ($filters['reason'] !== '' && ! str_contains(mb_strtolower($reason), mb_strtolower($filters['reason'])))) {
            return null;
        }

        [$rowId, $rowLabel] = match ($filters['group_by']) {
            'project' => [$work?->project_id ?? 'none', $work?->project?->name ?? 'Sin proyecto'],
            'group' => [$group?->id ?? 'none', $group?->name ?? 'Sin cuadrilla'],
            'position' => [$category?->id ?? 'none', $category?->name ?? 'Sin cargo'],
            'reason' => [mb_strtolower($reason), $reason],
            default => [$work?->id ?? 'none', $work?->name ?? 'Sin Obra'],
        };

        return [
            'date' => $date,
            'type' => $type,
            'type_label' => $type === 'hire' ? 'Alta' : 'Baja',
            'worker' => $worker,
            'work' => $work,
            'group' => $group,
            'category' => $category,
            'reason' => $reason,
            'row_key' => $filters['group_by'].':'.$rowId,
            'row_label' => $rowLabel,
        ];
    }

    /**
     * Cuadrilla de la persona en esa fecha (las cuadrillas son globales, HR-020): la membresía vigente ese día;
     * si no hay, la de la asignación; y para una baja, la última cuadrilla en la que estuvo.
     */
    private function groupAt(Worker $worker, Carbon $date, ?WorkerAssignment $assignment): ?WorkerGroup
    {
        $memberships = $worker->groups->sortByDesc(fn (WorkerGroup $group) => (string) $group->pivot->joined_at);
        $day = $date->toDateString();

        return $memberships->first(fn (WorkerGroup $group) => substr((string) $group->pivot->joined_at, 0, 10) <= $day
                && ($group->pivot->left_at === null || substr((string) $group->pivot->left_at, 0, 10) >= $day))
            ?? $assignment?->workerGroup
            ?? $memberships->first(fn (WorkerGroup $group) => substr((string) $group->pivot->joined_at, 0, 10) <= $day);
    }

    private function assignmentAt(Collection $assignments, Carbon $date): ?WorkerAssignment
    {
        return $assignments
            ->filter(fn (WorkerAssignment $assignment) => $assignment->start_date?->lte($date))
            ->sortByDesc(fn (WorkerAssignment $assignment) => $assignment->start_date->format('Y-m-d').'|'.str_pad((string) $assignment->id, 12, '0', STR_PAD_LEFT))
            ->first();
    }

    private function buckets(Carbon $from, Carbon $to, string $periodBy): array
    {
        $buckets = [];
        if ($periodBy === 'month') {
            $start = $from->copy()->startOfMonth();
            while ($start->lte($to)) {
                $buckets[] = [
                    'key' => $start->format('Y-m'),
                    'label' => $start->locale('es')->translatedFormat('M Y'),
                ];
                $start->addMonth()->startOfMonth();
            }

            return $buckets;
        }

        $daysFromFriday = ($from->dayOfWeek - Carbon::FRIDAY + 7) % 7;
        $start = $from->copy()->subDays($daysFromFriday)->startOfDay();
        while ($start->lte($to)) {
            $end = $start->copy()->addDays(6);
            $buckets[] = [
                'key' => $start->toDateString(),
                'label' => $start->format('d/m').'–'.$end->format('d/m/Y'),
            ];
            $start->addWeek();
        }

        return $buckets;
    }

    private function bucketKey(Carbon $date, string $periodBy): string
    {
        if ($periodBy === 'month') {
            return $date->format('Y-m');
        }

        $daysFromFriday = ($date->dayOfWeek - Carbon::FRIDAY + 7) % 7;

        return $date->copy()->subDays($daysFromFriday)->toDateString();
    }

    private function terminationTypeLabel(string $type): string
    {
        return [
            'resignation' => 'Renuncia',
            'dismissal' => 'Despido',
            'rest' => 'Descanso',
        ][$type] ?? 'Baja';
    }
}
