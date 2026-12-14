<?php

namespace App\Models;

use App\Models\Concerns\HasAccessScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkerVacation extends Model
{
    use HasAccessScope;

    protected $fillable = [
        'worker_id',
        'start_date',
        'end_date',
        'total_days',
        'request_date',
        'status',
        'notes',
        'requested_by_user_id',
        'resolved_by_user_id',
        'resolved_at',
        'resolution',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'request_date' => 'date',
        'resolved_at' => 'datetime',
    ];

    public function worker(): BelongsTo
    {
        return $this->belongsTo(Worker::class);
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }

    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by_user_id');
    }

    public function isTaken(): bool
    {
        return $this->status === 'approved' && $this->start_date?->lte(today()) === true;
    }

    public function statusLabel(): string
    {
        if ($this->isTaken()) {
            return 'Tomada';
        }

        return [
            'requested' => 'Por aprobar',
            'approved' => 'Aprobada',
            'rejected' => 'Rechazada',
            'cancelled' => 'Cancelada',
        ][$this->status] ?? 'Sin definir';
    }

    public function applyAccessScope(Builder $query, string $scope, User $user): void
    {
        match ($scope) {
            'assigned_workers' => $query->whereHas('worker', fn (Builder $workers) => (new Worker)->applyAccessScope($workers, $scope, $user)),
            default => $this->unsupportedAccessScope($scope),
        };
    }
}
