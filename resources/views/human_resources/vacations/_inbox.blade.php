<div class="card-body border-bottom py-3">
    <form method="GET" class="row g-2 align-items-end">
        <input type="hidden" name="tab" value="vacations">
        <div class="col-md-3">
            <label class="form-label form-label-sm" for="vacation-project">Proyecto</label>
            <select id="vacation-project" name="project_id" class="form-select form-select-sm">
                <option value="">Todos</option>
                @foreach($projects as $project)<option value="{{ $project->id }}" @selected((string) $projectId === (string) $project->id)>{{ $project->name }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label form-label-sm" for="vacation-work">Obra</label>
            <select id="vacation-work" name="project_work_id" class="form-select form-select-sm">
                <option value="">Todas</option>
                @foreach($projectWorks as $workOption)<option value="{{ $workOption->id }}" @selected((string) $projectWorkId === (string) $workOption->id)>{{ $workOption->project?->name }} / {{ $workOption->name }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label form-label-sm" for="vacation-search">Persona</label>
            <input id="vacation-search" name="search" type="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Nombre o apodo">
        </div>
        <div class="col-md-2 d-grid"><button class="btn btn-primary btn-sm" type="submit">Filtrar</button></div>
    </form>
</div>

@if(auth()->user()->can('hr_vacations.authorize'))
    <form method="POST" action="{{ route('human_resources.worker-vacations.resolve') }}">
        @csrf
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th><input type="checkbox" class="form-check-input" aria-label="Seleccionar solicitudes aprobables" onclick="document.querySelectorAll('.vacation-request-select').forEach((checkbox) => { if (!checkbox.disabled) checkbox.checked = this.checked; })"></th>
                        <th>Persona</th><th>Proyecto / Obra</th><th>Periodo</th><th>Días</th><th>Tomados en {{ today()->year }}</th><th>Solicitó</th><th>Estatus / aviso</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($vacation_requests as $vacation)
                        @php($issue = $vacation_issues[$vacation->id] ?? null)
                        @php($days = $vacation_days[$vacation->id] ?? ['taken' => 0, 'scheduled' => 0, 'pending' => 0])
                        <tr>
                            <td><input class="form-check-input vacation-request-select" type="checkbox" name="vacation_ids[]" value="{{ $vacation->id }}" @disabled($vacation->status !== 'requested') @checked(in_array((string) $vacation->id, old('vacation_ids', []), true)) aria-label="Seleccionar solicitud de {{ $vacation->worker->first_name }} {{ $vacation->worker->last_name }}"></td>
                            <td>{{ $vacation->worker->first_name }} {{ $vacation->worker->last_name }}</td>
                            <td>
                                @php($assignment = $vacation->worker->assignments->first(fn ($assignment) => $assignment->start_date->lte($vacation->end_date) && (! $assignment->end_date || $assignment->end_date->gte($vacation->start_date))))
                                {{ $assignment?->projectWork?->project?->name }} / {{ $assignment?->projectWork?->name ?: 'Sin Obra actual' }}
                            </td>
                            <td>{{ $vacation->start_date->format('d/m/Y') }} - {{ $vacation->end_date->format('d/m/Y') }}</td>
                            <td>{{ $vacation->total_days }}</td>
                            <td>{{ $days['taken'] }} tomados · {{ $days['scheduled'] }} programados · {{ $days['pending'] }} pendientes</td>
                            <td>{{ $vacation->requestedBy?->name ?: 'Sin registro' }}</td>
                            <td>
                                <span class="badge {{ $vacation->status === 'requested' ? 'bg-warning-subtle text-warning' : ($vacation->status === 'rejected' ? 'bg-danger-subtle text-danger' : 'bg-success-subtle text-success') }}">{{ $vacation->statusLabel() }}</span>
                                @if($issue)<div class="small text-danger mt-1">{{ $issue }}</div>@endif
                                @if($vacation->resolution)<div class="small text-muted mt-1">{{ $vacation->resolution }}</div>@endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted py-4">No hay solicitudes de vacaciones.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($vacation_requests->hasPages())
            <div class="card-footer border-top">{{ $vacation_requests->links('pagination::bootstrap-5') }}</div>
        @endif
        <div class="card-body border-top">
            <label class="form-label" for="vacation-resolution">Motivo de rechazo (requerido al rechazar)</label>
            <textarea id="vacation-resolution" name="resolution" class="form-control mb-2" maxlength="500" rows="2">{{ old('resolution') }}</textarea>
            @error('resolution')<div class="text-danger small mb-2">{{ $message }}</div>@enderror
            @error('vacation_ids')<div class="text-danger small mb-2">{{ $message }}</div>@enderror
            @error('vacation_ids.*')<div class="text-danger small mb-2">{{ $message }}</div>@enderror
            <div class="d-flex flex-wrap gap-2">
                <button class="btn btn-success" name="action" value="approved" type="submit">Aprobar seleccionadas</button>
                <button class="btn btn-outline-danger" name="action" value="rejected" type="submit">Rechazar seleccionadas</button>
            </div>
        </div>
    </form>
@else
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light"><tr><th>Persona</th><th>Periodo</th><th>Días</th><th>Tomados en {{ today()->year }}</th><th>Solicitó</th><th>Estatus / resolución</th></tr></thead>
            <tbody>
                @forelse($vacation_requests as $vacation)
                    @php($days = $vacation_days[$vacation->id] ?? ['taken' => 0, 'scheduled' => 0, 'pending' => 0])
                    <tr>
                        <td>{{ $vacation->worker->first_name }} {{ $vacation->worker->last_name }}</td>
                        <td>{{ $vacation->start_date->format('d/m/Y') }} - {{ $vacation->end_date->format('d/m/Y') }}</td>
                        <td>{{ $vacation->total_days }}</td>
                        <td>{{ $days['taken'] }} tomados · {{ $days['scheduled'] }} programados · {{ $days['pending'] }} pendientes</td>
                        <td>{{ $vacation->requestedBy?->name ?: 'Sin registro' }}</td>
                        <td><span class="badge">{{ $vacation->statusLabel() }}</span>@if($vacation->resolution)<div class="small text-muted">{{ $vacation->resolution }}</div>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-4">No hay solicitudes de vacaciones.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($vacation_requests->hasPages())<div class="card-footer border-top">{{ $vacation_requests->links('pagination::bootstrap-5') }}</div>@endif
@endif
