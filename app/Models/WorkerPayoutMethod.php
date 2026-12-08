<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkerPayoutMethod extends Model
{
    protected $fillable = [
        'worker_id',
        'method',
        'payee_worker_id',
        'payee_id',
        'reason',
        'set_by_user_id',
    ];

    protected $casts = [
        'worker_id' => 'integer',
        'payee_worker_id' => 'integer',
        'payee_id' => 'integer',
        'set_by_user_id' => 'integer',
    ];

    public function worker(): BelongsTo
    {
        return $this->belongsTo(Worker::class);
    }

    public function payeeWorker(): BelongsTo
    {
        return $this->belongsTo(Worker::class, 'payee_worker_id');
    }

    public function payee(): BelongsTo
    {
        return $this->belongsTo(Payee::class);
    }

    public function setBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'set_by_user_id');
    }
}
