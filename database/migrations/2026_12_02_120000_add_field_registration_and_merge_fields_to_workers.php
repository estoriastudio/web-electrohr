<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workers', function (Blueprint $table): void {
            $table->foreignId('field_registered_by_user_id')->nullable()->after('status')
                ->constrained('users')->nullOnDelete();
            $table->timestamp('field_registered_at')->nullable()->after('field_registered_by_user_id');
            $table->foreignId('field_project_work_id')->nullable()->after('field_registered_at')
                ->constrained('project_works')->nullOnDelete();
            $table->date('field_start_date')->nullable()->after('field_project_work_id');
            $table->decimal('agreed_weekly_salary', 10, 2)->nullable()->after('field_start_date');
            $table->boolean('file_incomplete')->default(false)->after('agreed_weekly_salary');
            $table->foreignId('merged_into_worker_id')->nullable()->after('file_incomplete')
                ->constrained('workers')->nullOnDelete();
            $table->string('status')->default('pre_registered')->change();
            $table->index(['status', 'field_registered_at']);
        });
    }

    public function down(): void
    {
        Schema::table('workers', function (Blueprint $table): void {
            $table->dropIndex(['status', 'field_registered_at']);
            $table->dropForeign(['field_registered_by_user_id']);
            $table->dropForeign(['field_project_work_id']);
            $table->dropForeign(['merged_into_worker_id']);
            $table->dropColumn([
                'field_registered_by_user_id',
                'field_registered_at',
                'field_project_work_id',
                'field_start_date',
                'agreed_weekly_salary',
                'file_incomplete',
                'merged_into_worker_id',
            ]);
            $table->string('status')->default('pre_registered')->change();
        });
    }
};
