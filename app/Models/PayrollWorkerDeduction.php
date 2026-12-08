<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollWorkerDeduction extends Model
{
    protected $fillable = [
        'payroll_period_id', 'worker_id', 'reimbursement', 'reimbursement_concept', 'material',
        'loan', 'alimony', 'infonavit', 'savings', 'other', 'other_concept',
    ];

    protected $casts = [
        'reimbursement' => 'decimal:2', 'material' => 'decimal:2', 'loan' => 'decimal:2', 'alimony' => 'decimal:2',
        'infonavit' => 'decimal:2', 'savings' => 'decimal:2', 'other' => 'decimal:2',
    ];

    public function payrollPeriod(): BelongsTo
    {
        return $this->belongsTo(PayrollPeriod::class);
    }

    public function worker(): BelongsTo
    {
        return $this->belongsTo(Worker::class);
    }
}
