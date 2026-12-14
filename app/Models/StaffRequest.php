<?php

namespace App\Models;

use App\Models\Concerns\HasAccessScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StaffRequest extends Model
{
    use HasAccessScope;

    protected $fillable = [
        'project_work_id',
        'requested_by_user_id',
        'start_date',
        'status',
        'sent_at',
    ];

    protected $casts = [
        'start_date' => 'date',
        'sent_at' => 'datetime',
    ];

    public function projectWork(): BelongsTo
    {
        return $this->belongsTo(ProjectWork::class);
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(StaffRequestLine::class);
    }

    public function applyAccessScope(Builder $query, string $scope, User $user): void
    {
        match ($scope) {
            'assigned_works' => $query->whereIn('staff_requests.project_work_id', $user->assignedProjectWorkIds()),
            default => $this->unsupportedAccessScope($scope),
        };
    }
}
