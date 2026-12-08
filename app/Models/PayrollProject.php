<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollProject extends Model
{
    public const STATUS_LABELS = ['open' => 'En revisión', 'reviewed' => 'Revisado: con RH jefe', 'closed' => 'Cerrado por RH'];

    protected $fillable = [
        'payroll_period_id', 'project_id', 'status', 'sites_reviewed', 'review_snapshot',
        'reviewed_by_user_id', 'reviewed_at', 'closed_by_user_id', 'closed_at', 'frozen_total',
        'returned_comment', 'returned_by_user_id', 'returned_at',
    ];

    protected $casts = [
        'sites_reviewed' => 'array', 'review_snapshot' => 'array', 'reviewed_at' => 'datetime',
        'closed_at' => 'datetime', 'returned_at' => 'datetime', 'frozen_total' => 'decimal:2',
    ];

    public function payrollPeriod(): BelongsTo
    {
        return $this->belongsTo(PayrollPeriod::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function entries(): HasMany
    {
        return $this->hasMany(PayrollEntry::class);
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by_user_id');
    }
}
