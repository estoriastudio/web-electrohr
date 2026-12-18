<?php

namespace Tests\Feature;

use App\Models\PayrollPeriod;
use App\Models\Project;
use App\Models\ProjectWork;
use App\Models\User;
use App\Models\Worker;
use App\Models\WorkerAssignment;
use App\Models\WorkerGroup;
use Database\Seeders\AccessMatrixSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Fase 2 (RRHH): las rutas piden los permisos de la matriz y los controladores
 * filtran por obra a Gerente y Supervisor. Desde HR-020 las cuadrillas son
 * globales: Gerente y Supervisor ven las que tienen integrantes asignados hoy a
 * sus obras, y la persona se ve por su asignación vigente.
 */
class HumanResourcesAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $supervisor;

    private ProjectWork $ownWork;

    private ProjectWork $otherWork;

    private WorkerGroup $ownGroup;

    private WorkerGroup $otherGroup;

    private Worker $ownWorker;

    private Worker $otherWorker;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(AccessMatrixSeeder::class);

        $this->manager = $this->userWithRole('Gerente de Proyecto');
        $this->supervisor = $this->userWithRole('Supervisor');

        $ownProject = Project::create(['name' => 'Propio', 'client_name' => 'Cliente', 'status' => 'active', 'manager_user_id' => $this->manager->id]);
        $otherProject = Project::create(['name' => 'Ajeno', 'client_name' => 'Cliente', 'status' => 'active']);
        $this->ownWork = ProjectWork::create(['project_id' => $ownProject->id, 'name' => 'Obra propia', 'status' => 'active', 'supervisor_user_id' => $this->supervisor->id]);
        $this->otherWork = ProjectWork::create(['project_id' => $otherProject->id, 'name' => 'Obra ajena', 'status' => 'active']);

        $this->ownGroup = WorkerGroup::create(['name' => 'Cuadrilla propia', 'status' => 'active']);
        $this->otherGroup = WorkerGroup::create(['name' => 'Cuadrilla ajena', 'status' => 'active']);

        $this->ownWorker = $this->workerIn($this->ownGroup, $this->ownWork, 'Propio');
        $this->otherWorker = $this->workerIn($this->otherGroup, $this->otherWork, 'Ajeno');
    }

    public function test_supervisor_only_sees_workers_and_groups_of_their_works(): void
    {
        $this->actingAs($this->supervisor);

        $this->get(route('human_resources.workers.show', $this->ownWorker))->assertOk();
        $this->get(route('human_resources.workers.show', $this->otherWorker))->assertForbidden();

        $this->get(route('human_resources.workers.index'))
            ->assertOk()
            ->assertSee('Propio')
            ->assertDontSee('Ajeno');

        $this->get(route('human_resources.worker-groups.index'))
            ->assertOk()
            ->assertSee('Cuadrilla propia')
            ->assertDontSee('Cuadrilla ajena');

        $this->get(route('human_resources.worker-groups.show', $this->ownGroup))->assertOk();
        $this->get(route('human_resources.worker-groups.show', $this->otherGroup))->assertForbidden();
    }

    public function test_supervisor_does_not_see_salary_or_legacy_payroll_data(): void
    {
        $this->actingAs($this->supervisor);

        $this->get(route('human_resources.workers.show', $this->ownWorker))
            ->assertOk()
            ->assertDontSee('Sueldo semanal')
            ->assertDontSee('Recibos de nómina');

        $this->get(route('human_resources.workers.export'))->assertForbidden();
    }

    public function test_supervisor_cannot_manage_groups_or_open_rh_only_screens(): void
    {
        $this->actingAs($this->supervisor);

        $this->post(route('human_resources.worker-groups.store'), $this->groupPayload())->assertForbidden();
        $this->get(route('human_resources.payroll-projects.hr'))->assertForbidden();
        $this->get(route('human_resources.position-categories.index'))->assertForbidden();
        $this->get(route('human_resources.worker-terminations.index'))->assertForbidden();

        // El Supervisor pasa lista en sus obras, así que sí ve Asistencias en el menú.
        $this->get(route('human_resources.worker-groups.index'))
            ->assertSee('Asistencias')
            ->assertDontSee('Nómina')
            ->assertDontSee('Nueva cuadrilla');
    }

    public function test_manager_sees_workers_and_groups_of_managed_projects_but_does_not_manage_groups(): void
    {
        $this->actingAs($this->manager);

        $this->get(route('human_resources.workers.show', $this->ownWorker))->assertOk();
        $this->get(route('human_resources.workers.show', $this->otherWorker))->assertForbidden();

        $this->get(route('human_resources.worker-groups.show', $this->ownGroup))->assertOk();
        $this->get(route('human_resources.worker-groups.show', $this->otherGroup))->assertForbidden();

        // La matriz deja crear y editar cuadrillas solo a RH.
        $this->post(route('human_resources.worker-groups.store'), $this->groupPayload('Nueva propia'))->assertForbidden();
        $this->assertDatabaseMissing('worker_groups', ['name' => 'Nueva propia']);
        $this->get(route('human_resources.worker-groups.edit', $this->ownGroup))->assertForbidden();
    }

    public function test_direction_sees_everything_including_salary_but_changes_nothing(): void
    {
        $this->actingAs($this->userWithRole('Dirección'));

        $this->get(route('human_resources.workers.index'))->assertOk()->assertSee('Propio')->assertSee('Ajeno');
        $this->get(route('human_resources.workers.show', $this->otherWorker))->assertOk()->assertSee('Sueldo semanal');
        $this->get(route('human_resources.payroll-projects.hr'))->assertOk();
        $this->get(route('human_resources.position-categories.index'))->assertOk()->assertDontSee('Nueva categoría');

        $this->post(route('human_resources.workers.store'), [])->assertForbidden();
        $this->post(route('human_resources.worker-groups.store'), $this->groupPayload())->assertForbidden();
    }

    public function test_human_resources_and_admin_keep_full_access(): void
    {
        foreach (['RH Jefe', 'Recursos Humanos', 'admin'] as $role) {
            $this->actingAs($this->userWithRole($role));

            $this->get(route('human_resources.workers.index'))->assertOk()->assertSee('Propio')->assertSee('Ajeno');
            $this->get(route('human_resources.workers.show', $this->otherWorker))->assertOk()->assertSee('Sueldo semanal');
            $this->get(route('human_resources.worker-groups.show', $this->otherGroup))->assertOk();
            $this->get(route('human_resources.payroll-projects.hr'))->assertOk();
            $this->post(route('human_resources.worker-groups.store'), $this->groupPayload("Cuadrilla {$role}"))
                ->assertRedirect(route('human_resources.worker-groups.index'));
            $this->assertDatabaseHas('worker_groups', ['name' => "Cuadrilla {$role}", 'project_work_id' => null]);
        }
    }

    public function test_rh_jefe_and_its_fallback_role_have_the_same_permissions(): void
    {
        $jefe = Role::findByName('RH Jefe', 'web')->permissions->pluck('name')->sort()->values()->all();
        $fallback = Role::findByName('Recursos Humanos', 'web')->permissions->pluck('name')->sort()->values()->all();

        $this->assertNotEmpty($jefe);
        $this->assertSame($jefe, $fallback);
        $this->assertContains('hr_payroll.update', $jefe);
    }

    public function test_direction_and_admin_operate_rh_jefe_payroll(): void
    {
        $period = PayrollPeriod::create([
            'week_number' => 1, 'year' => 2026, 'start_date' => '2026-01-02', 'end_date' => '2026-01-08',
            'cutoff_date' => '2026-01-08', 'status' => 'open',
        ]);

        foreach (['Dirección', 'admin'] as $role) {
            $this->actingAs($this->userWithRole($role));

            $this->get(route('human_resources.payroll-projects.hr'))->assertOk();
            // Antes admin recibía 403 y Dirección no tenía hr_payroll.update; ahora llegan a la validación.
            $this->post(route('human_resources.payroll-periods.adjustments.store', $period), [])->assertSessionHasErrors();
            $this->post(route('human_resources.payroll-periods.early-cutoff', $period), ['early_cutoff_date' => '2025-12-01'])
                ->assertSessionHasErrors('early_cutoff_date');
        }
    }

    public function test_payroll_reviewer_reviews_incidents_without_amounts(): void
    {
        $this->actingAs($this->userWithRole('Revisor de Nómina'));

        $this->get(route('human_resources.payroll-projects.index'))->assertOk();
        $this->get(route('human_resources.payroll-projects.hr'))->assertForbidden();
        $this->get(route('human_resources.payroll.people'))->assertForbidden();
        $this->get(route('human_resources.workers.show', $this->ownWorker))->assertForbidden();
    }

    public function test_roles_without_matrix_permissions_are_rejected(): void
    {
        // Engineer sin migrar: se queda sin RRHH hasta correr access:migrate-users.
        foreach (['Engineer', 'Pagos'] as $role) {
            $this->actingAs($this->userWithRole($role));

            $this->get(route('human_resources.worker-groups.index'))->assertForbidden();
            $this->get(route('human_resources.workers.show', $this->ownWorker))->assertForbidden();
        }
    }

    private function userWithRole(string $role): User
    {
        Role::findOrCreate($role, 'web');

        return User::factory()->create()->assignRole($role);
    }

    private function workerIn(WorkerGroup $group, ProjectWork $work, string $lastName): Worker
    {
        $worker = Worker::create([
            'first_name' => 'Trabajador',
            'last_name' => $lastName,
            'weekly_salary' => 2500,
            'status' => 'active',
        ]);
        $group->members()->attach($worker->id, ['joined_at' => today()->subMonth()->toDateString()]);
        WorkerAssignment::create([
            'worker_id' => $worker->id,
            'project_work_id' => $work->id,
            'worker_group_id' => $group->id,
            'start_date' => today()->subMonth()->toDateString(),
            'status' => 'active',
            'source' => 'hr',
        ]);

        return $worker;
    }

    /** @return array<string, mixed> */
    private function groupPayload(string $name = 'Cuadrilla nueva'): array
    {
        return [
            'name' => $name,
            'status' => 'active',
        ];
    }
}
