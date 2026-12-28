<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\ProjectWork;
use App\Models\User;
use App\Models\Worker;
use App\Models\WorkerAssignment;
use Database\Seeders\AccessMatrixSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Listado de trabajadores: reparto por Obra y filtro de quienes no tienen Obra. */
class WorkersIndexTest extends TestCase
{
    use RefreshDatabase;

    private User $supervisor;

    private ProjectWork $ownWork;

    private ProjectWork $otherWork;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(AccessMatrixSeeder::class);

        $this->supervisor = $this->userWithRole('Supervisor');
        $project = Project::create(['name' => 'Proyecto', 'client_name' => 'Cliente', 'status' => 'active']);
        $this->ownWork = ProjectWork::create(['project_id' => $project->id, 'name' => 'Obra propia', 'status' => 'active', 'supervisor_user_id' => $this->supervisor->id]);
        $this->otherWork = ProjectWork::create(['project_id' => $project->id, 'name' => 'Obra ajena', 'status' => 'active']);

        $this->worker('Uno', $this->ownWork);
        $this->worker('Dos', $this->ownWork);
        $this->worker('Tres', $this->otherWork);
        $this->worker('Libre');
    }

    public function test_distribution_counts_active_workers_by_work_with_unassigned_last(): void
    {
        $response = $this->actingAs($this->userWithRole('admin'))->get(route('human_resources.workers.index'))->assertOk();

        $this->assertSame(
            [['Obra propia', 2], ['Obra ajena', 1], ['Sin obra asignada', 1]],
            $response->viewData('workDistribution')->map(fn (array $work) => [$work['name'], $work['total']])->all(),
        );
    }

    public function test_unassigned_filter_lists_only_workers_without_work(): void
    {
        $response = $this->actingAs($this->userWithRole('admin'))
            ->get(route('human_resources.workers.index', ['project_work_id' => 'none']))
            ->assertOk();

        $this->assertSame(['Libre'], $response->viewData('workers')->pluck('last_name')->all());
    }

    public function test_supervisor_distribution_only_includes_their_works(): void
    {
        $response = $this->actingAs($this->supervisor)->get(route('human_resources.workers.index'))->assertOk();

        $this->assertSame(['Obra propia'], $response->viewData('workDistribution')->pluck('name')->all());
        $response->assertDontSee('Sueldo semanal')->assertDontSee('Sin obra asignada');
    }

    private function userWithRole(string $role): User
    {
        Role::findOrCreate($role, 'web');

        return User::factory()->create()->assignRole($role);
    }

    private function worker(string $lastName, ?ProjectWork $work = null): void
    {
        $worker = Worker::create(['first_name' => 'Trabajador', 'last_name' => $lastName, 'weekly_salary' => 2500, 'status' => 'active']);

        if ($work) {
            WorkerAssignment::create([
                'worker_id' => $worker->id,
                'project_work_id' => $work->id,
                'start_date' => today()->subMonth()->toDateString(),
                'status' => 'active',
                'source' => 'hr',
            ]);
        }
    }
}
