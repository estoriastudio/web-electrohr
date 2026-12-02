<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceBulkCapture extends Model
{
    protected $fillable = ['project_work_id', 'date', 'incident', 'applied_count', 'roster_count', 'user_id'];

    protected $casts = ['date' => 'date', 'applied_count' => 'integer', 'roster_count' => 'integer'];

    public function projectWork(): BelongsTo
    {
        return $this->belongsTo(ProjectWork::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
