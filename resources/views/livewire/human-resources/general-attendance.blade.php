<div>
    <div class="card custom-card mb-3">
        <div class="card-body">
            <div class="row g-3 align-items-end">
                <div class="col-md-2">
                    <label class="form-label" for="general-date">Fecha</label>
                    <input id="general-date" type="date" class="form-control" wire:model.live="date" max="{{ today()->toDateString() }}">
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="general-project">Proyecto</label>
                    <select id="general-project" class="form-select" wire:model.live="project_id">
                        <option value="">Todos</option>
                        @foreach($projects as $project)
                            <option value="{{ $project->id }}">{{ $project->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="general-work">Obra</label>
                    <select id="general-work" class="form-select" wire:model.live="project_work_id">
                        <option value="">Todas</option>
                        @foreach($works->when($project_id, fn ($items) => $items->where('project_id', $project_id)) as $work)
                            <option value="{{ $work->id }}">{{ $work->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="general-group">Cuadrilla</label>
                    <select id="general-group" class="form-select" wire:model.live="worker_group_id">
                        <option value="">Todas</option>
                        @foreach($groups->when($project_work_id, fn ($items) => $items->where('project_work_id', $project_work_id)) as $group)
                            <option value="{{ $group->id }}">{{ $group->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="general-position">Cargo</label>
                    <select id="general-position" class="form-select" wire:model.live="position_category_id">
                        <option value="">Todos</option>
                        @foreach($positions as $position)
                            <option value="{{ $position->id }}">{{ $position->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="general-state">Estado</label>
                    <select id="general-state" class="form-select" wire:model.live="state">
                        <option value="">Todos</option>
                        <option value="pending">Sin captura</option>
                        <option value="captured">Con captura</option>
                        <option value="blocked">Día bloqueado</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="general-search">Buscar</label>
                    <input id="general-search" type="search" class="form-control" wire:model.live.debounce.300ms="q" placeholder="Nombre o clave">
                </div>
            </div>
            @if(!$validDate)
                <div class="alert alert-warning mt-3 mb-0">Selecciona una fecha válida, no futura.</div>
            @endif
        </div>
    </div>

    @if($workers)
        <div class="card custom-card">
            <div class="card-header">
                <h5 class="card-title mb-0">Captura general · {{ \Carbon\Carbon::parse($date)->format('d/m/Y') }}</h5>
            </div>
            <div class="card-body border-bottom">
                <div class="row g-2 align-items-end">
                    <div class="col-md-3">
                        <label class="form-label" for="bulk-incident">Incidencia para seleccionados</label>
                        <select id="bulk-incident" class="form-select" wire:model="bulk_incident">
                            <option value="">Selecciona incidencia</option>
                            @foreach(\App\Models\WorkerAttendance::INCIDENTS as $key => $incident)
                                <option value="{{ $key }}">{{ $incident['label'] }}</option>
                            @endforeach
                        </select>
                        @error('bulk_incident') <div class="text-danger fs-12">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-5">
                        <label class="form-label" for="bulk-reason">Motivo (obligatorio para fechas pasadas o bloqueadas)</label>
                        <input id="bulk-reason" type="text" class="form-control" maxlength="500" wire:model="bulk_reason">
                        @error('bulk_reason') <div class="text-danger fs-12">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-4">
                        <button type="button" class="btn btn-primary" wire:click="captureSelected" wire:loading.attr="disabled">
                            Aplicar a seleccionados
                        </button>
                    </div>
                </div>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover table-striped text-nowrap mb-0">
                        <thead>
                            <tr>
                                <th><input type="checkbox" aria-label="Seleccionar todos" wire:click="togglePageSelection"></th>
                                <th>Trabajador</th>
                                <th>Proyecto / Obra</th>
                                <th>Cuadrilla</th>
                                <th>Incidencia</th>
                                <th>Motivo</th>
                                <th>Captura</th>
                                @if($showIncentive)<th>Incentivo</th>@endif
                                <th>HE</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($workers as $worker)
                                @php
                                    $entry = $worker->attendances->first();
                                    if ($entry?->voided_at) { $entry = null; }
                                    $assignment = $worker->assignments->first();
                                    $work = $entry?->projectWork ?? $assignment?->projectWork;
                                    $group = $entry?->workerGroup ?? $assignment?->workerGroup;
                                    $blocked = $worker->vacations->isNotEmpty() || $worker->restRequests->isNotEmpty();
                                    $requiresReason = $date !== today()->toDateString() || $blocked;
                                    $overtimeEntry = $overtimes->get($worker->id);
                                    $capturedAt = $entry?->changed_at ?? $entry?->captured_at;
                                    $capturedBy = $entry?->changedBy ?? $entry?->capturedBy;
                                @endphp
                                <tr wire:key="general-worker-{{ $worker->id }}">
                                    <td><input type="checkbox" value="{{ $worker->id }}" aria-label="Seleccionar {{ $worker->first_name }}" wire:model="selected"></td>
                                    <td>
                                        <div class="fw-semibold">{{ $worker->first_name }} {{ $worker->last_name }}</div>
                                        <span class="text-muted fs-12">{{ $worker->employee_code ?: $worker->nickname }}</span>
                                    </td>
                                    <td>{{ $work?->project?->name ?? $work?->name ?? 'Sin asignación' }}<br><span class="text-muted fs-12">{{ $work?->name }}</span></td>
                                    <td>{{ $group?->name ?? '—' }}</td>
                                    <td>
                                        <select class="form-select form-select-sm" wire:model="incidents.{{ $worker->id }}" aria-label="Incidencia de {{ $worker->first_name }}">
                                            <option value="">Sin captura</option>
                                            @foreach(\App\Models\WorkerAttendance::INCIDENTS as $key => $incident)
                                                <option value="{{ $key }}">{{ $incident['abbreviation'] }} · {{ $incident['label'] }}</option>
                                            @endforeach
                                        </select>
                                        @error("incidents.{$worker->id}") <div class="text-danger fs-12">{{ $message }}</div> @enderror
                                        @if($blocked)<span class="badge bg-warning mt-1">Día bloqueado</span>@endif
                                    </td>
                                    <td>
                                        <input type="text" class="form-control form-control-sm" maxlength="500"
                                            wire:model="reasons.{{ $worker->id }}" placeholder="{{ $requiresReason ? 'Motivo obligatorio' : 'Opcional' }}">
                                        @error("reasons.{$worker->id}") <div class="text-danger fs-12">{{ $message }}</div> @enderror
                                    </td>
                                    <td>
                                        @if($entry)
                                            <span>{{ $capturedBy?->name ?? 'Usuario sin registro' }}</span><br>
                                            <span class="text-muted fs-12">{{ $capturedAt?->format('d/m H:i') }}</span>
                                        @else
                                            <span class="text-muted">Sin captura</span>
                                        @endif
                                    </td>
                                    @if($showIncentive)<td>{{ $incentives->get($worker->id, '—') }}</td>@endif
                                    <td>
                                        <div class="d-flex gap-1">
                                            <input type="number" min="0" max="16" step="0.25" class="form-control form-control-sm"
                                                wire:model="overtime_hours.{{ $worker->id }}" aria-label="Horas extra">
                                            <input type="text" class="form-control form-control-sm" maxlength="500"
                                                wire:model="overtime_reasons.{{ $worker->id }}" placeholder="Motivo HE" aria-label="Motivo de horas extra">
                                        </div>
                                        @error("overtime_hours.{$worker->id}") <div class="text-danger fs-12">{{ $message }}</div> @enderror
                                        @error("overtime_reasons.{$worker->id}") <div class="text-danger fs-12">{{ $message }}</div> @enderror
                                        @if($overtimeEntry)
                                            <span class="text-muted fs-12">{{ $overtimeEntry->hours }} h · {{ $overtimeEntry->source === 'late' ? 'fuera de plazo' : 'capturó '.($overtimeEntry->capturedBy?->name ?? 'RH') }}</span>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="d-flex gap-1">
                                            <button type="button" class="btn btn-sm btn-primary" wire:click="captureOne({{ $worker->id }})" wire:loading.attr="disabled">Guardar</button>
                                            <button type="button" class="btn btn-sm btn-light" wire:click="captureOvertime({{ $worker->id }})" wire:loading.attr="disabled">Guardar HE</button>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="{{ $showIncentive ? 10 : 9 }}" class="text-center text-muted py-4">No hay personas para los filtros seleccionados.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            @if($workers->hasPages())
                <div class="card-footer">{{ $workers->links() }}</div>
            @endif
        </div>
    @endif
</div>
