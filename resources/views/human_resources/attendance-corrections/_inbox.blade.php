@php($can_resolve_corrections = auth()->user()->can('hr_corrections.authorize'))
<div class="card-body border-bottom py-3">
    <div class="d-flex flex-wrap justify-content-between gap-2 mb-3">
        <div>
            <h5 class="mb-1">Correcciones de asistencia</h5>
            <span class="text-muted fs-13">{{ $correctionCount }} corrección(es) pendiente(s) por resolver.</span>
        </div>
    </div>
    <form method="GET" class="row g-2 align-items-end">
        <input type="hidden" name="tab" value="conflicts">
        <div class="col-lg-3 col-md-6">
            <label class="form-label form-label-sm" for="correction_search">Trabajador</label>
            <input id="correction_search" name="search" type="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Nombre o apodo">
        </div>
        <div class="col-lg-2 col-md-6">
            <label class="form-label form-label-sm" for="correction_project">Proyecto</label>
            <select id="correction_project" name="project_id" class="form-select form-select-sm">
                <option value="">Todos</option>
                @foreach($correctionProjects as $project)
                    <option value="{{ $project->id }}" @selected((string) $projectId === (string) $project->id)>{{ $project->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-lg-3 col-md-6">
            <label class="form-label form-label-sm" for="correction_work">Obra</label>
            <select id="correction_work" name="project_work_id" class="form-select form-select-sm">
                <option value="">Todas</option>
                @foreach($correctionProjectWorks as $work)
                    <option value="{{ $work->id }}" @selected((string) $projectWorkId === (string) $work->id)>{{ $work->project?->name }} / {{ $work->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-lg-2 col-md-6">
            <label class="form-label form-label-sm" for="correction_type">Tipo</label>
            <select id="correction_type" name="correction_type" class="form-select form-select-sm">
                <option value="">Todos</option>
                <option value="change" @selected($correctionType === 'change')>Cambio</option>
                <option value="retro" @selected($correctionType === 'retro')>Retroactiva</option>
            </select>
        </div>
        <div class="col-lg-2 d-flex gap-2">
            <button type="submit" class="btn btn-primary btn-sm">Filtrar</button>
            <a class="btn btn-outline-secondary btn-sm" href="{{ route('human_resources.worker-assignments.index', ['tab' => 'conflicts']) }}">Limpiar</a>
        </div>
    </form>
</div>
<div class="card-body p-0">
    <div class="table-responsive">
        <table class="table align-middle text-nowrap table-hover table-centered mb-0">
            <thead class="bg-light-subtle">
                <tr>
                    <th>Trabajador</th>
                    <th>Proyecto / Obra</th>
                    <th>Tipo y fechas</th>
                    <th>Incidencia</th>
                    <th>Motivo</th>
                    <th>Solicitó</th>
                    <th>Estatus</th>
                    <th>Resolución</th>
                    @if($can_resolve_corrections)<th>Acciones</th>@endif
                </tr>
            </thead>
            <tbody>
                @forelse($corrections ?? [] as $correction)
                    @php($pending = $correction->status === 'pending')
                    <tr>
                        <td>{{ $correction->worker->first_name }} {{ $correction->worker->last_name }}</td>
                        <td>{{ $correction->projectWork->project?->name }} / {{ $correction->projectWork->name }}</td>
                        <td>
                            {{ $correction->type === 'change' ? 'Cambiar captura' : 'Retroactiva' }}
                            <div class="small text-muted">
                                @foreach($correction->dates ?? [] as $date)
                                    {{ \Carbon\Carbon::parse($date)->format('d/m/Y') }}{{ !$loop->last ? ', ' : '' }}
                                @endforeach
                            </div>
                        </td>
                        <td>
                            {{ \App\Models\WorkerAttendance::INCIDENTS[$correction->current_incident]['label'] ?? 'Sin captura' }}
                            → {{ \App\Models\WorkerAttendance::INCIDENTS[$correction->new_incident]['label'] ?? $correction->new_incident }}
                        </td>
                        <td class="text-wrap">{{ $correction->reason }}</td>
                        <td>{{ $correction->requestedBy->name }}</td>
                        <td>
                            <span class="badge {{ ['pending' => 'bg-warning-subtle text-warning', 'approved' => 'bg-success-subtle text-success', 'rejected' => 'bg-danger-subtle text-danger'][$correction->status] }}">
                                {{ $correction->statusLabel() }}
                            </span>
                        </td>
                        <td class="text-wrap">
                            @if($correction->resolvedBy)
                                {{ $correction->resolution }}
                                <div class="text-muted fs-12">{{ $correction->resolvedBy->name }} · {{ $correction->resolved_at->format('d/m/Y H:i') }}</div>
                            @else
                                —
                            @endif
                        </td>
                        @if($can_resolve_corrections)
                            <td>
                                @if($pending)
                                    <div class="d-flex flex-wrap gap-1">
                                        <button type="button" class="btn btn-soft-success btn-sm" data-bs-toggle="modal" data-bs-target="#resolveAttendanceCorrectionModal" data-correction-id="{{ $correction->id }}" data-correction-action="approved">Aprobar…</button>
                                        <button type="button" class="btn btn-soft-danger btn-sm" data-bs-toggle="modal" data-bs-target="#resolveAttendanceCorrectionModal" data-correction-id="{{ $correction->id }}" data-correction-action="rejected">Rechazar…</button>
                                    </div>
                                @endif
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="{{ $can_resolve_corrections ? 9 : 8 }}" class="text-center text-muted py-4">No hay correcciones de asistencia con estos filtros.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@if($corrections?->hasPages())
    <div class="card-footer border-top d-flex justify-content-end">{{ $corrections->links('pagination::bootstrap-5') }}</div>
@endif
@if($can_resolve_corrections)
    <div class="modal fade" id="resolveAttendanceCorrectionModal" tabindex="-1" aria-labelledby="resolveAttendanceCorrectionTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" action="{{ route('human_resources.attendance-corrections.resolve') }}" class="modal-content">
                @csrf
                <input type="hidden" name="correction_ids[]" id="attendance_correction_id">
                <input type="hidden" name="action" id="attendance_correction_action">
                <div class="modal-header">
                    <h2 class="modal-title fs-5" id="resolveAttendanceCorrectionTitle">Resolver corrección</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label" for="attendance_correction_resolution">Resolución de RH</label>
                    <textarea id="attendance_correction_resolution" name="resolution" class="form-control" rows="3" maxlength="1000" required>{{ old('resolution') }}</textarea>
                    <div class="form-text">Indica el motivo de la aprobación o del rechazo.</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary" id="attendance_correction_submit">Resolver</button>
                </div>
            </form>
        </div>
    </div>
    @push('scripts')
    <script>
        document.getElementById('resolveAttendanceCorrectionModal')?.addEventListener('show.bs.modal', event => {
            const trigger = event.relatedTarget;
            const action = trigger?.dataset.correctionAction ?? 'approved';
            document.getElementById('attendance_correction_id').value = trigger?.dataset.correctionId ?? '';
            document.getElementById('attendance_correction_action').value = action;
            document.getElementById('resolveAttendanceCorrectionTitle').textContent = action === 'approved' ? 'Aprobar corrección' : 'Rechazar corrección';
            document.getElementById('attendance_correction_submit').textContent = action === 'approved' ? 'Aprobar' : 'Rechazar';
        });
    </script>
    @endpush
@endif
