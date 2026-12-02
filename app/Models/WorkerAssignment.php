<?php

namespace App\Models;

use App\Models\Concerns\HasAccessScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class WorkerAssignment extends Model
{
    use HasAccessScope;

    protected $fillable = [
        'worker_id',
        'project_work_id',
        'worker_group_id',
        'start_date',
        'end_date',
        'status',
        'is_provisional',
        'source',
        'replaced_assignment_id',
        'closed_reason',
        'approved_by_user_id',
        'approved_at',
        'voided_by_user_id',
        'voided_at',
        'void_reason',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'is_provisional' => 'boolean',
        'approved_at' => 'datetime',
        'voided_at' => 'datetime',
    ];

    public function worker(): BelongsTo
    {
        return $this->belongsTo(Worker::class);
    }

    public function pendingReleaseRequest(): HasOne
    {
        return $this->hasOne(WorkerReleaseRequest::class)->where('status', 'pending');
    }

    public function projectWork(): BelongsTo
    {
        return $this->belongsTo(ProjectWork::class);
    }

    public function workerGroup(): BelongsTo
    {
        return $this->belongsTo(WorkerGroup::class);
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_user_id');
    }

    public function replacedAssignment(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replaced_assignment_id');
    }

    public function applyAccessScope(Builder $query, string $scope, User $user): void
    {
        match ($scope) {
            'assigned_works' => $query->whereIn('worker_assignments.project_work_id', $user->assignedProjectWorkIds()),
            default => $this->unsupportedAccessScope($scope),
        };
    }
}
