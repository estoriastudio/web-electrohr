<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StandingDeduction extends Model
{
    public const LABELS = ['alimony' => 'Pensión alimenticia', 'infonavit' => 'Infonavit', 'savings' => 'Caja de ahorro'];

    protected $fillable = ['worker_id', 'type', 'weekly_amount', 'from_period_start', 'until_period_start', 'reason', 'created_by_user_id'];

    protected $casts = [
        'weekly_amount' => 'decimal:2',
        'from_period_start' => 'date',
        'until_period_start' => 'date',
    ];

    public function worker(): BelongsTo
    {
        return $this->belongsTo(Worker::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function scopeForPeriod(Builder $query, CarbonInterface $period): Builder
    {
        $date = $period->toDateString();

        return $query->whereDate('from_period_start', '<=', $date)->where(
            fn (Builder $query) => $query->whereNull('until_period_start')->orWhereDate('until_period_start', '>', $date)
        );
    }
}
