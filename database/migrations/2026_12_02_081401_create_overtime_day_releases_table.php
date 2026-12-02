<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('overtime_day_releases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_work_id')->constrained()->restrictOnDelete();
            $table->date('date');
            $table->foreignId('released_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('released_at');
            $table->timestamps();
            $table->unique(['project_work_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('overtime_day_releases');
    }
};
