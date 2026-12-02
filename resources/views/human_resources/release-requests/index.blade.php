@extends('layouts.app')

@section('page_title', 'Salidas de Obra')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Inicio</a></li>
    <li class="breadcrumb-item active">Salidas de Obra</li>
@endsection

@section('content')
    @include('human_resources.partials.flash')
    @if($result_summary)
        <div class="alert {{ $has_rejections ? 'alert-warning' : 'alert-info' }}" role="status">{{ $result_summary }}</div>
    @endif
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center border-bottom">
            <h4 class="card-title mb-0">Mis avisos de salida</h4>
            <a class="btn btn-light btn-sm" href="{{ route('human_resources.workers.index') }}">Ver trabajadores</a>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table align-middle text-nowrap table-hover table-centered mb-0">
                    <thead class="bg-light-subtle">
                        <tr><th>Trabajador</th><th>Proyecto / Obra</th><th>Último día</th><th>Motivo</th><th>Estatus</th><th>Resolución</th></tr>
                    </thead>
                    <tbody>
                        @forelse($releases as $release)
                            <tr>
                                <td>{{ $release->worker->first_name }} {{ $release->worker->last_name }}</td>
                                <td>{{ $release->projectWork->project?->name }} / {{ $release->projectWork->name }}</td>
                                <td>{{ $release->last_day->format('d/m/Y') }}</td>
                                <td>{{ \App\Models\WorkerReleaseRequest::REASONS[$release->reason] }}</td>
                                <td>{{ $release->statusLabel() }}</td>
                                <td class="text-wrap">{{ $release->resolution ?: '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted py-4">No has enviado avisos de salida.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if($releases->hasPages())
            <div class="card-footer border-top d-flex justify-content-end">{{ $releases->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
@endsection
