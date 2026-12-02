<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('worker_dc3s', function (Blueprint $table) {
            $table->string('course')->nullable();
            $table->string('area')->nullable();
            $table->date('issued_at')->nullable();
            $table->date('valid_until')->nullable();
            $table->unsignedInteger('hours')->nullable();
            $table->string('provider')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('worker_dc3s', function (Blueprint $table) {
            $table->dropColumn(['course', 'area', 'issued_at', 'valid_until', 'hours', 'provider']);
        });
    }
};
