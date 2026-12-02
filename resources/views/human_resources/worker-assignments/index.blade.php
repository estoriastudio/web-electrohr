@extends('layouts.app')

@section('page_title', 'Bandeja de personal')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Inicio</a></li>
    <li class="breadcrumb-item active">Bandeja de personal</li>
@endsection

@section('content')
@include('human_resources.partials.flash')

<div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2 border-bottom">
        <div>
            <h4 class="card-title mb-0">Bandeja de personal</h4>
            <span class="text-muted fs-12">Asignaciones vigentes e historial del personal.</span>
        </div>
        @can('hr_assignments.update')
            <span class="badge bg-primary-subtle text-primary py-1 px-2 fs-12">Gestión de asignaciones</span>
        @endcan
    </div>
    <div class="card-body border-bottom pb-0">
        <ul class="nav nav-tabs" aria-label="Bandejas de personal">
            <li class="nav-item">
                <a class="nav-link {{ $tab === 'unassigned' ? 'active' : '' }}" href="{{ route('human_resources.worker-assignments.index', ['tab' => 'unassigned']) }}">
                    Sin asignación <span class="badge rounded-pill bg-secondary-subtle text-secondary ms-1">{{ $unassignedCount }}</span>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ $tab === 'history' ? 'active' : '' }}" href="{{ route('human_resources.worker-assignments.index', ['tab' => 'history']) }}">
                    Historial <span class="badge rounded-pill bg-primary-subtle text-primary ms-1">{{ $historyCount }}</span>
                </a>
            </li>
            @canany(['hr_staff_requests.view', 'hr_corrections.view', 'hr_corrections.authorize'])
                @can('hr_staff_requests.view')
                <li class="nav-item">
                    <a class="nav-link {{ $tab === 'pending' ? 'active' : '' }}" href="{{ route('human_resources.worker-assignments.index', ['tab' => 'pending']) }}">
                        Pendientes <span class="badge rounded-pill bg-warning-subtle text-warning ms-1">{{ $pendingCount }}</span>
                    </a>
                </li>
                @endcan
                <li class="nav-item">
                    <a class="nav-link {{ $tab === 'conflicts' ? 'active' : '' }}" href="{{ route('human_resources.worker-assignments.index', ['tab' => 'conflicts']) }}">
                        Conflictos <span class="badge rounded-pill bg-danger-subtle text-danger ms-1">{{ $conflictCount + $correctionCount }}</span>
                    </a>
                </li>
            @endcan
            @can('hr_release_requests.view')
                <li class="nav-item">
                    <a class="nav-link {{ $tab === 'releases' ? 'active' : '' }}" href="{{ route('human_resources.worker-assignments.index', ['tab' => 'releases']) }}">
                        Salidas de Obra <span class="badge rounded-pill bg-warning-subtle text-warning ms-1" title="{{ $release_count }} salida(s) de Obra por resolver en la bandeja">{{ $release_count }}</span>
                    </a>
                </li>
            @endcan
            @can('hr_overtime.view')
                <li class="nav-item">
                    <a class="nav-link {{ $tab === 'late_overtime' ? 'active' : '' }}" href="{{ route('human_resources.worker-assignments.index', ['tab' => 'late_overtime']) }}">
                        HE fuera de plazo <span class="badge rounded-pill bg-warning-subtle text-warning ms-1" title="{{ $late_count }} solicitud(es) de HE fuera de plazo por aprobar en la bandeja">{{ $late_count }}</span>
                    </a>
                </li>
            @endcan
            @canany(['hr_rest_requests.view', 'hr_rest_requests.authorize'])
                <li class="nav-item">
                    <a class="nav-link {{ $tab === 'rests' ? 'active' : '' }}" href="{{ route('human_resources.worker-assignments.index', ['tab' => 'rests']) }}">
                        Descansos <span class="badge rounded-pill bg-warning-subtle text-warning ms-1" title="{{ $rest_count }} propuesta(s) por resolver">{{ $rest_count }}</span>
                    </a>
                </li>
            @endcanany
            @canany(['hr_vacations.view', 'hr_vacations.authorize'])
                <li class="nav-item">
                    <a class="nav-link {{ $tab === 'vacations' ? 'active' : '' }}" href="{{ route('human_resources.worker-assignments.index', ['tab' => 'vacations']) }}">
                        Vacaciones <span class="badge rounded-pill bg-warning-subtle text-warning ms-1" title="{{ $vacation_count }} solicitud(es) por aprobar">{{ $vacation_count }}</span>
                    </a>
                </li>
            @endcan
            @can('hr_workers.update')
                <li class="nav-item">
                    <a class="nav-link {{ $tab === 'altas' ? 'active' : '' }}" href="{{ route('human_resources.worker-assignments.index', ['tab' => 'altas']) }}">
                        Altas en obra <span class="badge rounded-pill bg-warning-subtle text-warning ms-1">{{ $field_registration_count }}</span>
                    </a>
                </li>
            @endcan
        </ul>
    </div>

    @if($tab === 'unassigned')
        <div class="card-body border-bottom py-3">
            <form method="GET" class="row g-2 align-items-end">
                <input type="hidden" name="tab" value="unassigned">
                <div class="col-md-5">
                    <label class="form-label form-label-sm" for="unassigned_search">Buscar</label>
                    <input id="unassigned_search" name="search" type="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Nombre, apodo, cargo o cuadrilla">
                </div>
                <div class="col-md-3">
                    <label class="form-label form-label-sm" for="position_category_id">Cargo</label>
                    <select id="position_category_id" name="position_category_id" class="form-select form-select-sm">
                        <option value="">Todos los cargos</option>
                        @foreach($positionCategories as $positionCategory)
                            <option value="{{ $positionCategory->id }}" @selected((string) $positionCategoryId === (string) $positionCategory->id)>{{ $positionCategory->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label form-label-sm" for="worker_group_id">Cuadrilla</label>
                    <select id="worker_group_id" name="worker_group_id" class="form-select form-select-sm">
                        <option value="">Todas las cuadrillas</option>
                        @foreach($workerGroups as $workerGroup)
                            <option value="{{ $workerGroup->id }}" @selected((string) $workerGroupId === (string) $workerGroup->id)>{{ $workerGroup->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-1 d-grid">
                    <button class="btn btn-primary btn-sm" type="submit">Filtrar</button>
                </div>
            </form>
        </div>
        <div class="card-body p-0"><div class="table-responsive">
            <table class="table align-middle text-nowrap table-hover table-centered mb-0">
                <thead class="bg-light-subtle">
                    <tr><th>Trabajador</th><th>Cuadrilla actual</th><th>Cargo</th><th class="text-end">Acciones</th></tr>
                </thead>
                <tbody>
                    @forelse($unassignedWorkers as $worker)
                        @php($currentGroup = $worker->groups->first())
                        <tr>
                            <td>
                                <a class="text-dark fw-medium" href="{{ route('human_resources.workers.show', $worker) }}">{{ $worker->last_name }}, {{ $worker->first_name }}</a>
                                @if($worker->nickname)<div class="text-muted fs-12">{{ $worker->nickname }}</div>@endif
                            </td>
                            <td>{{ $currentGroup?->name ?: 'Sin cuadrilla' }}</td>
                            <td>{{ $worker->positionCategory?->name ?: '—' }}</td>
                            <td class="text-end">
                                @can('hr_assignments.update')
                                    <button type="button" class="btn btn-soft-primary btn-sm" data-bs-toggle="modal" data-bs-target="#assignModal" data-worker-id="{{ $worker->id }}" data-worker-name="{{ $worker->first_name }} {{ $worker->last_name }}">
                                        <i class="ri-map-pin-add-line align-middle fs-18"></i> Asignar…
                                    </button>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted py-4">No hay trabajadores activos sin asignación.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($unassignedWorkers->hasPages())
            <div class="card-footer border-top d-flex justify-content-end">{{ $unassignedWorkers->links('pagination::bootstrap-5') }}</div>
        @endif
    @elseif($tab === 'history')
        <div class="card-body border-bottom py-3">
            <form method="GET" class="row g-2 align-items-end">
                <input type="hidden" name="tab" value="history">
                <div class="col-lg-3 col-md-6">
                    <label class="form-label form-label-sm" for="history_search">Persona</label>
                    <input id="history_search" name="search" type="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Nombre o apodo">
                </div>
                <div class="col-lg-2 col-md-6">
                    <label class="form-label form-label-sm" for="project_id">Proyecto</label>
                    <select id="project_id" name="project_id" class="form-select form-select-sm">
                        <option value="">Todos</option>
                        @foreach($projects as $project)
                            <option value="{{ $project->id }}" @selected((string) $projectId === (string) $project->id)>{{ $project->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-2 col-md-6">
                    <label class="form-label form-label-sm" for="project_work_id">Obra</label>
                    <select id="project_work_id" name="project_work_id" class="form-select form-select-sm">
                        <option value="">Todas</option>
                        @foreach($projectWorks as $projectWork)
                            <option value="{{ $projectWork->id }}" @selected((string) $projectWorkId === (string) $projectWork->id)>{{ $projectWork->project?->name }} / {{ $projectWork->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-2 col-md-6">
                    <label class="form-label form-label-sm" for="history_worker_group_id">Cuadrilla</label>
                    <select id="history_worker_group_id" name="worker_group_id" class="form-select form-select-sm">
                        <option value="">Todas</option>
                        @foreach($workerGroups as $workerGroup)
                            <option value="{{ $workerGroup->id }}" @selected((string) $workerGroupId === (string) $workerGroup->id)>{{ $workerGroup->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-2 col-md-6">
                    <label class="form-label form-label-sm" for="status">Estatus</label>
                    <select id="status" name="status" class="form-select form-select-sm">
                        <option value="">Todos</option>
                        <option value="active" @selected($status === 'active')>Vigente</option>
                        <option value="closed" @selected($status === 'closed')>Cerrada</option>
                        <option value="voided" @selected($status === 'voided')>Anulada</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label form-label-sm" for="date_from">Desde</label>
                    <input id="date_from" name="date_from" type="date" value="{{ $dateFrom }}" class="form-control form-control-sm">
                </div>
                <div class="col-md-2">
                    <label class="form-label form-label-sm" for="date_to">Hasta</label>
                    <input id="date_to" name="date_to" type="date" value="{{ $dateTo }}" class="form-control form-control-sm">
                </div>
                <div class="col-md-2 d-grid">
                    <button class="btn btn-primary btn-sm" type="submit">Filtrar</button>
                </div>
                <div class="col-md-2 d-grid">
                    <a class="btn btn-outline-secondary btn-sm" href="{{ route('human_resources.worker-assignments.index', ['tab' => 'history']) }}">Limpiar</a>
                </div>
            </form>
        </div>
        <div class="card-body p-0"><div class="table-responsive">
            <table class="table align-middle text-nowrap table-hover table-centered mb-0">
                <thead class="bg-light-subtle">
                    <tr><th>Trabajador</th><th>Proyecto / Obra</th><th>Cuadrilla</th><th>Vigencia</th><th>Estatus</th><th class="text-end">Acciones</th></tr>
                </thead>
                <tbody>
                    @forelse($assignments as $assignment)
                        @php($statusBadge = ['active' => ['Vigente', 'bg-success-subtle text-success'], 'closed' => ['Cerrada', 'bg-secondary-subtle text-secondary'], 'voided' => ['Anulada', 'bg-danger-subtle text-danger']][$assignment->status])
                        <tr>
                            <td>
                                <a class="text-dark fw-medium" href="{{ route('human_resources.workers.show', $assignment->worker) }}">{{ $assignment->worker->last_name }}, {{ $assignment->worker->first_name }}</a>
                                @if($assignment->worker->nickname)<div class="text-muted fs-12">{{ $assignment->worker->nickname }}</div>@endif
                            </td>
                            <td>{{ $assignment->projectWork->project?->name }} / {{ $assignment->projectWork->name }}</td>
                            <td>{{ $assignment->workerGroup?->name ?: '—' }}</td>
                            <td>{{ $assignment->start_date->format('d/m/Y') }} – {{ $assignment->end_date?->format('d/m/Y') ?? 'Actual' }}</td>
                            <td><span class="badge {{ $statusBadge[1] }} py-1 px-2 fs-12">{{ $statusBadge[0] }}</span></td>
                            <td class="text-end">
                                @can('hr_assignments.update')
                                    <div class="d-inline-flex gap-1">
                                        @if($assignment->status === 'active')
                                            <button type="button" class="btn btn-soft-primary btn-sm" title="Reasignar" data-bs-toggle="modal" data-bs-target="#reassignModal" data-action="{{ route('human_resources.worker-assignments.reassign', $assignment) }}" data-assignment-id="{{ $assignment->id }}" data-worker-name="{{ $assignment->worker->first_name }} {{ $assignment->worker->last_name }}">
                                                <i class="ri-share-forward-line align-middle fs-18"></i> Reasignar…
                                            </button>
                                        @endif
                                        @if(in_array($assignment->status, ['active', 'closed'], true))
                                            <button type="button" class="btn btn-soft-danger btn-sm" title="Anular" data-bs-toggle="modal" data-bs-target="#voidModal" data-action="{{ route('human_resources.worker-assignments.void', $assignment) }}" data-assignment-id="{{ $assignment->id }}" data-worker-name="{{ $assignment->worker->first_name }} {{ $assignment->worker->last_name }}" data-captured-days="{{ $assignment->captured_days }}">
                                                <i class="ri-close-circle-line align-middle fs-18"></i> Anular…
                                            </button>
                                        @endif
                                    </div>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-4">No hay asignaciones con estos filtros.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div></div>
        @if($assignments->hasPages())
            <div class="card-footer border-top d-flex justify-content-end">{{ $assignments->links('pagination::bootstrap-5') }}</div>
        @endif
    @elseif($tab === 'pending')
        <div class="card-body border-bottom py-3">
            <form method="GET" class="row g-2 align-items-end">
                <input type="hidden" name="tab" value="pending">
                <div class="col-md-9">
                    <label class="form-label form-label-sm" for="pending_search">Obra o solicitante</label>
                    <input id="pending_search" name="search" type="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Buscar por Obra o solicitante">
                </div>
                <div class="col-md-3 d-grid">
                    <button class="btn btn-primary btn-sm" type="submit">Buscar</button>
                </div>
            </form>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table align-middle text-nowrap table-hover table-centered mb-0">
                    <thead class="bg-light-subtle">
                        <tr><th>Proyecto / Obra</th><th>Solicitó</th><th>Personas</th><th>Desde</th><th>Conflictos</th><th>Acciones</th></tr>
                    </thead>
                    <tbody>
                        @forelse($pendingRequests as $staffRequest)
                            <tr>
                                <td>{{ $staffRequest->projectWork->project?->name }} / {{ $staffRequest->projectWork->name }}</td>
                                <td>{{ $staffRequest->requestedBy->name }}</td>
                                <td>{{ $staffRequest->pending_lines_count }}</td>
                                <td>{{ $staffRequest->start_date?->format('d/m/Y') ?: '—' }}</td>
                                <td>{{ $staffRequest->conflict_lines_count }}</td>
                                <td>
                                    <div class="d-flex gap-2">
                                        <a href="{{ route('human_resources.staff-requests.show', $staffRequest) }}" class="btn btn-light btn-sm" title="Ver solicitud">
                                            <i class="ri-eye-line align-middle fs-18"></i>
                                        </a>
                                        @can('hr_staff_requests.authorize')
                                            <form method="POST" action="{{ route('human_resources.staff-requests.approve', $staffRequest) }}">
                                                @csrf
                                                <button type="submit" class="btn btn-soft-success btn-sm">Visto bueno</button>
                                            </form>
                                            <a href="{{ route('human_resources.staff-requests.show', $staffRequest) }}#rejectRequest" class="btn btn-soft-danger btn-sm">Rechazar…</a>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted py-4">No hay solicitudes pendientes.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if($pendingRequests->hasPages())
            <div class="card-footer border-top d-flex justify-content-end">{{ $pendingRequests->links('pagination::bootstrap-5') }}</div>
        @endif
    @elseif($tab === 'releases')
        @include('human_resources.release-requests._inbox')
    @elseif($tab === 'late_overtime')
        @include('human_resources.late-overtime-requests._inbox')
    @elseif($tab === 'rests')
        @include('human_resources.rest-requests._inbox')
    @elseif($tab === 'vacations')
        @include('human_resources.vacations._inbox')
    @elseif($tab === 'altas')
        @include('human_resources.worker-assignments._field-registrations')
    @else
        @canany(['hr_corrections.view', 'hr_corrections.authorize'])
            @include('human_resources.attendance-corrections._inbox')
        @endcanany
        @can('hr_staff_requests.view')
        <div class="card-body border-bottom py-3">
            <form method="GET" class="row g-2 align-items-end">
                <input type="hidden" name="tab" value="conflicts">
                <div class="col-md-9">
                    <label class="form-label form-label-sm" for="conflict_search">Persona, Obra o solicitante</label>
                    <input id="conflict_search" name="search" type="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Buscar persona, Obra o solicitante">
                </div>
                <div class="col-md-3 d-grid">
                    <button class="btn btn-primary btn-sm" type="submit">Buscar</button>
                </div>
            </form>
        </div>
        @forelse($conflictWorkers as $lines)
            @php($line = $lines->first())
            @php($worker = $line->worker)
            <div class="card-body border-bottom">
                <div class="d-flex flex-wrap justify-content-between gap-2 mb-3">
                    <div>
                        <h5 class="mb-1">{{ $worker->first_name }} {{ $worker->last_name }} @if($worker->nickname)<span class="text-muted fs-13">({{ $worker->nickname }})</span>@endif</h5>
                        <span class="text-muted fs-13">
                            Actualmente:
                            @if($worker->currentAssignment)
                                {{ $worker->currentAssignment->projectWork->project?->name }} / {{ $worker->currentAssignment->projectWork->name }}
                            @else
                                Sin asignación vigente
                            @endif
                        </span>
                    </div>
                    <span class="badge bg-danger-subtle text-danger py-1 px-2 fs-12">{{ $lines->count() }} solicitudes en conflicto</span>
                </div>
                <div class="table-responsive mb-3">
                    <table class="table table-sm align-middle text-nowrap mb-0">
                        <thead class="bg-light-subtle"><tr><th>Obra que solicita</th><th>Solicitó</th><th>A partir de</th><th>Solicitud</th><th>Acción</th></tr></thead>
                        <tbody>
                            @foreach($lines as $conflictLine)
                                <tr>
                                    <td>{{ $conflictLine->staffRequest->projectWork->project?->name }} / {{ $conflictLine->staffRequest->projectWork->name }}</td>
                                    <td>{{ $conflictLine->staffRequest->requestedBy->name }}</td>
                                    <td>{{ $conflictLine->staffRequest->start_date?->format('d/m/Y') ?: '—' }}</td>
                                    <td><a href="{{ route('human_resources.staff-requests.show', $conflictLine->staffRequest) }}">#{{ $conflictLine->staff_request_id }}</a></td>
                                    <td>
                                        @can('hr_staff_requests.authorize')
                                            <form method="POST" action="{{ route('human_resources.staff-requests.lines.resolve-conflict', $conflictLine) }}">
                                                @csrf
                                                <input type="hidden" name="resolution" value="assign_here">
                                                <button type="submit" class="btn btn-primary btn-sm">Asignar aquí</button>
                                            </form>
                                        @endcan
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @can('hr_staff_requests.authorize')
                    <div class="d-flex flex-wrap gap-2 align-items-end">
                        <form method="POST" action="{{ route('human_resources.staff-requests.lines.resolve-conflict', $line) }}">
                            @csrf
                            <input type="hidden" name="resolution" value="leave">
                            <button type="submit" class="btn btn-outline-secondary btn-sm">Dejar donde está</button>
                        </form>
                        <form method="POST" action="{{ route('human_resources.staff-requests.lines.resolve-conflict', $line) }}" class="row g-2">
                            @csrf
                            <input type="hidden" name="resolution" value="other_work">
                            <div class="col-auto">
                                <label class="form-label form-label-sm" for="other_work_{{ $line->id }}">Otra Obra</label>
                                <select id="other_work_{{ $line->id }}" name="project_work_id" class="form-select form-select-sm" required>
                                    <option value="">Selecciona Obra</option>
                                    @foreach($projectWorks as $projectWork)
                                        <option value="{{ $projectWork->id }}">{{ $projectWork->project?->name }} / {{ $projectWork->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-auto">
                                <label class="form-label form-label-sm" for="other_date_{{ $line->id }}">Fecha</label>
                                <input id="other_date_{{ $line->id }}" name="start_date" type="date" value="{{ today()->toDateString() }}" class="form-control form-control-sm" required>
                            </div>
                            <div class="col-auto align-self-end">
                                <button type="submit" class="btn btn-outline-primary btn-sm">Asignar a otra Obra</button>
                            </div>
                        </form>
                    </div>
                @endcan
            </div>
        @empty
            <div class="card-body text-center text-muted py-4">No hay conflictos pendientes.</div>
        @endforelse
        @endcan
    @endif
</div>

@can('hr_assignments.update')
    @if($tab === 'unassigned')
        <div class="modal fade" id="assignModal" tabindex="-1" aria-labelledby="assignModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-centered">
                <form method="POST" action="{{ route('human_resources.worker-assignments.assign') }}" class="modal-content">
                    @csrf
                    <input type="hidden" name="assignment_form" value="assign">
                    <input type="hidden" id="assign_worker_id" name="worker_id" value="{{ old('worker_id') }}">
                    <div class="modal-header">
                        <h5 class="modal-title" id="assignModalLabel">Asignar trabajador</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <div class="modal-body">
                        <p class="text-muted">Trabajador: <strong id="assign_worker_name">{{ $assignmentWorker ? $assignmentWorker->first_name.' '.$assignmentWorker->last_name : 'Selecciona un trabajador.' }}</strong></p>
                        <div class="mb-3">
                            <label class="form-label" for="assign_project_work_id">Proyecto / Obra</label>
                            <select id="assign_project_work_id" name="project_work_id" class="form-select @error('project_work_id') is-invalid @enderror" required>
                                <option value="">Selecciona una Obra</option>
                                @foreach($projectWorks as $projectWork)
                                    <option value="{{ $projectWork->id }}" @selected((string) old('project_work_id') === (string) $projectWork->id)>{{ $projectWork->project?->name }} / {{ $projectWork->name }}</option>
                                @endforeach
                            </select>
                            @error('project_work_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div>
                            <label class="form-label" for="assign_start_date">Fecha de inicio</label>
                            <input id="assign_start_date" name="start_date" type="date" value="{{ old('start_date', today()->format('Y-m-d')) }}" class="form-control @error('start_date') is-invalid @enderror" required>
                            @error('start_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary">Asignar</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    @if($tab === 'history')
        @php
            $reassignAction = old('assignment_form') === 'reassign' && old('assignment_id')
                ? route('human_resources.worker-assignments.reassign', old('assignment_id'))
                : '';
            $voidAction = old('assignment_form') === 'void' && old('assignment_id')
                ? route('human_resources.worker-assignments.void', old('assignment_id'))
                : '';
            $voidDays = $assignments->firstWhere('id', (int) old('assignment_id'))?->captured_days ?? 0;
        @endphp
        <div class="modal fade" id="reassignModal" tabindex="-1" aria-labelledby="reassignModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-centered">
                <form method="POST" action="{{ $reassignAction }}" id="reassignForm" class="modal-content">
                    @csrf
                    <input type="hidden" name="assignment_form" value="reassign">
                    <input type="hidden" name="assignment_id" id="reassign_assignment_id" value="{{ old('assignment_id') }}">
                    <div class="modal-header">
                        <h5 class="modal-title" id="reassignModalLabel">Reasignar trabajador</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <div class="modal-body">
                        <p class="text-muted">Trabajador: <strong id="reassign_worker_name">Selecciona una asignación.</strong></p>
                        <div class="mb-3">
                            <label class="form-label" for="reassign_project_work_id">Proyecto / Obra destino</label>
                            <select id="reassign_project_work_id" name="project_work_id" class="form-select @error('project_work_id') is-invalid @enderror" required>
                                <option value="">Selecciona una Obra</option>
                                @foreach($projectWorks as $projectWork)
                                    <option value="{{ $projectWork->id }}" @selected((string) old('project_work_id') === (string) $projectWork->id)>{{ $projectWork->project?->name }} / {{ $projectWork->name }}</option>
                                @endforeach
                            </select>
                            @error('project_work_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div>
                            <label class="form-label" for="reassign_start_date">Fecha de inicio</label>
                            <input id="reassign_start_date" name="start_date" type="date" value="{{ old('start_date', today()->format('Y-m-d')) }}" class="form-control @error('start_date') is-invalid @enderror" required>
                            @error('start_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary">Reasignar</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="modal fade" id="voidModal" tabindex="-1" aria-labelledby="voidModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <form method="POST" action="{{ $voidAction }}" id="voidForm" class="modal-content">
                    @csrf
                    <input type="hidden" name="assignment_form" value="void">
                    <input type="hidden" name="assignment_id" id="void_assignment_id" value="{{ old('assignment_id') }}">
                    <div class="modal-header">
                        <h5 class="modal-title" id="voidModalLabel">Anular asignación</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <div class="modal-body">
                        <p>¿Anular la asignación de <strong id="void_worker_name">este trabajador</strong>?</p>
                        <p class="text-warning mb-3">También se anulan sus <strong id="void_captured_days">{{ $voidDays }}</strong> días capturados.</p>
                        <label class="form-label" for="void_reason">Motivo</label>
                        <textarea id="void_reason" name="void_reason" rows="3" maxlength="500" class="form-control @error('void_reason') is-invalid @enderror" required>{{ old('void_reason') }}</textarea>
                        @error('void_reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-danger">Anular asignación</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
@endcan
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', () => {
        const assignModal = document.getElementById('assignModal');
        assignModal?.addEventListener('show.bs.modal', (event) => {
            const button = event.relatedTarget;
            if (!button) return;
            document.getElementById('assign_worker_id').value = button.dataset.workerId;
            document.getElementById('assign_worker_name').textContent = button.dataset.workerName;
        });

        const reassignModal = document.getElementById('reassignModal');
        reassignModal?.addEventListener('show.bs.modal', (event) => {
            const button = event.relatedTarget;
            if (!button) return;
            document.getElementById('reassignForm').action = button.dataset.action;
            document.getElementById('reassign_assignment_id').value = button.dataset.assignmentId;
            document.getElementById('reassign_worker_name').textContent = button.dataset.workerName;
        });

        const voidModal = document.getElementById('voidModal');
        voidModal?.addEventListener('show.bs.modal', (event) => {
            const button = event.relatedTarget;
            if (!button) return;
            document.getElementById('voidForm').action = button.dataset.action;
            document.getElementById('void_assignment_id').value = button.dataset.assignmentId;
            document.getElementById('void_worker_name').textContent = button.dataset.workerName;
            document.getElementById('void_captured_days').textContent = button.dataset.capturedDays;
        });

        @if(($errors->any() || session()->has('error')) && old('assignment_form') === 'assign')
            bootstrap.Modal.getOrCreateInstance(assignModal).show();
        @elseif(($errors->any() || session()->has('error')) && old('assignment_form') === 'reassign')
            bootstrap.Modal.getOrCreateInstance(reassignModal).show();
        @elseif(($errors->any() || session()->has('error')) && old('assignment_form') === 'void')
            bootstrap.Modal.getOrCreateInstance(voidModal).show();
        @endif
    });
</script>
@endpush
