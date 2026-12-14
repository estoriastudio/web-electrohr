@extends('layouts.app')

@section('page_title', 'Vacaciones')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('human_resources.worker-vacations.index') }}">Vacaciones</a></li>
    <li class="breadcrumb-item active">Solicitud</li>
@endsection

@section('content')
@include('human_resources.partials.flash')

<div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between gap-2">
        <div>
            <h4 class="card-title mb-1">Vacaciones de {{ $workerVacation->worker->first_name }} {{ $workerVacation->worker->last_name }}</h4>
            <span class="badge {{ $workerVacation->status === 'requested' ? 'bg-warning-subtle text-warning' : ($workerVacation->status === 'rejected' ? 'bg-danger-subtle text-danger' : 'bg-success-subtle text-success') }}">{{ $workerVacation->statusLabel() }}</span>
        </div>
        <div class="d-flex gap-2">
            @if($workerVacation->status === 'requested')
                @can('hr_vacations.update')
                    <a class="btn btn-primary btn-sm" href="{{ route('human_resources.worker-vacations.edit', $workerVacation) }}">Editar</a>
                @endcan
                @can('hr_vacations.authorize')
                    <form method="POST" action="{{ route('human_resources.worker-vacations.approve', $workerVacation) }}">
                        @csrf
                        <button class="btn btn-success btn-sm" type="submit">Aprobar</button>
                    </form>
                @endcan
            @endif
            @if($workerVacation->status === 'approved' && $workerVacation->start_date->gt(today()))
                @can('hr_vacations.update')
                    <button class="btn btn-outline-danger btn-sm" type="button" data-bs-toggle="modal" data-bs-target="#cancelWorkerVacationModal">Cancelar…</button>
                @endcan
            @endif
        </div>
    </div>
    <div class="card-body">
        <dl class="row mb-0">
            <dt class="col-sm-3">Periodo</dt><dd class="col-sm-9">{{ $workerVacation->start_date->format('d/m/Y') }} al {{ $workerVacation->end_date->format('d/m/Y') }}</dd>
            <dt class="col-sm-3">Días</dt><dd class="col-sm-9">{{ $workerVacation->total_days }}</dd>
            <dt class="col-sm-3">Fecha de solicitud</dt><dd class="col-sm-9">{{ $workerVacation->request_date->format('d/m/Y') }}</dd>
            <dt class="col-sm-3">Solicitó</dt><dd class="col-sm-9">{{ $workerVacation->requestedBy?->name ?: 'Sin registro' }}</dd>
            <dt class="col-sm-3">Notas</dt><dd class="col-sm-9">{{ $workerVacation->notes ?: '—' }}</dd>
            <dt class="col-sm-3">Resolución</dt><dd class="col-sm-9">{{ $workerVacation->resolution ?: '—' }}</dd>
            <dt class="col-sm-3">Resolvió</dt><dd class="col-sm-9">{{ $workerVacation->resolvedBy?->name ?: '—' }} · {{ $workerVacation->resolved_at?->format('d/m/Y H:i') ?: '—' }}</dd>
        </dl>
    </div>
    <div class="card-footer d-flex justify-content-between">
        <a class="btn btn-light btn-sm" href="{{ route('human_resources.worker-vacations.index') }}">Volver a vacaciones</a>
        @can('hr_vacations.update')
            <form method="POST" action="{{ route('human_resources.worker-vacations.destroy', $workerVacation) }}" onsubmit="return confirm('¿Eliminar esta solicitud?')">
                @csrf
                @method('DELETE')
                <button class="btn btn-outline-danger btn-sm" type="submit">Eliminar solicitud</button>
            </form>
        @endcan
    </div>
</div>

@if($workerVacation->status === 'approved' && $workerVacation->start_date->gt(today()) && auth()->user()->can('hr_vacations.update'))
    <div class="modal fade" id="cancelWorkerVacationModal" tabindex="-1" aria-labelledby="cancelWorkerVacationModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" method="POST" action="{{ route('human_resources.worker-vacations.cancel', $workerVacation) }}">
                @csrf
                <div class="modal-header"><h2 class="modal-title fs-5" id="cancelWorkerVacationModalLabel">Cancelar vacaciones</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
                <div class="modal-body">
                    <p>{{ $workerVacation->start_date->format('d/m/Y') }} al {{ $workerVacation->end_date->format('d/m/Y') }}</p>
                    <label class="form-label" for="vacation-cancel-resolution">Motivo</label>
                    <textarea id="vacation-cancel-resolution" name="resolution" class="form-control" maxlength="500" required>{{ old('resolution') }}</textarea>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Volver</button><button type="submit" class="btn btn-danger">Cancelar vacaciones</button></div>
            </form>
        </div>
    </div>
    @if($errors->any())
        @push('scripts')
            <script>document.addEventListener('DOMContentLoaded', () => bootstrap.Modal.getOrCreateInstance(document.getElementById('cancelWorkerVacationModal')).show());</script>
        @endpush
    @endif
@endif
@endsection
