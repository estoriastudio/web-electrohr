@extends('layouts.app')

@section('page_title', 'Incongruencias')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Inicio</a></li>
    <li class="breadcrumb-item active">Incongruencias</li>
@endsection

@section('content')
@include('human_resources.partials.flash')

<div class="page-title-box d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div>
        <h4 class="mb-0 fw-semibold">Incongruencias</h4>
        <p class="text-muted mb-0">Revisa los casos que requieren una acción de RH.</p>
    </div>
    <a class="btn btn-primary" href="{{ route('human_resources.controls.weekly') }}">
        <i class="ri-calendar-check-line me-1"></i>Controles semanales
    </a>
</div>

<div class="alert alert-info mb-3">{{ $dailySummary }}</div>
@if($weeklyNotice)
    <div class="alert alert-warning">{{ $weeklyNotice }}</div>
@endif

<div class="card">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label for="type" class="form-label">Tipo</label>
                <select id="type" name="type" class="form-select">
                    <option value="">Todos</option>
                    <option value="unassigned" @selected($type === 'unassigned')>Activo sin asignación</option>
                    <option value="multiple_requests" @selected($type === 'multiple_requests')>Solicitado por más de una Obra</option>
                    <option value="pending_correction" @selected($type === 'pending_correction')>Corrección pendiente</option>
                </select>
            </div>
            <div class="col-md-6">
                <label for="q" class="form-label">Buscar por persona</label>
                <input id="q" name="q" type="search" value="{{ $search }}" class="form-control" placeholder="Nombre o apellido">
            </div>
            <div class="col-md-2 d-grid">
                <button class="btn btn-primary" type="submit">Filtrar</button>
            </div>
        </form>
        <div class="text-muted fs-12 mt-3">{{ $totalCount }} incongruencia(s) encontradas.</div>
    </div>
</div>

@if($type === '' || $type === 'unassigned')
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center border-bottom">
        <h4 class="card-title mb-0">Activo sin asignación <span class="badge bg-warning-subtle text-warning ms-1">{{ $unassigned->total() }}</span></h4>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table align-middle text-nowrap table-hover table-centered mb-0">
                <thead class="bg-light-subtle"><tr><th>Persona</th><th>Mensaje</th><th class="text-end">Acción</th></tr></thead>
                <tbody>
                    @forelse($unassigned as $row)
                        <tr>
                            <td><a class="text-dark fw-medium" href="{{ route('human_resources.workers.show', $row['worker']) }}">{{ $row['worker']->first_name }} {{ $row['worker']->last_name }}</a></td>
                            <td>{{ $row['detail'] }}</td>
                            <td class="text-end"><a class="btn btn-light btn-sm" href="{{ $row['action_url'] }}">{{ $row['action_label'] }}</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="text-center text-muted py-4">No hay personas activas sin asignación.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-3">{{ $unassigned->links() }}</div>
    </div>
</div>
@endif

@if($type === '' || $type === 'multiple_requests')
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center border-bottom">
        <h4 class="card-title mb-0">Solicitado por más de una Obra <span class="badge bg-warning-subtle text-warning ms-1">{{ $multipleRequests->total() }}</span></h4>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table align-middle text-nowrap table-hover table-centered mb-0">
                <thead class="bg-light-subtle"><tr><th>Persona</th><th>Mensaje</th><th class="text-end">Acción</th></tr></thead>
                <tbody>
                    @forelse($multipleRequests as $row)
                        <tr>
                            <td><a class="text-dark fw-medium" href="{{ route('human_resources.workers.show', $row['worker']) }}">{{ $row['worker']->first_name }} {{ $row['worker']->last_name }}</a></td>
                            <td>{{ $row['detail'] }}</td>
                            <td class="text-end"><a class="btn btn-light btn-sm" href="{{ $row['action_url'] }}">{{ $row['action_label'] }}</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="text-center text-muted py-4">No hay solicitudes en conflicto.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-3">{{ $multipleRequests->links() }}</div>
    </div>
</div>
@endif

@if($type === '' || $type === 'pending_correction')
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center border-bottom">
        <h4 class="card-title mb-0">Corrección pendiente <span class="badge bg-warning-subtle text-warning ms-1">{{ $pendingCorrections->total() }}</span></h4>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table align-middle text-nowrap table-hover table-centered mb-0">
                <thead class="bg-light-subtle"><tr><th>Persona</th><th>Mensaje</th><th class="text-end">Acción</th></tr></thead>
                <tbody>
                    @forelse($pendingCorrections as $row)
                        <tr>
                            <td><a class="text-dark fw-medium" href="{{ route('human_resources.workers.show', $row['worker']) }}">{{ $row['worker']->first_name }} {{ $row['worker']->last_name }}</a></td>
                            <td>{{ $row['detail'] }}</td>
                            <td class="text-end"><a class="btn btn-light btn-sm" href="{{ $row['action_url'] }}">{{ $row['action_label'] }}</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="text-center text-muted py-4">No hay correcciones pendientes.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-3">{{ $pendingCorrections->links() }}</div>
    </div>
</div>
@endif
@endsection
