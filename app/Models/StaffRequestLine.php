<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffRequestLine extends Model
{
    protected $fillable = [
        'staff_request_id',
        'worker_id',
        'worker_group_id',
        'status',
        'effective_date',
        'worker_assignment_id',
        'resolved_by_user_id',
        'resolved_at',
        'resolution',
    ];

    protected $casts = [
        'effective_date' => 'date',
        'resolved_at' => 'datetime',
    ];

    public function staffRequest(): BelongsTo
    {
        return $this->belongsTo(StaffRequest::class);
    }

    public function worker(): BelongsTo
    {
        return $this->belongsTo(Worker::class);
    }

    public function workerGroup(): BelongsTo
    {
        return $this->belongsTo(WorkerGroup::class);
    }

    public function workerAssignment(): BelongsTo
    {
        return $this->belongsTo(WorkerAssignment::class);
    }

    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by_user_id');
    }
}
