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
        Schema::create('attendance_bulk_captures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_work_id')->constrained()->restrictOnDelete();
            $table->date('date');
            $table->string('incident');
            $table->unsignedInteger('applied_count');
            $table->unsignedInteger('roster_count');
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->timestamps();
            $table->index(['project_work_id', 'date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('attendance_bulk_captures');
    }
};
