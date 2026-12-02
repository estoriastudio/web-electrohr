@php($can_resolve_release = auth()->user()->can('hr_release_requests.authorize'))
<div class="card-body border-bottom py-3">
    <form method="GET" class="row g-2 align-items-end">
        <input type="hidden" name="tab" value="releases">
        <div class="col-md-3">
            <label class="form-label form-label-sm" for="release_search">Trabajador</label>
            <input id="release_search" name="search" type="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Nombre o apodo">
        </div>
        <div class="col-md-3">
            <label class="form-label form-label-sm" for="release_project">Proyecto</label>
            <select id="release_project" name="project_id" class="form-select form-select-sm">
                <option value="">Todos</option>
                @foreach($projects as $project)
                    <option value="{{ $project->id }}" @selected((string) $projectId === (string) $project->id)>{{ $project->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label form-label-sm" for="release_work">Obra</label>
            <select id="release_work" name="project_work_id" class="form-select form-select-sm">
                <option value="">Todas</option>
                @foreach($projectWorks as $work)
                    <option value="{{ $work->id }}" @selected((string) $projectWorkId === (string) $work->id)>{{ $work->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label form-label-sm" for="release_filter_reason">Motivo</label>
            <select id="release_filter_reason" name="release_reason" class="form-select form-select-sm">
                <option value="">Todos</option>
                @foreach(\App\Models\WorkerReleaseRequest::REASONS as $value => $label)
                    <option value="{{ $value }}" @selected($release_reason === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-1 d-grid">
            <button type="submit" class="btn btn-primary btn-sm">Filtrar</button>
        </div>
    </form>
</div>
@if($can_resolve_release)
    <div class="card-body border-bottom py-3 d-flex flex-wrap gap-2">
        <span class="align-self-center text-muted">{{ $release_count }} salida(s) de Obra por resolver en la bandeja</span>
        <button type="button" class="btn btn-light btn-sm" data-bs-toggle="modal" data-bs-target="#resolveReleaseModal" data-release-action="unassigned">Dejar selección sin asignación</button>
        <button type="button" class="btn btn-soft-danger btn-sm" data-bs-toggle="modal" data-bs-target="#resolveReleaseModal" data-release-action="rejected">Rechazar selección…</button>
    </div>
@endif
<div class="card-body p-0">
    <div class="table-responsive">
        <table class="table align-middle text-nowrap table-hover table-centered mb-0">
            <thead class="bg-light-subtle">
                <tr>
                    @if($can_resolve_release)
                        <th><input type="checkbox" class="form-check-input" id="select-all-releases" aria-label="Seleccionar todos los avisos pendientes de esta página"></th>
                    @endif
                    <th>Trabajador</th><th>Proyecto / Obra</th><th>Último día</th><th>Motivo</th><th>Nota</th>
                    <th>Avisó</th><th>Estatus</th><th>Resolución</th>
                    @if($can_resolve_release)<th>Acciones</th>@endif
                </tr>
            </thead>
            <tbody>
                @forelse($releases as $release)
                    @php($actionable = $release->isActionable())
                    @php($close_date = $release_close_dates[$release->id] ?? $release->last_day)
                    <tr>
                        @if($can_resolve_release)
                            <td>
                                @if($actionable)
                                    <input type="checkbox" class="form-check-input" data-release-selection value="{{ $release->id }}" aria-label="Seleccionar aviso de {{ $release->worker->first_name }} {{ $release->worker->last_name }}">
                                @endif
                            </td>
                        @endif
                        <td>{{ $release->worker->first_name }} {{ $release->worker->last_name }}</td>
                        <td>{{ $release->projectWork->project?->name }} / {{ $release->projectWork->name }}</td>
                        <td>
                            {{ $release->last_day->format('d/m/Y') }}
                            @if($close_date->gt($release->last_day))
                                <div class="text-warning fs-12">Cierre: {{ $close_date->format('d/m') }} (tiene captura)</div>
                            @endif
                        </td>
                        <td>{{ \App\Models\WorkerReleaseRequest::REASONS[$release->reason] }}</td>
                        <td class="text-wrap">{{ $release->note ?: '—' }}</td>
                        <td>{{ $release->requestedBy->name }}</td>
                        <td>{{ $release->statusLabel() }}</td>
                        <td class="text-wrap">{{ $release->resolution ?: '—' }}</td>
                        @if($can_resolve_release)
                            <td>
                                @if($actionable)
                                    <div class="d-flex flex-wrap gap-1">
                                        @foreach(['reassigned' => 'Reasignar…', 'terminated' => 'Registrar baja…', 'unassigned' => 'Dejar sin asignación', 'rejected' => 'Rechazar…'] as $action => $label)
                                            <button type="button" class="btn {{ $action === 'rejected' ? 'btn-soft-danger' : 'btn-soft-primary' }} btn-sm"
                                                data-bs-toggle="modal" data-bs-target="#resolveReleaseModal" data-release-action="{{ $action }}"
                                                data-release-id="{{ $release->id }}" data-release-date="{{ $close_date->format('d/m/Y') }}"
                                                data-release-reason="{{ $release->reason }}">{{ $label }}</button>
                                        @endforeach
                                    </div>
                                @endif
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="{{ $can_resolve_release ? 10 : 8 }}" class="text-center text-muted py-4">No hay avisos de salida con estos filtros.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@if($releases->hasPages())
    <div class="card-footer border-top d-flex justify-content-end">{{ $releases->links('pagination::bootstrap-5') }}</div>
@endif
@if($can_resolve_release)
    @include('human_resources.release-requests._resolve-modal')
@endif
