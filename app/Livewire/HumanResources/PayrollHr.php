<?php

namespace App\Livewire\HumanResources;

use App\Models\PayrollProject;
use App\Models\ProjectWork;
use App\Models\User;
use App\Models\WorkerAttendance;
use App\Services\DailyAttendanceService;
use App\Services\NotificationService;
use App\Services\PayrollProjectCalculator;
use Carbon\Carbon;
use DomainException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class PayrollHr extends Component
{
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    #[Locked]
    public int $payroll_project_id;

    #[Url]
    public string $site_id = '';

    #[Url]
    public string $worker_group_id = '';

    #[Url]
    public string $q = '';

    public array $hidden_columns = [];

    public int $incident_worker_id = 0;

    public string $incident_date = '';

    public string $incident_value = '';

    public string $incident_reason = '';

    public function mount(int $payroll_project_id): void
    {
        $this->payroll_project_id = $payroll_project_id;
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['site_id', 'worker_group_id', 'q'], true)) {
            $this->resetPage();
        }
    }

    public function saveCell(int $worker_id, string $field, string $value, NotificationService $notification): void
    {
        $this->authorizeUpdate();
        $project = $this->payrollProject();
        $calculator = app(PayrollProjectCalculator::class);

        try {
            $row = $calculator->hrRow($project, $worker_id);
            $changes = [$worker_id => $this->changeForCell($row, $field, $value)];
            $this->validateDeductionConcepts($changes, collect([$row]));
            $this->validateFinalReasonChanges($changes, collect([$row]));
            $calculator->saveHrChanges($project, $changes);
        } catch (DomainException $exception) {
            $this->dispatch('flash', type: 'error', message: $exception->getMessage());

            return;
        }

        $this->resetErrorBag();
        $this->notifyChange($notification, $project, $this->cellChangeSummary($row, $field, $changes[$worker_id]));
        $this->dispatch('flash', type: 'success', message: 'Se guardó el cambio.');
    }

    public function pasteBlock(int $worker_id, string $field, string $clipboard, NotificationService $notification): void
    {
        $this->authorizeUpdate();
        if (strlen($clipboard) > 50000) {
            throw ValidationException::withMessages(['clipboard' => 'El bloque pegado es demasiado grande.']);
        }
        $project = $this->payrollProject();
        $calculator = app(PayrollProjectCalculator::class);
        $dates = $this->dates($project);
        $columns = $this->editableColumns($dates);
        $start_column = array_search($field, $columns, true);
        if ($start_column === false) {
            throw ValidationException::withMessages(['clipboard' => 'Selecciona una celda editable para pegar.']);
        }
        $data = $project->status === 'reviewed' ? $calculator->rows($project) : collect();
        $filtered = $calculator->filterRows($data, [
            'site_id' => $this->site_id, 'worker_group_id' => $this->worker_group_id, 'q' => $this->q,
        ]);
        $page_rows = $filtered->forPage($this->getPage(), 25)->values();
        $start_row = $page_rows->search(fn ($row) => (int) $row['worker_id'] === $worker_id);
        if ($start_row === false) {
            throw ValidationException::withMessages(['clipboard' => 'La persona ya no está en la tabla filtrada.']);
        }

        $matrix = array_map(
            fn (string $line) => explode("\t", $line),
            preg_split('/\r\n|\n|\r/', rtrim($clipboard, "\r\n")) ?: [],
        );
        $changes = [];
        $cells = 0;
        foreach ($matrix as $row_offset => $values) {
            $row = $page_rows->get($start_row + $row_offset);
            if (! $row) {
                break;
            }
            foreach ($values as $column_offset => $raw) {
                $column = $columns[$start_column + $column_offset] ?? null;
                if ($column === null) {
                    break;
                }
                try {
                    $cell = $this->changeForCell($row, $column, $raw);
                } catch (DomainException $exception) {
                    continue;
                }
                $changes[$row['worker_id']] = $this->mergeChanges($changes[$row['worker_id']] ?? [], $cell);
                $cells++;
                if ($cells > 500) {
                    throw ValidationException::withMessages(['clipboard' => 'Pega hasta 500 celdas a la vez.']);
                }
            }
        }

        if ($cells === 0) {
            $this->dispatch('flash', type: 'info', message: 'No hay celdas editables en el bloque seleccionado.');

            return;
        }
        $this->validateDeductionConcepts($changes, $page_rows);
        $this->validateFinalReasonChanges($changes, $page_rows);
        try {
            $calculator->saveHrChanges($project, $changes);
        } catch (DomainException $exception) {
            $this->dispatch('flash', type: 'error', message: $exception->getMessage());

            return;
        }
        $this->resetErrorBag();
        $this->notifyChange($notification, $project, "Pegado desde Excel: {$cells} celdas.");
        $this->dispatch('flash', type: 'success', message: "Se pegaron {$cells} celdas.");
    }

    public function prepareIncidentChange(int $worker_id, string $date): void
    {
        $this->authorizeUpdate();
        $project = $this->payrollProject();
        $row = app(PayrollProjectCalculator::class)->hrRow($project, $worker_id);
        $day = $row['days'][$date] ?? null;
        if (! $day || ! $day['site_id'] || $day['other_project']) {
            throw ValidationException::withMessages(['incident' => 'Solo puedes cambiar incidencias de este Proyecto.']);
        }
        $this->incident_worker_id = $worker_id;
        $this->incident_date = $date;
        $this->incident_value = $day['incident'] ?? '';
        $this->incident_reason = '';
        $this->resetErrorBag();
        $this->dispatch('modal', id: 'payrollIncidentModal', action: 'show');
    }

    public function saveIncidentChange(DailyAttendanceService $attendance): void
    {
        $this->authorizeUpdate();
        $validated = $this->validate([
            'incident_worker_id' => ['required', 'integer', 'exists:workers,id'],
            'incident_date' => ['required', 'date_format:Y-m-d'],
            'incident_value' => ['required', Rule::in(array_keys(WorkerAttendance::INCIDENTS))],
            'incident_reason' => ['required', 'string', 'max:500'],
        ]);
        $project = $this->payrollProject();
        try {
            $result = DB::transaction(function () use ($project, $validated, $attendance): array {
                $locked = PayrollProject::query()->lockForUpdate()->findOrFail($project->id);
                $calculator = app(PayrollProjectCalculator::class);
                $row = $calculator->hrRow($locked, (int) $validated['incident_worker_id']);
                $day = $row['days'][$validated['incident_date']] ?? null;
                abort_unless($day && $day['site_id'] && ! $day['other_project'], 404);
                abort_unless(ProjectWork::query()->where('project_id', $locked->project_id)->whereKey($day['site_id'])->exists(), 404);

                return $attendance->captureGeneral(
                    $validated['incident_date'], [(int) $validated['incident_worker_id']],
                    $validated['incident_value'], $validated['incident_reason'], auth()->user(),
                );
            }, 3);
        } catch (DomainException $exception) {
            $this->dispatch('flash', type: 'error', message: $exception->getMessage());

            return;
        }

        if ($result['applied'] === 0) {
            $this->dispatch('flash', type: 'info', message: 'La incidencia ya tenía ese valor.');

            return;
        }
        $this->resetErrorBag();
        $this->dispatch('modal', id: 'payrollIncidentModal', action: 'hide');
        $this->dispatch('flash', type: 'success', message: 'Se corrigió la incidencia.');
    }

    public function columnHidden(string $column): bool
    {
        return in_array($column, $this->hidden_columns, true);
    }

    public function render(): View
    {
        $user = auth()->user();
        abort_unless(
            $user instanceof User && $user->can('hr_amounts.view')
                && $user->canAny(['hr_payroll.view', 'hr_payroll.update']),
            403,
        );

        $project = $this->payrollProject();
        $calculator = app(PayrollProjectCalculator::class);
        $schedule = $calculator->schedule($project->payrollPeriod);
        $dates = $schedule['dates'];
        $all_rows = in_array($project->status, ['reviewed', 'closed'], true)
            ? $calculator->rows($project)
            : collect();
        $filters = ['site_id' => $this->site_id, 'worker_group_id' => $this->worker_group_id, 'q' => $this->q];
        $rows = $calculator->filterRows($all_rows, $filters);
        $page = $this->getPage();
        $paginator = new LengthAwarePaginator(
            $rows->forPage($page, 25)->values(), $rows->count(), 25, $page,
            ['path' => request()->url(), 'query' => request()->query()],
        );
        $groups = $all_rows->filter(fn ($row) => $row['worker_group_id'] !== null)
            ->unique('worker_group_id')->map(fn ($row) => ['id' => $row['worker_group_id'], 'name' => $row['worker_group']])
            ->sortBy('name')->values();
        $sites = ProjectWork::query()->where('project_id', $project->project_id)->orderBy('name')->get(['id', 'name']);
        $incomplete = $all_rows->flatMap(fn ($row) => collect($row['incomplete'] ?? [])
            ->map(fn ($reason) => $row['name'].': '.$reason));
        $can_manage = $user->can('hr_payroll.update') && ! $user->hasRole('admin');
        $can_update = $project->status === 'reviewed' && $can_manage;
        $blocked = match (true) {
            $project->status === 'open' => 'El Proyecto sigue en revisión del Revisor.',
            $project->status === 'closed' => 'El Proyecto ya está cerrado.',
            in_array($project->payrollPeriod->status, ['authorized', 'paid'], true) => 'El periodo ya está autorizado o pagado.',
            $incomplete->isNotEmpty() => 'Hay filas incompletas: '.$incomplete->take(5)->implode('; '),
            default => null,
        };
        $can_close = $can_update && $blocked === null;
        $can_reopen = $can_manage && $project->status === 'closed'
            && ! in_array($project->payrollPeriod->status, ['authorized', 'paid'], true);
        $columns = ['salary' => 'Sueldo', 'days_paid' => 'Días pagados', 'days_total' => 'Importe días',
            'overtime' => 'Horas extra', 'incentive' => 'Incentivo', 'adjustments' => 'Ajustes',
            'proposed_amount' => 'Salario propuesto', 'difference' => 'Diferencia'];
        foreach ($dates as $date) {
            $columns['day-'.$date] = Carbon::parse($date)->translatedFormat('D d/m');
        }
        foreach ([
            'overtime_rate' => 'Valor HE', 'overtime_amount' => 'Importe HE', 'incentive_amount' => 'Importe incentivo',
            'reimbursement' => 'Reembolso / extra', 'reimbursement_concept' => 'Descripción',
            'material' => 'Desc. material', 'loan' => 'Desc. préstamo', 'alimony' => 'Desc. pensión',
            'infonavit' => 'Desc. Infonavit', 'savings' => 'Caja de ahorro', 'other' => 'Otros desc.',
            'other_concept' => 'Concepto', 'final_amount' => 'Salario final', 'final_reason' => 'Motivo salario final',
        ] as $key => $label) {
            $columns[$key] = $label;
        }
        $this->hidden_columns = array_values(array_intersect(array_keys($columns), $this->hidden_columns));
        $review_changes = $this->reviewChanges($project, $all_rows);

        return view('livewire.human-resources.payroll-hr', compact(
            'project', 'rows', 'paginator', 'groups', 'sites', 'dates', 'schedule', 'can_update', 'blocked',
            'can_manage', 'can_close', 'can_reopen', 'columns', 'review_changes',
        ));
    }

    private function changeForCell(
        array $row,
        string $field,
        string $raw,
    ): array
    {
        $value = $this->normalizeValue($field, $raw);
        $entry_fields = [];
        $deduction_fields = [];
        if (str_starts_with($field, 'day_amounts:')) {
            [, $date] = explode(':', $field, 2);
            $day = $row['days'][$date] ?? null;
            if (! $day || ! $day['payable'] || ! (WorkerAttendance::INCIDENTS[$day['incident']]['rh_can_change_day_value'] ?? false)) {
                throw new DomainException('El día seleccionado no admite un importe manual.');
            }
            $entry_fields['day_amounts_patch'] = [$date => $value];
        } elseif (in_array($field, ['overtime_rate', 'final_amount', 'final_reason'], true)) {
            $entry_fields[$field] = $value;
        } else {
            if (! $row['principal']) {
                throw new DomainException('Los descuentos solo se editan en el Proyecto principal del trabajador.');
            }
            $deduction_fields[$field] = $value;
        }

        return ['entry' => $entry_fields, 'deduction' => $deduction_fields];
    }

    private function normalizeValue(string $field, string $raw): string|float|int|null
    {
        $value = trim($raw);
        if (str_starts_with($field, 'day_amounts:') || in_array($field, [
            'overtime_rate', 'final_amount', 'reimbursement', 'material', 'loan', 'alimony', 'infonavit', 'savings', 'other',
        ], true)) {
            if (str_starts_with($field, 'day_amounts:') || in_array($field, [
                'overtime_rate', 'loan', 'alimony', 'infonavit', 'savings', 'final_amount',
            ], true)) {
                if ($value === '') {
                    return null;
                }
            } elseif ($value === '') {
                return 0;
            }
            $numeric_value = str_replace([',', '$', ' '], '', $value);
            $validator = Validator::make(['value' => $numeric_value], [
                'value' => $field === 'final_amount'
                    ? ['required', 'numeric']
                    : ['required', 'numeric', 'min:0'],
            ]);
            return (float) $validator->validate()['value'];
        }

        if (in_array($field, ['reimbursement_concept', 'other_concept'], true)) {
            Validator::make(['value' => $value], ['value' => ['nullable', 'string', 'max:255']])->validate();

            return $value === '' ? null : $value;
        }
        if ($field === 'final_reason') {
            Validator::make(['value' => $value], ['value' => ['nullable', 'string', 'max:500']])->validate();

            return $value === '' ? null : $value;
        }
        throw ValidationException::withMessages(['field' => 'La columna no es editable.']);
    }

    private function validateDeductionConcepts(array $changes, Collection $rows): void
    {
        foreach ($changes as $worker_id => $change) {
            $row = $rows->firstWhere('worker_id', (int) $worker_id);
            if (! $row || empty($change['deduction'])) {
                continue;
            }
            $values = array_replace($row['deduction_overrides'], $change['deduction']);
            foreach (['reimbursement' => 'reimbursement_concept', 'other' => 'other_concept'] as $amount => $concept) {
                if ((float) ($values[$amount] ?? 0) !== 0.0 && blank($values[$concept] ?? null)) {
                    throw ValidationException::withMessages([
                        "{$concept}.{$worker_id}" => 'Este concepto es obligatorio cuando el importe no es cero.',
                    ]);
                }
            }
        }
    }

    private function validateFinalReasonChanges(array $changes, Collection $rows): void
    {
        foreach ($changes as $worker_id => $change) {
            if (! array_key_exists('final_amount', $change['entry'] ?? [])
                && ! array_key_exists('final_reason', $change['entry'] ?? [])) {
                continue;
            }
            $row = $rows->firstWhere('worker_id', (int) $worker_id);
            if (! $row) {
                continue;
            }
            $amount = array_key_exists('final_amount', $change['entry'] ?? [])
                ? $change['entry']['final_amount']
                : ($row['final_amount_override'] ?? null);
            $reason = array_key_exists('final_reason', $change['entry'] ?? [])
                ? $change['entry']['final_reason']
                : ($row['final_reason'] ?? null);
            $difference_cents = $amount === null || $row['proposed_amount'] === null
                ? 0
                : (int) round(((float) $amount - (float) $row['proposed_amount']) * 100);
            if (abs($difference_cents) > 5000 && blank($reason)) {
                throw ValidationException::withMessages([
                    "final_reason.{$worker_id}" => 'Indica el motivo cuando la diferencia supera $50.',
                ]);
            }
        }
    }

    private function mergeChanges(array $current, array $incoming): array
    {
        foreach (['entry', 'deduction'] as $section) {
            if ($section === 'entry') {
                $day_amounts_patch = array_replace(
                    $current[$section]['day_amounts_patch'] ?? [],
                    $incoming[$section]['day_amounts_patch'] ?? [],
                );
            }
            $current[$section] = array_replace($current[$section] ?? [], $incoming[$section] ?? []);
            if ($section === 'entry' && $day_amounts_patch !== []) {
                $current[$section]['day_amounts_patch'] = $day_amounts_patch;
            }
        }

        return $current;
    }

    private function editableColumns(array $dates): array
    {
        $fields = array_map(fn ($date) => 'day_amounts:'.$date, $dates);
        $fields = [...$fields, 'overtime_rate', 'reimbursement', 'reimbursement_concept', 'material', 'loan',
            'alimony', 'infonavit', 'savings', 'other', 'other_concept', 'final_amount', 'final_reason'];

        return array_values(array_filter($fields, fn ($field) => ! $this->columnHidden($this->columnForField($field))));
    }

    private function columnForField(string $field): string
    {
        return str_starts_with($field, 'day_amounts:') ? 'day-'.substr($field, strlen('day_amounts:')) : $field;
    }

    private function dates(PayrollProject $project): array
    {
        return app(PayrollProjectCalculator::class)->schedule($project->payrollPeriod)['dates'];
    }

    private function reviewChanges(PayrollProject $project, Collection $rows): array
    {
        $before = $project->review_snapshot ?? [];
        $after = app(PayrollProjectCalculator::class)->snapshot(['rows' => $rows]);
        $changes = [];
        foreach ($after as $worker_id => $current) {
            $previous = $before[$worker_id] ?? null;
            if ($previous === null) {
                continue;
            }
            foreach ($current['days'] as $date => $day) {
                $old = $previous['days'][$date] ?? [];
                if (($old['incident'] ?? null) !== $day['incident'] || ($old['site_id'] ?? null) !== $day['site_id']) {
                    $changes[] = [
                        'name' => $current['name'], 'date' => $date,
                        'change' => (WorkerAttendance::INCIDENTS[$old['incident'] ?? '']['label'] ?? '—')
                            .' → '.(WorkerAttendance::INCIDENTS[$day['incident'] ?? '']['label'] ?? '—'),
                        'by' => $day['changed_by'] ?? null, 'reason' => $day['reason'] ?? null,
                    ];
                }
            }
        }

        return $changes;
    }

    private function authorizeUpdate(): void
    {
        $user = auth()->user();
        abort_unless(
            $user instanceof User && $user->can('hr_payroll.update')
                && $user->can('hr_amounts.view') && ! $user->hasRole('admin'),
            403,
        );
    }

    private function payrollProject(): PayrollProject
    {
        return PayrollProject::query()->with(['project', 'payrollPeriod'])
            ->findOrFail($this->payroll_project_id);
    }

    /** Texto de bitácora para una celda: persona, campo, antes y después (V6.36). */
    private function cellChangeSummary(array $row, string $field, array $change): string
    {
        $labels = [
            'overtime_rate' => 'Valor HE', 'reimbursement' => 'Reembolso / extra', 'reimbursement_concept' => 'Descripción del reembolso',
            'material' => 'Desc. material', 'loan' => 'Desc. préstamo', 'alimony' => 'Desc. pensión', 'infonavit' => 'Desc. Infonavit',
            'savings' => 'Caja de ahorro', 'other' => 'Otros desc.', 'other_concept' => 'Concepto de otros desc.',
            'final_amount' => 'Salario final', 'final_reason' => 'Motivo salario final',
        ];
        if (str_starts_with($field, 'day_amounts:')) {
            $date = Str::after($field, 'day_amounts:');
            $label = 'Importe del '.Carbon::parse($date)->format('d/m/Y');
            $before = null;
            $after = $change['entry']['day_amounts_patch'][$date] ?? null;
        } else {
            $label = $labels[$field] ?? $field;
            $before = match ($field) {
                'overtime_rate' => $row['overtime_rate_override'] ?? $row['overtime_rate'] ?? null,
                'final_amount' => $row['final_amount_override'] ?? null,
                default => $row[$field] ?? null,
            };
            $after = $change['entry'][$field] ?? $change['deduction'][$field] ?? null;
        }
        $format = fn ($value): string => match (true) {
            $value === null || $value === '' => 'sin valor',
            is_numeric($value) => ((float) $value < 0 ? '-' : '').'$'.number_format(abs((float) $value), 2),
            default => '«'.$value.'»',
        };

        return "{$row['name']} · {$label}: {$format($before)} → {$format($after)}.";
    }

    private function notifyChange(NotificationService $notification, PayrollProject $project, string $data): void
    {
        $notification->send([
            'type' => 'PayrollProject', 'action_by' => auth()->id(),
            'model_action' => 'update', 'model_id' => $project->id,
            'data' => $project->project->name.' · '.$data,
        ]);
    }
}
