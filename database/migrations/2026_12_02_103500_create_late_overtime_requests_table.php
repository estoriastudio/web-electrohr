<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('late_overtime_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('worker_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_work_id')->constrained()->restrictOnDelete();
            $table->date('date');
            $table->decimal('hours', 10, 2);
            $table->text('reason');
            $table->foreignId('requested_by_user_id')->constrained('users')->restrictOnDelete();
            $table->string('status')->default('pending');
            $table->foreignId('resolved_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->text('resolution')->nullable();
            $table->timestamps();

            // NULL leaves resolved requests outside the one-pending-per-day constraint.
            $table->unsignedTinyInteger('pending_key')->nullable()->virtualAs("CASE WHEN status = 'pending' THEN 1 ELSE NULL END");
            $table->unique(['worker_id', 'date', 'pending_key']);
            $table->index(['status', 'project_work_id']);
            $table->index(['requested_by_user_id', 'resolved_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('late_overtime_requests');
    }
};
