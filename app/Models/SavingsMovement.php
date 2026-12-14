<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class SavingsMovement extends Model
{
    protected $fillable = [
        'worker_id',
        'period_start',
        'project_id',
        'type',
        'amount',
        'payout_reason',
        'reason',
        'reverses_movement_id',
        'user_id',
    ];

    protected $casts = [
        'period_start' => 'date',
        'amount' => 'decimal:2',
    ];

    public function worker(): BelongsTo
    {
        return $this->belongsTo(Worker::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reversesMovement(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reverses_movement_id');
    }

    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reverses_movement_id');
    }

    public function scopeEffective(Builder $query): Builder
    {
        return $query->whereIn('type', ['opening', 'contribution', 'payout'])->whereDoesntHave('reversal');
    }
}
