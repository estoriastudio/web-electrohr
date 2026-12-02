@php($can_resolve_late = auth()->user()->can('hr_overtime.authorize'))
<div class="card-body border-bottom py-3">
    <form method="GET" class="row g-2 align-items-end">
        <input type="hidden" name="tab" value="late_overtime">
        <div class="col-md-4">
            <label class="form-label form-label-sm" for="late_search">Trabajador</label>
            <input id="late_search" name="search" type="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Nombre o apodo">
        </div>
        <div class="col-md-3">
            <label class="form-label form-label-sm" for="late_project">Proyecto</label>
            <select id="late_project" name="project_id" class="form-select form-select-sm">
                <option value="">Todos</option>
                @foreach($projects as $project)
                    <option value="{{ $project->id }}" @selected((string) $projectId === (string) $project->id)>{{ $project->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label form-label-sm" for="late_work">Obra</label>
            <select id="late_work" name="project_work_id" class="form-select form-select-sm">
                <option value="">Todas</option>
                @foreach($projectWorks as $work)
                    <option value="{{ $work->id }}" @selected((string) $projectWorkId === (string) $work->id)>{{ $work->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-2 d-flex gap-2">
            <button type="submit" class="btn btn-primary btn-sm">Filtrar</button>
            <a class="btn btn-outline-secondary btn-sm" href="{{ route('human_resources.worker-assignments.index', ['tab' => 'late_overtime']) }}">Limpiar</a>
        </div>
    </form>
</div>
@if($can_resolve_late)
    <div class="card-body border-bottom py-3 d-flex flex-wrap gap-2">
        <span class="align-self-center text-muted">{{ $late_count }} solicitud(es) de HE fuera de plazo por aprobar en la bandeja</span>
        <button type="button" class="btn btn-soft-success btn-sm" data-bs-toggle="modal" data-bs-target="#resolveLateModal" data-late-action="approved">Aprobar seleccionadas…</button>
        <button type="button" class="btn btn-soft-danger btn-sm" data-bs-toggle="modal" data-bs-target="#resolveLateModal" data-late-action="rejected">Rechazar seleccionadas…</button>
    </div>
@endif
<div class="card-body p-0">
    <div class="table-responsive">
        <table class="table align-middle text-nowrap table-hover table-centered mb-0">
            <thead class="bg-light-subtle">
                <tr>
                    @if($can_resolve_late)
                        <th><input type="checkbox" class="form-check-input" id="select-all-late" aria-label="Seleccionar todas las solicitudes pendientes de esta página"></th>
                    @endif
                    <th>Trabajador</th><th>Proyecto / Obra</th><th>Día</th><th>Horas</th><th>Motivo</th>
                    <th>Pidió</th><th>Estatus</th><th>Resolución</th>
                    @if($can_resolve_late)<th>Acciones</th>@endif
                </tr>
            </thead>
            <tbody>
                @forelse($late_requests as $late)
                    @php($pending = $late->status === 'pending')
                    <tr>
                        @if($can_resolve_late)
                            <td>
                                @if($pending)
                                    <input type="checkbox" class="form-check-input" data-late-selection value="{{ $late->id }}" aria-label="Seleccionar solicitud de {{ $late->worker->first_name }} {{ $late->worker->last_name }}">
                                @endif
                            </td>
                        @endif
                        <td>{{ $late->worker->first_name }} {{ $late->worker->last_name }}</td>
                        <td>{{ $late->projectWork->project?->name }} / {{ $late->projectWork->name }}</td>
                        <td>{{ $late->date->format('d/m/Y') }}</td>
                        <td>{{ (float) $late->hours }} h</td>
                        <td class="text-wrap">{{ $late->reason }}</td>
                        <td>{{ $late->requestedBy->name }}</td>
                        <td>
                            <span class="badge {{ ['pending' => 'bg-warning-subtle text-warning', 'approved' => 'bg-success-subtle text-success', 'rejected' => 'bg-danger-subtle text-danger'][$late->status] }}">{{ $late->statusLabel() }}</span>
                        </td>
                        <td class="text-wrap">
                            @if($late->resolvedBy)
                                {{ $late->resolution ?: 'Sin nota' }}
                                <div class="text-muted fs-12">{{ $late->resolvedBy->name }} · {{ $late->resolved_at->format('d/m/Y H:i') }}</div>
                            @else
                                —
                            @endif
                        </td>
                        @if($can_resolve_late)
                            <td>
                                @if($pending)
                                    <div class="d-flex flex-wrap gap-1">
                                        <button type="button" class="btn btn-soft-success btn-sm" data-bs-toggle="modal" data-bs-target="#resolveLateModal" data-late-action="approved" data-late-id="{{ $late->id }}">Aprobar…</button>
                                        <button type="button" class="btn btn-soft-danger btn-sm" data-bs-toggle="modal" data-bs-target="#resolveLateModal" data-late-action="rejected" data-late-id="{{ $late->id }}">Rechazar…</button>
                                    </div>
                                @endif
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="{{ $can_resolve_late ? 10 : 8 }}" class="text-center text-muted py-4">No hay solicitudes de HE fuera de plazo con estos filtros.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@if($late_requests->hasPages())
    <div class="card-footer border-top d-flex justify-content-end">{{ $late_requests->links('pagination::bootstrap-5') }}</div>
@endif
@if($can_resolve_late)
    @include('human_resources.late-overtime-requests._resolve-modal')
@endif
