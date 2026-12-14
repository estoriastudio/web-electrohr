<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkerSupport extends Model
{
    protected $fillable = ['worker_id', 'date', 'from_project_work_id', 'to_project_work_id', 'fraction', 'set_by_user_id'];

    protected $casts = ['date' => 'date'];

    public function worker(): BelongsTo
    {
        return $this->belongsTo(Worker::class);
    }

    public function fromProjectWork(): BelongsTo
    {
        return $this->belongsTo(ProjectWork::class, 'from_project_work_id');
    }

    public function toProjectWork(): BelongsTo
    {
        return $this->belongsTo(ProjectWork::class, 'to_project_work_id');
    }

    public function setBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'set_by_user_id');
    }
}
