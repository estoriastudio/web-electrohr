<div class="card-body border-bottom py-3">
    <form method="GET" class="row g-2 align-items-end">
        <input type="hidden" name="tab" value="rests">
        <div class="col-md-3">
            <label class="form-label form-label-sm" for="rest-project">Proyecto</label>
            <select id="rest-project" name="project_id" class="form-select form-select-sm">
                <option value="">Todos</option>
                @foreach($projects as $project)<option value="{{ $project->id }}" @selected((string) $projectId === (string) $project->id)>{{ $project->name }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label form-label-sm" for="rest-work">Obra</label>
            <select id="rest-work" name="project_work_id" class="form-select form-select-sm">
                <option value="">Todas</option>
                @foreach($projectWorks as $workOption)<option value="{{ $workOption->id }}" @selected((string) $projectWorkId === (string) $workOption->id)>{{ $workOption->project?->name }} / {{ $workOption->name }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label form-label-sm" for="rest-search">Persona</label>
            <input id="rest-search" name="search" type="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Nombre o apodo">
        </div>
        <div class="col-md-2 d-grid"><button class="btn btn-primary btn-sm" type="submit">Filtrar</button></div>
    </form>
</div>

@if(auth()->user()->can('hr_rest_requests.authorize'))
    <form method="POST" action="{{ route('human_resources.rest-requests.resolve') }}">
        @csrf
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th scope="col"><input type="checkbox" class="form-check-input" aria-label="Seleccionar propuestas pendientes" onclick="document.querySelectorAll('.rest-request-select').forEach((checkbox) => { if (!checkbox.disabled) checkbox.checked = this.checked; })"></th>
                        <th>Persona</th><th>Proyecto / Obra</th><th>Días propuestos</th><th>Motivo</th><th>Propuso</th><th>Último descanso (Obra)</th><th>Trabajados</th><th>Estatus / resolución</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($rest_requests as $rest)
                        @php($expired = $rest_expired[$rest->id] ?? false)
                        @php($lastRest = $rest_last[$rest->id] ?? null)
                        <tr>
                            <td><input class="form-check-input rest-request-select" type="checkbox" name="request_ids[]" value="{{ $rest->id }}" @disabled($rest->status !== 'pending' || $expired) @checked(in_array((string) $rest->id, old('request_ids', []), true)) aria-label="Seleccionar propuesta de {{ $rest->worker->first_name }} {{ $rest->worker->last_name }}"></td>
                            <td>{{ $rest->worker->first_name }} {{ $rest->worker->last_name }}</td>
                            <td>{{ $rest->projectWork->project?->name }} / {{ $rest->projectWork->name }}</td>
                            <td>
                                @foreach($rest->dates ?? [] as $restDate)
                                    @if($restDate < today()->toDateString())<del class="text-muted">{{ \Carbon\Carbon::parse($restDate)->format('d/m/Y') }}</del>
                                    @else{{ \Carbon\Carbon::parse($restDate)->format('d/m/Y') }}@endif{{ !$loop->last ? ', ' : '' }}
                                @endforeach
                            </td>
                            <td>{{ $rest->reason ?: '—' }}</td>
                            <td>{{ $rest->proposedBy?->name ?: '—' }}</td>
                            <td>
                                @if($lastRest && $lastRest['date'])
                                    {{ $lastRest['date']->format('d/m/Y') }} · {{ $lastRest['work'] ?: 'Obra sin registro' }}
                                    @if($lastRest['next'])<div class="small text-info">Próximo: {{ $lastRest['next']->format('d/m/Y') }}</div>@endif
                                @else
                                    Sin descanso registrado
                                    @if($lastRest['next'] ?? null)<div class="small text-info">Próximo: {{ $lastRest['next']->format('d/m/Y') }}</div>@endif
                                @endif
                            </td>
                            <td>{{ $lastRest['days_worked'] ?? 0 }}</td>
                            <td>
                                <span class="badge {{ $rest->status === 'approved' ? 'text-bg-success' : ($rest->status === 'rejected' ? 'text-bg-danger' : ($expired ? 'text-bg-secondary' : 'text-bg-warning')) }}">{{ $rest_service->statusLabel($rest) }}</span>
                                @if($rest->resolution)<div class="small text-muted mt-1">{{ $rest->resolution }}</div>@endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="text-center text-muted py-4">No hay propuestas de descanso.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($rest_requests->hasPages())
            <div class="card-footer border-top">{{ $rest_requests->links('pagination::bootstrap-5') }}</div>
        @endif
        <div class="card-body border-top">
            <label for="rest-resolution" class="form-label">Motivo de rechazo (requerido al rechazar)</label>
            <textarea id="rest-resolution" name="resolution" class="form-control mb-2" maxlength="500" rows="2">{{ old('resolution') }}</textarea>
            @error('resolution')<div class="text-danger small mb-2">{{ $message }}</div>@enderror
            @error('request_ids')<div class="text-danger small mb-2">{{ $message }}</div>@enderror
            @error('request_ids.*')<div class="text-danger small mb-2">{{ $message }}</div>@enderror
            <div class="d-flex flex-wrap gap-2">
                <button class="btn btn-success" name="action" value="approved" type="submit">Aprobar seleccionadas</button>
                <button class="btn btn-outline-danger" name="action" value="rejected" type="submit">Rechazar seleccionadas</button>
            </div>
        </div>
    </form>
@else
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light"><tr><th>Persona</th><th>Proyecto / Obra</th><th>Días</th><th>Motivo</th><th>Propuso</th><th>Último descanso (Obra)</th><th>Trabajados</th><th>Estatus / resolución</th></tr></thead>
            <tbody>
                @forelse($rest_requests as $rest)
                    @php($expired = $rest_expired[$rest->id] ?? false)
                    @php($lastRest = $rest_last[$rest->id] ?? null)
                    <tr>
                        <td>{{ $rest->worker->first_name }} {{ $rest->worker->last_name }}</td>
                        <td>{{ $rest->projectWork->project?->name }} / {{ $rest->projectWork->name }}</td>
                        <td>@foreach($rest->dates ?? [] as $restDate)@if($restDate < today()->toDateString())<del class="text-muted">{{ \Carbon\Carbon::parse($restDate)->format('d/m/Y') }}</del>@else{{ \Carbon\Carbon::parse($restDate)->format('d/m/Y') }}@endif{{ !$loop->last ? ', ' : '' }}@endforeach</td>
                        <td>{{ $rest->reason ?: '—' }}</td><td>{{ $rest->proposedBy?->name ?: '—' }}</td>
                        <td>@if($lastRest && $lastRest['date']){{ $lastRest['date']->format('d/m/Y') }} · {{ $lastRest['work'] ?: 'Obra sin registro' }}@else Sin descanso registrado @endif</td>
                        <td>{{ $lastRest['days_worked'] ?? 0 }}</td>
                        <td><span class="badge">{{ $rest_service->statusLabel($rest) }}</span>@if($rest->resolution)<div class="small text-muted">{{ $rest->resolution }}</div>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-muted py-4">No hay propuestas de descanso.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($rest_requests->hasPages())<div class="card-footer border-top">{{ $rest_requests->links('pagination::bootstrap-5') }}</div>@endif
@endif
