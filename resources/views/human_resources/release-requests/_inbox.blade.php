@php($can_resolve_release = auth()->user()->can('hr_release_requests.authorize'))
<div class="card-body border-bottom py-3">
    <form method="GET" class="row g-2 align-items-end">
        <input type="hidden" name="tab" value="releases">
        <input type="hidden" name="state" value="{{ $state }}">
        <div class="col-md-3">
            <label class="visually-hidden" for="release_search">Trabajador</label>
            <input id="release_search" name="search" type="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Buscar persona">
        </div>
        <div class="col-md-2">
            <label class="visually-hidden" for="release_project">Proyecto</label>
            <select id="release_project" name="project_id" class="form-select form-select-sm">
                <option value="">Todos los proyectos</option>
                @foreach($projects as $project)
                    <option value="{{ $project->id }}" @selected((string) $projectId === (string) $project->id)>{{ $project->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-3">
            <label class="visually-hidden" for="release_work">Obra</label>
            <select id="release_work" name="project_work_id" class="form-select form-select-sm">
                <option value="">Todas las Obras</option>
                @foreach($projectWorks as $work)
                    <option value="{{ $work->id }}" @selected((string) $projectWorkId === (string) $work->id)>{{ $work->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-3">
            <label class="visually-hidden" for="release_filter_reason">Motivo</label>
            <select id="release_filter_reason" name="release_reason" class="form-select form-select-sm">
                <option value="">Todos los motivos</option>
                @foreach(\App\Models\WorkerReleaseRequest::REASONS as $value => $label)
                    <option value="{{ $value }}" @selected($release_reason === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-1 d-grid">
            <button type="submit" class="btn btn-soft-primary btn-sm">Filtrar</button>
        </div>
    </form>
</div>
@php($can_select = $can_resolve_release && $state === 'open' && $releases->isNotEmpty())
@if($can_select)
    <div class="card-body border-bottom py-2">
        <label class="d-inline-flex align-items-center gap-2 text-muted fs-13 mb-0"><input type="checkbox" class="form-check-input mt-0" id="select-all-releases" data-select-all> Seleccionar todo</label>
    </div>
@endif
<ul class="list-group list-group-flush">
    @forelse($releases as $release)
        @php($actionable = $release->isActionable())
        @php($close_date = $release_close_dates[$release->id] ?? $release->last_day)
        @php($person = $release->worker->first_name.' '.$release->worker->last_name)
        <li class="list-group-item py-2">
            <div class="row g-2 align-items-center">
                <div class="col-lg-4 d-flex align-items-center gap-2">
                    @if($can_resolve_release && $actionable)
                        <input type="checkbox" class="form-check-input flex-shrink-0 mt-0" data-release-selection value="{{ $release->id }}" aria-label="Seleccionar aviso de {{ $person }}">
                    @endif
                    <div>
                        <span class="text-dark fw-medium">{{ $person }}</span>
                        <div class="text-muted fs-12">{{ $release->projectWork->name }} · {{ $release->projectWork->project?->name }}</div>
                    </div>
                </div>
                <div class="col-lg-4 text-muted fs-13">
                    <div>Último día <span class="text-dark">{{ $release->last_day->format('d/m/Y') }}</span> · {{ \App\Models\WorkerReleaseRequest::REASONS[$release->reason] }}</div>
                    @if($release->note)<div class="fs-12">“{{ $release->note }}”</div>@endif
                    <div class="fs-12">Avisó {{ $release->requestedBy->name }}</div>
                    @if($actionable && $close_date->gt($release->last_day))
                        <span class="badge bg-warning-subtle text-warning py-1 px-2 fs-12">Cierre {{ $close_date->format('d/m') }}: tiene captura</span>
                    @endif
                </div>
                <div class="col-lg-4 d-flex flex-wrap gap-1 justify-content-lg-end align-items-center">
                    @if(! $actionable)
                        <div class="text-lg-end">
                            <span class="badge bg-secondary-subtle text-secondary py-1 px-2 fs-12">{{ $release->statusLabel() }}</span>
                            @if($release->resolution)<div class="text-muted fs-12">{{ $release->resolution }}</div>@endif
                            @if($release->resolvedBy)<div class="text-muted fs-12">{{ $release->resolvedBy->name }} · {{ $release->resolved_at?->format('d/m/Y') }}</div>@endif
                        </div>
                    @elseif($can_resolve_release)
                        @php($data = 'data-bs-toggle="modal" data-bs-target="#resolveReleaseModal" data-release-id="'.$release->id.'" data-release-date="'.$close_date->format('d/m/Y').'" data-release-reason="'.e($release->reason).'"')
                        <button type="button" class="btn btn-primary btn-sm" data-release-action="reassigned" {!! $data !!}>Reasignar…</button>
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-release-action="terminated" {!! $data !!}>Registrar baja…</button>
                        <div class="dropdown">
                            <button type="button" class="btn btn-light btn-sm" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Más acciones para {{ $person }}"><i class="ri-more-2-fill align-middle"></i></button>
                            <ul class="dropdown-menu dropdown-menu-end">
                                <li><button type="button" class="dropdown-item" data-release-action="unassigned" {!! $data !!}>Dejar sin asignación</button></li>
                                <li><button type="button" class="dropdown-item text-danger" data-release-action="rejected" {!! $data !!}>Rechazar aviso…</button></li>
                            </ul>
                        </div>
                    @endif
                </div>
            </div>
        </li>
    @empty
        <li class="list-group-item text-center text-muted py-5">
            <i class="ri-checkbox-circle-line fs-24 d-block mb-1 text-success"></i>
            {{ $search !== '' || $projectId || $projectWorkId || $release_reason ? 'Ningún aviso coincide con estos filtros.' : ($state === 'resolved' ? 'Todavía no hay avisos resueltos.' : 'Al día: no hay salidas por resolver.') }}
        </li>
    @endforelse
</ul>
@if($releases->hasPages())
    <div class="card-footer border-top d-flex justify-content-end">{{ $releases->links('pagination::bootstrap-5') }}</div>
@endif
@if($can_resolve_release)
    @include('human_resources.release-requests._resolve-modal')
@endif
@if($can_select)
    @push('floating-bar')
        <x-human-resources.floating-selection-bar selector="[data-release-selection]">
            <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#resolveReleaseModal" data-release-action="unassigned">Dejar sin asignación</button>
            <button type="button" class="btn btn-danger btn-sm" data-bs-toggle="modal" data-bs-target="#resolveReleaseModal" data-release-action="rejected">Rechazar…</button>
        </x-human-resources.floating-selection-bar>
    @endpush
@endif
