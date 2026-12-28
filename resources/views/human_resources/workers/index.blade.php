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
@php($canSeeAmounts = auth()->user()->can('hr_amounts.view'))
@php($filterQuery = array_filter(['search' => $search ?: null, 'project_work_id' => $projectWorkId ?: null, 'registration_origin' => $registrationOrigin ?: null, 'file_incomplete' => $fileIncomplete !== '' ? $fileIncomplete : null], fn ($value) => $value !== null))
@php($hasFilters = $filterQuery !== [])
@php($columns = 4 + (int) $show_worker_selection + (int) $canSeeAmounts + 1)

@include('human_resources.workers._work-distribution')

@unless($isMyWorkers)
    <ul class="nav nav-tabs mb-3" aria-label="Bandejas de trabajadores">
        @foreach(['active' => ['Activos', 'ri-user-follow-line', 'success'], 'pre_registered' => ['Pre-registro', 'ri-user-add-line', 'warning'], 'terminated' => ['Bajas', 'ri-user-unfollow-line', 'danger']] as $key => [$label, $icon, $color])
            <li class="nav-item">
                <a href="{{ route('human_resources.workers.index', ['section' => $key] + $filterQuery) }}" class="nav-link {{ $section === $key ? 'active' : '' }}" @if($section === $key) aria-current="page" @endif>
                    <i class="{{ $icon }} me-1"></i>{{ $label }}
                    <span class="badge rounded-pill bg-{{ $color }}-subtle text-{{ $color }} ms-1">{{ $workerStats[$key] }}</span>
                </a>
            </li>
        @endforeach
    </ul>
@endunless

