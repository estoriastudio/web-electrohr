<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('project_works', 'is_office')) {
            Schema::table('project_works', function (Blueprint $table) {
                $table->boolean('is_office')->default(false);
            });
        }

        if (! Schema::hasTable('project_work_supervisors')) {
            Schema::create('project_work_supervisors', function (Blueprint $table) {
                $table->foreignId('project_work_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->unique(['project_work_id', 'user_id']);
            });
        }

        DB::transaction(function () {
            $now = now();
            $project_id = DB::table('projects')->where('name', 'Oficina')->orderBy('id')->value('id')
                ?? DB::table('projects')->insertGetId([
                    'name' => 'Oficina',
                    'client_name' => 'Interno',
                    'status' => 'active',
                    'manager_user_id' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

            $office_id = DB::table('project_works')
                ->where('project_id', $project_id)
                ->where('name', 'Oficina central')
                ->orderBy('id')
                ->value('id');

            if ($office_id === null) {
                DB::table('project_works')->insert([
                    'project_id' => $project_id,
                    'name' => 'Oficina central',
                    'is_office' => true,
                    'status' => 'active',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                DB::table('project_works')->where('id', $office_id)->update(['is_office' => true]);
            }

            DB::table('project_works')
                ->select('id', 'supervisor_user_id', 'resident_user_id')
                ->where('is_office', false)
                ->chunkById(500, function (Collection $works) {
                    $assignments = [];

                    foreach ($works as $work) {
                        foreach (array_unique([$work->supervisor_user_id, $work->resident_user_id]) as $user_id) {
                            if ($user_id !== null) {
                                $assignments[] = ['project_work_id' => $work->id, 'user_id' => $user_id];
                            }
                        }
                    }

                    if ($assignments !== []) {
                        DB::table('project_work_supervisors')->upsert($assignments, ['project_work_id', 'user_id'], ['user_id']);
                    }
                });
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_work_supervisors');

        Schema::table('project_works', function (Blueprint $table) {
            $table->dropColumn('is_office');
        });
    }
};
