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
        Schema::table('worker_groups', function (Blueprint $table) {
            $table->dropForeign(['project_work_id']);
            $table->unsignedBigInteger('project_work_id')->nullable()->change();
            $table->foreign('project_work_id')
                ->references('id')
                ->on('project_works')
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('worker_groups', function (Blueprint $table) {
            $table->dropForeign(['project_work_id']);
            $table->unsignedBigInteger('project_work_id')->nullable(false)->change();
            $table->foreign('project_work_id')
                ->references('id')
                ->on('project_works')
                ->restrictOnDelete();
        });
    }
};
