<?php

namespace Tests\Feature;

use App\Models\AttendanceCorrection;
use App\Models\PayrollPeriod;
use App\Models\Project;
use App\Models\ProjectWork;
use App\Models\StaffRequest;
use App\Models\StaffRequestLine;
use App\Models\User;
use App\Models\Worker;
use App\Models\WorkerAssignment;
use Database\Seeders\AccessMatrixSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Incongruencias: una sola lista que se resuelve sin salir de la pantalla. */
class ControlsScreenTest extends TestCase
{
    use RefreshDatabase;

    private User $rh;

    private ProjectWork $work;

    private ProjectWork $otherWork;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(AccessMatrixSeeder::class);

        Role::findOrCreate('RH Jefe', 'web');
        $this->rh = User::factory()->create()->assignRole('RH Jefe');
        $project = Project::create(['name' => 'Proyecto', 'client_name' => 'Cliente', 'status' => 'active']);
        $this->work = ProjectWork::create(['project_id' => $project->id, 'name' => 'Obra norte', 'status' => 'active']);
        $this->otherWork = ProjectWork::create(['project_id' => $project->id, 'name' => 'Obra sur', 'status' => 'active']);
        $this->actingAs($this->rh);
    }

    public function test_list_shows_every_type_with_waiting_cases_first_and_the_last_work(): void
    {
        $unassigned = $this->worker('Alfa');
        WorkerAssignment::create([
            'worker_id' => $unassigned->id, 'project_work_id' => $this->work->id, 'status' => 'closed', 'source' => 'hr',
            'start_date' => today()->subMonth()->toDateString(), 'end_date' => today()->subWeek()->toDateString(),
        ]);
        $requested = $this->worker('Beta', $this->work);
        $request = StaffRequest::create([
            'project_work_id' => $this->otherWork->id, 'requested_by_user_id' => $this->rh->id,
            'start_date' => today()->toDateString(), 'status' => 'sent', 'sent_at' => now(),
        ]);
        StaffRequestLine::create(['staff_request_id' => $request->id, 'worker_id' => $requested->id, 'status' => 'pending']);
        AttendanceCorrection::create([
            'type' => 'change', 'worker_id' => $this->worker('Gama', $this->work)->id, 'project_work_id' => $this->work->id,
            'dates' => [today()->subDay()->toDateString()], 'new_incident' => 'attendance', 'reason' => 'Llegó tarde al pase',
            'requested_by_user_id' => $this->rh->id, 'status' => 'pending',
        ]);

        $response = $this->get(route('human_resources.controls.index'))->assertOk()
            ->assertSee('Última Obra')
            ->assertSee('Mover a Obra sur')
            ->assertSee('Llegó tarde al pase');

        $this->assertSame(['Beta', 'Gama', 'Alfa'], $response->viewData('rows')->getCollection()->map(fn (array $row) => $row['worker']->last_name)->all());
    }

    public function test_assigning_from_the_list_returns_to_it(): void
    {
        $worker = $this->worker('Alfa');

        $this->from(route('human_resources.controls.index'))
            ->post(route('human_resources.worker-assignments.assign'), [
                'assignment_form' => 'assign', 'return_to' => 'controls', 'worker_id' => $worker->id,
                'project_work_id' => $this->work->id, 'start_date' => today()->toDateString(),
            ])
            ->assertRedirect(route('human_resources.controls.index'));

        $this->assertDatabaseHas('worker_assignments', ['worker_id' => $worker->id, 'status' => 'active']);
    }

    public function test_group_assignment_assigns_who_it_can_and_reports_the_rest(): void
    {
        $free = $this->worker('Alfa');
        $busy = $this->worker('Beta', $this->otherWork);

        $this->from(route('human_resources.controls.index'))
            ->post(route('human_resources.worker-assignments.assign-many'), [
                'worker_ids' => [$free->id, $busy->id], 'project_work_id' => $this->work->id, 'start_date' => today()->toDateString(),
            ])
            ->assertRedirect(route('human_resources.controls.index'))
            ->assertSessionHas('success')
            ->assertSessionHas('info');

        $this->assertDatabaseHas('worker_assignments', ['worker_id' => $free->id, 'project_work_id' => $this->work->id, 'status' => 'active']);
        $this->assertDatabaseMissing('worker_assignments', ['worker_id' => $busy->id, 'project_work_id' => $this->work->id]);
    }

    public function test_group_assignment_requires_the_assignment_permission(): void
    {
        Role::findOrCreate('Supervisor', 'web');

        $this->actingAs(User::factory()->create()->assignRole('Supervisor'))
            ->post(route('human_resources.worker-assignments.assign-many'), [])
            ->assertForbidden();
    }

    public function test_weekly_controls_render_for_a_finished_period(): void
    {
        PayrollPeriod::create([
            'week_number' => 1, 'year' => 2026, 'start_date' => today()->subDays(14)->toDateString(),
            'end_date' => today()->subDays(8)->toDateString(), 'cutoff_date' => today()->subDays(8)->toDateString(), 'status' => 'open',
        ]);

        $this->get(route('human_resources.controls.weekly'))->assertOk()->assertSee('Generar muestra')->assertSee('No se detectaron alertas');
    }

    private function worker(string $lastName, ?ProjectWork $work = null): Worker
    {
        $worker = Worker::create(['first_name' => 'Trabajador', 'last_name' => $lastName, 'weekly_salary' => 2500, 'status' => 'active']);

        if ($work) {
            WorkerAssignment::create([
                'worker_id' => $worker->id, 'project_work_id' => $work->id, 'status' => 'active', 'source' => 'hr',
                'start_date' => today()->subMonth()->toDateString(),
            ]);
        }

        return $worker;
    }
}
