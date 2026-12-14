<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('worker_overtimes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('worker_id')->constrained()->restrictOnDelete();
            $table->date('date');
            $table->foreignId('project_work_id')->constrained()->restrictOnDelete();
            $table->foreignId('charge_project_work_id')->constrained('project_works')->restrictOnDelete();
            $table->decimal('hours', 10, 2);
            $table->string('source')->default('field');
            $table->foreignId('captured_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('captured_at');
            $table->text('change_reason')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            // NULL leaves voided rows outside the active uniqueness constraint.
            $table->unsignedTinyInteger('active_key')->nullable()->virtualAs('CASE WHEN voided_at IS NULL THEN 1 ELSE NULL END');
            $table->unique(['worker_id', 'date', 'active_key']);
            $table->index(['project_work_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('worker_overtimes');
    }
};
