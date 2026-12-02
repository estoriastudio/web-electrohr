<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceAlertReview extends Model
{
    protected $fillable = [
        'period_start',
        'alert_key',
        'note',
        'reviewed_by_user_id',
        'reviewed_at',
    ];

    protected $casts = [
        'period_start' => 'date',
        'reviewed_at' => 'datetime',
    ];

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }
}
