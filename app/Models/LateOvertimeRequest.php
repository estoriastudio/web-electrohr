<?php

namespace App\Models;

use App\Models\Concerns\HasAccessScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LateOvertimeRequest extends Model
{
    use HasAccessScope;

    public const STATUSES = [
        'pending' => 'Por aprobar',
        'approved' => 'Aprobada',
        'rejected' => 'Rechazada',
    ];

    protected $fillable = [
        'worker_id', 'project_work_id', 'date', 'hours', 'reason', 'requested_by_user_id',
        'status', 'resolved_by_user_id', 'resolved_at', 'resolution',
    ];

    protected $casts = [
        'worker_id' => 'integer', 'project_work_id' => 'integer', 'requested_by_user_id' => 'integer',
        'date' => 'date', 'hours' => 'decimal:2', 'resolved_at' => 'datetime',
    ];

    public function worker(): BelongsTo
    {
        return $this->belongsTo(Worker::class);
    }

    public function projectWork(): BelongsTo
    {
        return $this->belongsTo(ProjectWork::class);
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }

    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by_user_id');
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', 'pending');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status];
    }

    public function applyAccessScope(Builder $query, string $scope, User $user): void
    {
        match ($scope) {
            'assigned_works' => $query->whereIn('late_overtime_requests.project_work_id', $user->assignedProjectWorkIds()),
            default => $this->unsupportedAccessScope($scope),
        };
    }
}
