<?php

namespace App\Livewire\HumanResources;

use App\Models\LateOvertimeRequest;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceDayRelease;
use App\Models\PayrollPeriod;
use App\Models\PositionCategory;
use App\Models\ProjectWork;
use App\Models\RestRequest;
use App\Models\User;
use App\Models\Worker;
use App\Models\WorkerAttendance;
use App\Models\WorkerGroup;
use App\Models\WorkerReleaseRequest;
use App\Models\WorkerSupport;
use App\Services\DailyAttendanceService;
use App\Services\FieldRegistrationService;
use App\Services\LateOvertimeRequestService;
use App\Services\RestRequestService;
use App\Services\WorkerVacationService;
use App\Services\WorkerOvertimeService;
use App\Services\WorkerReleaseRequestService;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Carbon\Carbon;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class DailyAttendanceTable extends Component
{
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    #[Url(as: 'obra')]
    public ?int $work_id = null;

    #[Url(as: 'fecha')]
    public string $date = '';

    #[Url(as: 'cuadrilla')]
    public ?int $group_id = null;

    #[Url(as: 'cargo')]
    public ?int $position_id = null;

    #[Url(as: 'estado')]
    public string $status = '';

    #[Url(as: 'buscar')]
    public string $search = '';

    public array $selected = [];

    #[Locked]
    public ?int $worker_id = null;

    #[Locked]
    public string $editor = '';

    public string $incident = '';

    public string $reason = '';

    public string $bulk_incident = '';

    public string $bulk_reason = '';

    public string $bulk_hours = '';

    public ?int $destination = null;

    public string $fraction = '';

    public string $last_day = '';

    public string $departure_reason = '';

    public string $note = '';

    public array $rest_dates = [];

    public array $rest_selected_workers = [];

    public string $rest_reason = '';

    public string $vacation_start_date = '';

    public string $vacation_end_date = '';

    public string $vacation_notes = '';

    public array $vacation_selected_workers = [];

    public function mount(DailyAttendanceService $attendance): void
    {
        $this->date = $this->date ?: today()->toDateString();
        $this->work_id ??= $attendance->works($this->actor())->orderBy('name')->value('id');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['work_id', 'date', 'group_id', 'position_id', 'status', 'search'], true)) {
            $this->resetPage();
            $this->reset('selected', 'worker_id', 'editor', 'bulk_incident', 'bulk_reason', 'bulk_hours', 'rest_selected_workers', 'vacation_selected_workers');
            $this->resetValidation();
        }
    }

    public function selectRoster(DailyAttendanceService $attendance, WorkerOvertimeService $overtime, bool $overtime_only = false): void
    {
        $work = $this->work($attendance);
        $roster = $this->filteredRoster($attendance, $work);
        if ($overtime_only) {
            abort_unless($overtime->canCapture($this->actor(), $work), 403);
            $roster->whereHas('attendances', fn ($query) => $query->where('date', $this->date)->where('project_work_id', $work->id)
                ->whereNull('voided_at')->whereIn('incident', $overtime->workedIncidents()))
                ->whereNotIn('workers.id', $overtime->protectedWorkers($work, $this->date));
        }
        $ids = $roster->pluck('workers.id')->map(fn ($id) => (string) $id)->all();
        $this->selected = array_diff($ids, $this->selected) ? $ids : [];
    }

    public function openRestProposal(DailyAttendanceService $attendance, RestRequestService $rests): void
    {
        $work = $this->work($attendance);
        abort_unless($this->canProposeRest($work), 403);
        $this->validate([
            'selected' => ['required', 'array', 'min:1'],
            'selected.*' => ['required', 'integer', 'distinct'],
        ], [], ['selected' => 'selección de trabajadores']);
        $workers = $this->filteredRoster($attendance, $work)->whereKey(array_map('intval', $this->selected))->get();
        abort_unless($workers->count() === count($this->selected), 422);
        $this->resetValidation();
        $this->rest_selected_workers = $workers->map(fn (Worker $worker): array => [
            'name' => trim("{$worker->first_name} {$worker->last_name}"),
            'last_rest' => $rests->lastRest($worker),
        ])->all();
        $this->rest_dates = [];
        $this->rest_reason = '';
        $this->dispatch('rest-proposal-open');
    }

    public function proposeRest(DailyAttendanceService $attendance, RestRequestService $rests): void
    {
        $work = $this->work($attendance);
        abort_unless($this->canProposeRest($work), 403);
        $data = $this->validate([
            'selected' => ['required', 'array', 'min:1'],
            'selected.*' => ['required', 'integer', 'distinct'],
            'rest_dates' => ['required', 'array', 'min:1'],
            'rest_dates.*' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'before_or_equal:'.today()->addDays(13)->toDateString(), 'distinct'],
            'rest_reason' => ['nullable', 'string', 'max:255'],
        ], [], ['selected' => 'selección de trabajadores', 'rest_dates' => 'días', 'rest_reason' => 'motivo']);
        abort_unless($this->filteredRoster($attendance, $work)->whereKey(array_map('intval', $this->selected))->count() === count($this->selected), 422);

        $result = $rests->propose($work, array_map('intval', $data['selected']), $data['rest_dates'], $data['rest_reason'] ?: null, $this->actor());
        if ($result['created'] === 0) {
            $this->dispatch('flash', type: 'error', message: 'No se creó ninguna propuesta. '.$result['errors']->implode(' '));

            return;
        }

        $this->reset('selected', 'rest_dates', 'rest_reason', 'rest_selected_workers');
        $this->dispatch('rest-proposal-close');
        $message = "Se propuso descanso para {$result['created']} trabajador(es).";
        $this->dispatch('flash', type: $result['errors']->isNotEmpty() ? 'info' : 'success',
            message: $message.($result['errors']->isNotEmpty() ? ' No se aplicó a: '.$result['errors']->implode(' ') : ''));
    }

    public function openVacationRequest(DailyAttendanceService $attendance, WorkerVacationService $vacations): void
    {
        $work = $this->work($attendance);
        abort_unless($this->canRequestVacation($work), 403);
        $this->validate([
            'selected' => ['required', 'array', 'min:1'],
            'selected.*' => ['required', 'integer', 'distinct'],
        ], [], ['selected' => 'selección de trabajadores']);
        $workers = $this->filteredRoster($attendance, $work)->whereKey(array_map('intval', $this->selected))->get();
        abort_unless($workers->count() === count($this->selected), 422);
        $this->vacation_selected_workers = $workers->map(fn (Worker $worker): array => [
            'name' => trim("{$worker->first_name} {$worker->last_name}"),
            'days' => $vacations->daysInYear($worker),
        ])->all();
        $this->vacation_start_date = '';
        $this->vacation_end_date = '';
        $this->vacation_notes = '';
        $this->resetValidation();
        $this->dispatch('vacation-request-open');
    }

    public function requestVacation(DailyAttendanceService $attendance, WorkerVacationService $vacations): void
    {
        $work = $this->work($attendance);
        abort_unless($this->canRequestVacation($work), 403);
        $data = $this->validate([
            'selected' => ['required', 'array', 'min:1'],
            'selected.*' => ['required', 'integer', 'distinct'],
            'vacation_start_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'vacation_end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:vacation_start_date'],
            'vacation_notes' => ['nullable', 'string', 'max:1000'],
        ], [], [
            'selected' => 'selección de trabajadores',
            'vacation_start_date' => 'inicio',
            'vacation_end_date' => 'fin',
            'vacation_notes' => 'notas',
        ]);
        abort_unless($this->filteredRoster($attendance, $work)->whereKey(array_map('intval', $this->selected))->count() === count($this->selected), 422);

        $result = $vacations->requestOnWork(
            $work,
            array_map('intval', $data['selected']),
            $data['vacation_start_date'],
            $data['vacation_end_date'],
            $data['vacation_notes'] ?: null,
            $this->actor(),
        );
        if ($result['created'] === 0) {
            $this->dispatch('flash', type: 'error', message: 'No se creó ninguna solicitud. '.$result['errors']->implode(' '));

            return;
        }

        $this->reset('selected', 'vacation_start_date', 'vacation_end_date', 'vacation_notes', 'vacation_selected_workers');
        $this->dispatch('vacation-request-close');
        $message = "Se solicitaron vacaciones para {$result['created']} trabajador(es).";
        $this->dispatch('flash', type: $result['errors']->isNotEmpty() ? 'info' : 'success',
            message: $message.($result['errors']->isNotEmpty() ? ' No se aplicó a: '.$result['errors']->implode(' ') : ''));
    }

    public function captureOvertime(int $worker_id, string $hours, ?int $charge, DailyAttendanceService $attendance, WorkerOvertimeService $overtime): void
    {
        $key = "overtime.{$worker_id}";
        $this->resetValidation($key);
        validator(['overtime' => [$worker_id => $hours]], [$key => WorkerOvertimeService::fieldHoursRules()], [], [$key => 'horas extra'])->validate();

        $this->perform(function () use ($worker_id, $hours, $charge, $attendance, $overtime): void {
            $changed = $overtime->capture($this->work($attendance), $this->date, [$worker_id], (float) $hours, $charge, $this->actor());
            $this->dispatch('flash', type: $changed ? 'success' : 'info', message: $changed ? 'Se actualizó la captura de horas extra.' : 'Las horas extra no cambiaron.');
        }, $key);
    }

    public function captureOvertimeBulk(DailyAttendanceService $attendance, WorkerOvertimeService $overtime): void
    {
        $this->resetValidation('bulk_hours');
        $this->validate([
            'selected' => ['required', 'array', 'min:1'], 'selected.*' => ['required', 'integer', 'distinct'],
            'bulk_hours' => WorkerOvertimeService::fieldHoursRules(),
        ], [], ['selected' => 'selección de trabajadores', 'bulk_hours' => 'horas extra']);

        $this->perform(function () use ($attendance, $overtime): void {
            $changed = $overtime->capture($this->work($attendance), $this->date, array_map('intval', $this->selected), (float) $this->bulk_hours, null, $this->actor(), true);
            $this->reset('selected', 'bulk_hours');
            $this->dispatch('flash', type: $changed ? 'success' : 'info', message: $changed ? "Se actualizaron las HE de {$changed} trabajador(es)." : 'Las horas extra no cambiaron.');
        }, 'bulk_hours');
    }

    public function openEditor(string $editor, int $worker_id, DailyAttendanceService $attendance): void
    {
        $work = $this->work($attendance);
        $actor = $this->actor();
        match ($editor) {
            'departure' => abort_unless($actor->can('hr_release_requests.create') && in_array($work->id, $actor->assignedProjectWorkIds(), true), 403),
            'incident', 'support' => abort_unless($attendance->canCapture($actor, $work), 403),
            default => abort(404),
        };
        $worker = $attendance->rosterWithDay($work, $this->date)->findOrFail($worker_id);
        $this->resetValidation();
        $this->reset('reason', 'destination', 'fraction', 'departure_reason', 'note');
        $this->worker_id = $worker->id;
        $this->editor = $editor;
        $this->incident = $attendance->recordedIncident($worker, $work) ?? '';
        $this->last_day = $this->date;
        if ($editor === 'support') {
            $support = WorkerSupport::query()->where('worker_id', $worker->id)->where('date', $this->date)
                ->where('from_project_work_id', $work->id)->first();
            $this->destination = $support?->to_project_work_id;
            $this->fraction = $support?->fraction ?? '';
        }
        $this->dispatch('daily-attendance-editor-open');
    }

    public function capture(DailyAttendanceService $attendance): void
    {
        abort_unless($this->editor === 'incident' && $this->worker_id !== null, 422);
        $this->validate([
            'incident' => ['required', Rule::in(array_keys(WorkerAttendance::INCIDENTS))],
            'reason' => ['nullable', 'string', 'max:500'],
        ], [], ['incident' => 'incidencia', 'reason' => 'motivo']);
        $this->perform(function () use ($attendance): void {
            $result = $attendance->capture($this->work($attendance), $this->date, [$this->worker_id], $this->incident, $this->reason ?: null, $this->actor());
            $this->closeEditor();
            $this->dispatch('flash', type: $result['applied'] ? 'success' : 'info', message: $result['applied'] ? 'Se guardó la incidencia.' : 'La incidencia no cambió.');
        }, 'editor');
    }

    public function captureBulk(DailyAttendanceService $attendance): void
    {
        $this->validate([
            'selected' => ['required', 'array', 'min:1'], 'selected.*' => ['required', 'integer', 'distinct'],
            'bulk_incident' => ['required', Rule::in(DailyAttendanceService::NORMAL_INCIDENTS)],
            'bulk_reason' => ['nullable', 'string', 'max:500'],
        ], [], ['selected' => 'selección de trabajadores', 'bulk_incident' => 'incidencia', 'bulk_reason' => 'motivo']);
        $this->perform(function () use ($attendance): void {
            $result = $attendance->capture($this->work($attendance), $this->date, array_map('intval', $this->selected), $this->bulk_incident, $this->bulk_reason ?: null, $this->actor(), true);
            $skipped = collect($result['skipped'])->map(fn ($count, $message) => "{$count}: {$message}")->implode(' ');
            $this->dispatch('flash', type: $result['skipped'] ? 'info' : 'success', message: "{$result['applied']} aplicado(s). ".($skipped ? array_sum($result['skipped'])." omitido(s): {$skipped}" : ''));
            $this->reset('selected', 'bulk_reason', 'bulk_incident');
        });
    }

    public function saveRate(int $worker_id, string $rate, DailyAttendanceService $attendance): void
    {
        $this->perform(function () use ($attendance, $worker_id, $rate): void {
            $attendance->saveRate($this->work($attendance), $this->date, $worker_id, $rate, $this->actor());
            $this->dispatch('flash', type: 'success', message: 'Se guardó el incentivo.');
        });
    }

    public function saveSupport(DailyAttendanceService $attendance, bool $remove = false): void
    {
        abort_unless($this->editor === 'support' && $this->worker_id !== null, 422);
        if (! $remove) {
            $this->validate([
                'destination' => ['required', 'integer'], 'fraction' => ['required', Rule::in(['half', 'full'])],
            ], [], ['destination' => 'Obra destino', 'fraction' => 'duración']);
        }
        $this->perform(function () use ($attendance, $remove): void {
            $attendance->saveSupport($this->work($attendance), $this->date, $this->worker_id, $remove ? null : $this->destination, $remove ? null : $this->fraction, $this->actor());
            $this->closeEditor();
            $this->dispatch('flash', type: 'success', message: $remove ? 'Se quitó el apoyo.' : 'Se guardó el apoyo.');
        }, 'editor');
    }

    public function reportDeparture(DailyAttendanceService $attendance, WorkerReleaseRequestService $releases): void
    {
        abort_unless($this->editor === 'departure' && $this->worker_id !== null && $this->actor()->can('hr_release_requests.create'), 403);
        $data = $this->validate([
            'last_day' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'departure_reason' => ['required', Rule::in(array_keys(WorkerReleaseRequest::REASONS))],
            'note' => ['nullable', 'string', 'max:500'],
        ], [], ['last_day' => 'último día', 'departure_reason' => 'motivo', 'note' => 'nota']);
        $this->perform(function () use ($attendance, $releases, $data): void {
            $work = $this->work($attendance);
            DB::transaction(function () use ($work, $releases, $data): void {
                $worker = Worker::query()->lockForUpdate()->findOrFail($this->worker_id);
                if ($worker->currentAssignment?->project_work_id !== $work->id) {
                    throw new DomainException('La persona ya no tiene una asignación vigente en esta Obra.');
                }
                $releases->report($worker->id, ['last_day' => $data['last_day'], 'reason' => $data['departure_reason'], 'note' => $data['note']], $this->actor());
            });
            $this->closeEditor();
            $this->dispatch('flash', type: 'success', message: 'Se avisó la salida a RH.');
        }, 'editor');
    }

    public function releaseDay(DailyAttendanceService $attendance): void
    {
        $this->perform(function () use ($attendance): void {
            $work = $this->work($attendance);
            $attendance->release($work, $this->date, $this->actor());
            $this->reset('selected');
            $this->dispatch('flash', type: 'success', message: 'Captura terminada: se liberaron las incidencias de '
                .$work->name.' del '.Carbon::parse($this->date)->format('d/m/Y').'. Ya están disponibles para RH.');
        });
        $this->dispatch('release-confirm-close');
    }

    public function render()
    {
        $attendance = app(DailyAttendanceService::class);
        $overtime = app(WorkerOvertimeService::class);
        $actor = $this->actor();
        $works = $attendance->works($actor)->orderBy('name')->get();
        $work = $works->find($this->work_id);
        abort_if($this->work_id !== null && ! $work, 403);
        $can_register_field = $work && app(FieldRegistrationService::class)->canRegister($actor)
            && $attendance->works($actor, 'create')->whereKey($work->id)->exists();
        $periodStart = PayrollPeriod::query()->where('status', 'open')
            ->whereDate('start_date', '<=', today())->whereDate('end_date', '>=', today())
            ->orderByDesc('start_date')->value('start_date');
        $field_registration_min_date = $periodStart
            ? Carbon::parse($periodStart)->toDateString()
            : today()->startOfWeek(Carbon::FRIDAY)->toDateString();
        $valid_date = validator(['date' => $this->date], ['date' => 'required|date_format:Y-m-d|before_or_equal:today'])->passes();
        $workers = $work && $valid_date
            ? $this->filteredRoster($attendance, $work)->with(['positionCategory', 'currentAssignment.pendingReleaseRequest'])
                ->orderBy('first_name')->orderBy('last_name')->orderBy('id')->paginate(25)
            : null;
        $release = $work && $valid_date ? $attendance->releases($work, $this->date)->with('releasedBy')->first() : null;
        $unlock = $work && $valid_date ? $attendance->unlocks($work, $this->date)->active()->latest('id')->first() : null;
        $editable = $work && $valid_date && $attendance->canCapture($actor, $work) && $attendance->isEditable($this->date, $release, $unlock);
        // Días de la semana de nómina en curso con su estado, como el navegador de días del prototipo v6.
        $week_days = [];
        if ($work) {
            // Desde el viernes de la semana en curso; el viernes también se ve el jueves (ayer).
            $week_start = today()->startOfWeek(Carbon::FRIDAY)->min(today()->subDay());
            $released_dates = AttendanceDayRelease::query()->where('project_work_id', $work->id)
                ->whereBetween('date', [$week_start->toDateString(), today()->toDateString()])
                ->pluck('date')->map(fn ($value) => Carbon::parse($value)->toDateString())->flip();
            for ($day = $week_start->copy(); $day->lte(today()); $day->addDay()) {
                $key = $day->toDateString();
                $week_days[] = [
                    'date' => $key,
                    'label' => ucfirst(rtrim($day->translatedFormat('D'), '.')).' '.$day->format('d'),
                    'released' => $released_dates->has($key),
                    'note' => match (true) {
                        $day->isToday() => 'Hoy',
                        $released_dates->has($key) => 'liberado',
                        $day->isYesterday() => 'Ayer',
                        default => 'sin liberar',
                    },
                ];
            }
        }
        // Avance de la captura para el aviso de "Liberar incidencias": la captura del día termina al liberarla.
        $release_progress = null;
        if ($editable && ! $release) {
            $roster = $attendance->rosterWithDay($work, $this->date)->get();
            $release_progress = [
                'total' => $roster->count(),
                'pending' => $roster->filter(fn (Worker $worker) => $attendance->isPending($worker, $work, $this->date))->count(),
            ];
        }
        $show_rates = $workers && $actor->can('hr_incentives.view') && $attendance->incentiveDay($this->date);
        $rates = $show_rates ? $attendance->rates($this->date, $workers->getCollection()->modelKeys())->pluck('rate_type', 'worker_id') : collect();
        $supports = $workers ? WorkerSupport::query()->where('from_project_work_id', $work->id)->where('date', $this->date)
            ->whereIn('worker_id', $workers->getCollection()->modelKeys())->with('toProjectWork')->get()->keyBy('worker_id') : collect();
        $editor_worker = $work && $valid_date && $this->worker_id ? $attendance->rosterWithDay($work, $this->date)->find($this->worker_id) : null;
        $show_overtime = $workers && $overtime->canView($actor, $work);
        $deadline = $show_overtime ? $overtime->deadline() : null;
        $overtime_closed = $show_overtime ? $overtime->closedReason($work, $this->date, $deadline) : null;
        $edit_overtime = $show_overtime && $overtime_closed === null && $overtime->canCapture($actor, $work);
        $can_request_late = $show_overtime && $overtime_closed !== null && $this->date < today()->toDateString()
            && app(LateOvertimeRequestService::class)->canRequest($actor, $work);
        $can_propose_rest = $work && $valid_date && $this->date === today()->toDateString() && $this->canProposeRest($work);
        $rest_service = app(RestRequestService::class);
        $last_rests = $can_propose_rest && $workers
            ? $workers->getCollection()->mapWithKeys(fn (Worker $worker): array => [$worker->id => $rest_service->lastRest($worker)])
            : collect();
        $rest_requests = $work
            ? RestRequest::query()->where('project_work_id', $work->id)->with(['worker', 'proposedBy'])->latest('id')->limit(25)->get()
            : collect();
        $can_request_vacation = $work && $valid_date && $this->date === today()->toDateString() && $this->canRequestVacation($work);
        $can_request_correction = $work && $valid_date && $actor->can('hr_corrections.create')
            && ProjectWork::query()->visibleTo($actor, 'hr_corrections', 'create')->whereKey($work->id)->exists();
        $can_request_retro = $can_request_correction && $this->date < today()->toDateString();
        $correction_workers = $can_request_retro
            ? Worker::query()->whereIn('status', ['active', 'pre_registered'])
                ->whereHas('assignments', fn ($query) => $query->where('project_work_id', $work->id))
                ->orderBy('last_name')->orderBy('first_name')->get()
            : collect();
        $pending_correction_workers = $workers && $work
            ? AttendanceCorrection::query()->pending()->where('project_work_id', $work->id)
                ->whereIn('worker_id', $workers->getCollection()->modelKeys())
                ->whereJsonContains('dates', $this->date)->pluck('worker_id')->flip()
            : collect();

        $can_unlock = $work && $valid_date && $this->date < today()->toDateString()
            && $actor->can('hr_attendances.update') && $actor->can('hr_attendances.authorize')
            && $attendance->works($actor, 'update')->whereKey($work->id)->exists();

        return view('livewire.human-resources.daily-attendance-table', [
            'can_unlock' => $can_unlock,
            'attendance' => $attendance, 'works' => $works, 'work' => $work, 'workers' => $workers, 'valid_date' => $valid_date,
            'release' => $release, 'release_progress' => $release_progress, 'week_days' => $week_days,
            'release_date_label' => $valid_date ? Carbon::parse($this->date)->format('d/m/Y') : '',
            'unlock' => $unlock, 'editable' => $editable, 'show_rates' => $show_rates,
            'edit_rates' => $editable && $actor->canAny(['hr_incentives.create', 'hr_incentives.update']),
            'rates' => $rates, 'supports' => $supports, 'editor_worker' => $editor_worker,
            'show_overtime' => $show_overtime, 'edit_overtime' => $edit_overtime, 'overtime_closed' => $overtime_closed,
            'overtime_time' => $deadline?->format('H:i'),
            'can_request_late' => $can_request_late,
            'can_propose_rest' => $can_propose_rest,
            'can_request_vacation' => $can_request_vacation,
            'can_request_correction' => $can_request_correction,
            'can_request_retro' => $can_request_retro,
            'can_register_field' => $can_register_field,
            'field_registration_min_date' => $field_registration_min_date,
            'correction_workers' => $correction_workers,
            'pending_correction_workers' => $pending_correction_workers,
            'last_rests' => $last_rests,
            'rest_requests' => $rest_requests,
            'rest_service' => $rest_service,
            'late_pending' => $can_request_late ? LateOvertimeRequest::query()->pending()->whereDate('date', $this->date)
                ->whereIn('worker_id', $workers->getCollection()->modelKeys())->get()->keyBy('worker_id') : collect(),
            'overtimes' => $show_overtime ? $overtime->captures($work, $this->date)
                ->whereIn('worker_id', $workers->getCollection()->modelKeys())->with('chargeProjectWork')->get()->keyBy('worker_id') : collect(),
            'protected_overtime_workers' => $edit_overtime ? $overtime->protectedWorkers($work, $this->date)
                ->whereIn('worker_id', $workers->getCollection()->modelKeys())->pluck('worker_id')->flip() : collect(),
            'destinations' => $editor_worker && $this->editor === 'support' ? ProjectWork::query()->where('status', 'active')->whereKeyNot($work->id)->orderBy('name')->get() : collect(),
            // Las cuadrillas son globales (HR-020): no dependen de la Obra.
            'groups' => $work ? WorkerGroup::query()->where('status', 'active')->orderBy('name')->get() : collect(),
            'positions' => PositionCategory::query()->orderBy('name')->get(),
            'incidents' => WorkerAttendance::INCIDENTS,
        ]);
    }

    private function filteredRoster(DailyAttendanceService $attendance, ProjectWork $work): Builder
    {
        $search = trim($this->search);
        $date = $this->date;
        $conflict = fn ($query) => $query->where('date', $date)->whereNull('voided_at')->where('project_work_id', '!=', $work->id);
        $recorded = fn ($query) => $query->where('date', $date)->whereNull('voided_at')->where('project_work_id', $work->id)->whereNotNull('incident');
        $vacation = fn ($query) => $query->where('status', 'approved')->where('start_date', '<=', $date)->where('end_date', '>=', $date);
        $correction = fn ($query) => $query->pending()->whereJsonContains('dates', $date);

        return $attendance->rosterWithDay($work, $date)
            ->when($search !== '', function (Builder $query) use ($search): void {
                foreach (preg_split('/\s+/', $search) as $term) {
                    $query->where(fn ($query) => $query->where('first_name', 'like', "%{$term}%")
                        ->orWhere('last_name', 'like', "%{$term}%")->orWhere('nickname', 'like', "%{$term}%"));
                }
            })
            ->when($this->position_id, fn ($query, $id) => $query->where('position_category_id', $id))
            ->when($this->group_id, fn ($query, $id) => $query->whereHas('groups', fn ($groups) => $attendance->groupsOn($groups, $date)->where('worker_groups.id', $id)))
            ->when($this->status === 'blocked', fn ($query) => $query->where(fn ($blocked) => $blocked
                ->whereHas('attendances', $conflict)->orWhereHas('attendanceCorrections', $correction)))
            ->when($this->status === 'pending', fn ($query) => $query->whereDoesntHave('attendances', $conflict)
                ->whereDoesntHave('attendances', $recorded)->whereDoesntHave('vacations', $vacation)->whereDoesntHave('attendanceCorrections', $correction))
            ->when($this->status === 'captured', fn ($query) => $query->whereDoesntHave('attendances', $conflict)
                ->whereDoesntHave('attendanceCorrections', $correction)
                ->where(fn ($query) => $query->whereHas('attendances', $recorded)->orWhereHas('vacations', $vacation)));
    }

    private function actor(): User
    {
        $actor = auth()->user();
        abort_unless($actor instanceof User && $actor->can('hr_attendances.view'), 403);

        return $actor;
    }

    private function canProposeRest(ProjectWork $work): bool
    {
        $actor = $this->actor();

        return $actor->can('hr_rest_requests.create')
            && in_array($work->id, $actor->assignedProjectWorkIds(), true);
    }

    private function canRequestVacation(ProjectWork $work): bool
    {
        $actor = $this->actor();

        return $actor->can('hr_vacations.create')
            && in_array($work->id, $actor->assignedProjectWorkIds(), true);
    }

    private function work(DailyAttendanceService $attendance): ProjectWork
    {
        $this->validate(['work_id' => ['required', 'integer'], 'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today']], [], ['work_id' => 'Obra', 'date' => 'fecha']);

        return $attendance->works($this->actor())->findOrFail($this->work_id);
    }

    private function perform(callable $action, ?string $error = null): void
    {
        try {
            $action();
        } catch (DomainException $exception) {
            if ($error) {
                $this->addError($error, $exception->getMessage());
            } else {
                $this->dispatch('flash', type: 'error', message: $exception->getMessage());
            }
        }
    }

    private function closeEditor(): void
    {
        $this->dispatch('daily-attendance-editor-close');
    }
}
