<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Ajustes RH 2026-12-18: CURP y Alta del seguro (IMSS) en el expediente, en PDF. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('worker_files', function (Blueprint $table) {
            $table->string('curp_path')->nullable();
            $table->string('imss_registration_path')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('worker_files', function (Blueprint $table) {
            $table->dropColumn(['curp_path', 'imss_registration_path']);
        });
    }
};
