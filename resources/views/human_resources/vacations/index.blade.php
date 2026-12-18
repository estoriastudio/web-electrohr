@extends('layouts.app')

@section('page_title', 'Vacaciones')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Inicio</a></li>
    <li class="breadcrumb-item active">Vacaciones</li>
@endsection

@section('content')
@include('human_resources.partials.flash')

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h4 class="mb-1">Vacaciones</h4>
        <span class="text-muted">Resumen operativo al {{ $today->format('d/m/Y') }}</span>
    </div>
    <div class="d-flex gap-2">
        <a class="btn btn-outline-primary" href="{{ route('human_resources.workers.index') }}"><i class="ri-team-line me-1"></i>Ver trabajadores</a>
        @if(auth()->user()->can('hr_vacations.create') && auth()->user()->hasFullAccessScope('hr_vacations', 'create'))
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createVacationModal">Nueva solicitud</button>
        @endif
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-sm-6 col-xl">
        <div class="card h-100"><div class="card-body"><span class="text-muted fs-12">Por aprobar</span><h3 class="mb-0 mt-1 text-warning">{{ $summary['requested'] }}</h3></div></div>
    </div>
    <div class="col-sm-6 col-xl">
        <div class="card h-100"><div class="card-body"><span class="text-muted fs-12">Programadas</span><h3 class="mb-0 mt-1 text-success">{{ $summary['approved'] }}</h3></div></div>
    </div>
    <div class="col-sm-6 col-xl">
        <div class="card h-100"><div class="card-body"><span class="text-muted fs-12">Tomadas</span><h3 class="mb-0 mt-1 text-primary">{{ $summary['taken'] }}</h3></div></div>
    </div>
    <div class="col-sm-6 col-xl">
        <div class="card h-100"><div class="card-body"><span class="text-muted fs-12">Canceladas</span><h3 class="mb-0 mt-1 text-secondary">{{ $summary['cancelled'] }}</h3></div></div>
    </div>
    <div class="col-sm-6 col-xl">
        <div class="card h-100"><div class="card-body"><span class="text-muted fs-12">Fuera hoy</span><h3 class="mb-0 mt-1 text-danger">{{ $summary['away_today'] }}</h3><span class="text-muted fs-12">Vacaciones aprobadas vigentes</span></div></div>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center border-bottom">
        <div>
            <h5 class="card-title mb-0">Próximos periodos</h5>
            <span class="text-muted fs-12">Solicitudes pendientes y vacaciones aprobadas.</span>
        </div>
        <span class="badge bg-light text-dark border">{{ $upcomingVacations->count() }}</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="bg-light-subtle"><tr><th>Trabajador</th><th>Obra</th><th>Periodo</th><th>Días</th><th>Solicitó</th><th>Estatus</th><th class="text-end">Perfil</th></tr></thead>
            <tbody>
                @forelse($upcomingVacations as $vacation)
                    <tr>
                        <td class="fw-medium">{{ $vacation->worker->first_name }} {{ $vacation->worker->last_name }}</td>
                        <td>{{ $vacation->worker->currentAssignment?->projectWork?->name ?: 'Sin asignación actual' }}</td>
                        <td>{{ $vacation->start_date->format('d/m/Y') }} - {{ $vacation->end_date->format('d/m/Y') }}</td>
                        <td>{{ $vacation->total_days }}</td>
                        <td>{{ $vacation->requestedBy?->name ?: 'Sin registro' }}</td>
                        <td><span class="badge {{ $vacation->status === 'requested' ? 'bg-warning-subtle text-warning' : 'bg-success-subtle text-success' }}">{{ $vacation->statusLabel() }}</span></td>
                        <td class="text-end"><a class="btn btn-light btn-sm" href="{{ route('human_resources.workers.show', $vacation->worker) }}" title="Ver perfil"><i class="ri-eye-line"></i></a></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted py-4">No hay vacaciones próximas o pendientes.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@if(auth()->user()->can('hr_vacations.create') && auth()->user()->hasFullAccessScope('hr_vacations', 'create'))
    <div class="modal fade" id="createVacationModal" tabindex="-1" aria-labelledby="createVacationModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <form class="modal-content" method="POST" action="{{ route('human_resources.worker-vacations.store') }}" data-confirm-title="Solicitar vacaciones" data-confirm="La solicitud de vacaciones se enviará a RRHH para su autorización." data-confirm-ok="Enviar a RRHH">
                @csrf
                <div class="modal-header"><h2 class="modal-title fs-5" id="createVacationModalLabel">Nueva solicitud de vacaciones</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
                <div class="modal-body">@include('human_resources.vacations._form')</div>
                <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button><button type="submit" class="btn btn-primary">Registrar solicitud</button></div>
            </form>
        </div>
    </div>
    @if(old('worker_id'))
        @push('scripts')
            <script>document.addEventListener('DOMContentLoaded', () => bootstrap.Modal.getOrCreateInstance(document.getElementById('createVacationModal')).show());</script>
        @endpush
    @endif
@endif
@endsection
