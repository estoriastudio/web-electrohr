<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollAdjustment extends Model
{
    protected $fillable = [
        'payroll_period_id', 'worker_id', 'origin_payroll_period_id', 'origin_payroll_project_id',
        'amount', 'concept', 'reason', 'source', 'created_by_user_id',
    ];

    protected $casts = ['amount' => 'decimal:2'];

    public function payrollPeriod(): BelongsTo
    {
        return $this->belongsTo(PayrollPeriod::class);
    }

    public function originPeriod(): BelongsTo
    {
        return $this->belongsTo(PayrollPeriod::class, 'origin_payroll_period_id');
    }

    public function originProject(): BelongsTo
    {
        return $this->belongsTo(PayrollProject::class, 'origin_payroll_project_id');
    }

    public function worker(): BelongsTo
    {
        return $this->belongsTo(Worker::class)->withTrashed();
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }
}
