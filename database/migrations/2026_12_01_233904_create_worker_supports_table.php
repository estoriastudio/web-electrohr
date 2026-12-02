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
        Schema::create('worker_supports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('worker_id')->constrained()->restrictOnDelete();
            $table->date('date');
            $table->foreignId('from_project_work_id')->constrained('project_works')->restrictOnDelete();
            $table->foreignId('to_project_work_id')->constrained('project_works')->restrictOnDelete();
            $table->string('fraction');
            $table->foreignId('set_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['worker_id', 'date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('worker_supports');
    }
};
