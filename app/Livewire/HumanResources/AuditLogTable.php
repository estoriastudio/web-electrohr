<?php

namespace App\Livewire\HumanResources;

use App\Models\Notification;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class AuditLogTable extends Component
{
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    private const TYPE_LABELS = [
        'Worker' => 'Trabajador',
        'WorkerAssignment' => 'Asignación',
        'StaffRequest' => 'Solicitud de personal',
        'WorkerReleaseRequest' => 'Salida de Obra',
        'WorkerSupport' => 'Apoyo entre Obras',
        'WorkerAttendance' => 'Asistencia',
        'AttendanceDayRelease' => 'Liberación de incidencias',
        'AttendanceUnlock' => 'Habilitación de captura',
        'AttendanceCorrection' => 'Corrección de asistencia',
        'WorkerOvertime' => 'Horas extra',
        'LateOvertimeRequest' => 'Horas extra fuera de plazo',
        'RestRequest' => 'Descanso',
        'WorkerVacation' => 'Vacaciones',
        'WorkerTermination' => 'Baja de trabajador',
        'WorkerFile' => 'Expediente de trabajador',
        'WorkerDc3' => 'DC-3 de trabajador',
        'WorkerGroup' => 'Cuadrilla',
        'PositionCategory' => 'Categoría de puesto',
        'AttendanceAlertReview' => 'Revisión de incongruencia',
        'FieldAuditItem' => 'Muestra de control de asistencia',
        'Incentive' => 'Incentivo',
        'PayrollPeriod' => 'Periodo de nómina',
        'PayrollSetting' => 'Configuración de nómina',
        'PayrollProject' => 'Cierre de nómina por Proyecto',
        'PayrollEntry' => 'Nómina',
        'PayrollWorkerDeduction' => 'Deducción de nómina',
        'PayrollAdjustment' => 'Ajuste de nómina',
        'WorkerLoan' => 'Préstamo',
        'WorkerLoanMovement' => 'Movimiento de préstamo',
        'SavingsMovement' => 'Movimiento de caja de ahorro',
        'StandingDeduction' => 'Descuento fijo',
        'WorkerPayoutMethod' => 'Forma de pago',
        'Payee' => 'Beneficiario',
    ];

    private const AMOUNT_TYPES = [
        'WorkerLoan',
        'WorkerLoanMovement',
        'SavingsMovement',
        'StandingDeduction',
        'WorkerPayoutMethod',
        'Payee',
        'PayrollEntry',
        'PayrollWorkerDeduction',
        'PayrollProject',
        'PayrollAdjustment',
        'PayrollPeriod',
        'PayrollSetting',
    ];

    #[Url(as: 'type')]
    public string $type = 'all';

    #[Url(as: 'user_id')]
    public ?int $userId = null;

    #[Url(as: 'from')]
    public string $from = '';

    #[Url(as: 'to')]
    public string $to = '';

    #[Url(as: 'q')]
    public string $search = '';

    public function mount(): void
    {
        $this->authorizeAuditLog();
        $this->from = $this->from ?: today()->subDays(6)->toDateString();
        $this->to = $this->to ?: today()->toDateString();
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['type', 'userId', 'from', 'to', 'search'], true)) {
            $this->resetPage();
            $this->resetValidation();
        }
    }

    public function render()
    {
        $this->authorizeAuditLog();
        $filters = $this->validate([
            'type' => ['required', Rule::in(['all', ...array_keys($this->visibleTypes())])],
            'userId' => ['nullable', 'integer', 'exists:users,id'],
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'search' => ['nullable', 'string', 'max:255'],
        ]);
        $query = $this->visibleNotifications();

        if ($filters['type'] !== 'all') {
            $query->where('type', $filters['type']);
        }
        if ($filters['userId']) {
            $query->where('action_by', $filters['userId']);
        }
        $query->whereDate('created_at', '>=', $filters['from'])
            ->whereDate('created_at', '<=', $filters['to'])
            ->when($filters['search'] !== '', fn (Builder $builder) => $builder
                ->where('data', 'like', '%'.$filters['search'].'%'));

        $users = User::query()
            ->whereIn('id', (clone $this->visibleNotifications())->select('action_by')->distinct())
            ->orderBy('name')
            ->get(['id', 'name']);

        return view('livewire.human-resources.audit-log-table', [
            'notifications' => $query->with('user')->orderByDesc('created_at')->orderByDesc('id')->paginate(25),
            'users' => $users,
            'types' => $this->visibleTypes(),
        ]);
    }

    public function typeLabel(string $type): string
    {
        return self::TYPE_LABELS[$type] ?? $type;
    }

    public function actionLabel(string $action): string
    {
        return Notification::ACTION_LABELS[$action]['label'] ?? ucfirst(str_replace('_', ' ', $action));
    }

    private function visibleTypes(): array
    {
        $types = self::TYPE_LABELS;
        $user = Auth::user();

        if (! $user?->can('hr_amounts.view')) {
            foreach (self::AMOUNT_TYPES as $type) {
                unset($types[$type]);
            }
        }

        if (! $user?->can('hr_incentives.view') && ! $user?->can('hr_payroll_review.view')) {
            unset($types['Incentive']);
        }

        return $types;
    }

    private function visibleNotifications(): Builder
    {
        $types = $this->visibleTypes();
        $query = Notification::query()->whereIn('type', array_keys($types));

        if (! Auth::user()?->can('hr_amounts.view')) {
            $query->whereNotIn('type', self::AMOUNT_TYPES);
            $this->excludePesoAmounts($query);
        }

        return $query;
    }

    private function excludePesoAmounts(Builder $query): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'sqlite') {
            $normalizedData = "replace(replace(replace(replace(data, ' ', ''), char(9), ''), char(10), ''), char(13), '')";
            $query->whereRaw($normalizedData.' NOT GLOB ?', ['*$[0-9]*']);

            return;
        }

        if ($driver === 'pgsql') {
            $query->whereRaw('data !~ ?', ['\\$[[:space:]]*[0-9]']);

            return;
        }

        $query->whereRaw('data NOT REGEXP ?', ['\\$[[:space:]]*[0-9]']);
    }

    private function authorizeAuditLog(): void
    {
        abort_unless(Auth::user()?->can('hr_audit_log.view'), 403);
    }
}
