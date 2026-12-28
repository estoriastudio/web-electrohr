<?php

namespace Tests\Feature;

use App\Models\AttendanceCorrection;
use App\Models\LateOvertimeRequest;
use App\Models\Project;
use App\Models\ProjectWork;
use App\Models\RestRequest;
use App\Models\StaffRequest;
use App\Models\StaffRequestLine;
use App\Models\User;
use App\Models\Worker;
use App\Models\WorkerAssignment;
use App\Models\WorkerReleaseRequest;
use App\Models\WorkerVacation;
use Database\Seeders\AccessMatrixSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Bandeja de personal: menú por grupos y bandejas de Obras y cambios. */
class WorkerAssignmentsInboxTest extends TestCase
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

        Role::findOrCreate('admin', 'web');
        $this->rh = User::factory()->create()->assignRole('admin');
        $project = Project::create(['name' => 'Proyecto', 'client_name' => 'Cliente', 'status' => 'active']);
        $this->work = ProjectWork::create(['project_id' => $project->id, 'name' => 'Obra norte', 'status' => 'active']);
        $this->otherWork = ProjectWork::create(['project_id' => $project->id, 'name' => 'Obra sur', 'status' => 'active']);
        $this->actingAs($this->rh);
    }

    public function test_every_tray_renders(): void
    {
        foreach (['unassigned', 'history', 'pending', 'conflicts', 'releases', 'late_overtime', 'rests', 'vacations', 'altas', 'corrections'] as $tab) {
            $this->get(route('human_resources.worker-assignments.index', ['tab' => $tab]))
                ->assertOk()
                ->assertSee('Obras y cambios')
                ->assertSee('Asistencia y tiempo');
        }
    }

    public function test_requests_and_conflicts_are_listed_with_their_actions(): void
    {
        $worker = $this->worker('Alfa', $this->work);
        $request = $this->staffRequest('sent');
        StaffRequestLine::create(['staff_request_id' => $request->id, 'worker_id' => $worker->id, 'status' => 'pending']);

        $this->get(route('human_resources.worker-assignments.index', ['tab' => 'pending']))
            ->assertOk()->assertSee('Visto bueno')->assertSee('1 en conflicto');
        $this->get(route('human_resources.worker-assignments.index', ['tab' => 'conflicts']))
            ->assertOk()->assertSee('Mover a Obra sur')->assertSee('Dejar donde está');
    }

    public function test_closed_requests_only_appear_as_resolved(): void
    {
        $this->staffRequest('closed');

        $open = $this->get(route('human_resources.worker-assignments.index', ['tab' => 'pending']))->assertOk();
        $resolved = $this->get(route('human_resources.worker-assignments.index', ['tab' => 'pending', 'state' => 'resolved']))->assertOk();

        $this->assertSame(0, $open->viewData('pendingRequests')->total());
        $this->assertSame(1, $resolved->viewData('pendingRequests')->total());
    }

    public function test_release_notices_are_split_between_open_and_resolved(): void
    {
        $open = $this->release($this->worker('Alfa', $this->work), 'pending');
        $resolved = $this->release($this->worker('Beta', $this->work), 'rejected');

        $openView = $this->get(route('human_resources.worker-assignments.index', ['tab' => 'releases']))
            ->assertOk()->assertSee('Registrar baja…');
        $resolvedView = $this->get(route('human_resources.worker-assignments.index', ['tab' => 'releases', 'state' => 'resolved']))
            ->assertOk()->assertDontSee('Registrar baja…');

        $this->assertSame([$open->id], $openView->viewData('releases')->pluck('id')->all());
        $this->assertSame([$resolved->id], $resolvedView->viewData('releases')->pluck('id')->all());
    }

    public function test_corrections_only_users_are_sent_from_conflicts_to_corrections(): void
    {
        Role::findOrCreate('Supervisor', 'web');
        $user = User::factory()->create();
        $user->givePermissionTo('hr_corrections.view');

        $this->actingAs($user)
            ->get(route('human_resources.worker-assignments.index', ['tab' => 'conflicts']))
            ->assertRedirect(route('human_resources.worker-assignments.index', ['tab' => 'corrections']));
    }

    public function test_rest_proposals_are_grouped_by_work_proposer_and_days(): void
    {
        $days = [today()->addDays(2)->toDateString(), today()->addDays(3)->toDateString()];
        $this->rest($this->worker('Alfa', $this->work), $days);
        $this->rest($this->worker('Beta', $this->work), $days);
        $this->rest($this->worker('Gama', $this->work), [today()->addDays(5)->toDateString()]);
        $this->rest($this->worker('Delta', $this->work), [today()->subDays(3)->toDateString()]);

        $open = $this->get(route('human_resources.worker-assignments.index', ['tab' => 'rests']))
            ->assertOk()->assertSee('2 personas · 2 día(s)');
        $this->assertSame([1, 2], $open->viewData('rest_groups')->getCollection()->map->count()->sort()->values()->all());
        $this->assertSame(3, $open->viewData('rest_count'));

        // La propuesta sin días por aprobar ya no está pendiente de nadie.
        $resolved = $this->get(route('human_resources.worker-assignments.index', ['tab' => 'rests', 'state' => 'resolved']))
            ->assertOk()->assertSee('Vencido');
        $this->assertSame(1, $resolved->viewData('rest_requests')->total());
    }

    public function test_a_whole_rest_proposal_is_approved_at_once(): void
    {
        $days = [today()->addDays(2)->toDateString()];
        $ids = [
            $this->rest($this->worker('Alfa', $this->work), $days)->id,
            $this->rest($this->worker('Beta', $this->work), $days)->id,
        ];

        $this->post(route('human_resources.rest-requests.resolve'), ['request_ids' => $ids, 'action' => 'approved'])
            ->assertSessionHas('success');

        $this->assertSame(2, RestRequest::query()->whereKey($ids)->where('status', 'approved')->count());
    }

    public function test_time_trays_render_their_rows_and_split_resolved(): void
    {
        $worker = $this->worker('Alfa', $this->work);
        WorkerVacation::create([
            'worker_id' => $worker->id, 'start_date' => today()->addWeek()->toDateString(), 'end_date' => today()->addWeek()->toDateString(),
            'total_days' => 1, 'request_date' => today()->toDateString(), 'status' => 'requested', 'requested_by_user_id' => $this->rh->id,
        ]);
        LateOvertimeRequest::create([
            'worker_id' => $worker->id, 'project_work_id' => $this->work->id, 'date' => today()->subWeek()->toDateString(),
            'hours' => 3, 'reason' => 'Colado de emergencia', 'requested_by_user_id' => $this->rh->id, 'status' => 'pending',
        ]);
        AttendanceCorrection::create([
            'type' => 'change', 'worker_id' => $worker->id, 'project_work_id' => $this->work->id,
            'dates' => [today()->subDay()->toDateString()], 'new_incident' => 'attendance', 'reason' => 'Llegó tarde al pase',
            'requested_by_user_id' => $this->rh->id, 'status' => 'pending',
        ]);

        foreach (['vacations' => 'En '.today()->year, 'late_overtime' => 'Colado de emergencia', 'corrections' => 'Llegó tarde al pase'] as $tab => $text) {
            $this->get(route('human_resources.worker-assignments.index', ['tab' => $tab]))->assertOk()->assertSee($text);
            $this->get(route('human_resources.worker-assignments.index', ['tab' => $tab, 'state' => 'resolved']))->assertOk()->assertDontSee($text);
        }
    }

    public function test_consultation_trays_render_their_rows(): void
    {
        $this->worker('Alfa', $this->work);
        Worker::create(['first_name' => 'Trabajador', 'last_name' => 'Libre', 'weekly_salary' => 2500, 'status' => 'active']);

        $this->get(route('human_resources.worker-assignments.index', ['tab' => 'unassigned']))
            ->assertOk()->assertSee('Libre')->assertSee('Sin asignaciones anteriores');
        $this->get(route('human_resources.worker-assignments.index', ['tab' => 'history']))
            ->assertOk()->assertSee('Alfa')->assertSee('Reasignar…');
    }

    private function rest(Worker $worker, array $dates): RestRequest
    {
        return RestRequest::create([
            'worker_id' => $worker->id, 'project_work_id' => $this->work->id, 'dates' => $dates,
            'proposed_by_user_id' => $this->rh->id, 'status' => 'pending',
        ]);
    }

    private function staffRequest(string $status): StaffRequest
    {
        return StaffRequest::create([
            'project_work_id' => $this->otherWork->id, 'requested_by_user_id' => $this->rh->id,
            'start_date' => today()->toDateString(), 'status' => $status, 'sent_at' => now(),
        ]);
    }

    private function release(Worker $worker, string $status): WorkerReleaseRequest
    {
        return WorkerReleaseRequest::create([
            'worker_id' => $worker->id, 'worker_assignment_id' => $worker->currentAssignment->id,
            'project_work_id' => $this->work->id, 'last_day' => today()->subDay()->toDateString(), 'reason' => 'moved',
            'requested_by_user_id' => $this->rh->id, 'status' => $status,
        ]);
    }

    private function worker(string $lastName, ProjectWork $work): Worker
    {
        $worker = Worker::create(['first_name' => 'Trabajador', 'last_name' => $lastName, 'weekly_salary' => 2500, 'status' => 'active']);
        WorkerAssignment::create([
            'worker_id' => $worker->id, 'project_work_id' => $work->id, 'status' => 'active', 'source' => 'hr',
            'start_date' => today()->subMonth()->toDateString(),
        ]);

        return $worker;
    }
}
