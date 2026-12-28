<div class="card-body border-bottom py-2">
    <form method="GET" class="d-flex gap-2" role="search">
        <input type="hidden" name="tab" value="pending">
        <input type="hidden" name="state" value="{{ $state }}">
        <input name="search" type="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Obra o solicitante" aria-label="Buscar solicitudes">
        <button class="btn btn-soft-primary btn-sm" type="submit">Buscar</button>
    </form>
</div>
<ul class="list-group list-group-flush">
    @forelse($pendingRequests as $staffRequest)
        <li class="list-group-item py-2">
            <div class="row g-2 align-items-center">
                <div class="col-lg-4">
                    <a class="text-dark fw-medium" href="{{ route('human_resources.staff-requests.show', $staffRequest) }}">{{ $staffRequest->projectWork->name }}</a>
                    <div class="text-muted fs-12">{{ $staffRequest->projectWork->project?->name }} · Pide {{ $staffRequest->requestedBy->name }}</div>
                </div>
                <div class="col-lg-4 text-muted fs-13">
                    @if($state === 'resolved')
                        {{ $staffRequest->approved_lines_count }} aprobada(s) · {{ $staffRequest->rejected_lines_count }} rechazada(s)
                    @else
                        <span class="text-dark">{{ $staffRequest->pending_lines_count }} persona(s)</span>
                        @if($staffRequest->conflict_lines_count)
                            <a href="{{ route('human_resources.worker-assignments.index', ['tab' => 'conflicts']) }}" class="badge bg-danger-subtle text-danger py-1 px-2 fs-12">{{ $staffRequest->conflict_lines_count }} en conflicto</a>
                        @endif
                    @endif
                    @if($staffRequest->start_date)<div class="fs-12">Desde el {{ $staffRequest->start_date->format('d/m/Y') }}</div>@endif
                </div>
                <div class="col-lg-4 d-flex flex-wrap gap-1 justify-content-lg-end">
                    @if($state === 'open')
                        @can('hr_staff_requests.authorize')
                            <form method="POST" action="{{ route('human_resources.staff-requests.approve', $staffRequest) }}">
                                @csrf
                                <button type="submit" class="btn btn-primary btn-sm">Visto bueno</button>
                            </form>
                            <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="collapse" data-bs-target="#reject-request-{{ $staffRequest->id }}" aria-expanded="false">Rechazar…</button>
                        @endcan
                    @endif
                    <a href="{{ route('human_resources.staff-requests.show', $staffRequest) }}" class="btn btn-light btn-sm">Ver solicitud</a>
                </div>
            </div>
            @if($state === 'open')
                @can('hr_staff_requests.authorize')
                    <div class="collapse" id="reject-request-{{ $staffRequest->id }}">
                        <form method="POST" action="{{ route('human_resources.staff-requests.reject', $staffRequest) }}" class="pt-2">
                            @csrf
                            <label class="form-label fs-12" for="reason-{{ $staffRequest->id }}">Motivo del rechazo</label>
                            <div class="input-group input-group-sm">
                                <input id="reason-{{ $staffRequest->id }}" name="resolution" class="form-control" maxlength="500" required>
                                <button type="submit" class="btn btn-danger">Rechazar solicitud</button>
                            </div>
                        </form>
                    </div>
                @endcan
            @endif
        </li>
    @empty
        <li class="list-group-item text-center text-muted py-5">
            <i class="ri-checkbox-circle-line fs-24 d-block mb-1 text-success"></i>
            {{ $search !== '' ? 'Nada coincide con la búsqueda.' : ($state === 'resolved' ? 'Todavía no hay solicitudes resueltas.' : 'Al día: no hay solicitudes por revisar.') }}
        </li>
    @endforelse
</ul>
@if($pendingRequests->hasPages())
    <div class="card-footer border-top d-flex justify-content-end">{{ $pendingRequests->links('pagination::bootstrap-5') }}</div>
@endif
