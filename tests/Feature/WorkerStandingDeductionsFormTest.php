<?php

namespace Tests\Feature;

use App\Models\StandingDeduction;
use App\Models\User;
use App\Models\Worker;
use App\Models\WorkerFile;
use Database\Seeders\AccessMatrixSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Fase 4 de ajustes RH (2026-12-18): descuentos fijos de Infonavit y pensión en el
 * formulario del trabajador, y CURP y Alta del seguro en el expediente (solo PDF).
 */
class WorkerStandingDeductionsFormTest extends TestCase
{
    use RefreshDatabase;

    private User $hr;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(AccessMatrixSeeder::class);
        $this->hr = User::factory()->create()->assignRole('RH Jefe');
    }

    public function test_creating_a_worker_saves_fixed_infonavit_and_alimony_deductions(): void
    {
        $this->actingAs($this->hr)
            ->post(route('human_resources.workers.store'), $this->workerPayload() + [
                'standing_deductions' => ['infonavit' => '350.50', 'alimony' => '200'],
            ])
            ->assertSessionHasNoErrors();

        $worker = Worker::where('nss', '12345678901')->firstOrFail();
        $this->assertEquals(350.50, $this->amount($worker, 'infonavit'));
        $this->assertEquals(200, $this->amount($worker, 'alimony'));
        $this->assertSame('Alta del trabajador', $worker->standingDeductions()->where('type', 'infonavit')->value('reason'));
    }

    public function test_changing_deductions_on_edit_requires_a_reason(): void
    {
        $worker = Worker::create(['first_name' => 'Ana', 'last_name' => 'López', 'weekly_salary' => 2100, 'status' => 'active', 'nss' => '12345678901', 'hire_date' => '2026-01-05']);
        $this->actingAs($this->hr);

        $this->get(route('human_resources.workers.edit', $worker))->assertOk()->assertSee('Descuento Infonavit');

        $this->put(route('human_resources.workers.update', $worker), $this->workerPayload() + [
            'standing_deductions' => ['infonavit' => '100', 'alimony' => '0'],
        ])->assertSessionHasErrors('standing_reason');
        $this->assertSame(0, $worker->standingDeductions()->count());

        $this->put(route('human_resources.workers.update', $worker), $this->workerPayload() + [
            'standing_deductions' => ['infonavit' => '100', 'alimony' => '0'], 'standing_reason' => 'Aviso de retención',
        ])->assertSessionHasNoErrors();
        $this->assertEquals(100, $this->amount($worker, 'infonavit'));
        $this->assertEquals(0, $this->amount($worker, 'alimony'));
    }

    public function test_rh_assistant_without_amounts_does_not_see_or_change_deductions(): void
    {
        $worker = Worker::create(['first_name' => 'Ana', 'last_name' => 'López', 'weekly_salary' => 2100, 'status' => 'active', 'nss' => '12345678901', 'hire_date' => '2026-01-05']);
        $this->actingAs(User::factory()->create()->assignRole('RH Ayudante'));

        $this->get(route('human_resources.workers.edit', $worker))->assertOk()->assertDontSee('Descuento Infonavit');
        $this->put(route('human_resources.workers.update', $worker), $this->workerPayload() + [
            'standing_deductions' => ['infonavit' => '999'],
        ]);
        $this->assertSame(0, $worker->standingDeductions()->count());
    }

    public function test_curp_and_imss_registration_documents_only_accept_pdf(): void
    {
        Storage::fake('s3');
        $worker = Worker::create(['first_name' => 'Ana', 'last_name' => 'López', 'weekly_salary' => 2100, 'status' => 'active', 'nss' => '12345678901', 'hire_date' => '2026-01-05']);
        $this->actingAs($this->hr);

        $this->get(route('human_resources.workers.file.show', $worker))->assertOk()->assertSee('CURP (PDF)')->assertSee('Alta del seguro (PDF)');

        $this->put(route('human_resources.workers.file.update', $worker), [
            'curp_path' => UploadedFile::fake()->image('curp.jpg'),
        ])->assertSessionHasErrors('curp_path');

        $this->put(route('human_resources.workers.file.update', $worker), [
            'curp_path' => UploadedFile::fake()->create('curp.pdf', 20, 'application/pdf'),
            'imss_registration_path' => UploadedFile::fake()->create('alta.pdf', 20, 'application/pdf'),
        ])->assertSessionHasNoErrors();

        $file = WorkerFile::where('worker_id', $worker->id)->firstOrFail();
        $this->assertNotNull($file->curp_path);
        $this->assertNotNull($file->imss_registration_path);
    }

    private function amount(Worker $worker, string $type): float
    {
        return (float) StandingDeduction::query()->where('worker_id', $worker->id)->where('type', $type)
            ->forPeriod(today()->startOfWeek(\Carbon\Carbon::FRIDAY))->value('weekly_amount');
    }

    /** @return array<string, mixed> */
    private function workerPayload(): array
    {
        return [
            'first_name' => 'Ana', 'last_name' => 'López', 'nss' => '12345678901', 'hire_date' => '2026-01-05',
            'weekly_salary' => '2100', 'payment_type' => 'salaried',
        ];
    }
}
