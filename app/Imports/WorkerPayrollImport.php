<?php

namespace App\Imports;

use App\Models\PositionCategory;
use App\Models\ProjectWork;
use App\Models\Worker;
use App\Models\WorkerGroup;
use App\Services\WorkerGroupMembershipService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\ToCollection;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

class WorkerPayrollImport implements ToCollection
{
    private WorkerGroupMembershipService $membershipService;

    private array $mergedNssMatches = [];

    /** @var array<string, WorkerGroup> Cuadrillas ya resueltas en esta importación, por Obra y nombre normalizado. */
    private array $groupCache = [];

    private array $summary = [
        'created' => 0,
        'updated' => 0,
        'skipped' => 0,
        'warnings' => 0,
    ];

    public function __construct(?WorkerGroupMembershipService $membershipService = null)
    {
        $this->membershipService = $membershipService ?? app(WorkerGroupMembershipService::class);
    }

    public function collection(Collection $rows): void
    {
        $headers = null;

        foreach ($rows as $row) {
            $values = array_values($row->all());
            $detectedHeaders = $this->detectHeaders($values);

            if ($detectedHeaders) {
                $headers = $detectedHeaders;

                continue;
            }

            if (! $headers) {
                continue;
            }

            $employeeCode = $this->value($values, $headers['employee_code']);
            $nss = $this->value($values, $headers['nss']);
            $firstName = $this->value($values, $headers['first_name']);
            $lastName = trim(implode(' ', array_filter([
                $this->value($values, $headers['last_name_paternal']),
                $this->value($values, $headers['last_name_maternal']),
            ])));

            if (! $firstName && ! $lastName && ! $nss) {
                continue;
            }

            if (! $nss) {
                $this->summary['skipped']++;
                $this->summary['warnings']++;

                continue;
            }

            $salary = $this->decimal($this->value($values, $headers['weekly_salary']));

            if ($salary === null) {
                $this->summary['skipped']++;
                $this->summary['warnings']++;

                continue;
            }

            if (! $firstName || ! $lastName) {
                $this->summary['skipped']++;
                $this->summary['warnings']++;

                continue;
            }

            $hireDate = $this->date($this->value($values, $headers['hire_date']));
            if ($this->value($values, $headers['hire_date']) !== '' && $hireDate === null) {
                $this->summary['warnings']++;
            }

            $worker = $this->findWorker($nss);
            $isNew = ! $worker;
            $worker ??= new Worker(['nss' => $nss]);
            $nssToSave = ($this->mergedNssMatches[$worker->id] ?? false) && filled($worker->nss) ? $worker->nss : $nss;

            if ($worker->trashed()) {
                $worker->restore();
            }

            // APODO es opcional: vacío o sin columna conserva el apodo que ya tenga el trabajador.
            $nickname = $this->value($values, $headers['nickname']);
            if ($nickname !== '') {
                $worker->nickname = mb_substr($nickname, 0, 255);
            }

            $worker->fill([
                'employee_code' => $employeeCode ?: null,
                'first_name' => $firstName,
                'last_name' => $lastName,
                'position_category_id' => $this->positionCategoryId($this->value($values, $headers['position_category'])),
                'weekly_salary' => $salary,
                'nss' => $nssToSave,
                'curp' => strtoupper($this->value($values, $headers['curp'])) ?: null,
                'hire_date' => $hireDate,
                'status' => 'active',
            ]);

            \App\Models\WorkerSalary::saveWorker($worker);

            $this->assignGroup(
                $worker,
                $this->value($values, $headers['place']),
                $this->value($values, $headers['group']),
                $hireDate,
            );

            $this->summary[$isNew ? 'created' : 'updated']++;
        }
    }

    public function summary(): array
    {
        return $this->summary;
    }

    private function detectHeaders(array $values): ?array
    {
        $headers = array_map(fn ($value) => $this->normalize($value), $values);
        $employeeCode = $this->findIndex($headers, fn ($header) => str_contains($header, 'CUENTA'));
        $firstName = $this->findIndex($headers, fn ($header) => str_starts_with($header, 'NOMBRE'));
        $lastNamePaternal = $this->findIndex($headers, fn ($header) => str_contains($header, 'PATERNO'));
        $lastNameMaternal = $this->findIndex($headers, fn ($header) => str_contains($header, 'MATERNO'));
        $positionCategory = $this->findIndex($headers, fn ($header) => $header === 'CATEGORIA');
        $weeklySalary = $this->findIndex($headers, fn ($header) => $header === 'SUELDO');
        $nss = $this->findIndex($headers, fn ($header) => str_contains($header, 'SEGURO SOCIAL'));
        $curp = $this->findIndex($headers, fn ($header) => $header === 'CURP');
        $place = $this->findIndex($headers, fn ($header) => $header === 'LUGAR');
        $group = $this->findIndex($headers, fn ($header) => $header === 'CUADRILLA');
        $hireDate = $this->findIndex($headers, fn ($header) => str_contains($header, 'FECHA DE INGRESO'));
        $nickname = $this->findIndex($headers, fn ($header) => $header === 'APODO');

        if ($nss === null || $firstName === null || $lastNamePaternal === null || $weeklySalary === null) {
            return null;
        }

        return compact(
            'employeeCode',
            'firstName',
            'lastNamePaternal',
            'lastNameMaternal',
            'positionCategory',
            'weeklySalary',
            'nss',
            'curp',
            'place',
            'group',
            'hireDate',
        ) + [
            'employee_code' => $employeeCode,
            'first_name' => $firstName,
            'last_name_paternal' => $lastNamePaternal,
            'last_name_maternal' => $lastNameMaternal,
            'position_category' => $positionCategory,
            'weekly_salary' => $weeklySalary,
            'nss' => $nss,
            'curp' => $curp,
            'place' => $place,
            'group' => $group,
            'hire_date' => $hireDate,
            'nickname' => $nickname,
        ];
    }

