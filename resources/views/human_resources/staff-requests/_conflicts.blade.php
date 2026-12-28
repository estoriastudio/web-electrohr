<div class="card-body border-bottom py-2">
    <form method="GET" class="d-flex gap-2" role="search">
        <input type="hidden" name="tab" value="conflicts">
        <input name="search" type="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Persona, Obra o solicitante" aria-label="Buscar conflictos">
        <button class="btn btn-soft-primary btn-sm" type="submit">Buscar</button>
    </form>
</div>
<ul class="list-group list-group-flush">
    @forelse($conflictWorkers as $lines)
        @php($worker = $lines->first()->worker)
        @php($current = $worker->currentAssignment?->projectWork)
        @php($panelId = 'conflict-'.$worker->id)
        <li class="list-group-item py-2">
            <div class="row g-2 align-items-center">
                <div class="col-lg-3">
                    <a class="text-dark fw-medium" href="{{ route('human_resources.workers.show', $worker) }}">{{ $worker->first_name }} {{ $worker->last_name }}</a>
                    @if($worker->nickname)<div class="text-muted fs-12">“{{ $worker->nickname }}”</div>@endif
                </div>
                <div class="col-lg-5 text-muted fs-13">
                    <div>{{ $current ? 'Está en' : 'Sin asignación vigente' }} <span class="text-dark">{{ $current?->name }}</span></div>
                    @foreach($lines as $requestLine)
                        <div>
                            <i class="ri-arrow-right-line me-1"></i>Lo pide <span class="text-dark">{{ $requestLine->staffRequest->projectWork?->name }}</span>
                            · {{ $requestLine->staffRequest->requestedBy?->name ?: '—' }}@if($requestLine->staffRequest->start_date) · desde el {{ $requestLine->staffRequest->start_date->format('d/m/Y') }}@endif
                            · <a href="{{ route('human_resources.staff-requests.show', $requestLine->staffRequest) }}">#{{ $requestLine->staff_request_id }}</a>
                        </div>
                    @endforeach
                </div>
                <div class="col-lg-4 d-flex flex-wrap gap-1 justify-content-lg-end">
                    @include('human_resources.staff-requests._conflict-actions')
                </div>
            </div>
            @include('human_resources.staff-requests._conflict-other-work')
        </li>
    @empty
        <li class="list-group-item text-center text-muted py-5">
            <i class="ri-checkbox-circle-line fs-24 d-block mb-1 text-success"></i>
            {{ $search !== '' ? 'Nada coincide con la búsqueda.' : 'Al día: no hay conflictos entre Obras.' }}
        </li>
    @endforelse
</ul>
