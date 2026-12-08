@extends('layouts.app')

@section('page_title', 'Mis propuestas de descanso')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Inicio</a></li>
    <li class="breadcrumb-item active">Mis propuestas de descanso</li>
@endsection

@section('content')
@include('human_resources.partials.flash')

<div class="card">
    <div class="card-header border-bottom">
        <h4 class="card-title mb-0">Mis propuestas de descanso</h4>
        <span class="text-muted fs-12">Seguimiento de las propuestas enviadas a Recursos Humanos.</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light"><tr><th>Persona</th><th>Proyecto / Obra</th><th>Días propuestos</th><th>Motivo</th><th>Último descanso</th><th>Estatus / resolución</th></tr></thead>
            <tbody>
                @forelse($requests as $rest)
                    @php($expired = $rest->status === 'pending' && $rests->approvableDates($rest) === [])
                    @php($lastRest = $last_rest[$rest->id])
                    <tr>
                        <td>{{ $rest->worker->first_name }} {{ $rest->worker->last_name }}</td>
                        <td>{{ $rest->projectWork->project?->name }} / {{ $rest->projectWork->name }}</td>
                        <td>@foreach($rest->dates ?? [] as $restDate)@if($restDate < today()->toDateString())<del class="text-muted">{{ \Carbon\Carbon::parse($restDate)->format('d/m/Y') }}</del>@else{{ \Carbon\Carbon::parse($restDate)->format('d/m/Y') }}@endif{{ !$loop->last ? ', ' : '' }}@endforeach</td>
                        <td>{{ $rest->reason ?: '—' }}</td>
                        <td>@if($lastRest['date']){{ $lastRest['date']->format('d/m/Y') }} · {{ $lastRest['work'] ?: 'Obra sin registro' }} · {{ $lastRest['days_worked'] }} días trabajados @else Sin descanso registrado · {{ $lastRest['days_worked'] }} días trabajados registrados @endif</td>
                        <td>
                            <span class="badge {{ $rest->status === 'approved' ? 'text-bg-success' : ($rest->status === 'rejected' ? 'text-bg-danger' : ($expired ? 'text-bg-secondary' : 'text-bg-warning')) }}">{{ $rests->statusLabel($rest) }}</span>
                            @if($rest->resolution)<div class="small text-muted mt-1">{{ $rest->resolution }}</div>@endif
                            @if($rest->resolvedBy)<div class="small text-muted">Resolvió {{ $rest->resolvedBy->name }} · {{ $rest->resolved_at?->format('d/m/Y H:i') }}</div>@endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-4">Aún no has propuesto descansos.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($requests->hasPages())<div class="card-footer border-top">{{ $requests->links('pagination::bootstrap-5') }}</div>@endif
</div>

@if(old('return_to_worker'))
    <script>
        document.addEventListener('DOMContentLoaded', () => bootstrap.Modal.getOrCreateInstance(document.getElementById('createRestRequestModal')).show());
    </script>
@endif
@endsection
