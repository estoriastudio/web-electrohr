<?php

namespace App\Livewire\HumanResources;

use App\Models\PositionCategory;
use App\Models\ProjectWork;
use App\Models\User;
use App\Models\Worker;
use App\Models\WorkerAttendance;
use App\Models\WorkerGroup;
use App\Models\WorkerReleaseRequest;
use App\Models\WorkerSupport;
use App\Services\DailyAttendanceService;
use App\Services\WorkerReleaseRequestService;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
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

    public ?int $destination = null;

    public string $fraction = '';

    public string $last_day = '';

    public string $departure_reason = '';

    public string $note = '';

    public function mount(DailyAttendanceService $attendance): void
    {
        $this->date = $this->date ?: today()->toDateString();
        $this->work_id ??= $attendance->works($this->actor())->orderBy('name')->value('id');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['work_id', 'date', 'group_id', 'position_id', 'status', 'search'], true)) {
            $this->resetPage();
            $this->reset('selected', 'worker_id', 'editor', 'bulk_incident', 'bulk_reason');
            $this->resetValidation();
        }
    }

    public function selectRoster(DailyAttendanceService $attendance): void
    {
        $work = $this->work($attendance);
        $ids = $this->filteredRoster($attendance, $work)->pluck('workers.id')->map(fn ($id) => (string) $id)->all();
        $this->selected = array_diff($ids, $this->selected) ? $ids : [];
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
            $attendance->release($this->work($attendance), $this->date, $this->actor());
            $this->reset('selected');
            $this->dispatch('flash', type: 'success', message: 'Se liberaron las incidencias.');
        });
    }

    public function render()
    {
        $attendance = app(DailyAttendanceService::class);
        $actor = $this->actor();
        $works = $attendance->works($actor)->orderBy('name')->get();
        $work = $works->find($this->work_id);
        abort_if($this->work_id !== null && ! $work, 403);
        $valid_date = validator(['date' => $this->date], ['date' => 'required|date_format:Y-m-d|before_or_equal:today'])->passes();
        $workers = $work && $valid_date
            ? $this->filteredRoster($attendance, $work)->with(['positionCategory', 'currentAssignment.pendingReleaseRequest'])
                ->orderBy('first_name')->orderBy('last_name')->orderBy('id')->paginate(25)
            : null;
        $release = $work && $valid_date ? $attendance->releases($work, $this->date)->with('releasedBy')->first() : null;
        $unlock = $work && $valid_date ? $attendance->unlocks($work, $this->date)->active()->latest('id')->first() : null;
        $editable = $work && $valid_date && $attendance->canCapture($actor, $work) && $attendance->isEditable($this->date, $release, $unlock);
        $show_rates = $workers && $actor->can('hr_incentives.view') && $attendance->incentiveDay($this->date);
        $rates = $show_rates ? $attendance->rates($this->date, $workers->getCollection()->modelKeys())->pluck('rate_type', 'worker_id') : collect();
        $supports = $workers ? WorkerSupport::query()->where('from_project_work_id', $work->id)->where('date', $this->date)
            ->whereIn('worker_id', $workers->getCollection()->modelKeys())->with('toProjectWork')->get()->keyBy('worker_id') : collect();
        $editor_worker = $work && $valid_date && $this->worker_id ? $attendance->rosterWithDay($work, $this->date)->find($this->worker_id) : null;

        return view('livewire.human-resources.daily-attendance-table', [
            'attendance' => $attendance, 'works' => $works, 'work' => $work, 'workers' => $workers, 'valid_date' => $valid_date,
            'release' => $release, 'unlock' => $unlock, 'editable' => $editable, 'show_rates' => $show_rates,
            'edit_rates' => $editable && $actor->canAny(['hr_incentives.create', 'hr_incentives.update']),
            'rates' => $rates, 'supports' => $supports, 'editor_worker' => $editor_worker,
            'destinations' => $editor_worker && $this->editor === 'support' ? ProjectWork::query()->where('status', 'active')->whereKeyNot($work->id)->orderBy('name')->get() : collect(),
            'groups' => $work ? WorkerGroup::query()->where('project_work_id', $work->id)->orderBy('name')->get() : collect(),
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
        $vacation = fn ($query) => $query->whereIn('status', ['approved', 'taken'])->where('start_date', '<=', $date)->where('end_date', '>=', $date);

        return $attendance->rosterWithDay($work, $date)
            ->when($search !== '', function (Builder $query) use ($search): void {
                foreach (preg_split('/\s+/', $search) as $term) {
                    $query->where(fn ($query) => $query->where('first_name', 'like', "%{$term}%")
                        ->orWhere('last_name', 'like', "%{$term}%")->orWhere('nickname', 'like', "%{$term}%"));
                }
            })
            ->when($this->position_id, fn ($query, $id) => $query->where('position_category_id', $id))
            ->when($this->group_id, fn ($query, $id) => $query->whereHas('groups', fn ($groups) => $attendance->groupsOn($groups, $work, $date)->where('worker_groups.id', $id)))
            ->when($this->status === 'blocked', fn ($query) => $query->whereHas('attendances', $conflict))
            ->when($this->status === 'pending', fn ($query) => $query->whereDoesntHave('attendances', $conflict)
                ->whereDoesntHave('attendances', $recorded)->whereDoesntHave('vacations', $vacation))
            ->when($this->status === 'captured', fn ($query) => $query->whereDoesntHave('attendances', $conflict)
                ->where(fn ($query) => $query->whereHas('attendances', $recorded)->orWhereHas('vacations', $vacation)));
    }

    private function actor(): User
    {
        $actor = auth()->user();
        abort_unless($actor instanceof User && $actor->can('hr_attendances.view'), 403);

        return $actor;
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
