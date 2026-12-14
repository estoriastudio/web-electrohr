<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('worker_attendances', function (Blueprint $table) {
            $table->dropForeign(['worker_group_id']);
        });

        Schema::table('worker_attendances', function (Blueprint $table) {
            $table->foreignId('worker_group_id')->nullable()->change();
        });

        Schema::table('worker_attendances', function (Blueprint $table) {
            $table->foreign('worker_group_id')->references('id')->on('worker_groups')->nullOnDelete();
            $table->string('incident')->nullable();
            $table->foreignId('project_work_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('captured_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('captured_at')->nullable();
            $table->string('source')->default('field');
            $table->foreignId('changed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('changed_at')->nullable();
            $table->text('change_reason')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('void_reason')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('worker_attendances', function (Blueprint $table) {
            $table->dropForeign(['worker_group_id']);
            $table->dropForeign(['project_work_id']);
            $table->dropForeign(['captured_by_user_id']);
            $table->dropForeign(['changed_by_user_id']);
            $table->dropForeign(['voided_by_user_id']);
        });

        Schema::table('worker_attendances', function (Blueprint $table) {
            $table->dropColumn([
                'incident',
                'project_work_id',
                'captured_by_user_id',
                'captured_at',
                'source',
                'changed_by_user_id',
                'changed_at',
                'change_reason',
                'voided_at',
                'voided_by_user_id',
                'void_reason',
            ]);
            $table->foreignId('worker_group_id')->nullable(false)->change();
        });

        Schema::table('worker_attendances', function (Blueprint $table) {
            $table->foreign('worker_group_id')->references('id')->on('worker_groups')->cascadeOnDelete();
        });
    }
};
