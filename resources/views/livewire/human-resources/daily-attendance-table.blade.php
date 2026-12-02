<div>
    <div class="card">
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label" for="attendance-work">Obra</label>
                    <select id="attendance-work" class="form-select" wire:model.live="work_id">
                        @forelse($works as $option)
                            <option value="{{ $option->id }}">{{ $option->name }}</option>
                        @empty
                            <option value="">Sin Obras disponibles</option>
                        @endforelse
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="attendance-date">Fecha</label>
                    <div class="input-group">
                        <input id="attendance-date" type="date" class="form-control" wire:model.live="date" max="{{ today()->toDateString() }}">
                        <button class="btn btn-outline-secondary" type="button" wire:click="$set('date', '{{ today()->toDateString() }}')">Hoy</button>
                        <button class="btn btn-outline-secondary" type="button" wire:click="$set('date', '{{ today()->subDay()->toDateString() }}')">Ayer</button>
                    </div>
                    @unless($valid_date)<div class="text-danger small">Elige una fecha válida que no sea futura.</div>@endunless
                </div>
            </div>
            @if($workers)
                <div class="mt-3 mb-0 alert {{ $editable ? 'alert-info' : 'alert-secondary' }}" role="status">
                    @if($unlock && $editable)
                        Fecha habilitada por RH hasta {{ $unlock->expires_at->format('d/m H:i') }}. {{ $unlock->reason }}
                    @elseif($release)
                        Día liberado por {{ $release->releasedBy->name }} el {{ $release->released_at->format('d/m H:i') }}.
                    @elseif($editable)
                        Día abierto para captura.
                    @else
                        Día sin liberar · Solo consulta.
                    @endif
                </div>
            @endif
        </div>
    </div>
    @if($workers)
        <div class="card">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <h2 class="card-title mb-0">Padrón de la Obra</h2>
                @if($editable)
                    <button type="button" class="btn btn-primary" wire:click="releaseDay" wire:confirm="¿Liberar las incidencias de esta Obra y fecha?" wire:loading.attr="disabled">Liberar incidencias</button>
                @endif
            </div>
            <div class="card-body border-bottom">
                <div class="row g-2">
                    <div class="col-md-3">
                        <label for="attendance-search" class="form-label">Nombre o apodo</label>
                        <input id="attendance-search" type="search" class="form-control" wire:model.live.debounce.300ms="search">
                    </div>
                    <div class="col-md-3">
                        <label for="attendance-group" class="form-label">Cuadrilla</label>
                        <select id="attendance-group" class="form-select" wire:model.live="group_id">
                            <option value="">Todas</option>
                            @foreach($groups as $group)<option value="{{ $group->id }}">{{ $group->name }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label for="attendance-position" class="form-label">Cargo</label>
                        <select id="attendance-position" class="form-select" wire:model.live="position_id">
                            <option value="">Todos</option>
                            @foreach($positions as $position)<option value="{{ $position->id }}">{{ $position->name }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label for="attendance-status" class="form-label">Estado</label>
                        <select id="attendance-status" class="form-select" wire:model.live="status">
                            <option value="">Todos</option>
                            <option value="pending">Pendiente</option>
                            <option value="captured">Capturado</option>
                            <option value="blocked">Bloqueado</option>
                        </select>
                    </div>
                </div>
                @if($editable && $selected)
                    <form class="row g-2 align-items-end mt-2" wire:submit="captureBulk">
                        <div class="col-md-4">
                            <label for="attendance-bulk" class="form-label">Incidencia ({{ count($selected) }} seleccionados)</label>
                            <select id="attendance-bulk" class="form-select" wire:model="bulk_incident" required>
                                <option value="">Selecciona una incidencia</option>
                                @foreach(\App\Services\DailyAttendanceService::NORMAL_INCIDENTS as $code)
                                    <option value="{{ $code }}">{{ $incidents[$code]['label'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-5">
                            <label for="attendance-bulk-reason" class="form-label">Motivo (si cambia una incidencia)</label>
                            <input id="attendance-bulk-reason" class="form-control" wire:model="bulk_reason" maxlength="500">
                        </div>
                        <div class="col-md-3"><button class="btn btn-primary" type="submit" wire:loading.attr="disabled">Aplicar en bloque</button></div>
                        @foreach($errors->get('selected*') as $messages)
                            @foreach($messages as $message)<div class="text-danger small">{{ $message }}</div>@endforeach
                        @endforeach
                        @error('bulk_incident')<div class="text-danger small">{{ $message }}</div>@enderror
                        @error('bulk_reason')<div class="text-danger small">{{ $message }}</div>@enderror
                    </form>
                @endif
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            @if($editable)
                                <th scope="col">
                                    <input type="checkbox" class="form-check-input" aria-label="Seleccionar todo el padrón filtrado" @checked($workers->total() && count($selected) === $workers->total()) wire:click="selectRoster" wire:loading.attr="disabled">
                                </th>
                            @endif
                            <th scope="col">Trabajador</th>
                            <th scope="col">Cuadrilla / Cargo</th>
                            <th scope="col">Incidencia</th>
                            @if($show_rates)<th scope="col">Incentivo</th>@endif
                            <th scope="col">Apoyo</th>
                            <th scope="col">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($workers as $worker)
                            @php
                                $recorded = $attendance->recordedIncident($worker, $work);
                                $blocked = $attendance->blockingReason($worker, $work);
                                $support = $supports->get($worker->id);
                                $current = $worker->currentAssignment?->project_work_id === $work->id ? $worker->currentAssignment : null;
                            @endphp
                            <tr wire:key="attendance-{{ $work->id }}-{{ $date }}-{{ $worker->id }}">
                                @if($editable)
                                    <td><input type="checkbox" class="form-check-input" wire:model.live="selected" value="{{ $worker->id }}" aria-label="Seleccionar a {{ $worker->first_name }} {{ $worker->last_name }}"></td>
                                @endif
                                <td>
                                    <div class="fw-semibold">{{ $worker->first_name }} {{ $worker->last_name }}</div>
                                    @if($worker->nickname)<small class="text-muted">{{ $worker->nickname }}</small>@endif
                                    @if($worker->status === 'pre_registered' || $current?->is_provisional)<span class="badge text-bg-secondary">Pre-registro</span>@endif
                                    @if($current?->pendingReleaseRequest)<span class="badge text-bg-warning">Salida en RH</span>@endif
                                    @if($worker->vacations->isNotEmpty())<span class="badge text-bg-info">Vacaciones aprobadas</span>@endif
                                </td>
                                <td>
                                    {{ $worker->groups->pluck('name')->join(', ') ?: '—' }}
                                    <div class="small text-muted">{{ $worker->positionCategory?->name ?? 'Sin cargo' }}</div>
                                </td>
                                <td>
                                    @if($blocked)
                                        <span class="badge text-bg-warning">Bloqueado</span>
                                        <div class="small">{{ $blocked }}</div>
                                    @elseif($editable)
                                        <button class="btn btn-sm btn-outline-secondary text-nowrap" type="button" wire:click="openEditor('incident', {{ $worker->id }})">{{ $incidents[$recorded]['label'] ?? 'Pendiente' }}</button>
                                    @else
                                        {{ $incidents[$recorded]['label'] ?? 'Pendiente' }}
                                    @endif
                                </td>
                                @if($show_rates)
                                    <td>
                                        @php($rate = $work->is_office ? 'NA' : $rates->get($worker->id))
                                        @if($edit_rates && !$work->is_office)
                                            <select class="form-select form-select-sm" aria-label="Incentivo de {{ $worker->first_name }} {{ $worker->last_name }}" wire:change="saveRate({{ $worker->id }}, $event.target.value)" wire:loading.attr="disabled">
                                                <option value="" disabled @selected(!$rate)>Pendiente</option>
                                                @foreach(\App\Services\DailyAttendanceService::RATES as $option)
                                                    <option value="{{ $option }}" @selected($rate === $option)>{{ $option === 'NA' ? 'N/A' : $option }}</option>
                                                @endforeach
                                            </select>
                                        @else
                                            {{ $rate === 'NA' ? 'N/A' : ($rate ?? 'Pendiente') }}
                                        @endif
                                    </td>
                                @endif
                                <td>
                                    @if($support)
                                        <div>{{ $support->toProjectWork->name }} · {{ $support->fraction === 'half' ? 'Medio día' : 'Día completo' }}</div>
                                    @endif
                                    @if($editable && !$blocked && ($incidents[$recorded]['counts_as_worked'] ?? false))
                                        <button type="button" class="btn btn-sm btn-outline-secondary text-nowrap" wire:click="openEditor('support', {{ $worker->id }})">Apoyo…</button>
                                    @elseif(!$support)
                                        —
                                    @endif
                                </td>
                                <td>
                                    @can('hr_release_requests.create')
                                        @if($current && !$current->pendingReleaseRequest && in_array($work->id, auth()->user()->assignedProjectWorkIds(), true))
                                            <button type="button" class="btn btn-sm btn-outline-secondary text-nowrap" wire:click="openEditor('departure', {{ $worker->id }})">Ya no está en mi Obra…</button>
                                        @endif
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="{{ 5 + (int) $editable + (int) $show_rates }}" class="text-center text-muted py-4">No hay trabajadores con estos filtros.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($workers->hasPages())
                <div class="card-footer">{{ $workers->links() }}</div>
            @endif
        </div>
    @endif

    @include('human_resources.daily-attendance._editor')
</div>

@script
<script>
    const modal = document.getElementById('daily-attendance-editor');
    $wire.on('daily-attendance-editor-open', () => bootstrap.Modal.getOrCreateInstance(modal).show());
    $wire.on('daily-attendance-editor-close', () => bootstrap.Modal.getOrCreateInstance(modal).hide());
</script>
@endscript
