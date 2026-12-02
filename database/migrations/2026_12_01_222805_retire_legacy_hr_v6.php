<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('payroll_line_extra_payments');

        Schema::table('worker_attendances', function (Blueprint $table) {
            $table->dropConstrainedForeignId('payroll_line_id');
        });

        Schema::dropIfExists('payroll_lines');
        Schema::dropIfExists('piecework_daily_amounts');
        Schema::dropIfExists('piecework_weekly_entries');

        // Overtime tables from the previous flow; the v6 flow recreates late_overtime_requests with its own schema.
        Schema::dropIfExists('overtime_closures');
        Schema::dropIfExists('overtime_entries');
        Schema::dropIfExists('late_overtime_requests');

        Schema::table('worker_attendances', function (Blueprint $table) {
            $table->dropIndex(['date', 'absence_reason']);
            $table->dropColumn([
                'attended',
                'overtime_hours',
                'absence_reason',
                'absence_document_path',
            ]);
        });

        Schema::table('incentives', function (Blueprint $table) {
            $table->dropColumn(['overtime_hours', 'overtime_hourly_rate']);
        });

        DB::table('incentives')->where('category', '!=', 'incentive')->delete();
        DB::table('workers')->where('payment_type', 'piecework')->update(['payment_type' => 'salaried']);
        DB::table('permissions')->where('name', 'like', 'hr_piecework.%')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::create('payroll_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_period_id')->constrained()->cascadeOnDelete();
            $table->foreignId('worker_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_work_id')->nullable()->constrained('project_works')->nullOnDelete();
            $table->foreignId('worker_group_id')->nullable()->constrained('worker_groups')->nullOnDelete();
            $table->foreignId('position_category_id')->nullable()->constrained('position_categories')->nullOnDelete();
            $table->decimal('base_salary', 10, 2);
            $table->unsignedTinyInteger('meal_days')->default(0);
            $table->decimal('meal_amount_per_day', 10, 2)->default(0);
            $table->decimal('meal_total_amount', 10, 2)->default(0);
            $table->boolean('sunday_worked')->default(false);
            $table->decimal('sunday_amount', 10, 2)->default(0);
            $table->decimal('lost_material_amount', 10, 2)->default(0);
            $table->decimal('loan_amount', 10, 2)->default(0);
            $table->decimal('infonavit_amount', 10, 2)->default(0);
            $table->decimal('savings_fund_amount', 10, 2)->default(0);
            $table->unsignedTinyInteger('absence_days')->default(0);
            $table->decimal('absence_amount', 10, 2)->default(0);
            $table->decimal('extras_amount', 10, 2)->default(0);
            $table->decimal('incentive_amount', 10, 2)->default(0);
            $table->decimal('subtotal_amount', 10, 2)->default(0);
            $table->decimal('fiscal_amount', 10, 2)->default(0);
            $table->decimal('complement_amount', 10, 2)->default(0);
            $table->decimal('total_amount', 10, 2)->default(0);
            $table->timestamps();

            $table->unique(['payroll_period_id', 'worker_id']);
            $table->index(['project_work_id', 'worker_group_id']);
        });

        Schema::create('payroll_line_extra_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_line_id')->constrained()->cascadeOnDelete();
            $table->foreignId('incentive_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 10, 2);
            $table->timestamps();

            $table->unique('incentive_id');
        });

        Schema::create('piecework_weekly_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('worker_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_work_id')->nullable()->constrained('project_works')->nullOnDelete();
            $table->foreignId('worker_group_id')->nullable()->constrained('worker_groups')->nullOnDelete();
            $table->foreignId('foreman_worker_id')->nullable()->constrained('workers')->nullOnDelete();
            $table->foreignId('position_category_id')->nullable()->constrained('position_categories')->nullOnDelete();
            $table->unsignedTinyInteger('week_number');
            $table->unsignedSmallInteger('year');
            $table->decimal('meals_amount', 10, 2)->default(0);
            $table->decimal('total_amount', 10, 2)->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['worker_id', 'week_number', 'year']);
            $table->index(['project_work_id', 'worker_group_id']);
        });

        Schema::create('piecework_daily_amounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('piecework_weekly_entry_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('day_of_week');
            $table->decimal('amount', 10, 2)->default(0);
            $table->timestamps();

            $table->unique(['piecework_weekly_entry_id', 'date']);
        });

        Schema::table('worker_attendances', function (Blueprint $table) {
            $table->foreignId('payroll_line_id')
                ->nullable()
                ->after('worker_group_id')
                ->constrained('payroll_lines')
                ->nullOnDelete();
            $table->boolean('attended')->default(true)->after('role');
            $table->string('absence_reason')->nullable()->after('attended');
            $table->string('absence_document_path')->nullable()->after('absence_reason');
            $table->decimal('overtime_hours', 4, 2)->default(0)->after('absence_document_path');
            $table->index(['date', 'absence_reason']);
        });

        Schema::table('incentives', function (Blueprint $table) {
            $table->decimal('overtime_hours', 5, 2)->nullable();
            $table->decimal('overtime_hourly_rate', 10, 2)->nullable();
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
