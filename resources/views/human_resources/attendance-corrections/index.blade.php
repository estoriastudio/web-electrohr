@extends('layouts.app')

@section('page_title', 'Mis correcciones de asistencia')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Inicio</a></li>
    <li class="breadcrumb-item active">Correcciones de asistencia</li>
@endsection

@section('content')
    @include('human_resources.partials.flash')

    <div class="card">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2 border-bottom">
            <div>
                <h1 class="card-title mb-0">Mis correcciones de asistencia</h1>
                <span class="text-muted fs-12">Solicitudes enviadas a RH y su resolución.</span>
            </div>
            @can('hr_attendances.view')
                <a class="btn btn-primary btn-sm" href="{{ route('human_resources.daily-attendance.index') }}">Abrir Asistencias</a>
            @endcan
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table align-middle text-nowrap table-hover table-centered mb-0">
                    <thead class="bg-light-subtle">
                        <tr>
                            <th>Trabajador</th>
                            <th>Proyecto / Obra</th>
                            <th>Tipo y fechas</th>
                            <th>Incidencia</th>
                            <th>Motivo</th>
                            <th>Estatus</th>
                            <th>Resolución</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($corrections as $correction)
                            <tr>
                                <td>{{ $correction->worker->first_name }} {{ $correction->worker->last_name }}</td>
                                <td>{{ $correction->projectWork->project?->name }} / {{ $correction->projectWork->name }}</td>
                                <td>
                                    {{ $correction->type === 'change' ? 'Cambiar captura' : 'Retroactiva' }}
                                    <div class="small text-muted">
                                        @foreach($correction->dates ?? [] as $date)
                                            {{ \Carbon\Carbon::parse($date)->format('d/m/Y') }}{{ !$loop->last ? ', ' : '' }}
                                        @endforeach
                                    </div>
                                </td>
                                <td>
                                    {{ \App\Models\WorkerAttendance::INCIDENTS[$correction->current_incident]['label'] ?? 'Sin captura' }}
                                    → {{ \App\Models\WorkerAttendance::INCIDENTS[$correction->new_incident]['label'] ?? $correction->new_incident }}
                                </td>
                                <td class="text-wrap">{{ $correction->reason }}</td>
                                <td>
                                    <span class="badge {{ ['pending' => 'bg-warning-subtle text-warning', 'approved' => 'bg-success-subtle text-success', 'rejected' => 'bg-danger-subtle text-danger'][$correction->status] }}">
                                        {{ $correction->statusLabel() }}
                                    </span>
                                </td>
                                <td class="text-wrap">
                                    @if($correction->resolvedBy)
                                        {{ $correction->resolution }}
                                        <div class="text-muted fs-12">{{ $correction->resolvedBy->name }} · {{ $correction->resolved_at->format('d/m/Y H:i') }}</div>
                                    @else
                                        —
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center text-muted py-4">Aún no tienes solicitudes de corrección.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if($corrections->hasPages())
            <div class="card-footer border-top d-flex justify-content-end">{{ $corrections->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
@endsection
