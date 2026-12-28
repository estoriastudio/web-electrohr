@php($worker = $row['worker'])
@php($color = ['unassigned' => 'warning', 'multiple_requests' => 'danger', 'pending_correction' => 'info'][$row['type']])
@php($group = $worker->groups->first())
@php($rowId = $row['type'] === 'pending_correction' ? 'correction-'.$row['correction']->id : $row['type'].'-'.$worker->id)
<li class="list-group-item py-2">
    <div class="row g-2 align-items-center">
        <div class="col-lg-4 d-flex align-items-center gap-2">
            {{-- El hueco del checkbox se conserva para que los nombres queden alineados. --}}
            @if($row['type'] === 'unassigned' && $canAssign)
                <input type="checkbox" class="form-check-input flex-shrink-0 mt-0 unassigned-selection" name="worker_ids[]" value="{{ $worker->id }}" form="assign-many-form" aria-label="Seleccionar {{ $worker->first_name }} {{ $worker->last_name }}">
            @else
                <input type="checkbox" class="form-check-input flex-shrink-0 mt-0 invisible" disabled aria-hidden="true">
            @endif
            <div class="avatar-sm bg-{{ $color }}-subtle text-{{ $color }} rounded-circle d-flex align-items-center justify-content-center flex-shrink-0 fw-semibold">
                {{ mb_strtoupper(mb_substr($worker->first_name, 0, 1).mb_substr($worker->last_name, 0, 1)) }}
            </div>
            <div>
                <a class="text-dark fw-medium" href="{{ route('human_resources.workers.show', $worker) }}">{{ $worker->first_name }} {{ $worker->last_name }}</a>
                <div class="text-muted fs-12">{{ $worker->positionCategory?->name ?: 'Sin puesto' }}@if($group) · {{ $group->name }}@endif</div>
            </div>
        </div>

        @if($row['type'] === 'unassigned')
            @php($last = $lastAssignments->get($worker->id))
            <div class="col-lg-4 text-muted fs-13">
                <span class="badge bg-warning-subtle text-warning py-1 px-2 fs-12">Sin asignación</span>
                <div>
                    @if($last)
                        Última Obra: <span class="text-dark">{{ $last->projectWork?->name ?: 'Obra no disponible' }}</span>@if($last->end_date), hasta el {{ $last->end_date->format('d/m/Y') }}@endif
                    @else
                        Sin asignaciones anteriores
                    @endif
                </div>
            </div>
            <div class="col-lg-4 d-flex justify-content-lg-end">
                @if($canAssign)
                    <button type="button" class="btn btn-soft-primary btn-sm" data-bs-toggle="collapse" data-bs-target="#{{ $rowId }}" aria-expanded="false" aria-controls="{{ $rowId }}"><i class="ri-map-pin-add-line me-1"></i>Asignar…</button>
                @endif
            </div>
        @elseif($row['type'] === 'multiple_requests')
            @php($current = $row['current_work'])
            @php($line = $row['lines']->first())
            <div class="col-lg-4 text-muted fs-13">
                <span class="badge bg-danger-subtle text-danger py-1 px-2 fs-12">Pedido por varias Obras</span>
                <div>{{ $current ? 'Está en' : 'Sin asignación vigente' }} <span class="text-dark">{{ $current?->name }}</span></div>
                @foreach($row['lines'] as $requestLine)
                    <div>
                        <i class="ri-arrow-right-line me-1"></i>Lo pide <span class="text-dark">{{ $requestLine->staffRequest->projectWork?->name }}</span>
                        · {{ $requestLine->staffRequest->requestedBy?->name ?: '—' }}@if($requestLine->staffRequest->start_date) · desde el {{ $requestLine->staffRequest->start_date->format('d/m/Y') }}@endif
                        · <a href="{{ route('human_resources.staff-requests.show', $requestLine->staffRequest) }}">#{{ $requestLine->staff_request_id }}</a>
                    </div>
                @endforeach
            </div>
            <div class="col-lg-4 d-flex flex-wrap gap-1 justify-content-lg-end">
                @include('human_resources.staff-requests._conflict-actions', ['lines' => $row['lines'], 'current' => $current, 'panelId' => $rowId])
            </div>
        @else
            @php($correction = $row['correction'])
            @php($incidentLabel = fn (?string $incident) => \App\Models\WorkerAttendance::INCIDENTS[$incident]['label'] ?? 'Sin captura')
            <div class="col-lg-4 text-muted fs-13">
                <span class="badge bg-info-subtle text-info py-1 px-2 fs-12">Corrección por aprobar</span>
                <div>
                    {{ collect($correction->dates ?? [])->map(fn (string $date) => \Carbon\Carbon::parse($date)->format('d/m'))->implode(', ') }}:
                    <span class="badge bg-danger-subtle text-danger py-1 px-2 fs-12">{{ $incidentLabel($correction->current_incident) }}</span>
                    <i class="ri-arrow-right-line"></i>
                    <span class="badge bg-success-subtle text-success py-1 px-2 fs-12">{{ $incidentLabel($correction->new_incident) }}</span>
                </div>
                <div class="fs-12">{{ $correction->projectWork?->name }} · {{ $correction->requestedBy?->name ?: 'Usuario eliminado' }}: “{{ $correction->reason }}”</div>
            </div>
            <div class="col-lg-4 d-flex flex-wrap gap-1 justify-content-lg-end">
                @can('hr_corrections.authorize')
                    <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="collapse" data-bs-target="#{{ $rowId }}-approve" aria-expanded="false">Aprobar…</button>
                    <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="collapse" data-bs-target="#{{ $rowId }}-reject" aria-expanded="false">Rechazar…</button>
                @endcan
            </div>
        @endif
    </div>

    @if($row['type'] === 'unassigned' && $canAssign)
        <div class="collapse {{ (int) old('worker_id') === $worker->id ? 'show' : '' }}" id="{{ $rowId }}">
            <form method="POST" action="{{ route('human_resources.worker-assignments.assign') }}" class="row g-2 align-items-end pt-2 ps-lg-5">
                @csrf
                <input type="hidden" name="assignment_form" value="assign">
                <input type="hidden" name="return_to" value="controls">
                <input type="hidden" name="worker_id" value="{{ $worker->id }}">
                <div class="col-md-5">
                    <label class="form-label fs-12" for="work-{{ $rowId }}">Obra</label>
                    <select id="work-{{ $rowId }}" name="project_work_id" class="form-select form-select-sm" required>
                        <option value="">Selecciona una Obra</option>
                        @foreach($projectWorks as $projectWork)
                            <option value="{{ $projectWork->id }}" @selected((int) old('project_work_id', $lastAssignments->get($worker->id)?->project_work_id) === $projectWork->id)>{{ $projectWork->project?->name }} / {{ $projectWork->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label fs-12" for="date-{{ $rowId }}">Fecha de inicio</label>
                    <input id="date-{{ $rowId }}" name="start_date" type="date" value="{{ old('start_date', today()->toDateString()) }}" class="form-control form-control-sm" required>
                </div>
                <div class="col-md-auto"><button type="submit" class="btn btn-primary btn-sm">Asignar</button></div>
            </form>
        </div>
    @elseif($row['type'] === 'multiple_requests')
        @include('human_resources.staff-requests._conflict-other-work', ['lines' => $row['lines'], 'panelId' => $rowId])
    @elseif($row['type'] === 'pending_correction')
        @can('hr_corrections.authorize')
            <div id="{{ $rowId }}">
                @foreach(['approve' => ['approved', 'Motivo de la aprobación', 'Aprobar', 'btn-primary'], 'reject' => ['rejected', 'Motivo del rechazo', 'Rechazar', 'btn-danger']] as $key => [$action, $label, $button, $style])
                    <div class="collapse" id="{{ $rowId }}-{{ $key }}" data-bs-parent="#{{ $rowId }}">
                        <form method="POST" action="{{ route('human_resources.attendance-corrections.resolve') }}" class="pt-2 ps-lg-5">
                            @csrf
                            <input type="hidden" name="return_to" value="controls">
                            <input type="hidden" name="correction_ids[]" value="{{ $row['correction']->id }}">
                            <input type="hidden" name="action" value="{{ $action }}">
                            <label class="form-label fs-12" for="note-{{ $rowId }}-{{ $key }}">{{ $label }}</label>
                            <div class="input-group input-group-sm">
                                <input id="note-{{ $rowId }}-{{ $key }}" name="resolution" class="form-control" maxlength="500" required>
                                <button type="submit" class="btn {{ $style }}">{{ $button }}</button>
                            </div>
                        </form>
                    </div>
                @endforeach
            </div>
        @endcan
    @endif
</li>
