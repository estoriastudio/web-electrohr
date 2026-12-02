<?php

namespace App\Models;

use App\Models\Concerns\HasAccessScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkerAttendance extends Model
{
    use HasAccessScope;

    protected $fillable = [
        'worker_id',
        'worker_group_id',
        'date',
        'week_number',
        'year',
        'role',
        'notes',
    ];

    protected $casts = [
        'date' => 'date',
    ];

    public function worker(): BelongsTo
    {
        return $this->belongsTo(Worker::class);
    }

    public function workerGroup(): BelongsTo
    {
        return $this->belongsTo(WorkerGroup::class);
    }

    public function applyAccessScope(Builder $query, string $scope, User $user): void
    {
        match ($scope) {
            'assigned_works' => $query->whereHas('workerGroup', fn (Builder $groups) => $groups
                ->whereIn('worker_groups.project_work_id', $user->assignedProjectWorkIds())),
            default => $this->unsupportedAccessScope($scope),
        };
    }
}