<div class="card">
    <div class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center border-bottom">
        <div>
            <h4 class="card-title mb-0">{{ $isMyWorkers ? 'Mis trabajadores' : 'Listado de trabajadores' }}</h4>
            <span class="text-muted fs-12">
                @if($isMyWorkers)
                    {{ $workers->total() }} persona(s) con asignación vigente en tus Obras
                @else
                    {{ $workers->total() }} en esta bandeja · {{ $workerStats['total'] }} en la base
                @endif
            </span>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @can('hr_worker_groups.view')
                <a href="{{ route('human_resources.worker-groups.index') }}" class="btn btn-outline-secondary btn-sm"><i class="ri-team-line me-1"></i>Cuadrillas</a>
            @endcan
            <div class="dropdown">
                <button type="button" class="btn btn-outline-secondary btn-sm dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">Importar y exportar</button>
                <ul class="dropdown-menu dropdown-menu-end">
                    @can('hr_workers.create')
                        <li><button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#importPayrollModal"><i class="ri-upload-2-line me-2"></i>Importar trabajadores…</button></li>
                    @endcan
                    @if($canExport)
                        <li><a class="dropdown-item" href="{{ route('human_resources.workers.export') }}"><i class="ri-download-2-line me-2"></i>Exportar toda la base</a></li>
                    @endif
                    @if($canExport || auth()->user()->can('hr_workers.create'))
                        <li><hr class="dropdown-divider"></li>
                    @endif
                    <li><h6 class="dropdown-header">DC3 de la lista filtrada</h6></li>
                    <li><a class="dropdown-item" href="{{ route('human_resources.workers.dc3-export.pdf', $exportFilters) }}"><i class="ri-file-pdf-2-line me-2"></i>Descargar PDF</a></li>
                    <li><a class="dropdown-item" href="{{ route('human_resources.workers.dc3-export.csv', $exportFilters) }}"><i class="ri-file-excel-2-line me-2"></i>Descargar CSV</a></li>
                </ul>
            </div>
            <!--<button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#importTerminationsModal"><i class="ri-user-unfollow-line me-1"></i> Importar bajas</button>-->
            @can('hr_workers.create')
                <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#createWorkerModal"><i class="ri-user-add-line me-1"></i>Nuevo trabajador</button>
            @endcan
        </div>
    </div>

    <div class="card-body border-bottom py-3">
        <form method="GET" class="row g-2 align-items-center">
            <input type="hidden" name="section" value="{{ $section }}">
            <div class="col-lg">
                <input name="search" type="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Nombre, apodo, NSS, CURP, puesto o cuadrilla" aria-label="Buscar trabajador" autocomplete="off">
            </div>
            <div class="col-md-4 col-lg-3">
                <select name="project_work_id" class="form-select form-select-sm" aria-label="Obra" onchange="this.form.requestSubmit()">
                    <option value="">Todas las obras</option>
                    @unless($isMyWorkers)
                        <option value="none" @selected($projectWorkId === 'none')>Sin obra asignada</option>
                    @endunless
                    @foreach($projectWorks as $projectWork)
                        <option value="{{ $projectWork->id }}" @selected((string) $projectWorkId === (string) $projectWork->id)>{{ $projectWork->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4 col-lg-auto">
                <select name="registration_origin" class="form-select form-select-sm" aria-label="Origen del alta" onchange="this.form.requestSubmit()">
                    <option value="">Cualquier origen</option>
                    <option value="field" @selected($registrationOrigin === 'field')>Alta en Obra</option>
                    <option value="rh" @selected($registrationOrigin === 'rh')>Alta por RH</option>
                </select>
            </div>
            <div class="col-md-4 col-lg-auto">
                <select name="file_incomplete" class="form-select form-select-sm" aria-label="Expediente" onchange="this.form.requestSubmit()">
                    <option value="">Expediente: todos</option>
                    <option value="1" @selected($fileIncomplete === '1')>Incompleto</option>
                    <option value="0" @selected($fileIncomplete === '0')>Completo</option>
                </select>
            </div>
            <div class="col-auto">
                <button class="btn btn-soft-primary btn-sm" type="submit">Buscar</button>
                @if($hasFilters)
                    <a href="{{ route('human_resources.workers.index', ['section' => $section]) }}" class="btn btn-link btn-sm">Quitar filtros</a>
                @endif
            </div>
        </form>
    </div>

    @if($show_my_worker_selection && $selectableGroups->isNotEmpty())
        <div class="card-body border-bottom py-2 d-flex flex-wrap gap-2 align-items-center">
            <label class="form-label mb-0" for="selectWorkerGroup">Seleccionar cuadrilla</label>
            <select id="selectWorkerGroup" class="form-select form-select-sm w-auto">
                <option value="">Elige una cuadrilla de la lista visible</option>
                @foreach($selectableGroups as $group)
                    <option value="{{ $group->id }}">{{ $group->name }}@if($group->projectWork) · {{ $group->projectWork->name }}@endif</option>
                @endforeach
            </select>
            <button type="button" class="btn btn-outline-secondary btn-sm" id="selectWorkerGroupButton">Seleccionar</button>
        </div>
    @endif

    <div class="card-body p-0">
        <div class="table-responsive position-relative">
            <table class="table table-sm align-middle text-nowrap table-hover table-centered mb-0">
                <thead class="bg-light-subtle">
                    <tr>
                        @if($show_worker_selection)
                            <th class="pe-0"><input type="checkbox" class="form-check-input" data-select-all aria-label="Seleccionar toda la página"></th>
                        @endif
                        <th>Trabajador</th>
                        <th>Puesto y cuadrilla</th>
                        <th>Obra</th>
                        @if($canSeeAmounts)<th class="text-end">Sueldo semanal</th>@endif
                        <th>Por atender</th>
                        <th class="text-end"><span class="visually-hidden">Acciones</span></th>
                    </tr>
                </thead>
                <tbody>
                @forelse($workers as $worker)
                    @include('human_resources.workers._row')
                @empty
                    <tr>
                        <td colspan="{{ $columns }}" class="text-center text-muted py-4 text-wrap">
                            <i class="ri-inbox-line fs-24 d-block mb-1"></i>
                            {{ $hasFilters ? 'Nadie coincide con estos filtros. Quita alguno o busca por NSS.' : 'No hay trabajadores en esta bandeja.' }}
                        </td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    @if($workers->hasPages())<div class="card-footer d-flex justify-content-end">{{ $workers->links('pagination::bootstrap-5') }}</div>@endif
</div>

<div class="offcanvas offcanvas-end" tabindex="-1" id="workerPanel" aria-labelledby="workerPanelTitle">
    <div class="offcanvas-header border-bottom">
        <h5 class="offcanvas-title" id="workerPanelTitle">Datos del trabajador</h5>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Cerrar"></button>
    </div>
    <div class="offcanvas-body" id="workerPanelBody"></div>
</div>

@if($show_worker_selection)
    <x-human-resources.floating-selection-bar selector=".worker-selection">
        @if($show_release_selection)
            <button type="button" class="btn btn-warning btn-sm" data-bs-toggle="modal" data-bs-target="#createReleaseModal">Ya no está en mi Obra…</button>
        @endif
        @if($show_my_worker_selection)
            @can('hr_vacations.create')
                @if($vacationProjectWorks->isNotEmpty())
                    <button type="button" class="btn btn-primary btn-sm" id="bulkVacationButton" data-bs-toggle="modal" data-bs-target="#bulkWorkerVacationModal">Solicitar vacaciones (0)…</button>
                @endif
            @endcan
            @can('hr_rest_requests.create')
                @if($restProjectWorks->isNotEmpty())
                    <button type="button" class="btn btn-light btn-sm" id="bulkRestButton" data-bs-toggle="modal" data-bs-target="#bulkWorkerRestModal">Proponer descanso…</button>
                @endif
            @endcan
        @endif
    </x-human-resources.floating-selection-bar>
@endif

@push('styles')
    <style>
        /* El tema fuerza top/left y anima transform; se anula para que Popper posicione el menú fuera del scroll de la tabla. */
        .dropdown-menu.worker-row-menu.show {
            position: fixed;
            top: 0 !important;
            left: 0 !important;
            right: auto !important;
            bottom: auto !important;
            margin: 0 !important;
            animation: none !important;
        }
    </style>
@endpush

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            document.querySelectorAll('[data-row-menu]').forEach((toggle) => bootstrap.Dropdown.getOrCreateInstance(toggle, {
                popperConfig: (config) => ({
                    ...config,
                    strategy: 'fixed',
                    modifiers: [...config.modifiers, { name: 'computeStyles', options: { adaptive: false } }],
                }),
            }));

            const panel = document.getElementById('workerPanel');
            panel.addEventListener('show.bs.offcanvas', (event) => {
                const template = document.getElementById(event.relatedTarget?.dataset.workerDetail);
                if (template) document.getElementById('workerPanelBody').replaceChildren(template.content.cloneNode(true));
            });
        });
    </script>
@endpush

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