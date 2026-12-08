<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // La nómina, Costos y Por persona buscan asistencias por rango de fechas y Obra; sin este índice se recorre la tabla completa.
    public function up(): void
    {
        Schema::table('worker_attendances', function (Blueprint $table): void {
            $table->index(['date', 'project_work_id']);
        });
    }

    public function down(): void
    {
        Schema::table('worker_attendances', function (Blueprint $table): void {
            $table->dropIndex(['date', 'project_work_id']);
        });
    }
};
