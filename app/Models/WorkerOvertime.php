<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkerOvertime extends Model
{
    public const SOURCE_FIELD = 'field';

    public const SOURCE_HR = 'hr';

    public const SOURCE_LATE = 'late';

    protected $fillable = [
        'worker_id', 'date', 'project_work_id', 'charge_project_work_id', 'hours', 'source',
        'captured_by_user_id', 'captured_at', 'change_reason', 'voided_at', 'voided_by_user_id',
    ];

    protected $casts = [
        'worker_id' => 'integer', 'project_work_id' => 'integer', 'charge_project_work_id' => 'integer',
        'date' => 'date', 'hours' => 'decimal:2', 'captured_at' => 'datetime', 'voided_at' => 'datetime'];

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('voided_at');
    }

    public function worker(): BelongsTo
    {
        return $this->belongsTo(Worker::class);
    }

    public function projectWork(): BelongsTo
    {
        return $this->belongsTo(ProjectWork::class);
    }

    public function chargeProjectWork(): BelongsTo
    {
        return $this->belongsTo(ProjectWork::class, 'charge_project_work_id');
    }

    public function capturedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'captured_by_user_id');
    }
}
