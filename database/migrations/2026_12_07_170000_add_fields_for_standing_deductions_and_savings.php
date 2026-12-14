<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('standing_deductions', function (Blueprint $table): void {
            $table->foreignId('worker_id')->constrained()->restrictOnDelete();
            $table->string('type');
            $table->decimal('weekly_amount', 10, 2);
            $table->date('from_period_start');
            $table->date('until_period_start')->nullable();
            $table->text('reason')->nullable();
            $table->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->index(['worker_id', 'type', 'from_period_start'], 'standing_deductions_worker_type_period_index');
        });

        Schema::table('savings_movements', fn (Blueprint $table) => $table->text('reason')->nullable());
        Schema::table('worker_terminations', fn (Blueprint $table) => $table->timestamp('cancelled_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('worker_terminations', fn (Blueprint $table) => $table->dropColumn('cancelled_at'));
        Schema::table('savings_movements', fn (Blueprint $table) => $table->dropColumn('reason'));
        Schema::table('standing_deductions', function (Blueprint $table): void {
            $table->dropForeign(['worker_id']);
            $table->dropForeign(['created_by_user_id']);
            $table->dropIndex('standing_deductions_worker_type_period_index');
            $table->dropColumn(['worker_id', 'type', 'weekly_amount', 'from_period_start', 'until_period_start', 'reason', 'created_by_user_id']);
        });
    }
};
