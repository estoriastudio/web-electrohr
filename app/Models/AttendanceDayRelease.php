<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceDayRelease extends Model
{
    protected $fillable = ['project_work_id', 'date', 'released_by_user_id', 'released_at'];

    protected $casts = ['date' => 'date', 'released_at' => 'datetime'];

    public function projectWork(): BelongsTo
    {
        return $this->belongsTo(ProjectWork::class);
    }

    public function releasedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'released_by_user_id');
    }
}
