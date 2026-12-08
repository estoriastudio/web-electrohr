<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_periods', function (Blueprint $table): void {
            $table->date('early_cutoff_date')->nullable();
            $table->text('early_cutoff_reason')->nullable();
            $table->foreignId('early_cutoff_set_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('early_cutoff_set_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('payroll_periods', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('early_cutoff_set_by_user_id');
            $table->dropColumn([
                'early_cutoff_date',
                'early_cutoff_reason',
                'early_cutoff_set_at',
            ]);
        });
    }
};
