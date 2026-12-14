<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * En MySQL 5.7 (explicit_defaults_for_timestamp = OFF), la primera columna TIMESTAMP NOT NULL
 * sin valor por defecto queda con ON UPDATE CURRENT_TIMESTAMP: al editar la fila se pierde la
 * hora original de captura o liberación. Al darle un valor por defecto explícito, MySQL ya no
 * agrega el ON UPDATE. En MySQL 8 solo agrega el valor por defecto.
 */
return new class extends Migration
{
    /** @var array<string, string> */
    private array $columns = [
        'attendance_alert_reviews' => 'reviewed_at',
        'attendance_day_releases' => 'released_at',
        'attendance_unlocks' => 'granted_at',
        'overtime_day_releases' => 'released_at',
        'worker_overtimes' => 'captured_at',
    ];

    public function up(): void
    {
        foreach ($this->columns as $table => $column) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->timestamp($column)->useCurrent()->change());
        }
    }

    public function down(): void
    {
        // No se restaura el ON UPDATE: era un efecto no deseado del servidor, no parte del esquema.
    }
};
