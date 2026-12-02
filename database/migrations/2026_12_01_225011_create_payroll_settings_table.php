<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('payroll_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('overtime_deadline_hour')->default(10);
            $table->decimal('sunday_divisor', 10, 2)->default(6);
            $table->decimal('sunday_bonus', 10, 2)->default(50);
            $table->decimal('day_off_a_pct', 10, 2)->nullable();
            $table->decimal('day_off_b_pct', 10, 2)->nullable();
            $table->decimal('day_off_c_pct', 10, 2)->nullable();
            $table->string('savings_payout_day')->default('12-15');
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('change_reason')->nullable();
            $table->timestamps();
        });

        DB::table('payroll_settings')->insert([
            'overtime_deadline_hour' => 10,
            'sunday_divisor' => 6,
            'sunday_bonus' => 50,
            'day_off_a_pct' => null,
            'day_off_b_pct' => null,
            'day_off_c_pct' => null,
            'savings_payout_day' => '12-15',
            'updated_by_user_id' => null,
            'change_reason' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payroll_settings');
    }
};
