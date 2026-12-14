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
        Schema::create('attendance_corrections', function (Blueprint $table) {
            $table->id();
            $table->string('type');
            $table->foreignId('worker_id')->constrained('workers')->restrictOnDelete();
            $table->foreignId('project_work_id')->constrained('project_works')->restrictOnDelete();
            $table->json('dates');
            $table->string('current_incident')->nullable();
            $table->string('new_incident');
            $table->text('reason');
            $table->foreignId('requested_by_user_id')->constrained('users')->restrictOnDelete();
            $table->string('status')->default('pending');
            $table->foreignId('resolved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->text('resolution')->nullable();
            $table->timestamps();

            $table->index(['status', 'type']);
            $table->index(['worker_id', 'status']);
            $table->index(['project_work_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('attendance_corrections');
    }
};
