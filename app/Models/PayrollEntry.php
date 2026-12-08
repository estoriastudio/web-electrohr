<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollEntry extends Model
{
    protected $fillable = [
        'payroll_project_id', 'worker_id', 'overtime_approved_hours', 'incentive_letter', 'overtime_rate',
        'day_amounts', 'final_amount', 'final_base', 'final_reason', 'frozen_row', 'adjusted_amount',
    ];

    protected $casts = [
        'overtime_approved_hours' => 'decimal:2', 'overtime_rate' => 'decimal:2', 'day_amounts' => 'array',
        'final_amount' => 'decimal:2', 'final_base' => 'decimal:2', 'frozen_row' => 'array', 'adjusted_amount' => 'decimal:2',
    ];

    public function payrollProject(): BelongsTo
    {
        return $this->belongsTo(PayrollProject::class);
    }

    public function worker(): BelongsTo
    {
        return $this->belongsTo(Worker::class);
    }
}
