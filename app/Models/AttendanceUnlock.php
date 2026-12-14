<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceUnlock extends Model
{
    protected $fillable = [
        'project_work_id', 'date', 'reason', 'granted_by_user_id', 'granted_at', 'expires_at',
        'revoked_at', 'revoked_by_user_id',
    ];

    protected $casts = [
        'date' => 'date', 'granted_at' => 'datetime', 'expires_at' => 'datetime', 'revoked_at' => 'datetime',
    ];

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('revoked_at')->where('expires_at', '>', now());
    }

    public function projectWork(): BelongsTo
    {
        return $this->belongsTo(ProjectWork::class);
    }

    public function grantedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by_user_id');
    }

    public function revokedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by_user_id');
    }
}
