@extends('layouts.app')

@section('page_title', 'Trabajadores')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Inicio</a></li>
    <li class="breadcrumb-item active">Trabajadores</li>
@endsection

@section('content')
@include('human_resources.partials.flash')
@php($show_release_selection = $release_work_ids !== [] && $section !== 'terminated')
@php($show_my_worker_selection = $isMyWorkers && (($vacationProjectWorks->isNotEmpty() && auth()->user()->can('hr_vacations.create')) || ($restProjectWorks->isNotEmpty() && auth()->user()->can('hr_rest_requests.create'))))
@php($show_worker_selection = $show_release_selection || $show_my_worker_selection)
@php($exportFilters = ['section' => $section, 'search' => $search ?: null, 'project_work_id' => $projectWorkId ?: null, 'registration_origin' => $registrationOrigin ?: null, 'file_incomplete' => $fileIncomplete !== '' ? $fileIncomplete : null])
@unless($isMyWorkers)
<div class="row g-3 mb-3">
    <div class="col-sm-6 col-xl">
        <div class="card h-100"><div class="card-body d-flex align-items-center justify-content-between"><div><span class="text-muted fs-12">Base total</span><h3 class="mb-0 mt-1">{{ $workerStats['total'] }}</h3></div><i class="ri-team-line fs-28 text-primary"></i></div></div>
    </div>
    <div class="col-sm-6 col-xl">
        <div class="card h-100"><div class="card-body d-flex align-items-center justify-content-between"><div><span class="text-muted fs-12">Activos</span><h3 class="mb-0 mt-1 text-success">{{ $workerStats['active'] }}</h3></div><i class="ri-user-follow-line fs-28 text-success"></i></div></div>
    </div>
    <div class="col-sm-6 col-xl">
        <div class="card h-100"><div class="card-body d-flex align-items-center justify-content-between"><div><span class="text-muted fs-12">Pre-registro</span><h3 class="mb-0 mt-1 text-warning">{{ $workerStats['pre_registered'] }}</h3></div><i class="ri-user-add-line fs-28 text-warning"></i></div></div>
    </div>
    <div class="col-sm-6 col-xl">
        <div class="card h-100"><div class="card-body d-flex align-items-center justify-content-between"><div><span class="text-muted fs-12">Bajas</span><h3 class="mb-0 mt-1 text-danger">{{ $workerStats['terminated'] }}</h3></div><i class="ri-user-unfollow-line fs-28 text-danger"></i></div></div>
    </div>
    <div class="col-sm-6 col-xl">
        <div class="card h-100"><div class="card-body d-flex align-items-center justify-content-between"><div><span class="text-muted fs-12">Sin obra asignada</span><h3 class="mb-0 mt-1 text-secondary">{{ $workerStats['without_project'] }}</h3></div><i class="ri-map-pin-line fs-28 text-secondary"></i></div></div>
    </div>
