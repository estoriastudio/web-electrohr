<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_alert_reviews', function (Blueprint $table): void {
            $table->id();
            $table->date('period_start');
            $table->string('alert_key');
            $table->text('note');
            $table->foreignId('reviewed_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('reviewed_at');
            $table->timestamps();

            $table->unique(['period_start', 'alert_key']);
        });

        Schema::create('field_audit_items', function (Blueprint $table): void {
            $table->id();
            $table->date('period_start');
            $table->foreignId('worker_attendance_id')->constrained('worker_attendances')->restrictOnDelete();
            $table->foreignId('generated_by_user_id')->constrained('users')->restrictOnDelete();
            $table->string('result')->nullable();
            $table->text('note')->nullable();
            $table->foreignId('checked_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();

            $table->unique(['period_start', 'worker_attendance_id']);
            $table->index(['period_start', 'result']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('field_audit_items');
        Schema::dropIfExists('attendance_alert_reviews');
    }
};
