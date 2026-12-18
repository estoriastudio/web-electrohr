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
                @if($week_days)
                    <div class="col-12">
                        <nav class="hr-daynav" aria-label="Días de la semana de nómina">
                            @foreach($week_days as $week_day)
                                <button type="button" wire:key="day-{{ $week_day['date'] }}" wire:click="$set('date', '{{ $week_day['date'] }}')"
                                    @class(['hr-daytab', 'active' => $week_day['date'] === $date])
                                    @if($week_day['date'] === $date) aria-current="date" @endif
                                    title="{{ $week_day['released'] ? 'Día liberado' : 'Día sin liberar' }}">
                                    <i @class(['hr-dot', 'is-done' => $week_day['released']]) aria-hidden="true"></i>
                                    <span>{{ $week_day['label'] }}</span>
                                    <small>{{ $week_day['note'] }}</small>
                                </button>
                            @endforeach
                        </nav>
                    </div>
                @endif
                @if($can_register_field)
                    <div class="col-12 d-flex justify-content-end">
                        <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#fieldRegistrationModal">
                            <i class="ri-user-add-line me-1"></i>Alta en obra…
                        </button>
                    </div>
                @endif
            </div>
            @if($workers)
                @if($release)
                    <div class="mt-3 mb-0 alert alert-success d-flex gap-2 align-items-start" role="status">
                        <i class="ri-checkbox-circle-line fs-18"></i>
                        <div>
                            <strong>Captura terminada.</strong> Día liberado por {{ $release->releasedBy->name }} el {{ $release->released_at->format('d/m H:i') }}.
                            Las incidencias ya están con RH; para cambiarlas se pide una corrección.
                        </div>
                    </div>
                @elseif($editable)
                    <div class="mt-3 mb-0 alert alert-warning d-flex gap-2 align-items-start" role="status">
                        <i class="ri-flag-line fs-18"></i>
                        <div>
                            @if($unlock)
                                <div class="mb-1">Fecha habilitada por RH hasta {{ $unlock->expires_at->format('d/m H:i') }}. {{ $unlock->reason }}</div>
                            @endif
                            <strong>La captura del {{ $release_date_label }} no ha terminado.</strong>
                            Cuando todos tengan incidencia, pulsa <strong>Liberar incidencias</strong>: así se cierra el día para esta Obra
                            (para todos sus Supervisores) y RH lo toma para nómina. Si no lo liberas, la captura queda incompleta.
                            @if($release_progress)
                                <div class="mt-1 small">
                                    @if($release_progress['pending'] > 0)
                                        <span class="badge bg-warning text-dark">{{ $release_progress['pending'] }} de {{ $release_progress['total'] }} sin captura</span>
                                        Captura a todos antes de liberar.
                                    @else
                                        <span class="badge bg-success">{{ $release_progress['total'] }} de {{ $release_progress['total'] }} capturados</span>
                                        Ya puedes liberar las incidencias.
                                    @endif
                                </div>
                            @endif
                        </div>
                    </div>
                @else
                    <div class="mt-3 mb-0 alert alert-secondary" role="status">Día sin liberar · Solo consulta.</div>
                @endif
                @if($can_unlock)
                    <div class="mt-2 d-flex flex-wrap align-items-center gap-2">
                        @if($unlock)
                            <span class="badge bg-info-subtle text-info">Habilitado al Supervisor hasta {{ $unlock->expires_at->format('d/m/Y H:i') }}</span>
                            <form method="POST" action="{{ route('human_resources.daily-attendance.unlock.revoke', $unlock) }}" onsubmit="return confirm('¿Retirar la habilitación de captura de esta fecha?')">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-outline-secondary">Retirar habilitación</button>
                            </form>
                        @else
                            <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#attendanceUnlockModal">
                                <i class="ri-lock-unlock-line me-1"></i>Habilitar captura al Supervisor (24 h)
                            </button>
                        @endif
                    </div>
                @endif
            @endif
            @if($show_overtime)
                <div class="mt-2 mb-0 alert {{ $edit_overtime ? 'alert-info' : 'alert-secondary' }}" role="status" @if($edit_overtime) wire:poll.visible.30s @endif>
                    <strong>Horas extra:</strong> {{ $overtime_closed ?? ($edit_overtime ? "Hasta hoy a las {$overtime_time}" : 'Solo consulta.') }}
                </div>
            @endif
        </div>
    </div>
    @if($workers)
        <div class="card">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <h2 class="card-title mb-0">Padrón de la Obra</h2>
                @if($editable)
                    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#release-confirm-modal">
                        <i class="ri-lock-line me-1"></i>Liberar incidencias del {{ \Illuminate\Support\Carbon::parse($date)->format('d/m') }}
                    </button>
                @endif
                @if($edit_overtime)
                    <form method="POST" action="{{ route('human_resources.overtime.release', $work) }}" onsubmit="return confirm('¿Liberar las horas extra de esta Obra y fecha? Ya no se podrán cambiar desde Asistencias.')">
                        @csrf
                        <input type="hidden" name="date" value="{{ $date }}">
                        <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">Liberar horas extra</button>
                    </form>
                @endif
                @if($can_propose_rest && $selected)
                    <button type="button" class="btn btn-outline-primary" wire:click="openRestProposal" wire:loading.attr="disabled">
                        Proponer descanso ({{ count($selected) }})…
                    </button>
                @elseif($can_propose_rest)
                    <button type="button" class="btn btn-outline-primary" wire:click="selectRoster" wire:loading.attr="disabled">
                        Seleccionar padrón para descanso
                    </button>
                @endif
                @if($can_request_vacation && $selected)
                    <button type="button" class="btn btn-outline-success" wire:click="openVacationRequest" wire:loading.attr="disabled">
                        Solicitar vacaciones ({{ count($selected) }})…
                    </button>
                @elseif($can_request_vacation)
                    <button type="button" class="btn btn-outline-success" wire:click="selectRoster" wire:loading.attr="disabled">
                        Seleccionar padrón para vacaciones
                    </button>
                @endif
                @if($can_request_retro)
                    <button type="button" class="btn btn-outline-warning" data-bs-toggle="modal" data-bs-target="#retroAttendanceCorrectionModal">
                        Registrar día(s) de persona fuera del padrón…
                    </button>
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
                        @error('bulk_incident')<div class="text-danger small">{{ $message }}</div>@enderror
                        @error('bulk_reason')<div class="text-danger small">{{ $message }}</div>@enderror
                    </form>
                @endif
                @if($edit_overtime && $selected)
                    <form class="row g-2 align-items-end mt-2" wire:submit="captureOvertimeBulk"
                          wire:confirm="¿Aplicar estas horas extra a la selección? Si indicas 0, se borrarán las capturas de campo seleccionadas.">
                        <div class="col-md-5">
                            <label for="attendance-bulk-hours" class="form-label">Horas extra ({{ count($selected) }} seleccionados)</label>
                            <input id="attendance-bulk-hours" type="number" min="0" max="12" step="0.5" required
                                   class="form-control @error('bulk_hours') is-invalid @enderror" wire:model="bulk_hours">
                            @error('bulk_hours')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-4"><button class="btn btn-primary" type="submit" wire:loading.attr="disabled">Aplicar HE en bloque</button></div>
                    </form>
                @endif
                @if(($editable || $edit_overtime || $can_propose_rest || $can_request_vacation) && $selected)
                    @foreach($errors->get('selected*') as $messages)
                        @foreach($messages as $message)<div class="text-danger small">{{ $message }}</div>@endforeach
                    @endforeach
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
                            @elseif($edit_overtime)
                                <th scope="col">
                                    <button type="button" class="btn btn-light btn-sm" wire:click="selectRoster(true)" wire:loading.attr="disabled">Seleccionar elegibles</button>
                                </th>
                            @elseif($can_propose_rest || $can_request_vacation)
                                <th scope="col">Proponer</th>
                            @endif
                            <th scope="col">Trabajador</th>
                            <th scope="col">Cuadrilla / Cargo</th>
                            @if($can_propose_rest)<th scope="col">Último descanso</th>@endif
                            <th scope="col">Incidencia</th>
                            @if($show_overtime)<th scope="col">HE</th>@endif
                            @if($show_rates)<th scope="col">Incentivo</th>@endif
                            <th scope="col">Apoyo</th>
                            <th scope="col">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($workers as $worker)
                            @php
                                $recorded = $attendance->recordedIncident($worker, $work);
                                $blocked = $attendance->blockingReason($worker, $work, $date);
                                $correction_pending = $pending_correction_workers->has($worker->id);
                                $rest_rejected = $worker->restRequests->contains('status', 'rejected');
                                $support = $supports->get($worker->id);
                                $he = $overtimes->get($worker->id);
                                $can_edit_he = $edit_overtime && ($incidents[$recorded]['counts_as_worked'] ?? false)
                                    && !$protected_overtime_workers->has($worker->id);
                                $current = $worker->currentAssignment?->project_work_id === $work->id ? $worker->currentAssignment : null;
                            @endphp
                            <tr wire:key="attendance-{{ $work->id }}-{{ $date }}-{{ $worker->id }}">
                                @if($editable || $edit_overtime || $can_propose_rest || $can_request_vacation)
                                    <td>
                                        @if($editable || $can_edit_he || $can_propose_rest || $can_request_vacation)
                                            <input type="checkbox" class="form-check-input" wire:model.live="selected" value="{{ $worker->id }}" aria-label="Seleccionar a {{ $worker->first_name }} {{ $worker->last_name }}">
                                        @endif
                                    </td>
                                @endif
                                <td>
                                    <div class="fw-semibold">{{ $worker->first_name }} {{ $worker->last_name }}</div>
                                    @if($worker->nickname)<small class="text-muted">{{ $worker->nickname }}</small>@endif
                                    @if($worker->status === 'pre_registered' || $current?->is_provisional)<span class="badge text-bg-secondary">Pre-registro</span>@endif
                                    @if($current?->pendingReleaseRequest)<span class="badge text-bg-warning">Salida en RH</span>@endif
                                    @if($correction_pending)<span class="badge text-bg-warning">Corrección pendiente</span>@endif
                                    @if($worker->vacations->isNotEmpty())<span class="badge text-bg-info">Vacaciones aprobadas</span>@endif
                                    @if($worker->restRequests->contains('status', 'approved'))<span class="badge text-bg-success">Descanso aprobado</span>
                                    @elseif($worker->restRequests->contains('status', 'rejected') && $worker->vacations->isEmpty())<span class="badge text-bg-danger">Falta bloqueada por RH</span>@endif
                                </td>
                                <td>
                                    {{ $worker->groups->pluck('name')->join(', ') ?: '—' }}
                                    <div class="small text-muted">{{ $worker->positionCategory?->name ?? 'Sin cargo' }}</div>
                                </td>
                                @if($can_propose_rest)
                                    @php($lastRest = $last_rests->get($worker->id))
                                    <td>
                                        @if($lastRest['date'])
                                            {{ $lastRest['date']->format('d/m/Y') }} · {{ $lastRest['work'] ?: 'Obra sin registro' }}
                                            <div class="small text-muted">Hace {{ $lastRest['days_ago'] }} días · {{ $lastRest['days_worked'] }} trabajados</div>
                                        @else
                                            Sin descanso registrado
                                            <div class="small text-muted">{{ $lastRest['days_worked'] }} trabajados registrados</div>
                                        @endif
                                        @if($lastRest['next'])<div class="small text-info">Próximo: {{ $lastRest['next']->format('d/m/Y') }}</div>@endif
                                    </td>
                                @endif
                                <td>
                                    @if($blocked)
                                        <span class="badge text-bg-warning">Bloqueado</span>
                                        <div class="small">{{ $blocked }}</div>
                                    @elseif($editable)
                                        <button class="btn btn-sm text-nowrap inc-btn inc-{{ $incidents[$recorded]['tone'] ?? 'pending' }}" type="button" wire:click="openEditor('incident', {{ $worker->id }})">{{ $incidents[$recorded]['label'] ?? 'Pendiente' }}</button>
                                    @else
                                        <span class="inc inc-{{ $incidents[$recorded]['tone'] ?? 'pending' }}">{{ $incidents[$recorded]['label'] ?? 'Pendiente' }}</span>
                                    @endif
                                </td>
                                @if($show_overtime)
                                    <td>
                                        @if($can_edit_he)
                                            <form wire:key="overtime-{{ $worker->id }}-{{ $he?->hours }}-{{ $he?->charge_project_work_id }}-{{ $support?->to_project_work_id }}"
                                                  wire:submit="captureOvertime({{ $worker->id }}, $event.target.elements.namedItem('hours').value, $event.target.elements.namedItem('charge').value)"
                                                  class="d-flex flex-wrap gap-2">
                                                <input type="number" name="hours" min="1" max="12" step="0.5" required value="{{ $he?->hours }}"
                                                       aria-label="Horas extra de {{ $worker->first_name }} {{ $worker->last_name }}"
                                                       class="form-control form-control-sm w-auto @error('overtime.'.$worker->id) is-invalid @enderror">
                                                @if($support)
                                                    <select name="charge" class="form-select form-select-sm w-auto" aria-label="Obra de cargo de las horas extra">
                                                        <option value="{{ $work->id }}">HE en {{ $work->name }}</option>
                                                        <option value="{{ $support->to_project_work_id }}" @selected($he?->charge_project_work_id === $support->to_project_work_id)>HE en {{ $support->toProjectWork->name }}</option>
                                                    </select>
                                                @else
                                                    <input type="hidden" name="charge" value="{{ $work->id }}">
                                                @endif
                                                <button type="submit" class="btn btn-soft-primary btn-sm" wire:loading.attr="disabled">Guardar HE</button>
                                                @if($he)
                                                    <button type="button" class="btn btn-soft-danger btn-sm" wire:click="captureOvertime({{ $worker->id }}, '0', null)"
                                                            wire:confirm="¿Borrar la captura de horas extra?" wire:loading.attr="disabled">Borrar HE</button>
                                                @endif
                                                @error('overtime.'.$worker->id)<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                                            </form>
                                            @if($he?->source === 'late')<span class="badge bg-warning-subtle text-warning">fuera de plazo</span>@endif
                                        @elseif($he)
                                            {{ $he->hours }} h
                                            @if($he->source === 'late')<span class="badge bg-warning-subtle text-warning ms-1">fuera de plazo</span>@endif
                                            @if($he->charge_project_work_id !== $work->id)<div class="small text-muted">HE en {{ $he->chargeProjectWork->name }}</div>@endif
                                        @else
                                            —
                                        @endif
                                        @if($can_request_late && !$can_edit_he)
                                            @if($late_pending->has($worker->id))
                                                <div class="small text-warning">Solicitud a RH por aprobar: {{ (float) $late_pending->get($worker->id)->hours }} h</div>
                                            @elseif($incidents[$recorded]['counts_as_worked'] ?? false)
                                                <button type="button" class="btn btn-link btn-sm p-0 d-block" data-bs-toggle="modal" data-bs-target="#createLateOvertimeModal"
                                                        data-late-worker-id="{{ $worker->id }}" data-late-worker-name="{{ $worker->first_name }} {{ $worker->last_name }}"
                                                        data-late-work-id="{{ $work->id }}" data-late-date="{{ $date }}">HE fuera de plazo…</button>
                                            @endif
                                        @endif
                                    </td>
                                @endif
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
                                    @if($can_request_correction && !$correction_pending && (!$editable || $blocked || $rest_rejected))
                                        <button type="button" class="btn btn-sm btn-outline-warning text-nowrap" data-bs-toggle="modal" data-bs-target="#changeAttendanceCorrectionModal"
                                                data-correction-worker-id="{{ $worker->id }}" data-correction-worker-name="{{ $worker->first_name }} {{ $worker->last_name }}"
                                                data-correction-work-id="{{ $work->id }}" data-correction-date="{{ $date }}">
                                            Solicitar corrección…
                                        </button>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="{{ 5 + (int) ($editable || $edit_overtime || $can_propose_rest || $can_request_vacation) + (int) $can_propose_rest + (int) $show_rates + (int) $show_overtime }}" class="text-center text-muted py-4">No hay trabajadores con estos filtros.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($workers->hasPages())
                <div class="card-footer">{{ $workers->links() }}</div>
            @endif
            @if($editable && ! $release)
                {{-- Paso final al terminar de capturar, como en el prototipo v6. --}}
                <div class="card-footer d-flex flex-wrap justify-content-end align-items-center gap-2">
                    @if(($release_progress['pending'] ?? 0) > 0)
                        <span class="text-muted fs-12">Faltan {{ $release_progress['pending'] }} por capturar.</span>
                    @endif
                    <button type="button" class="btn btn-primary btn-lg" data-bs-toggle="modal" data-bs-target="#release-confirm-modal">
                        <i class="ri-lock-line me-1"></i>Liberar incidencias del {{ $release_date_label }}
                    </button>
                </div>
            @endif
        </div>
    @endif

    @if($work)
        <div class="card mt-3">
            <div class="card-header border-bottom">
                <h2 class="card-title mb-0">Descansos de esta Obra</h2>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light"><tr><th>Persona</th><th>Días propuestos</th><th>Motivo</th><th>Propuso</th><th>Estatus</th></tr></thead>
                    <tbody>
                        @forelse($rest_requests as $rest)
                            <tr>
                                <td>{{ $rest->worker->first_name }} {{ $rest->worker->last_name }}</td>
                                <td>
                                    @foreach($rest->dates ?? [] as $restDate)
                                        @if($restDate < today()->toDateString())<del class="text-muted">{{ \Carbon\Carbon::parse($restDate)->format('d/m/Y') }}</del>
                                        @else{{ \Carbon\Carbon::parse($restDate)->format('d/m/Y') }}@endif{{ !$loop->last ? ', ' : '' }}
                                    @endforeach
                                </td>
                                <td>{{ $rest->reason ?: '—' }}</td>
                                <td>{{ $rest->proposedBy?->name ?: '—' }}</td>
                                <td><span class="badge {{ $rest->status === 'approved' ? 'text-bg-success' : ($rest->status === 'rejected' ? 'text-bg-danger' : 'text-bg-warning') }}">{{ $rest_service->statusLabel($rest) }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted py-4">Aún no hay propuestas de descanso para esta Obra.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @include('human_resources.daily-attendance._editor')
    @if($can_propose_rest)
        @include('human_resources.daily-attendance._rest-proposal-modal')
    @endif
    @if($can_request_vacation)
        @include('human_resources.daily-attendance._vacation-request-modal')
    @endif
    @if($can_request_correction)
        @include('human_resources.daily-attendance._correction-modals')
    @endif
    @if($can_register_field)
        @include('human_resources.daily-attendance._field-registration-modal')
    @endif
    {{-- Se deja siempre en el DOM para poder cerrarlo después de liberar sin que se quede el fondo oscuro. --}}
    @if($workers && $work)
        <div class="modal fade" id="release-confirm-modal" tabindex="-1" aria-labelledby="release-confirm-title" aria-hidden="true" wire:ignore.self>
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="release-confirm-title">Liberar incidencias</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <div class="modal-body">
                        <p>Se cerrará la captura del <strong>{{ $release_date_label }}</strong> para <strong>{{ $work->name }}</strong> (para todos sus Supervisores).</p>
                        <p class="mb-0">Con esto terminas la captura de asistencias del día y RH la toma para nómina. Después solo RH podrá habilitar cambios.</p>
                        @if(($release_progress['pending'] ?? 0) > 0)
                            <div class="alert alert-warning mt-3 mb-0">{{ $release_progress['pending'] }} trabajador(es) siguen sin captura: no se podrá liberar hasta capturarlos.</div>
                        @endif
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                        <button type="button" class="btn btn-primary" wire:click="releaseDay" wire:loading.attr="disabled">Liberar</button>
                    </div>
                </div>
            </div>
        </div>
    @endif
    @if($can_unlock && ! $unlock)
        <div class="modal fade" id="attendanceUnlockModal" tabindex="-1" aria-labelledby="attendanceUnlockModalLabel" aria-hidden="true" wire:ignore.self>
            <div class="modal-dialog">
                <form method="POST" action="{{ route('human_resources.daily-attendance.unlock', $work) }}" class="modal-content">
                    @csrf
                    <input type="hidden" name="date" value="{{ $date }}">
                    <div class="modal-header">
                        <h5 class="modal-title" id="attendanceUnlockModalLabel">Habilitar captura al Supervisor</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <div class="modal-body">
                        <p class="mb-3">{{ $work->name }} · {{ \Illuminate\Support\Carbon::parse($date)->format('d/m/Y') }}. Vence en 24 horas.</p>
                        <label class="form-label" for="attendance-unlock-reason">Motivo</label>
                        <textarea id="attendance-unlock-reason" name="reason" class="form-control" rows="3" maxlength="500" required></textarea>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary">Habilitar</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>

@script
<script>
    $wire.on('release-confirm-close', () => {
        const releaseModal = document.getElementById('release-confirm-modal');
        if (releaseModal) bootstrap.Modal.getOrCreateInstance(releaseModal).hide();
    });
    const modal = document.getElementById('daily-attendance-editor');
    $wire.on('daily-attendance-editor-open', () => bootstrap.Modal.getOrCreateInstance(modal).show());
    $wire.on('daily-attendance-editor-close', () => bootstrap.Modal.getOrCreateInstance(modal).hide());
    const restModal = document.getElementById('rest-proposal-modal');
    $wire.on('rest-proposal-open', () => bootstrap.Modal.getOrCreateInstance(restModal).show());
    $wire.on('rest-proposal-close', () => bootstrap.Modal.getOrCreateInstance(restModal).hide());
    const vacationModal = document.getElementById('vacation-request-modal');
    $wire.on('vacation-request-open', () => bootstrap.Modal.getOrCreateInstance(vacationModal).show());
    $wire.on('vacation-request-close', () => bootstrap.Modal.getOrCreateInstance(vacationModal).hide());
    const changeCorrectionModal = document.getElementById('changeAttendanceCorrectionModal');
    changeCorrectionModal?.addEventListener('show.bs.modal', event => {
        const trigger = event.relatedTarget;
        if (trigger?.dataset.correctionWorkerId) {
            document.getElementById('change_correction_worker_id').value = trigger.dataset.correctionWorkerId;
            document.getElementById('change_correction_worker_name').textContent = trigger.dataset.correctionWorkerName;
            document.getElementById('change_correction_worker_name_input').value = trigger.dataset.correctionWorkerName;
            document.getElementById('change_correction_work_id').value = trigger.dataset.correctionWorkId;
            document.getElementById('change_correction_date').value = trigger.dataset.correctionDate;
            document.getElementById('change_correction_date_label').textContent = trigger.dataset.correctionDate;
        }
    });
    const retroDateList = document.querySelector('[data-correction-date-list]');
    document.querySelector('[data-add-correction-date]')?.addEventListener('click', () => {
        const group = document.createElement('div');
        group.className = 'input-group mb-2';
        group.innerHTML = '<input type="date" name="dates[]" class="form-control" max="{{ today()->subDay()->toDateString() }}" required><button type="button" class="btn btn-outline-danger" aria-label="Quitar fecha" data-remove-correction-date>Quitar</button>';
        retroDateList?.append(group);
    });
    retroDateList?.addEventListener('click', event => {
        const button = event.target.closest('[data-remove-correction-date]');
        button?.closest('.input-group')?.remove();
    });
    @if(($errors->any() || session()->has('error')) && old('type') === 'change')
        bootstrap.Modal.getOrCreateInstance(changeCorrectionModal).show();
    @elseif(($errors->any() || session()->has('error')) && old('type') === 'retro')
        bootstrap.Modal.getOrCreateInstance(document.getElementById('retroAttendanceCorrectionModal')).show();
    @endif
    @if(old('_form') === 'field_registration')
        bootstrap.Modal.getOrCreateInstance(document.getElementById('fieldRegistrationModal')).show();
    @endif
</script>
@endscript
