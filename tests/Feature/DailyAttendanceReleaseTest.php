<?php

namespace Tests\Feature;

use App\Livewire\HumanResources\DailyAttendanceTable;
use App\Models\AttendanceDayRelease;
use App\Models\Project;
use App\Models\ProjectWork;
use App\Models\User;
use App\Models\Worker;
use App\Models\WorkerAssignment;
use App\Models\WorkerAttendance;
use App\Models\WorkerGroup;
use App\Services\DailyAttendanceService;
use Database\Seeders\AccessMatrixSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Fase 2 de ajustes RH (2026-12-18): la captura del día termina con "Liberar incidencias"
 * y el Supervisor puede capturar Incapacidad, que no se paga ni cuenta como trabajada.
 */
class DailyAttendanceReleaseTest extends TestCase
{
    use RefreshDatabase;

    private User $supervisor;

    private ProjectWork $work;

    private Worker $worker;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(AccessMatrixSeeder::class);

        $this->supervisor = User::factory()->create()->assignRole('Supervisor');
        $project = Project::create(['name' => 'Proyecto', 'client_name' => 'Cliente', 'status' => 'active']);
        $this->work = ProjectWork::create([
            'project_id' => $project->id, 'name' => 'Obra Norte', 'status' => 'active', 'supervisor_user_id' => $this->supervisor->id,
        ]);
        $this->work->captureSupervisors()->attach($this->supervisor->id);
        $group = WorkerGroup::create(['name' => 'Cuadrilla', 'status' => 'active']);
        $this->worker = Worker::create(['first_name' => 'Ana', 'last_name' => 'López', 'weekly_salary' => 2100, 'status' => 'active']);
        $group->members()->attach($this->worker->id, ['joined_at' => today()->subMonth()->toDateString()]);
        WorkerAssignment::create([
            'worker_id' => $this->worker->id, 'project_work_id' => $this->work->id, 'worker_group_id' => $group->id,
            'start_date' => today()->subMonth()->toDateString(), 'status' => 'active', 'source' => 'hr',
        ]);
    }

    public function test_sick_leave_is_a_normal_unpaid_incident(): void
    {
        $definition = WorkerAttendance::INCIDENTS['sick_leave'];

        $this->assertSame('Incapacidad', $definition['label']);
        $this->assertFalse($definition['paid']);
        $this->assertFalse($definition['counts_as_worked']);
        $this->assertContains('sick_leave', DailyAttendanceService::NORMAL_INCIDENTS);
    }

    public function test_supervisor_sees_release_guidance_captures_sick_leave_and_releases_the_day(): void
    {
        $this->actingAs($this->supervisor);
        $date = today()->toDateString();

        // mount elige la única Obra del Supervisor y la fecha de hoy.
        $component = Livewire::test(DailyAttendanceTable::class)
            ->assertSet('work_id', $this->work->id)
            ->assertSee('no ha terminado')
            ->assertSee('1 de 1 sin captura')
            ->assertSee('Incapacidad');

        app(DailyAttendanceService::class)->capture($this->work, $date, [$this->worker->id], 'sick_leave', null, $this->supervisor);

        $component->call('$refresh')
            ->assertSee('1 de 1 capturados')
            ->call('releaseDay')
            ->assertDispatched('release-confirm-close')
            ->assertSee('Captura terminada.');

        $this->assertTrue(AttendanceDayRelease::query()->where('project_work_id', $this->work->id)->whereDate('date', $date)->exists());
        $this->assertSame('sick_leave', WorkerAttendance::query()->where('worker_id', $this->worker->id)->value('incident'));
    }
}
