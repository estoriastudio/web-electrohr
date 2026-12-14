<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FieldAuditItem extends Model
{
    protected $fillable = [
        'period_start',
        'worker_attendance_id',
        'generated_by_user_id',
        'result',
        'note',
        'checked_by_user_id',
        'checked_at',
    ];

    protected $casts = [
        'period_start' => 'date',
        'checked_at' => 'datetime',
    ];

    public function workerAttendance(): BelongsTo
    {
        return $this->belongsTo(WorkerAttendance::class);
    }

    public function generatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by_user_id');
    }

    public function checkedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by_user_id');
    }
}
