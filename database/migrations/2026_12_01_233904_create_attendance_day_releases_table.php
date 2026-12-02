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
        Schema::create('attendance_day_releases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_work_id')->constrained()->restrictOnDelete();
            $table->date('date');
            $table->foreignId('released_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('released_at');
            $table->timestamps();
            $table->unique(['project_work_id', 'date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('attendance_day_releases');
    }
};
