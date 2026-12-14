<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollAdjustmentCompensation extends Model
{
    protected $table = 'payroll_adjustment_compensations';

    protected $fillable = ['original_adjustment_id', 'applied_adjustment_id', 'reason', 'created_by_user_id'];

    public function originalAdjustment(): BelongsTo
    {
        return $this->belongsTo(PayrollAdjustment::class, 'original_adjustment_id');
    }

    public function appliedAdjustment(): BelongsTo
    {
        return $this->belongsTo(PayrollAdjustment::class, 'applied_adjustment_id');
    }
}
