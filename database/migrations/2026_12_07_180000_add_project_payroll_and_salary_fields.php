<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_projects', function (Blueprint $table): void {
            $table->foreignId('payroll_period_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->unique(['payroll_period_id', 'project_id']);
            $table->string('status')->default('open');
            $table->json('sites_reviewed')->nullable();
            $table->json('review_snapshot')->nullable();
            foreach (['reviewed', 'closed', 'returned'] as $action) {
                $table->foreignId($action.'_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
                $table->timestamp($action.'_at')->nullable();
            }
            $table->decimal('frozen_total', 10, 2)->nullable();
            $table->text('returned_comment')->nullable();
        });

        Schema::table('payroll_entries', function (Blueprint $table): void {
            $table->foreignId('payroll_project_id')->constrained()->restrictOnDelete();
            $table->foreignId('worker_id')->constrained()->restrictOnDelete();
            $table->unique(['payroll_project_id', 'worker_id']);
            foreach (['overtime_approved_hours', 'overtime_rate', 'final_amount', 'final_base'] as $column) {
                $table->decimal($column, 10, 2)->nullable();
            }
            $table->string('incentive_letter')->nullable();
            $table->json('day_amounts')->nullable();
            $table->json('frozen_row')->nullable();
            $table->text('final_reason')->nullable();
            $table->decimal('adjusted_amount', 10, 2)->default(0);
        });

        Schema::table('payroll_worker_deductions', function (Blueprint $table): void {
            $table->foreignId('payroll_period_id')->constrained()->restrictOnDelete();
            $table->foreignId('worker_id')->constrained()->restrictOnDelete();
            $table->unique(['payroll_period_id', 'worker_id'], 'payroll_deductions_period_worker_unique');
            foreach (['reimbursement', 'material', 'other'] as $column) {
                $table->decimal($column, 10, 2)->default(0);
            }
            foreach (['loan', 'alimony', 'infonavit', 'savings'] as $column) {
                $table->decimal($column, 10, 2)->nullable();
            }
            $table->string('reimbursement_concept')->nullable();
            $table->string('other_concept')->nullable();
        });

        Schema::create('worker_salaries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('worker_id')->constrained()->restrictOnDelete();
            $table->date('effective_period_start');
            $table->decimal('weekly_salary', 10, 2);
            $table->unique(['worker_id', 'effective_period_start']);
            $table->timestamps();
        });
        Schema::table('incentives', function (Blueprint $table): void {
            $table->foreignId('project_work_id')->nullable()->constrained()->restrictOnDelete();
        });

        // No hay historial previo: el sueldo actual rige desde el primer periodo de nómina registrado,
        // para que los periodos abiertos anteriores a esta migración también tengan sueldo.
        $now = now();
        $first_period = Schema::hasTable('payroll_periods') ? DB::table('payroll_periods')->min('start_date') : null;
        $effective = Carbon::parse($first_period ?? $now)->startOfWeek(Carbon::FRIDAY)->toDateString();
        DB::table('worker_salaries')->insertUsing(
            ['worker_id', 'effective_period_start', 'weekly_salary', 'created_at', 'updated_at'],
            DB::table('workers')->selectRaw('id, ?, weekly_salary, ?, ?', [$effective, $now, $now]),
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('worker_salaries');
        Schema::table('incentives', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('project_work_id');
        });

        $this->removeFields('payroll_worker_deductions', 'payroll_deductions_period_worker_unique', ['payroll_period_id', 'worker_id'], [
            'reimbursement', 'material', 'other', 'loan', 'alimony', 'infonavit', 'savings', 'reimbursement_concept', 'other_concept',
        ]);
        $this->removeFields('payroll_entries', ['payroll_project_id', 'worker_id'], ['payroll_project_id', 'worker_id'], [
            'overtime_approved_hours', 'overtime_rate', 'final_amount', 'final_base', 'incentive_letter', 'day_amounts', 'frozen_row', 'final_reason', 'adjusted_amount',
        ]);
        $this->removeFields('payroll_projects', ['payroll_period_id', 'project_id'], [
            'payroll_period_id', 'project_id', 'reviewed_by_user_id', 'closed_by_user_id', 'returned_by_user_id',
        ], ['status', 'sites_reviewed', 'review_snapshot', 'reviewed_at', 'closed_at', 'returned_at', 'frozen_total', 'returned_comment']);
    }

    private function removeFields(string $table, string|array $unique, array $foreign, array $columns): void
    {
        Schema::table($table, function (Blueprint $table) use ($unique, $foreign, $columns): void {
            foreach ($foreign as $column) {
                $table->dropForeign([$column]);
            }
            $table->dropUnique($unique);
            $table->dropColumn([...$foreign, ...$columns]);
        });
    }
};
