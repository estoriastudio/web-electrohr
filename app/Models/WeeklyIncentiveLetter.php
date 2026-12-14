<?php

namespace App\Models;

use App\Models\Concerns\HasAccessScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WeeklyIncentiveLetter extends Model
{
<<<<<<< HEAD:app/Models/WeeklyIncentiveLetter.php
    public const CATEGORIES = ['A', 'B', 'C', 'D', 'NA'];
=======
    use HasAccessScope;
>>>>>>> b02b3155b425109467c5dce3d92a38c87544180e:app/Models/WorkerVacation.php

    protected $fillable = [
        'worker_id',
        'payroll_period_start',
        'project_work_id',
        'category',
        'set_by',
    ];

    protected $casts = [
        'payroll_period_start' => 'date',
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
