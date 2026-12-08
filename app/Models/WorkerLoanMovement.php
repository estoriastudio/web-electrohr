<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class WorkerLoanMovement extends Model
{
    protected $fillable = [
        'worker_loan_id', 'type', 'period_start', 'project_id', 'amount',
        'reverses_movement_id', 'reason', 'user_id',
    ];

    protected $casts = [
        'period_start' => 'date',
        'amount' => 'decimal:2',
    ];

    public function workerLoan(): BelongsTo
    {
        return $this->belongsTo(WorkerLoan::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reverses_movement_id');
    }

    public function scopeApplied(Builder $query): Builder
    {
        return $query->where('type', 'installment')->whereDoesntHave('reversal');
    }
}