    private function findIndex(array $headers, callable $matches): ?int
    {
        foreach ($headers as $index => $header) {
            if ($matches($header)) {
                return $index;
            }
        }

        return null;
    }

    private function value(array $values, ?int $index): string
    {
        return trim((string) ($index === null ? '' : $values[$index] ?? ''));
    }

    private function decimal(string $value): ?float
    {
        $normalized = str_replace(',', '', $value);
        $normalized = preg_replace('/[^\d.-]/', '', $normalized);

        return is_numeric($normalized) ? (float) $normalized : null;
    }

    private function findWorker(string $nss): ?Worker
    {
        $worker = Worker::withTrashed()->where('nss', $nss)->first();
        if ($worker) {
            return $worker;
        }

        $merged = Worker::withoutGlobalScope('exclude_merged')->withTrashed()
            ->where('status', 'merged')->where('nss', $nss)->first();
        if (! $merged?->merged_into_worker_id) {
            return null;
        }

        $target = Worker::withTrashed()->find($merged->merged_into_worker_id);
        if ($target) {
            $this->mergedNssMatches[$target->id] = true;
        }

        return $target;
    }

    private function assignGroup(Worker $worker, string $place, string $groupName, ?string $hireDate): void
    {
        if ($place === '' || $groupName === '') {
            return;
        }

        $projectWork = ProjectWork::query()
            ->whereRaw('LOWER(TRIM(name)) = ?', [Str::lower($place)])
            ->first();

        if (! $projectWork) {
            $this->summary['warnings']++;

            return;
        }

        $workerGroup = $this->findOrCreateGroup($projectWork, $groupName);
        $currentGroup = $worker->currentGroup();

        if ($currentGroup?->is($workerGroup)) {
            return;
        }

        $membershipDate = $hireDate ?? now()->toDateString();

        if ($currentGroup) {
            $currentJoinedAt = $currentGroup->pivot->joined_at?->toDateString();
            $membershipDate = max($membershipDate, $currentJoinedAt ?? $membershipDate);
            $this->membershipService->remove($currentGroup, $worker, $membershipDate);
        }

        $this->membershipService->add($workerGroup, $worker, $membershipDate);
    }

    /**
     * Dentro de una Obra el nombre de cuadrilla no se repite: cualquier coincidencia de nombre
     * (sin importar mayúsculas, acentos ni espacios de más) vincula a esa cuadrilla.
     * Busca primero las cuadrillas de la Obra y después las creadas en la plataforma, que desde
     * HR-020 no tienen Obra (esa queda en la Obra). Solo crea una cuadrilla si no hay ninguna con ese nombre.
     * El mismo nombre en Obras distintas son cuadrillas distintas (decisión 2026-12-18).
     */
    private function findOrCreateGroup(ProjectWork $projectWork, string $groupName): WorkerGroup
    {
        $name = preg_replace('/\s+/u', ' ', trim($groupName)) ?? trim($groupName);
        $key = $projectWork->id.'|'.$this->normalize($name);

        if (isset($this->groupCache[$key])) {
            return $this->groupCache[$key];
        }

        $match = WorkerGroup::query()
            ->where(fn ($query) => $query->where('project_work_id', $projectWork->id)->orWhereNull('project_work_id'))
            ->get()
            ->filter(fn (WorkerGroup $group) => $this->normalize($group->name) === $this->normalize($name))
            ->sortBy(fn (WorkerGroup $group) => [
                $group->project_work_id === $projectWork->id ? 0 : 1,
                $group->status === 'active' ? 0 : 1,
                $group->id,
            ])
            ->first();

        if ($match) {
            $changes = [];
            if ($match->project_work_id === null) {
                // Una cuadrilla por Obra: la creada en la plataforma queda en la primera Obra que la usa;
                // otra Obra con el mismo nombre tendrá la suya.
                $changes['project_work_id'] = $projectWork->id;
            }
            if ($match->status !== 'active') {
                // Se le vuelve a asignar personal: la cuadrilla vuelve a estar activa.
                $changes['status'] = 'active';
            }
            if ($changes !== []) {
                $match->update($changes);
            }
        }

        return $this->groupCache[$key] = $match ?? WorkerGroup::create([
            'name' => $name,
            'project_work_id' => $projectWork->id,
            'status' => 'active',
        ]);
    }

    private function date(string $value): ?string
    {
        if ($value === '') {
            return null;
        }

        try {
            if (is_numeric($value)) {
                return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $value))->toDateString();
            }

            return Carbon::createFromFormat('!n/j/Y', $value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    private function positionCategoryId(string $name): ?int
    {
        $name = preg_replace('/\s+/', ' ', trim($name)) ?? '';

        if ($name === '') {
            return null;
        }

        return PositionCategory::firstOrCreate(['name' => $name], ['active' => true])->id;
    }

    private function normalize(mixed $value): string
    {
        $value = Str::upper(Str::ascii(trim((string) $value)));
        $value = preg_replace('/[^A-Z0-9]+/', ' ', $value);

        return trim($value);
    }
}
