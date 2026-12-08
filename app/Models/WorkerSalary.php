<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class WorkerSalary extends Model
{
    protected $fillable = ['worker_id', 'effective_period_start', 'weekly_salary'];

    protected $casts = ['effective_period_start' => 'date', 'weekly_salary' => 'decimal:2'];

    public function worker(): BelongsTo
    {
        return $this->belongsTo(Worker::class);
    }

    public static function saveWorker(Worker $worker): Worker
    {
        return DB::transaction(function () use ($worker): Worker {
            $new = ! $worker->exists;
            $salary_changed = $worker->isDirty('weekly_salary');
            if ($salary_changed && ! $new) {
                $current = Worker::query()->lockForUpdate()->findOrFail($worker->id);
                $salary_changed = $current->weekly_salary !== $worker->weekly_salary;
            }

            $worker->save();
            if ($new || $salary_changed) {
                $period = today()->startOfWeek(Carbon::FRIDAY)->addWeeks($new ? 0 : 1);
                self::query()->upsert([[
                    'worker_id' => $worker->id, 'effective_period_start' => $period->toDateString(),
                    'weekly_salary' => $worker->weekly_salary,
                ]], ['worker_id', 'effective_period_start'], ['weekly_salary']);
            }

            return $worker;
        }, 3);
    }
}
