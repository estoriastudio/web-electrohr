@extends('layouts.app')

@section('page_title', 'Detalle de solicitud de personal')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Inicio</a></li>
    <li class="breadcrumb-item"><a href="{{ route('human_resources.staff-requests.index') }}">Solicitud de personal</a></li>
    <li class="breadcrumb-item active">Solicitud #{{ $staffRequest->id }}</li>
@endsection

@section('content')
    @include('human_resources.partials.flash')

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center border-bottom">
            <div>
                <h4 class="card-title mb-0">Solicitud #{{ $staffRequest->id }}</h4>
                <span class="text-muted fs-12">{{ $staffRequest->projectWork->project?->name }} / {{ $staffRequest->projectWork->name }}</span>
            </div>
            <span class="badge {{ ['draft' => 'bg-secondary-subtle text-secondary', 'sent' => 'bg-warning-subtle text-warning', 'closed' => 'bg-success-subtle text-success'][$staffRequest->status] }} py-1 px-2 fs-12">
                {{ ['draft' => 'Borrador', 'sent' => 'Enviada a RH', 'closed' => 'Cerrada'][$staffRequest->status] }}
            </span>
        </div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-3"><span class="text-muted">Solicitó</span><div>{{ $staffRequest->requestedBy->name }}</div></div>
                <div class="col-md-3"><span class="text-muted">Enviada</span><div>{{ $staffRequest->sent_at?->format('d/m/Y H:i') ?: '—' }}</div></div>
                <div class="col-md-3"><span class="text-muted">A partir de</span><div>{{ $staffRequest->start_date?->format('d/m/Y') ?: '—' }}</div></div>
                <div class="col-md-3"><span class="text-muted">Personas</span><div>{{ $staffRequest->lines->count() }}</div></div>
            </div>
        </div>
        @can('hr_staff_requests.authorize')
            @if($staffRequest->status === 'sent')
                <div class="card-body border-top">
                    <div class="d-flex flex-wrap gap-2">
                        <form method="POST" action="{{ route('human_resources.staff-requests.approve', $staffRequest) }}">
                            @csrf
                            <button type="submit" class="btn btn-success"><i class="ri-checkbox-circle-line me-1"></i>Visto bueno</button>
                        </form>
                        <button class="btn btn-outline-danger" type="button" data-bs-toggle="collapse" data-bs-target="#rejectRequest">
                            Rechazar solicitud completa…
                        </button>
                    </div>
                    <form id="rejectRequest" class="collapse mt-3" method="POST" action="{{ route('human_resources.staff-requests.reject', $staffRequest) }}">
                        @csrf
                        <label class="form-label" for="request_resolution">Motivo del rechazo</label>
                        <textarea id="request_resolution" name="resolution" rows="2" maxlength="500" required class="form-control @error('resolution') is-invalid @enderror">{{ old('resolution') }}</textarea>
                        @error('resolution')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <button type="submit" class="btn btn-danger btn-sm mt-2">Rechazar personas pendientes</button>
                    </form>
                </div>
            @endif
        @endcan
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table align-middle text-nowrap table-hover table-centered mb-0">
                    <thead class="bg-light-subtle">
                        <tr><th>Trabajador</th><th>Cuadrilla al solicitar</th><th>Estado</th><th>Fecha efectiva</th><th>Resolución</th><th>Acciones</th></tr>
                    </thead>
                    <tbody>
                        @forelse($staffRequest->lines as $line)
                            @php($lineStatus = ['pending' => ['Pendiente', 'bg-warning-subtle text-warning'], 'approved' => ['Aprobada', 'bg-success-subtle text-success'], 'rejected' => ['Rechazada', 'bg-danger-subtle text-danger'], 'withdrawn' => ['Retirada', 'bg-secondary-subtle text-secondary']][$line->status])
                            <tr>
                                <td>
                                    <a class="text-dark fw-medium" href="{{ route('human_resources.workers.show', $line->worker) }}">{{ $line->worker->last_name }}, {{ $line->worker->first_name }}</a>
                                    @if($line->worker->nickname)<div class="text-muted fs-12">{{ $line->worker->nickname }}</div>@endif
                                </td>
                                <td>{{ $line->workerGroup?->name ?: '—' }}</td>
                                <td><span class="badge {{ $lineStatus[1] }} py-1 px-2 fs-12">{{ $lineStatus[0] }}</span></td>
                                <td>{{ $line->effective_date?->format('d/m/Y') ?: '—' }}</td>
                                <td class="text-wrap">{{ $line->resolution ?: '—' }}</td>
                                <td>
                                    @if($line->status === 'pending' && $staffRequest->status === 'sent')
                                        @can('hr_staff_requests.authorize')
                                            <form method="POST" action="{{ route('human_resources.staff-requests.lines.reject', $line) }}" class="d-flex gap-2">
                                                @csrf
                                                <input type="text" name="resolution" maxlength="500" required class="form-control form-control-sm @error('resolution') is-invalid @enderror" placeholder="Motivo">
                                                <button type="submit" class="btn btn-soft-danger btn-sm">Rechazar</button>
                                            </form>
                                        @elseif($staffRequest->requested_by_user_id === auth()->id() && auth()->user()->can('hr_staff_requests.create'))
                                            <form method="POST" action="{{ route('human_resources.staff-requests.lines.withdraw', $line) }}">
                                                @csrf
                                                <button type="submit" class="btn btn-soft-danger btn-sm" onclick="return confirm('¿Retirar a esta persona de la solicitud?')">Retirar</button>
                                            </form>
                                        @endif
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted py-4">La solicitud no tiene personas.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
