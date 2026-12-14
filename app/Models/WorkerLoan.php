<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkerLoan extends Model
{
    protected $fillable = [
        'worker_id', 'concept', 'amount', 'installment', 'periods', 'payee_type', 'payee_worker_id',
        'payee_id', 'source', 'granted_period_start', 'first_installment_period_start', 'status',
        'created_by_user_id', 'cancelled_by_user_id', 'cancelled_at', 'cancel_reason',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'installment' => 'decimal:2',
        'periods' => 'integer',
        'granted_period_start' => 'date',
        'first_installment_period_start' => 'date',
        'cancelled_at' => 'datetime',
    ];

    public function worker(): BelongsTo
    {
        return $this->belongsTo(Worker::class)->withTrashed()->withoutGlobalScope('exclude_merged');
    }

    public function payeeWorker(): BelongsTo
    {
        return $this->belongsTo(Worker::class, 'payee_worker_id')->withTrashed()->withoutGlobalScope('exclude_merged');
    }

    public function payee(): BelongsTo
    {
        return $this->belongsTo(Payee::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(WorkerLoanMovement::class);
    }

    public function appliedInstallments(): HasMany
    {
        return $this->hasMany(WorkerLoanMovement::class)->applied();
    }

    public function scopeWithBalance(Builder $query): Builder
    {
        return $query->withSum('appliedInstallments as applied_installments', 'amount');
    }

    public function balanceInCents(): int
    {
        $applied = array_key_exists('applied_installments', $this->getAttributes())
            ? $this->applied_installments
            : $this->appliedInstallments()->sum('amount');

        return (int) round(100 * ($this->amount - $applied));
    }

    public function recipientName(): ?string
    {
        if ($this->source === 'legacy') {
            return null;
        }

        if ($this->payee_type === 'payee') {
            return $this->payee->name;
        }

        $worker = $this->payee_type === 'worker' ? $this->payeeWorker : $this->worker;
        $payout = $worker->latestPayoutMethod;

        return match ($payout?->method) {
            'worker' => $payout->payeeWorker?->fullName(),
            'payee' => $payout->payee->name,
            default => $worker->fullName(),
        };
    }
}
