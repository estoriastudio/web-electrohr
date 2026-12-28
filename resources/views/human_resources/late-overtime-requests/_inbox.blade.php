@include('human_resources.worker-assignments._filters', ['filterProjects' => $projects, 'filterWorks' => $projectWorks])
@php($can_resolve = auth()->user()->can('hr_overtime.authorize'))
@php($can_select = $can_resolve && $state === 'open' && $late_requests->isNotEmpty())
@if($can_select)
    @include('human_resources.worker-assignments._select-all')
@endif
<ul class="list-group list-group-flush">
    @forelse($late_requests as $late)
        @php($person = $late->worker->first_name.' '.$late->worker->last_name)
        <li class="list-group-item py-2">
            <div class="row g-2 align-items-center">
                <div class="col-lg-4 d-flex align-items-center gap-2">
                    @if($can_select)
                        <input type="checkbox" class="form-check-input flex-shrink-0 mt-0" data-late-selection value="{{ $late->id }}" aria-label="Seleccionar solicitud de {{ $person }}">
                    @endif
                    <div>
                        <span class="text-dark fw-medium">{{ $person }}</span>
                        <div class="text-muted fs-12">{{ $late->projectWork->name }} · Pidió {{ $late->requestedBy->name }}</div>
                    </div>
                </div>
                <div class="col-lg-4 text-muted fs-13">
                    <div><span class="text-dark fw-medium">{{ (float) $late->hours }} h</span> el {{ $late->date->format('d/m/Y') }}</div>
                    <div class="fs-12">“{{ $late->reason }}”</div>
                </div>
                <div class="col-lg-4 d-flex flex-wrap gap-1 justify-content-lg-end">
                    @if($late->status !== 'pending')
                        <div class="text-lg-end">
                            <span class="badge {{ $late->status === 'approved' ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' }} py-1 px-2 fs-12">{{ $late->statusLabel() }}</span>
                            <div class="text-muted fs-12">{{ $late->resolution ?: 'Sin nota' }} · {{ $late->resolvedBy?->name }} {{ $late->resolved_at?->format('d/m/Y') }}</div>
                        </div>
                    @elseif($can_resolve)
                        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#resolveLateModal" data-late-action="approved" data-late-id="{{ $late->id }}">Aprobar…</button>
                        <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#resolveLateModal" data-late-action="rejected" data-late-id="{{ $late->id }}">Rechazar…</button>
                    @endif
                </div>
            </div>
        </li>
    @empty
        @include('human_resources.worker-assignments._empty', ['message' => $search !== '' || $projectId || $projectWorkId ? 'Ninguna solicitud coincide con estos filtros.' : ($state === 'resolved' ? 'Todavía no hay solicitudes resueltas.' : 'Al día: no hay horas extra por aprobar.')])
    @endforelse
</ul>
@if($late_requests->hasPages())<div class="card-footer border-top d-flex justify-content-end">{{ $late_requests->links('pagination::bootstrap-5') }}</div>@endif
@if($can_resolve)
    @include('human_resources.late-overtime-requests._resolve-modal')
@endif
@if($can_select)
    @push('floating-bar')
        <x-human-resources.floating-selection-bar selector="[data-late-selection]">
            <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#resolveLateModal" data-late-action="approved">Aprobar…</button>
            <button type="button" class="btn btn-danger btn-sm" data-bs-toggle="modal" data-bs-target="#resolveLateModal" data-late-action="rejected">Rechazar…</button>
        </x-human-resources.floating-selection-bar>
    @endpush
@endif
