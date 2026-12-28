@include('human_resources.worker-assignments._filters', ['filterProjects' => $projects, 'filterWorks' => $projectWorks])
@php($can_resolve = auth()->user()->can('hr_vacations.authorize'))
@php($can_select = $can_resolve && $state === 'open' && $vacation_requests->isNotEmpty())
@foreach(['resolution', 'vacation_ids', 'vacation_ids.*'] as $field)
    @error($field)<div class="alert alert-danger m-2" role="alert">{{ $message }}</div>@enderror
@endforeach
@if($can_select)
    @include('human_resources.worker-assignments._select-all')
@endif
<ul class="list-group list-group-flush">
    @forelse($vacation_requests as $vacation)
        @php($issue = $vacation_issues[$vacation->id] ?? null)
        @php($days = $vacation_days[$vacation->id] ?? ['taken' => 0, 'scheduled' => 0, 'pending' => 0])
        @php($assignment = $vacation->worker->assignments->first(fn ($assignment) => $assignment->start_date->lte($vacation->end_date) && (! $assignment->end_date || $assignment->end_date->gte($vacation->start_date))))
        @php($person = $vacation->worker->first_name.' '.$vacation->worker->last_name)
        <li class="list-group-item py-2">
            <div class="row g-2 align-items-center">
                <div class="col-lg-4 d-flex align-items-center gap-2">
                    @if($can_select)
                        <input type="checkbox" class="form-check-input flex-shrink-0 mt-0 vacation-select" name="vacation_ids[]" value="{{ $vacation->id }}" form="vacations-bulk" aria-label="Seleccionar solicitud de {{ $person }}">
                    @endif
                    <div>
                        <span class="text-dark fw-medium">{{ $person }}</span>
                        <div class="text-muted fs-12">{{ $assignment?->projectWork?->name ?: 'Sin Obra actual' }} · Solicitó {{ $vacation->requestedBy?->name ?: 'Sin registro' }}</div>
                    </div>
                </div>
                <div class="col-lg-4 text-muted fs-13">
                    <div><span class="text-dark">{{ $vacation->start_date->format('d/m/Y') }} al {{ $vacation->end_date->format('d/m/Y') }}</span> · {{ $vacation->total_days }} día(s)</div>
                    <div class="fs-12">En {{ today()->year }}: {{ $days['taken'] }} tomados · {{ $days['scheduled'] }} programados · {{ $days['pending'] }} pendientes</div>
                    @if($issue)<span class="badge bg-danger-subtle text-danger py-1 px-2 fs-12 text-wrap">{{ $issue }}</span>@endif
                </div>
                <div class="col-lg-4 d-flex flex-wrap gap-1 justify-content-lg-end">
                    @if($vacation->status !== 'requested')
                        <div class="text-lg-end">
                            <span class="badge {{ $vacation->status === 'rejected' ? 'bg-danger-subtle text-danger' : 'bg-success-subtle text-success' }} py-1 px-2 fs-12">{{ $vacation->statusLabel() }}</span>
                            @if($vacation->resolution)<div class="text-muted fs-12">{{ $vacation->resolution }}</div>@endif
                        </div>
                    @elseif($can_resolve)
                        <form method="POST" action="{{ route('human_resources.worker-vacations.resolve') }}">
                            @csrf
                            <input type="hidden" name="vacation_ids[]" value="{{ $vacation->id }}">
                            <button type="submit" name="action" value="approved" class="btn btn-primary btn-sm">Aprobar</button>
                        </form>
                        <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="collapse" data-bs-target="#reject-vacation-{{ $vacation->id }}" aria-expanded="false">Rechazar…</button>
                    @endif
                </div>
            </div>
            @if($can_resolve && $vacation->status === 'requested')
                <div class="collapse" id="reject-vacation-{{ $vacation->id }}">
                    <form method="POST" action="{{ route('human_resources.worker-vacations.resolve') }}" class="pt-2">
                        @csrf
                        <input type="hidden" name="vacation_ids[]" value="{{ $vacation->id }}">
                        <label class="form-label fs-12" for="vacation-reason-{{ $vacation->id }}">Motivo del rechazo</label>
                        <div class="input-group input-group-sm">
                            <input id="vacation-reason-{{ $vacation->id }}" name="resolution" class="form-control" maxlength="500" required>
                            <button type="submit" name="action" value="rejected" class="btn btn-danger">Rechazar</button>
                        </div>
                    </form>
                </div>
            @endif
        </li>
    @empty
        @include('human_resources.worker-assignments._empty', ['message' => $search !== '' || $projectId || $projectWorkId ? 'Ninguna solicitud coincide con estos filtros.' : ($state === 'resolved' ? 'Todavía no hay solicitudes resueltas.' : 'Al día: no hay vacaciones por aprobar.')])
    @endforelse
</ul>
@if($vacation_requests->hasPages())<div class="card-footer border-top d-flex justify-content-end">{{ $vacation_requests->links('pagination::bootstrap-5') }}</div>@endif
@if($can_select)
    @push('floating-bar')
        <x-human-resources.floating-selection-bar selector=".vacation-select">
            <form method="POST" action="{{ route('human_resources.worker-vacations.resolve') }}" id="vacations-bulk" class="d-flex flex-wrap gap-2 align-items-center justify-content-center">
                @csrf
                <button type="submit" disabled hidden aria-hidden="true"></button>
                <input name="resolution" class="form-control form-control-sm w-auto" maxlength="500" placeholder="Motivo (para rechazar)" aria-label="Motivo del rechazo">
                <button type="submit" name="action" value="approved" class="btn btn-primary btn-sm">Aprobar</button>
                <button type="submit" name="action" value="rejected" class="btn btn-danger btn-sm">Rechazar</button>
            </form>
        </x-human-resources.floating-selection-bar>
    @endpush
@endif
