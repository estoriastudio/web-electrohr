<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PositionCategory extends Model
{
    protected $fillable = [
        'name',
        'active',
        'notes',
    ];

    protected $casts = [
        'active' => 'boolean',
    ];

    public function workers(): HasMany
    {
        return $this->hasMany(Worker::class);
    }

    public function terminations(): HasMany
    {
        return $this->hasMany(WorkerTermination::class);
    }
<<<<<<< HEAD
=======

    public function payrollLines(): HasMany
    {
        return $this->hasMany(PayrollLine::class);
    }

    public function pieceworkWeeklyEntries(): HasMany
    {
        return $this->hasMany(PieceworkWeeklyEntry::class);
    }
>>>>>>> b02b3155b425109467c5dce3d92a38c87544180e
}
