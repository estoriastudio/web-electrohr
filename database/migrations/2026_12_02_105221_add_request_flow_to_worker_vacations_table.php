<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('worker_vacations', function (Blueprint $table) {
            $table->string('status')->default('requested')->change();
        });

        DB::table('worker_vacations')->where('status', 'in_progress')->update(['status' => 'requested']);
        DB::table('worker_vacations')->where('status', 'taken')->update(['status' => 'approved']);

        Schema::table('worker_vacations', function (Blueprint $table) {
            $table->foreignId('requested_by_user_id')->nullable()->after('notes')->constrained('users')->nullOnDelete();
            $table->foreignId('resolved_by_user_id')->nullable()->after('requested_by_user_id')->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable()->after('resolved_by_user_id');
            $table->text('resolution')->nullable()->after('resolved_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('worker_vacations')->where('status', 'requested')->update(['status' => 'in_progress']);
        DB::table('worker_vacations')->where('status', 'rejected')->update(['status' => 'cancelled']);
        DB::table('worker_vacations')->where('status', 'approved')
            ->whereDate('start_date', '<=', now()->toDateString())
            ->update(['status' => 'taken']);

        Schema::table('worker_vacations', function (Blueprint $table) {
            $table->dropForeign(['requested_by_user_id']);
            $table->dropForeign(['resolved_by_user_id']);
            $table->dropColumn(['requested_by_user_id', 'resolved_by_user_id', 'resolved_at', 'resolution']);
            $table->string('status')->default('in_progress')->change();
        });
    }
};
