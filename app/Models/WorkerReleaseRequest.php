<?php

namespace App\Models;

use App\Models\Concerns\HasAccessScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkerReleaseRequest extends Model
{
    use HasAccessScope;

    public const REASONS = [
        'moved' => 'Se fue a otra Obra',
        'quit' => 'Renunció o dejó de venir',
        'other' => 'Otro motivo',
    ];

    public const STATUSES = [
        'pending' => 'Pendiente en RH',
        'reassigned' => 'Reasignado',
        'terminated' => 'Baja registrada',
        'unassigned' => 'Sin asignación',
        'moved' => 'Ya se movió por otra vía',
        'rejected' => 'Rechazada',
    ];

    protected $fillable = [
        'worker_id', 'worker_assignment_id', 'project_work_id', 'last_day', 'reason', 'note',
        'requested_by_user_id', 'status', 'resolved_by_user_id', 'resolved_at', 'resolution',
    ];

    protected $casts = ['last_day' => 'date', 'resolved_at' => 'datetime'];

    public function worker(): BelongsTo
    {
        return $this->belongsTo(Worker::class)->withTrashed();
    }

    public function workerAssignment(): BelongsTo
    {
        return $this->belongsTo(WorkerAssignment::class);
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

    public function scopeActionable(Builder $query): Builder
    {
        return $query->where('worker_release_requests.status', 'pending')
            ->whereHas('worker', fn (Builder $workers) => $workers->withoutTrashed()
                ->where('workers.status', '!=', 'terminated')
                ->whereHas('currentAssignment', fn (Builder $assignments) => $assignments
                    ->whereColumn('worker_assignments.id', 'worker_release_requests.worker_assignment_id')));
    }

    public function isActionable(): bool
    {
        return $this->status === 'pending'
            && ! $this->worker->trashed()
            && $this->worker->status !== 'terminated'
            && $this->worker->currentAssignment?->id === $this->worker_assignment_id;
    }

    public function statusLabel(): string
    {
        return $this->status === 'pending' && ! $this->isActionable()
            ? 'Ya se movió por otra vía'
            : self::STATUSES[$this->status];
    }

    public function applyAccessScope(Builder $query, string $scope, User $user): void
    {
        match ($scope) {
            'assigned_works' => $query->whereIn('worker_release_requests.project_work_id', $user->assignedProjectWorkIds()),
            default => $this->unsupportedAccessScope($scope),
        };
    }
}
