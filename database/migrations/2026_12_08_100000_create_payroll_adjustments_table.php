<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_adjustments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payroll_period_id')->constrained()->restrictOnDelete();
            $table->foreignId('worker_id')->constrained()->restrictOnDelete();
            $table->foreignId('origin_payroll_period_id')->constrained('payroll_periods')->restrictOnDelete();
            $table->foreignId('origin_payroll_project_id')->nullable()->constrained('payroll_projects')->restrictOnDelete();
            $table->decimal('amount', 10, 2);
            $table->string('concept');
            $table->text('reason');
            $table->string('source');
            $table->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['payroll_period_id', 'worker_id']);
        });

        Schema::create('payroll_adjustment_compensations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('original_adjustment_id')->unique()->constrained('payroll_adjustments')->restrictOnDelete();
            $table->foreignId('applied_adjustment_id')->nullable()->unique()->constrained('payroll_adjustments')->restrictOnDelete();
            $table->text('reason');
            $table->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_adjustment_compensations');
        Schema::dropIfExists('payroll_adjustments');
    }
};
