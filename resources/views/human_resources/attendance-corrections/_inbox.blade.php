@php($can_resolve_corrections = auth()->user()->can('hr_corrections.authorize'))
@include('human_resources.worker-assignments._filters', ['filterProjects' => $correctionProjects, 'filterWorks' => $correctionProjectWorks, 'withType' => true])
@php($rows = $corrections ?? collect())
@php($can_select = $can_resolve_corrections && $state === 'open' && $rows->isNotEmpty())
@php($incident = fn (?string $key) => \App\Models\WorkerAttendance::INCIDENTS[$key]['label'] ?? 'Sin captura')
@if($can_select)
    @include('human_resources.worker-assignments._select-all')
@endif
<ul class="list-group list-group-flush">
    @forelse($rows as $correction)
        @php($person = $correction->worker->first_name.' '.$correction->worker->last_name)
        <li class="list-group-item py-2">
            <div class="row g-2 align-items-center">
                <div class="col-lg-4 d-flex align-items-center gap-2">
                    @if($can_select)
                        <input type="checkbox" class="form-check-input flex-shrink-0 mt-0 correction-select" name="correction_ids[]" value="{{ $correction->id }}" form="corrections-bulk" aria-label="Seleccionar corrección de {{ $person }}">
                    @endif
                    <div>
                        <span class="text-dark fw-medium">{{ $person }}</span>
                        <div class="text-muted fs-12">{{ $correction->projectWork->name }} · Solicitó {{ $correction->requestedBy->name }}</div>
                    </div>
                </div>
                <div class="col-lg-4 text-muted fs-13">
                    <div>
                        {{ $correction->type === 'change' ? 'Cambiar captura' : 'Retroactiva' }}
                        {{ collect($correction->dates ?? [])->map(fn (string $date) => \Carbon\Carbon::parse($date)->format('d/m/Y'))->implode(', ') }}
                    </div>
                    <div>
                        <span class="badge bg-danger-subtle text-danger py-1 px-2 fs-12">{{ $incident($correction->current_incident) }}</span>
                        <i class="ri-arrow-right-line"></i>
                        <span class="badge bg-success-subtle text-success py-1 px-2 fs-12">{{ $incident($correction->new_incident) }}</span>
                    </div>
                    <div class="fs-12">“{{ $correction->reason }}”</div>
                </div>
                <div class="col-lg-4 d-flex flex-wrap gap-1 justify-content-lg-end">
                    @if($correction->status !== 'pending')
                        <div class="text-lg-end">
                            <span class="badge {{ $correction->status === 'approved' ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' }} py-1 px-2 fs-12">{{ $correction->statusLabel() }}</span>
                            <div class="text-muted fs-12">{{ $correction->resolution }}</div>
                            @if($correction->resolvedBy)<div class="text-muted fs-12">{{ $correction->resolvedBy->name }} · {{ $correction->resolved_at->format('d/m/Y H:i') }}</div>@endif
                        </div>
                    @elseif($can_resolve_corrections)
                        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#resolveAttendanceCorrectionModal" data-correction-id="{{ $correction->id }}" data-correction-action="approved">Aprobar…</button>
                        <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#resolveAttendanceCorrectionModal" data-correction-id="{{ $correction->id }}" data-correction-action="rejected">Rechazar…</button>
                    @endif
                </div>
            </div>
        </li>
    @empty
        @include('human_resources.worker-assignments._empty', ['message' => $search !== '' || $projectId || $projectWorkId || $correctionType !== '' ? 'Ninguna corrección coincide con estos filtros.' : ($state === 'resolved' ? 'Todavía no hay correcciones resueltas.' : 'Al día: no hay correcciones por resolver.')])
    @endforelse
</ul>
@if($corrections?->hasPages())
    <div class="card-footer border-top d-flex justify-content-end">{{ $corrections->links('pagination::bootstrap-5') }}</div>
@endif
@if($can_select)
    @push('floating-bar')
        <x-human-resources.floating-selection-bar selector=".correction-select">
            <form method="POST" action="{{ route('human_resources.attendance-corrections.resolve') }}" id="corrections-bulk" class="d-flex flex-wrap gap-2 align-items-center justify-content-center">
                @csrf
                <button type="submit" disabled hidden aria-hidden="true"></button>
                <input name="resolution" class="form-control form-control-sm w-auto" maxlength="500" placeholder="Motivo (obligatorio)" aria-label="Resolución de RH" required>
                <button type="submit" name="action" value="approved" class="btn btn-primary btn-sm">Aprobar</button>
                <button type="submit" name="action" value="rejected" class="btn btn-danger btn-sm">Rechazar</button>
            </form>
        </x-human-resources.floating-selection-bar>
    @endpush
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
                    <textarea id="attendance_correction_resolution" name="resolution" class="form-control" rows="3" maxlength="500" required>{{ old('resolution') }}</textarea>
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
