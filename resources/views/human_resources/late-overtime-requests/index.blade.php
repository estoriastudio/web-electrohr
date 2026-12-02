@extends('layouts.app')

@section('page_title', 'HE fuera de plazo')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Inicio</a></li>
    <li class="breadcrumb-item">Recursos Humanos</li>
    <li class="breadcrumb-item active">HE fuera de plazo</li>
@endsection

@section('content')
    @include('human_resources.partials.flash')
    @if($result_summary)
        <div class="alert {{ $has_rejections ? 'alert-warning' : 'alert-info' }}" role="status">{{ $result_summary }}</div>
    @endif
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center border-bottom">
            <h4 class="card-title mb-0">Mis solicitudes de HE fuera de plazo</h4>
            @can('hr_attendances.view')
                <a class="btn btn-light btn-sm" href="{{ route('human_resources.daily-attendance.index') }}">Ir a Asistencias</a>
            @endcan
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table align-middle text-nowrap table-hover table-centered mb-0">
                    <thead class="bg-light-subtle">
                        <tr><th>Trabajador</th><th>Proyecto / Obra</th><th>Día</th><th>Horas</th><th>Motivo</th><th>Estatus</th><th>Resolución</th></tr>
                    </thead>
                    <tbody>
                        @forelse($requests as $late)
                            <tr>
                                <td>{{ $late->worker->first_name }} {{ $late->worker->last_name }}</td>
                                <td>{{ $late->projectWork->project?->name }} / {{ $late->projectWork->name }}</td>
                                <td>{{ $late->date->format('d/m/Y') }}</td>
                                <td>{{ (float) $late->hours }} h</td>
                                <td class="text-wrap">{{ $late->reason }}</td>
                                <td>
                                    <span class="badge {{ ['pending' => 'bg-warning-subtle text-warning', 'approved' => 'bg-success-subtle text-success', 'rejected' => 'bg-danger-subtle text-danger'][$late->status] }}">{{ $late->statusLabel() }}</span>
                                </td>
                                <td class="text-wrap">{{ $late->resolution ?: '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center text-muted py-4">No has solicitado HE fuera de plazo. Se piden desde Asistencias, en la fila de la persona.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if($requests->hasPages())
            <div class="card-footer border-top d-flex justify-content-end">{{ $requests->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
@endsection
