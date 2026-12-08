<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_periods', function (Blueprint $table): void {
            $table->decimal('authorized_amount', 10, 2)->nullable();
            $table->decimal('loans_amount', 10, 2)->nullable();
            $table->json('dispersion')->nullable();
            $table->string('dispersion_checksum')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('payroll_periods', function (Blueprint $table): void {
            $table->dropColumn(['authorized_amount', 'loans_amount', 'dispersion', 'dispersion_checksum']);
        });
    }
};
