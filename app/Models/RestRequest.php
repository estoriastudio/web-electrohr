<?php

namespace App\Models;

use App\Models\Concerns\HasAccessScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RestRequest extends Model
{
    use HasAccessScope;

    protected $fillable = [
        'worker_id',
        'project_work_id',
        'dates',
        'approved_dates',
        'rejected_dates',
        'reason',
        'proposed_by_user_id',
        'status',
        'resolved_by_user_id',
        'resolved_at',
        'resolution',
    ];

    protected $casts = [
        'dates' => 'array',
        'approved_dates' => 'array',
        'rejected_dates' => 'array',
        'resolved_at' => 'datetime',
    ];

    public function worker(): BelongsTo
    {
        return $this->belongsTo(Worker::class);
    }

    public function projectWork(): BelongsTo
    {
        return $this->belongsTo(ProjectWork::class);
    }

    public function proposedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proposed_by_user_id');
    }

    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by_user_id');
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', 'pending');
    }

    public function statusLabel(bool $expired = false): string
    {
        if ($expired && $this->status === 'pending') {
            return 'Vencido';
        }

        return [
            'pending' => 'Por aprobar',
            'approved' => 'Aprobado',
            'rejected' => 'Rechazado: el día queda como Falta',
            'cancelled' => 'Cancelado por baja',
        ][$this->status];
    }

    public function applyAccessScope(Builder $query, string $scope, User $user): void
    {
        match ($scope) {
            'assigned_works' => $query->whereIn('rest_requests.project_work_id', $user->assignedProjectWorkIds()),
            default => $this->unsupportedAccessScope($scope),
        };
    }
}
