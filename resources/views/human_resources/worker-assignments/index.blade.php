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
                            <option value="{{ $workerGroup->id }}" @selected((string) $workerGroupId === (string) $workerGroup->id)>{{ $workerGroup->name }} · {{ $workerGroup->projectWork?->name }}</option>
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
    @else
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
