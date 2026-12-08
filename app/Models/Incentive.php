<?php

namespace App\Models;

use App\Models\Concerns\HasAccessScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Incentive extends Model
{
    use HasAccessScope;

    protected $fillable = [
        'worker_id',
        'category',
        'rate_type',
        'incentive_date',
        'project_work_id',
        'status',
        'notes',
    ];

    protected $casts = [
        'incentive_date' => 'date',
    ];

    public function worker(): BelongsTo
    {
        return $this->belongsTo(Worker::class);
    }

    public function applyAccessScope(Builder $query, string $scope, User $user): void
    {
        match ($scope) {
            'assigned_workers' => $query->whereHas('worker', fn (Builder $workers) => (new Worker)->applyAccessScope($workers, $scope, $user)),
            default => $this->unsupportedAccessScope($scope),
        };
    }
}
