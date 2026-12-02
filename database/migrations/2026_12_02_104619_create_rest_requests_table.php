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
        Schema::create('rest_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('worker_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_work_id')->constrained()->restrictOnDelete();
            $table->json('dates');
            $table->json('approved_dates')->nullable();
            $table->json('rejected_dates')->nullable();
            $table->string('reason')->nullable();
            $table->foreignId('proposed_by_user_id')->constrained('users')->restrictOnDelete();
            $table->string('status')->default('pending');
            $table->foreignId('resolved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->text('resolution')->nullable();
            $table->timestamps();

            $table->index(['status', 'project_work_id']);
            $table->index(['proposed_by_user_id', 'resolved_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('rest_requests');
    }
};
