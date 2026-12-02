<div class="card-body border-bottom py-3">
    <form method="GET" class="row g-2 align-items-end">
        <input type="hidden" name="tab" value="altas">
        <div class="col-md-5">
            <label class="form-label form-label-sm" for="field_registration_search">Persona</label>
            <input id="field_registration_search" name="search" type="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Nombre, apodo o NSS">
        </div>
        <div class="col-md-5">
            <label class="form-label form-label-sm" for="field_registration_work">Obra</label>
            <select id="field_registration_work" name="project_work_id" class="form-select form-select-sm">
                <option value="">Todas las Obras</option>
                @foreach($projectWorks as $projectWork)
                    <option value="{{ $projectWork->id }}" @selected((string) $projectWorkId === (string) $projectWork->id)>{{ $projectWork->project?->name }} / {{ $projectWork->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-2 d-grid">
            <button type="submit" class="btn btn-primary btn-sm">Filtrar</button>
        </div>
    </form>
</div>
<div class="card-body p-0">
    <div class="table-responsive">
        <table class="table align-middle text-nowrap table-hover table-centered mb-0">
            <thead class="bg-light-subtle">
                <tr><th>Persona</th><th>Proyecto / Obra</th><th>Registró</th><th>Primer día</th><th>Días restantes</th><th class="text-end">Acciones</th></tr>
            </thead>
            <tbody>
                @forelse($field_registration_rows as $worker)
                    @php($daysLeft = $field_registration_days_left[$worker->id])
                    <tr>
                        <td>
                            <a class="text-dark fw-medium" href="{{ route('human_resources.workers.show', $worker) }}">{{ $worker->last_name }}, {{ $worker->first_name }}</a>
                            <div class="text-muted fs-12">NSS: {{ $worker->nss }} · CURP: {{ $worker->curp }}</div>
                        </td>
                        <td>{{ $worker->fieldProjectWork?->project?->name }} / {{ $worker->fieldProjectWork?->name }}</td>
                        <td>{{ $worker->fieldRegisteredBy?->name ?: '—' }}<div class="text-muted fs-12">{{ $worker->field_registered_at->format('d/m/Y H:i') }}</div></td>
                        <td>{{ $worker->field_start_date?->format('d/m/Y') ?: '—' }}</td>
                        <td>
                            @if($daysLeft < 0)
                                <span class="text-danger fw-semibold">Venció hace {{ abs($daysLeft) }} día(s)</span>
                            @else
                                <span class="{{ $daysLeft <= 2 ? 'text-warning fw-semibold' : 'text-muted' }}">Quedan {{ $daysLeft }} día(s)</span>
                            @endif
                        </td>
                        <td class="text-end">
                            <div class="d-inline-flex gap-1">
                                @if($field_registration_matches[$worker->id]->isEmpty())
                                    <button type="button" class="btn btn-soft-primary btn-sm" data-bs-toggle="modal" data-bs-target="#completeFieldRegistration-{{ $worker->id }}">Completar y activar…</button>
                                @else
                                    <span class="badge bg-warning-subtle text-warning align-content-center">Posible duplicado</span>
                                @endif
                                <button type="button" class="btn btn-soft-danger btn-sm" data-bs-toggle="modal" data-bs-target="#rejectFieldRegistration-{{ $worker->id }}">Rechazar alta…</button>
                            </div>
                            @if($field_registration_matches[$worker->id]->isNotEmpty())
                                <form method="POST" action="{{ route('human_resources.workers.merge-field-registration', $worker) }}" class="d-flex gap-1 justify-content-end mt-2" onsubmit="return confirm('La fusión es total y no se puede deshacer. ¿Continuar?')">
                                    @csrf
                                    <select name="existing_worker_id" class="form-select form-select-sm w-auto" required aria-label="Trabajador existente para fusionar">
                                        <option value="">Es duplicado de…</option>
                                        @foreach($field_registration_matches[$worker->id] as $match)
                                            <option value="{{ $match->id }}">{{ $match->last_name }}, {{ $match->first_name }} ({{ $match->nss ?: 'sin NSS' }})</option>
                                        @endforeach
                                    </select>
                                    <button type="submit" class="btn btn-outline-danger btn-sm">Fusionar</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-4">No hay altas en obra pendientes.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@if($field_registration_rows->hasPages())
    <div class="card-footer border-top d-flex justify-content-end">{{ $field_registration_rows->links('pagination::bootstrap-5') }}</div>
@endif

@foreach($field_registration_rows as $worker)
    <div class="modal fade" id="completeFieldRegistration-{{ $worker->id }}" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <form method="POST" action="{{ route('human_resources.workers.complete-field-registration', $worker) }}" class="modal-content">
                @csrf
                <input type="hidden" name="_form" value="complete_field_registration_{{ $worker->id }}">
                <div class="modal-header">
                    <h5 class="modal-title">Completar y activar · {{ $worker->first_name }} {{ $worker->last_name }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted">NSS y CURP del alta: {{ $worker->nss }} · {{ $worker->curp }}</p>
                    @can('hr_amounts.view')
                        <div class="mb-3">
                            <label class="form-label" for="field_employee_code_{{ $worker->id }}">No. de cuenta bancaria</label>
                            <input id="field_employee_code_{{ $worker->id }}" name="employee_code" class="form-control @error('employee_code') is-invalid @enderror" value="{{ old('employee_code', $worker->employee_code) }}">
                            @error('employee_code')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="field_weekly_salary_{{ $worker->id }}">Sueldo oficial semanal <span class="text-danger">*</span></label>
                            <input id="field_weekly_salary_{{ $worker->id }}" name="weekly_salary" type="number" min="0" step="0.01" class="form-control @error('weekly_salary') is-invalid @enderror" value="{{ old('weekly_salary', $worker->agreed_weekly_salary) }}" required>
                            @error('weekly_salary')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    @else
                        <div class="alert alert-info mb-0">La forma de pago y el sueldo los revisa RH jefe.</div>
                    @endcan
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-success">Activar trabajador</button>
                </div>
            </form>
        </div>
    </div>
    <div class="modal fade" id="rejectFieldRegistration-{{ $worker->id }}" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <form method="POST" action="{{ route('human_resources.workers.reject-field-registration', $worker) }}" class="modal-content">
                @csrf
                <input type="hidden" name="_form" value="reject_field_registration_{{ $worker->id }}">
                <div class="modal-header">
                    <h5 class="modal-title">Rechazar alta · {{ $worker->first_name }} {{ $worker->last_name }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label" for="field_rejection_reason_{{ $worker->id }}">Motivo <span class="text-danger">*</span></label>
                    <textarea id="field_rejection_reason_{{ $worker->id }}" name="reason" rows="3" class="form-control @error('reason') is-invalid @enderror" required>{{ old('reason') }}</textarea>
                    @error('reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <p class="text-danger fs-12 mt-2 mb-0">Se anularán sus asignaciones y días capturados, y se rechazarán sus correcciones pendientes.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-danger">Rechazar alta</button>
                </div>
            </form>
        </div>
    </div>
@endforeach

@foreach($field_registration_rows as $worker)
    @if(old('_form') === "complete_field_registration_{$worker->id}")
        @push('scripts')
            <script>document.addEventListener('DOMContentLoaded', () => bootstrap.Modal.getOrCreateInstance(document.getElementById('completeFieldRegistration-{{ $worker->id }}')).show());</script>
        @endpush
    @elseif(old('_form') === "reject_field_registration_{$worker->id}")
        @push('scripts')
            <script>document.addEventListener('DOMContentLoaded', () => bootstrap.Modal.getOrCreateInstance(document.getElementById('rejectFieldRegistration-{{ $worker->id }}')).show());</script>
        @endpush
    @endif
@endforeach
