<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollSetting extends Model
{
    protected $fillable = [
        'overtime_deadline_hour',
        'sunday_divisor',
        'sunday_bonus',
        'day_off_a_pct',
        'day_off_b_pct',
        'day_off_c_pct',
        'savings_payout_day',
        'updated_by_user_id',
        'change_reason',
    ];

    protected $casts = [
        'overtime_deadline_hour' => 'integer',
        'sunday_divisor' => 'decimal:2',
        'sunday_bonus' => 'decimal:2',
        'day_off_a_pct' => 'decimal:2',
        'day_off_b_pct' => 'decimal:2',
        'day_off_c_pct' => 'decimal:2',
        'updated_by_user_id' => 'integer',
    ];

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }

    public static function current(): self
    {
        $request = request();
        $cache_key = self::class.'.current';

        if (! $request->attributes->has($cache_key)) {
            $request->attributes->set($cache_key, static::query()->with('updatedBy')->firstOrFail());
        }

        return $request->attributes->get($cache_key);
    }
}
