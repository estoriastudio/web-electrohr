<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollPeriod extends Model
{
    protected $fillable = [
        'week_number',
        'year',
        'start_date',
        'end_date',
        'cutoff_date',
        'early_cutoff_date',
        'early_cutoff_reason',
        'early_cutoff_set_by_user_id',
        'early_cutoff_set_at',
        'status',
        'authorized_by',
        'authorized_at',
        'authorized_amount',
        'loans_amount',
        'dispersion',
        'dispersion_checksum',
        'notes',
    ];

    /** Estatus del periodo; la autorización de Dirección va entre cerrada y pagada (Fase 4, V-02). */
    public const STATUS_LABELS = [
        'open' => 'Abierto',
        'closed' => 'Cerrado, por autorizar',
        'authorized' => 'Autorizado por Dirección',
        'paid' => 'Pagado',
    ];

    public function authorizedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'authorized_by');
    }

    public function earlyCutoffSetBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'early_cutoff_set_by_user_id');
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(PayrollAdjustment::class);
    }

    protected $casts = [
        'authorized_at' => 'datetime',
        'authorized_amount' => 'decimal:2',
        'loans_amount' => 'decimal:2',
        'dispersion' => 'array',
        'start_date' => 'date',
        'end_date' => 'date',
        'cutoff_date' => 'date',
        'early_cutoff_date' => 'date',
        'early_cutoff_set_at' => 'datetime',
    ];

}
