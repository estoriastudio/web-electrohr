<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('worker_loans', function (Blueprint $table): void {
            $table->foreignId('worker_id')->constrained()->restrictOnDelete();
            $table->string('concept')->default('Préstamo personal');
            $table->decimal('amount', 10, 2);
            $table->decimal('installment', 10, 2);
            $table->unsignedInteger('periods');
            $table->string('payee_type');
            $table->foreignId('payee_worker_id')->nullable()->constrained('workers')->restrictOnDelete();
            $table->foreignId('payee_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('source');
            $table->date('granted_period_start')->nullable();
            $table->date('first_installment_period_start');
            $table->string('status')->default('active');
            $table->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('cancelled_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancel_reason')->nullable();
            $table->index(['status', 'granted_period_start']);
        });

        Schema::table('worker_loan_movements', function (Blueprint $table): void {
            $table->foreignId('worker_loan_id')->constrained()->restrictOnDelete();
            $table->string('type');
            $table->date('period_start');
            $table->foreignId('project_id')->nullable()->constrained()->restrictOnDelete();
            $table->decimal('amount', 10, 2);
            $table->foreignId('reverses_movement_id')->nullable()->constrained('worker_loan_movements')->restrictOnDelete();
            $table->unique('reverses_movement_id');
            $table->text('reason')->nullable();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->index(['project_id', 'period_start', 'type'], 'loan_movements_project_period_type_index');
        });
    }

    public function down(): void
    {
        Schema::table('worker_loan_movements', function (Blueprint $table): void {
            foreach (['worker_loan_id', 'project_id', 'reverses_movement_id', 'user_id'] as $column) {
                $table->dropForeign([$column]);
            }
            $table->dropUnique(['reverses_movement_id']);
            $table->dropIndex('loan_movements_project_period_type_index');
            $table->dropColumn(['worker_loan_id', 'type', 'period_start', 'project_id', 'amount', 'reverses_movement_id', 'reason', 'user_id']);
        });

        Schema::table('worker_loans', function (Blueprint $table): void {
            foreach (['worker_id', 'payee_worker_id', 'payee_id', 'created_by_user_id', 'cancelled_by_user_id'] as $column) {
                $table->dropForeign([$column]);
            }
            $table->dropIndex(['status', 'granted_period_start']);
            $table->dropColumn([
                'worker_id', 'concept', 'amount', 'installment', 'periods', 'payee_type', 'payee_worker_id',
                'payee_id', 'source', 'granted_period_start', 'first_installment_period_start', 'status',
                'created_by_user_id', 'cancelled_by_user_id', 'cancelled_at', 'cancel_reason',
            ]);
        });
    }
};
