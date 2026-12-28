<div class="card-body border-bottom py-2">
    <form method="GET" class="row g-2 align-items-end">
        <input type="hidden" name="tab" value="history">
        <div class="col-md-4"><input name="search" type="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Nombre o apodo" aria-label="Persona"></div>
        <div class="col-md-4">
            <select name="project_id" class="form-select form-select-sm" aria-label="Proyecto">
                <option value="">Todos los proyectos</option>
                @foreach($projects as $project)<option value="{{ $project->id }}" @selected((string) $projectId === (string) $project->id)>{{ $project->name }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-4">
            <select name="project_work_id" class="form-select form-select-sm" aria-label="Obra">
                <option value="">Todas las Obras</option>
                @foreach($projectWorks as $projectWork)<option value="{{ $projectWork->id }}" @selected((string) $projectWorkId === (string) $projectWork->id)>{{ $projectWork->project?->name }} / {{ $projectWork->name }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-3">
            <select name="worker_group_id" class="form-select form-select-sm" aria-label="Cuadrilla">
                <option value="">Todas las cuadrillas</option>
                @foreach($workerGroups as $workerGroup)<option value="{{ $workerGroup->id }}" @selected((string) $workerGroupId === (string) $workerGroup->id)>{{ $workerGroup->name }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-2">
            <select name="status" class="form-select form-select-sm" aria-label="Estatus">
                <option value="">Todos los estatus</option>
                <option value="active" @selected($status === 'active')>Vigente</option>
                <option value="closed" @selected($status === 'closed')>Cerrada</option>
                <option value="voided" @selected($status === 'voided')>Anulada</option>
            </select>
        </div>
        <div class="col-md-2"><label class="form-label fs-12 mb-0" for="date_from">Desde</label><input id="date_from" name="date_from" type="date" value="{{ $dateFrom }}" class="form-control form-control-sm"></div>
        <div class="col-md-2"><label class="form-label fs-12 mb-0" for="date_to">Hasta</label><input id="date_to" name="date_to" type="date" value="{{ $dateTo }}" class="form-control form-control-sm"></div>
        <div class="col-auto">
            <button class="btn btn-soft-primary btn-sm" type="submit">Filtrar</button>
            <a class="btn btn-link btn-sm" href="{{ route('human_resources.worker-assignments.index', ['tab' => 'history']) }}">Limpiar</a>
        </div>
    </form>
</div>
<ul class="list-group list-group-flush">
    @forelse($assignments as $assignment)
        @php($statusBadge = ['active' => ['Vigente', 'bg-success-subtle text-success'], 'closed' => ['Cerrada', 'bg-secondary-subtle text-secondary'], 'voided' => ['Anulada', 'bg-danger-subtle text-danger']][$assignment->status])
        @php($person = $assignment->worker->first_name.' '.$assignment->worker->last_name)
        <li class="list-group-item py-2">
            <div class="row g-2 align-items-center">
                <div class="col-lg-4">
                    <a class="text-dark fw-medium" href="{{ route('human_resources.workers.show', $assignment->worker) }}">{{ $assignment->worker->last_name }}, {{ $assignment->worker->first_name }}</a>
                    <div class="text-muted fs-12">@if($assignment->worker->nickname)“{{ $assignment->worker->nickname }}” · @endif{{ $assignment->workerGroup?->name ?: 'Sin cuadrilla' }}</div>
                </div>
                <div class="col-lg-5 text-muted fs-13">
                    <div class="text-dark">{{ $assignment->projectWork->name }} <span class="text-muted">· {{ $assignment->projectWork->project?->name }}</span></div>
                    {{ $assignment->start_date->format('d/m/Y') }} – {{ $assignment->end_date?->format('d/m/Y') ?? 'Actual' }}
                    <span class="badge {{ $statusBadge[1] }} py-1 px-2 fs-12 ms-1">{{ $statusBadge[0] }}</span>
                </div>
                <div class="col-lg-3 d-flex gap-1 justify-content-lg-end">
                    @can('hr_assignments.update')
                        @if($assignment->status === 'active')
                            <button type="button" class="btn btn-soft-primary btn-sm" data-bs-toggle="modal" data-bs-target="#reassignModal" data-action="{{ route('human_resources.worker-assignments.reassign', $assignment) }}" data-assignment-id="{{ $assignment->id }}" data-worker-name="{{ $person }}">Reasignar…</button>
                        @endif
                        @if(in_array($assignment->status, ['active', 'closed'], true))
                            <div class="dropdown">
                                <button type="button" class="btn btn-light btn-sm" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Más acciones para {{ $person }}"><i class="ri-more-2-fill align-middle"></i></button>
                                <ul class="dropdown-menu dropdown-menu-end">
                                    <li><button type="button" class="dropdown-item text-danger" data-bs-toggle="modal" data-bs-target="#voidModal" data-action="{{ route('human_resources.worker-assignments.void', $assignment) }}" data-assignment-id="{{ $assignment->id }}" data-worker-name="{{ $person }}" data-captured-days="{{ $assignment->captured_days }}">Anular asignación…</button></li>
                                </ul>
                            </div>
                        @endif
                    @endcan
                </div>
            </div>
        </li>
    @empty
        @include('human_resources.worker-assignments._empty', ['message' => 'No hay asignaciones con estos filtros.'])
    @endforelse
</ul>
@if($assignments->hasPages())<div class="card-footer border-top d-flex justify-content-end">{{ $assignments->links('pagination::bootstrap-5') }}</div>@endif
