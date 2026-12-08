<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('savings_movements', function (Blueprint $table): void {
            $table->foreignId('worker_id')->constrained('workers')->restrictOnDelete();
            $table->date('period_start');
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->string('type');
            $table->decimal('amount', 10, 2);
            $table->string('payout_reason')->nullable();
            $table->foreignId('reverses_movement_id')->nullable()->constrained('savings_movements')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->unique('reverses_movement_id');
            $table->index(['worker_id', 'period_start']);
        });
    }

    public function down(): void
    {
        // MySQL usa esos índices para las llaves foráneas: primero se quitan las llaves.
        Schema::table('savings_movements', function (Blueprint $table): void {
            $table->dropForeign(['reverses_movement_id']);
            $table->dropForeign(['worker_id']);
            $table->dropUnique(['reverses_movement_id']);
            $table->dropIndex(['worker_id', 'period_start']);
            $table->dropConstrainedForeignId('project_id');
            $table->dropConstrainedForeignId('user_id');
            $table->dropColumn(['reverses_movement_id', 'worker_id', 'period_start', 'type', 'amount', 'payout_reason']);
        });
    }
};
