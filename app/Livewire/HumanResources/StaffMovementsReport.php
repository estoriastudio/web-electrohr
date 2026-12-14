<?php

namespace App\Livewire\HumanResources;

use App\Services\StaffMovementReportService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StaffMovementsReport extends Component
{
    #[Url(as: 'from')]
    public string $from = '';

    #[Url(as: 'to')]
    public string $to = '';

    #[Url(as: 'type')]
    public string $type = 'all';

    #[Url(as: 'project_id')]
    public ?int $projectId = null;

    #[Url(as: 'project_work_id')]
    public ?int $projectWorkId = null;

    #[Url(as: 'worker_group_id')]
    public ?int $workerGroupId = null;

    #[Url(as: 'position_category_id')]
    public ?int $positionCategoryId = null;

    #[Url(as: 'reason')]
    public string $reason = '';

    #[Url(as: 'group_by')]
    public string $groupBy = 'work';

    #[Url(as: 'period_by')]
    public string $periodBy = 'month';

    #[Url(as: 'measure')]
    public string $measure = 'both';

    public function mount(): void
    {
        $this->authorizeReport();
        $this->from = $this->from ?: today()->subDays(89)->toDateString();
        $this->to = $this->to ?: today()->toDateString();
    }

    public function updated(string $property): void
    {
        if (in_array($property, [
            'from', 'to', 'type', 'projectId', 'projectWorkId', 'workerGroupId',
            'positionCategoryId', 'reason', 'groupBy', 'periodBy', 'measure',
        ], true)) {
            $this->resetValidation();
        }
    }

    public function exportCsv(StaffMovementReportService $reportService): StreamedResponse
    {
        $this->authorizeReport();
        $report = $reportService->build($this->validatedFilters());
        $measure = $this->measure;

        return response()->streamDownload(function () use ($report, $measure): void {
            $output = fopen('php://output', 'wb');
            if ($output === false) {
                throw new \RuntimeException('No se pudo iniciar la exportación CSV.');
            }

            fwrite($output, "\xEF\xBB\xBF");
            $headers = ['Agrupación'];
            foreach ($report['buckets'] as $bucket) {
                foreach ($this->measureColumns($measure) as $column) {
                    $headers[] = $column['label'].' '.$bucket['label'];
                }
            }
            foreach ($this->measureColumns($measure) as $column) {
                $headers[] = 'Total '.$column['label'];
            }
            fputcsv($output, $headers);

            foreach ($report['rows'] as $row) {
                $values = [$this->safeCsvText($row['label'])];
                foreach ($report['buckets'] as $bucket) {
                    $cell = $row['cells'][$bucket['key']];
                    foreach ($this->measureColumns($measure) as $column) {
                        $values[] = $cell[$column['key']];
                    }
                }
                foreach ($this->measureColumns($measure) as $column) {
                    $values[] = $row['totals'][$column['key']];
                }
                fputcsv($output, $values);
            }

            $totals = ['Totales'];
            foreach ($report['buckets'] as $bucket) {
                $cell = $report['column_totals'][$bucket['key']];
                foreach ($this->measureColumns($measure) as $column) {
                    $totals[] = $cell[$column['key']];
                }
            }
            foreach ($this->measureColumns($measure) as $column) {
                $totals[] = $report['totals'][$column['key']];
            }
            fputcsv($output, $totals);

            fputcsv($output, []);
            fputcsv($output, ['Fecha', 'Tipo', 'Persona', 'Obra', 'Cuadrilla', 'Cargo', 'Motivo', 'Estatus actual']);
            foreach ($report['events'] as $event) {
                fputcsv($output, [
                    $event['date']->format('d/m/Y'),
                    $event['type_label'],
                    $this->safeCsvText(trim($event['worker']->first_name.' '.$event['worker']->last_name)),
                    $this->safeCsvText($event['work']?->name ?? 'Sin Obra'),
                    $this->safeCsvText($event['group']?->name ?? 'Sin cuadrilla'),
                    $this->safeCsvText($event['category']?->name ?? 'Sin cargo'),
                    $this->safeCsvText($event['reason']),
                    ['pre_registered' => 'Pre-registro', 'active' => 'Activo', 'terminated' => 'Baja'][$event['worker']->status] ?? $event['worker']->status,
                ]);
            }
            fclose($output);
        }, 'reporte-altas-y-bajas.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function render(StaffMovementReportService $reportService)
    {
        $this->authorizeReport();
        $filters = $this->validatedFilters();
        $report = $reportService->build($filters);

        return view('livewire.human-resources.staff-movements-report', [
            'report' => $report,
            'options' => $reportService->filterOptions(),
            'groupLabels' => [
                'work' => 'Obra',
                'project' => 'Proyecto',
                'group' => 'Cuadrilla',
                'position' => 'Cargo',
                'reason' => 'Motivo',
            ],
        ]);
    }

    private function validatedFilters(): array
    {
        $validated = $this->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'type' => ['required', Rule::in(['all', 'hire', 'termination'])],
            'projectId' => ['nullable', 'integer', 'exists:projects,id'],
            'projectWorkId' => ['nullable', 'integer', 'exists:project_works,id'],
            'workerGroupId' => ['nullable', 'integer', 'exists:worker_groups,id'],
            'positionCategoryId' => ['nullable', 'integer', 'exists:position_categories,id'],
            'reason' => ['nullable', 'string', 'max:255'],
            'groupBy' => ['required', Rule::in(['work', 'project', 'group', 'position', 'reason'])],
            'periodBy' => ['required', Rule::in(['week', 'month'])],
            'measure' => ['required', Rule::in(['hires', 'terminations', 'net', 'both'])],
        ]);

        return [
            'from' => $validated['from'],
            'to' => $validated['to'],
            'type' => $validated['type'],
            'project_id' => $validated['projectId'] ?? null,
            'project_work_id' => $validated['projectWorkId'] ?? null,
            'worker_group_id' => $validated['workerGroupId'] ?? null,
            'position_category_id' => $validated['positionCategoryId'] ?? null,
            'reason' => trim($validated['reason'] ?? ''),
            'group_by' => $validated['groupBy'],
            'period_by' => $validated['periodBy'],
            'measure' => $validated['measure'],
        ];
    }

    private function authorizeReport(): void
    {
        abort_unless(Auth::user()?->can('hr_movements_report.view'), 403);
    }

    private function safeCsvText(string $value): string
    {
        return preg_match('/^[\s]*[=+\-@]/u', $value) === 1 ? "'".$value : $value;
    }

    private function measureColumns(string $measure): array
    {
        return match ($measure) {
            'hires' => [['key' => 'hires', 'label' => 'Altas']],
            'terminations' => [['key' => 'terminations', 'label' => 'Bajas']],
            'net' => [['key' => 'net', 'label' => 'Neto']],
            default => [
                ['key' => 'hires', 'label' => 'Altas'],
                ['key' => 'terminations', 'label' => 'Bajas'],
                ['key' => 'net', 'label' => 'Neto'],
            ],
        };
    }
}
