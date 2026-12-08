<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payees', function (Blueprint $table): void {
            $table->string('name');
            $table->string('bank_account', 18);
            $table->string('bank')->nullable();
            $table->string('relation')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->index('is_active');
        });

        Schema::table('worker_payout_methods', function (Blueprint $table): void {
            $table->foreignId('worker_id')->constrained('workers')->restrictOnDelete();
            $table->string('method');
            $table->foreignId('payee_worker_id')->nullable()->constrained('workers')->restrictOnDelete();
            $table->foreignId('payee_id')->nullable()->constrained('payees')->restrictOnDelete();
            $table->text('reason')->nullable();
            $table->foreignId('set_by_user_id')->constrained('users')->restrictOnDelete();
            $table->index(['worker_id', 'id']);
        });
    }

    public function down(): void
    {
        // MySQL usa el índice (worker_id, id) para la llave foránea de worker_id: primero se quita la llave.
        Schema::table('worker_payout_methods', function (Blueprint $table): void {
            $table->dropForeign(['worker_id']);
            $table->dropIndex(['worker_id', 'id']);
            $table->dropConstrainedForeignId('payee_worker_id');
            $table->dropConstrainedForeignId('payee_id');
            $table->dropConstrainedForeignId('set_by_user_id');
            $table->dropColumn(['worker_id', 'method', 'reason']);
        });

        Schema::table('payees', function (Blueprint $table): void {
            $table->dropIndex(['is_active']);
            $table->dropConstrainedForeignId('created_by_user_id');
            $table->dropColumn(['name', 'bank_account', 'bank', 'relation', 'is_active']);
        });
    }
};
