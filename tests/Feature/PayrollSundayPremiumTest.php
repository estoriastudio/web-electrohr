<?php

namespace Tests\Feature;

use App\Livewire\HumanResources\PayrollHr;
use App\Models\PayrollPeriod;
use App\Models\PayrollProject;
use App\Models\PayrollSetting;
use App\Models\Project;
use App\Models\User;
use App\Models\ProjectWork;
use App\Models\Worker;
use App\Models\WorkerAssignment;
use App\Models\WorkerAttendance;
use App\Models\WorkerGroup;
use App\Models\WorkerSalary;
use App\Services\PayrollProjectCalculator;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Prima dominical (ajustes RH 2026-12-18): el domingo con Asistencia se paga
 * sueldo semanal ÷ 6 + $50 en lugar del día normal (sueldo semanal ÷ 7).
 */
class PayrollSundayPremiumTest extends TestCase
{
    use RefreshDatabase;

    private const START = '2026-12-04'; // viernes; el domingo es 2026-12-06.

    public function test_sunday_attendance_pays_weekly_salary_divided_by_six_plus_fifty(): void
    {
        $row = $this->rowFor(fn (string $date) => 'attendance');

        $this->assertEquals(400, $row['day_amounts']['2026-12-06'], '2100 ÷ 6 + 50 = 400');
        $this->assertEquals(300, $row['day_amounts']['2026-12-05'], 'Un día normal es 2100 ÷ 7 = 300');
        $this->assertEquals(2200, array_sum($row['day_amounts']), '6 días de 300 + domingo de 400');
    }

    public function test_sunday_without_attendance_has_no_premium(): void
    {
        $row = $this->rowFor(fn (string $date) => $date === '2026-12-06' ? 'rest' : 'attendance');

        $this->assertEquals(300, $row['day_amounts']['2026-12-06'], 'Descanso en domingo paga el día normal');
    }

    public function test_sunday_premium_follows_payroll_settings(): void
    {
        PayrollSetting::current()->update(['sunday_divisor' => 7, 'sunday_bonus' => 80]);

        $row = $this->rowFor(fn (string $date) => 'attendance');

        $this->assertEquals(380, $row['day_amounts']['2026-12-06'], '2100 ÷ 7 + 80 = 380');
    }

    public function test_rh_jefe_payroll_explains_the_sunday_premium(): void
    {
        $row = $this->rowFor(fn (string $date) => 'attendance');
        Role::findOrCreate('admin', 'web');
        $this->actingAs(User::factory()->create()->assignRole('admin'));

        Livewire::test(PayrollHr::class, ['payroll_project_id' => $row['payroll_project_id']])
            ->assertSee('Domingo con Asistencia = sueldo semanal ÷ 6 + $50.00')
            ->assertSee('prima dominical');
    }

    /** @param callable(string): string $incident */
    private function rowFor(callable $incident): array
    {
        $project = Project::create(['name' => 'Proyecto', 'client_name' => 'Cliente', 'status' => 'active']);
        $work = ProjectWork::create(['project_id' => $project->id, 'name' => 'Obra', 'status' => 'active']);
        $group = WorkerGroup::create(['name' => 'Cuadrilla', 'status' => 'active']);
        $worker = Worker::create(['first_name' => 'Ana', 'last_name' => 'López', 'weekly_salary' => 2100, 'status' => 'active']);
        WorkerSalary::create(['worker_id' => $worker->id, 'effective_period_start' => '2026-11-06', 'weekly_salary' => 2100]);
        WorkerAssignment::create([
            'worker_id' => $worker->id, 'project_work_id' => $work->id, 'worker_group_id' => $group->id,
            'start_date' => '2026-11-06', 'status' => 'active', 'source' => 'hr',
        ]);
        $period = PayrollPeriod::create([
            'week_number' => 49, 'year' => 2026, 'start_date' => self::START, 'end_date' => '2026-12-10',
            'cutoff_date' => '2026-12-10', 'status' => 'open',
        ]);
        foreach (range(0, 6) as $offset) {
            $date = Carbon::parse(self::START)->addDays($offset);
            WorkerAttendance::create([
                'worker_id' => $worker->id, 'worker_group_id' => $group->id, 'project_work_id' => $work->id,
                'date' => $date->toDateString(), 'week_number' => $date->weekOfYear, 'year' => $date->year,
                'incident' => $incident($date->toDateString()), 'source' => 'test',
            ]);
        }
        $payroll = PayrollProject::create(['payroll_period_id' => $period->id, 'project_id' => $project->id, 'status' => 'reviewed']);

        $row = app(PayrollProjectCalculator::class)->rows($payroll)->firstWhere('worker_id', $worker->id);
        $this->assertNotNull($row, 'El trabajador debe salir en la nómina del Proyecto');

        return $row + ['payroll_project_id' => $payroll->id];
    }
}