</div>
@endunless
<div class="card">
    <div class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center border-bottom">
        <div>
            <h4 class="card-title mb-0">{{ $isMyWorkers ? 'Mis trabajadores' : 'Listado de trabajadores' }}</h4>
            <span class="text-muted fs-12">{{ $workers->total() }} registro(s) en la bandeja actual</span>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @if($show_release_selection)
                <button type="button" class="btn btn-soft-warning btn-sm" data-bs-toggle="modal" data-bs-target="#createReleaseModal">Ya no está en mi Obra…</button>
            @endif
            @can('hr_workers.create')
            <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#importPayrollModal"><i class="ri-upload-2-line me-1"></i> Importar Trabajadores</button>
            @endcan
            <!--<button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#importTerminationsModal"><i class="ri-user-unfollow-line me-1"></i> Importar bajas</button>-->
            @if($canExport)
            <a href="{{ route('human_resources.workers.export') }}" class="btn btn-outline-secondary btn-sm"><i class="ri-download-2-line me-1"></i> Exportar</a>
            @endif
            <a href="{{ route('human_resources.workers.dc3-export.pdf', $exportFilters) }}" class="btn btn-outline-primary btn-sm"><i class="ri-file-pdf-2-line me-1"></i>DC3 filtradas (PDF)</a>
            <a href="{{ route('human_resources.workers.dc3-export.csv', $exportFilters) }}" class="btn btn-outline-primary btn-sm"><i class="ri-file-excel-2-line me-1"></i>DC3 filtradas (CSV)</a>
            @can('hr_worker_groups.view')
            <a href="{{ route('human_resources.worker-groups.index') }}" class="btn btn-outline-secondary btn-sm"><i class="ri-team-line me-1"></i> Cuadrillas</a>
            @endcan
            @can('hr_workers.create')
            <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#createWorkerModal"><i class="ri-user-add-line me-1"></i> Nuevo trabajador</button>
            @endcan
        </div>
    </div>
    <div class="card-body border-bottom py-3">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-12">
                <label class="form-label form-label-sm mb-2">Bandeja</label>
                @if($isMyWorkers)
                    <span class="text-muted fs-13">Personas con asignación vigente en tus Obras.</span>
                @else
                <ul class="nav nav-tabs nav-justified" role="tablist" aria-label="Bandejas de trabajadores">
                    <li class="nav-item" role="presentation">
                        <a href="{{ route('human_resources.workers.index', ['section' => 'active', 'search' => $search ?: null, 'project_work_id' => $projectWorkId ?: null, 'registration_origin' => $registrationOrigin ?: null, 'file_incomplete' => $fileIncomplete !== '' ? $fileIncomplete : null]) }}" class="nav-link {{ $section === 'active' ? 'active' : '' }}">
                            <i class="ri-user-follow-line me-1"></i>Activos
                            <span class="badge rounded-pill bg-success-subtle text-success ms-1">{{ $workerStats['active'] }}</span>
                        </a>
                    </li>
                    <li class="nav-item" role="presentation">
                        <a href="{{ route('human_resources.workers.index', ['section' => 'pre_registered', 'search' => $search ?: null, 'project_work_id' => $projectWorkId ?: null, 'registration_origin' => $registrationOrigin ?: null, 'file_incomplete' => $fileIncomplete !== '' ? $fileIncomplete : null]) }}" class="nav-link {{ $section === 'pre_registered' ? 'active' : '' }}">
                            <i class="ri-user-add-line me-1"></i>Pre-registro
                            <span class="badge rounded-pill bg-warning-subtle text-warning ms-1">{{ $workerStats['pre_registered'] }}</span>
                        </a>
                    </li>
                    <li class="nav-item" role="presentation">
                        <a href="{{ route('human_resources.workers.index', ['section' => 'terminated', 'search' => $search ?: null, 'project_work_id' => $projectWorkId ?: null, 'registration_origin' => $registrationOrigin ?: null, 'file_incomplete' => $fileIncomplete !== '' ? $fileIncomplete : null]) }}" class="nav-link {{ $section === 'terminated' ? 'active' : '' }}">
                            <i class="ri-user-unfollow-line me-1"></i>Bajas
                            <span class="badge rounded-pill bg-danger-subtle text-danger ms-1">{{ $workerStats['terminated'] }}</span>
                        </a>
                    </li>
                </ul>
                @endif
            </div>
            <input type="hidden" name="section" value="{{ $section }}">
            <div class="col-md-4">
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-light"><i class="ri-search-line text-muted"></i></span>
                    <input name="search" type="search" value="{{ $search }}" class="form-control" placeholder="Nombre, apodo, NSS, CURP, puesto o cuadrilla" autocomplete="off">
                </div>
            </div>
            <div class="col-md-3">
                <select name="project_work_id" class="form-select form-select-sm">
                    <option value="">Todas las obras</option>
                    @foreach($projectWorks as $projectWork)
                        <option value="{{ $projectWork->id }}" @selected((string) $projectWorkId === (string) $projectWork->id)>{{ $projectWork->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <select name="registration_origin" class="form-select form-select-sm">
                    <option value="">Cualquier origen</option>
                    <option value="field" @selected($registrationOrigin === 'field')>Alta en Obra</option>
                    <option value="rh" @selected($registrationOrigin === 'rh')>Alta por RH</option>
                </select>
            </div>
            <div class="col-md-2">
                <select name="file_incomplete" class="form-select form-select-sm">
                    <option value="">Expediente: todos</option>
                    <option value="1" @selected($fileIncomplete === '1')>Incompleto</option>
                    <option value="0" @selected($fileIncomplete === '0')>Completo</option>
                </select>
            </div>
            <div class="col-md-1 d-grid">
                <button class="btn btn-primary btn-sm" type="submit">Filtrar</button>
                @if($search || $projectWorkId || $registrationOrigin !== '' || $fileIncomplete !== '')
                    <a href="{{ route('human_resources.workers.index', ['section' => $section]) }}" class="btn btn-outline-secondary btn-sm mt-1" title="Limpiar"><i class="ri-close-line"></i></a>
                @endif
            </div>
        </form>
    </div>
    @if($show_my_worker_selection)
        <div class="card-body border-bottom d-flex flex-wrap gap-2 align-items-end">
            @if($selectableGroups->isNotEmpty())
                <div>
                    <label class="form-label form-label-sm" for="selectWorkerGroup">Seleccionar cuadrilla</label>
                    <select id="selectWorkerGroup" class="form-select form-select-sm">
                        <option value="">Elige una cuadrilla de la lista visible</option>
                        @foreach($selectableGroups as $group)
                            <option value="{{ $group->id }}">{{ $group->name }} · {{ $group->projectWork?->name }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="button" class="btn btn-outline-secondary btn-sm" id="selectWorkerGroupButton">Seleccionar cuadrilla</button>
            @endif
            @can('hr_vacations.create')
                @if($vacationProjectWorks->isNotEmpty())
                    <button type="button" class="btn btn-primary btn-sm" id="bulkVacationButton" data-bs-toggle="modal" data-bs-target="#bulkWorkerVacationModal">Solicitar vacaciones (0)…</button>
                @endif
            @endcan
            @can('hr_rest_requests.create')
                @if($restProjectWorks->isNotEmpty())
                    <button type="button" class="btn btn-outline-primary btn-sm" id="bulkRestButton" data-bs-toggle="modal" data-bs-target="#bulkWorkerRestModal">Proponer descanso…</button>
                @endif
            @endcan
            <span class="text-muted fs-12" id="worker-selection-count">0 personas seleccionadas</span>
        </div>
    @endif
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="bg-light-subtle"><tr>@if($show_worker_selection)<th>Seleccionar</th>@endif<th>Trabajador</th><th>Apodo</th><th>Cuadrilla actual</th><th>Puesto</th><th>Obra</th><th>Origen</th><th>Expediente</th>@can('hr_amounts.view')<th>Sueldo acordado</th>@endcan<th>Estatus</th><th class="text-end">Acciones</th></tr></thead>
            <tbody>
            @forelse($workers as $worker)
                @php($badge = ['pre_registered' => ['Pre-registro', 'bg-warning-subtle text-warning'], 'active' => ['Activo', 'bg-success-subtle text-success'], 'terminated' => ['Baja', 'bg-danger-subtle text-danger']][$worker->status] ?? ['Sin definir', 'bg-secondary-subtle text-secondary'])
                @php($currentGroup = $worker->groups->first())
                @php($currentProjectWork = $worker->currentAssignment?->projectWork)
                <tr>
                    @if($show_worker_selection)
                        <td>
                            @if($currentProjectWork)
                                @php($canSelectForRelease = in_array($currentProjectWork->id, $release_work_ids, true) && ! $worker->currentAssignment->pendingReleaseRequest)
                                <input class="form-check-input worker-selection" type="checkbox" value="{{ $worker->id }}" data-work-id="{{ $currentProjectWork->id }}" data-group-id="{{ $currentGroup?->id }}" data-can-release="{{ $canSelectForRelease ? '1' : '0' }}" aria-label="Seleccionar {{ $worker->first_name }} {{ $worker->last_name }}" @checked(in_array($worker->id, (array) old('worker_ids', [])))>
                            @endif
                        </td>
                    @endif
                    <td>
                        <div class="d-flex align-items-center gap-2">
                            <div class="avatar-sm bg-primary-subtle text-primary rounded-circle d-flex align-items-center justify-content-center flex-shrink-0 overflow-hidden">
                                @if($worker->profile_photo_path)
                                    <img src="{{ route('human_resources.workers.profile-photo', $worker) }}" alt="Fotografía de {{ $worker->first_name }} {{ $worker->last_name }}" class="w-100 h-100" style="object-fit: cover;">
                                @else
                                    <span class="fw-semibold">{{ strtoupper(substr($worker->first_name, 0, 1)) }}{{ strtoupper(substr($worker->last_name, 0, 1)) }}</span>
                                @endif
                            </div>
                            <div><a class="text-dark fw-medium" href="{{ route('human_resources.workers.show', $worker) }}">{{ $worker->last_name }}, {{ $worker->first_name }}</a><div class="text-muted fs-12">NSS: {{ $worker->nss }} · CURP: {{ $worker->curp ?: '—' }}</div></div>
                        </div>
                    </td>
                    <td>{{ $worker->nickname ?: '—' }}</td>
                    <td>@if($currentGroup)<span class="fw-medium">{{ $currentGroup->name }}</span>@else<span class="text-muted">Sin cuadrilla</span>@endif</td>
                    <td>{{ $worker->positionCategory?->name ?: '—' }}</td>
                    <td>{{ $currentProjectWork?->name ?: 'Sin asignar' }}</td>
                    <td>
                        @if($worker->field_registered_at)
                            <span class="fw-medium">Alta en Obra</span>
                            <div class="text-muted fs-12">{{ $worker->fieldProjectWork?->name ?: 'Obra no disponible' }} · {{ $worker->fieldRegisteredBy?->name ?: '—' }}</div>
                            <div class="text-muted fs-12">{{ $worker->field_registered_at->format('d/m/Y') }} · primer día {{ $worker->field_start_date?->format('d/m/Y') ?: '—' }}</div>
                        @else
                            <span class="text-muted">Alta por RH</span>
                        @endif
                    </td>
                    <td>
                        @if($worker->file_incomplete)
                            <span class="badge bg-warning-subtle text-warning">Incompleto</span>
                        @else
                            <span class="text-muted">Completo</span>
                        @endif
                    </td>
                    @can('hr_amounts.view')
                        <td>{{ $worker->agreed_weekly_salary !== null ? '$'.number_format((float) $worker->agreed_weekly_salary, 2) : '—' }}</td>
                    @endcan
                    <td>
                        <span class="badge {{ $badge[1] }}">{{ $badge[0] }}</span>
                        @if($section !== 'terminated' && $worker->currentAssignment?->pendingReleaseRequest)
                            <span class="badge bg-warning-subtle text-warning py-1 px-2 fs-12">Salida en RH</span>
                        @endif
                    </td>
                    <td class="text-end">
                        <a href="{{ route('human_resources.workers.show', $worker) }}" class="btn btn-light btn-sm" title="Ver trabajador"><i class="ri-eye-line"></i></a>
                        @can('hr_workers.update')<a href="{{ route('human_resources.workers.edit', $worker) }}" class="btn btn-light btn-sm" title="Editar"><i class="ri-edit-line"></i></a>@endcan
                        @can('hr_workers.cancel')
                        <form method="POST" action="{{ route('human_resources.workers.destroy', $worker) }}" class="d-inline" onsubmit="return confirm('¿Eliminar este trabajador?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-soft-danger btn-sm" title="Eliminar trabajador"><i class="ri-delete-bin-line align-middle fs-18"></i></button>
                        </form>
                        @endcan
                    </td>
                </tr>
            @empty
                <tr><td colspan="{{ ($show_worker_selection ? 10 : 9) + (auth()->user()->can('hr_amounts.view') ? 1 : 0) }}" class="text-center text-muted py-4">No hay trabajadores registrados.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if($workers->hasPages())<div class="card-footer d-flex justify-content-end">{{ $workers->links('pagination::bootstrap-5') }}</div>@endif
</div>

@if($show_release_selection)
    @include('human_resources.release-requests._create-modal')
@endif
@if($show_my_worker_selection)
    @include('human_resources.workers._bulk-actions', [
        'vacationProjectWorks' => $vacationProjectWorks,
        'restProjectWorks' => $restProjectWorks,
    ])
@endif

@can('hr_workers.create')
<div class="modal fade" id="createWorkerModal" tabindex="-1" aria-labelledby="createWorkerModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <form method="POST" enctype="multipart/form-data" action="{{ route('human_resources.workers.store') }}" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title" id="createWorkerModalLabel">Nuevo trabajador</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                @include('human_resources.workers._form')
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary">Guardar trabajador</button>
            </div>
        </form>
    </div>
</div>
@endcan

@can('hr_workers.create')
<div class="modal fade" id="importPayrollModal" tabindex="-1" aria-labelledby="importPayrollModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <form method="POST" enctype="multipart/form-data" action="{{ route('human_resources.workers.import-payroll') }}">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title" id="importPayrollModalLabel">Importar trabajadores</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted fs-13 mb-3">El archivo debe incluir una fila de encabezados con las siguientes columnas:</p>
                    <div class="table-responsive mb-3">
                        <table class="table table-bordered table-sm fs-12 mb-0">
                            <thead class="bg-light-subtle">
                                <tr><th>Columna</th><th>Destino</th><th>Condición</th></tr>
                            </thead>
                            <tbody>
                                <tr><td><code>LUGAR</code></td><td>Obra para vincular la cuadrilla</td><td class="text-muted">Opcional</td></tr>
                                <tr><td><code>No. CUENTA</code></td><td>Número de cuenta</td><td class="text-muted">Opcional</td></tr>
                                <tr><td><code>APELLDO PATERNO</code></td><td>Apellido paterno</td><td class="text-danger">Requerida</td></tr>
                                <tr><td><code>APELLINO MATERNO</code></td><td>Apellido materno</td><td class="text-muted">Opcional</td></tr>
                                <tr><td><code>NOMBRE</code></td><td>Nombre(s)</td><td class="text-danger">Requerida</td></tr>
                                <tr><td><code>APODO</code></td><td>Apodo</td><td class="text-muted">Opcional</td></tr>
                                <tr><td><code>CATEGORIA</code></td><td>Categoría del puesto</td><td class="text-muted">Opcional</td></tr>
                                <tr><td><code>SUELDO</code></td><td>Sueldo semanal</td><td class="text-danger">Requerida</td></tr>
                                <tr><td><code>No. DE SEGURO SOCIAL</code></td><td>No. de empleado (NSS)</td><td class="text-danger">Requerida</td></tr>
                                <tr><td><code>CURP</code></td><td>CURP</td><td class="text-muted">Opcional</td></tr>
                                <tr><td><code>CUADRILLA</code></td><td>Cuadrilla vinculada a la obra</td><td class="text-muted">Opcional</td></tr>
                                <tr><td><code>FECHA DE INGRESO</code></td><td>Fecha de ingreso</td><td class="text-muted">Opcional</td></tr>
                            </tbody>
                        </table>
                    </div>
                    <p class="text-muted fs-12 mb-3"><i class="ri-information-line me-1"></i>El NSS es el identificador único del trabajador. Si ya existe, se actualizará su información.</p>
                    <label class="form-label" for="payroll_file">Archivo CSV o Excel</label>
                    <input id="payroll_file" type="file" class="form-control" name="file" accept=".csv,.xls,.xlsx" required>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Importar</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endcan

@can('hr_terminations.create')
<div class="modal fade" id="importTerminationsModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog"><div class="modal-content"><form method="POST" enctype="multipart/form-data" action="{{ route('human_resources.workers.import-terminations') }}">@csrf<div class="modal-header"><h5 class="modal-title">Importar bajas</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><p class="text-muted mb-3">Solo se registran filas de descanso con un trabajador existente; los casos no identificados se omiten.</p><label class="form-label" for="terminations_file">Archivo CSV o Excel</label><input id="terminations_file" type="file" class="form-control" name="file" accept=".csv,.xls,.xlsx" required></div><div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button><button type="submit" class="btn btn-primary">Importar</button></div></form></div></div></div>
@endcan
@endsection