@php($late_errors = $errors->getBag('lateOvertime'))
<div class="modal fade" id="createLateOvertimeModal" tabindex="-1" aria-labelledby="createLateOvertimeLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="POST" action="{{ route('human_resources.late-overtime-requests.store') }}" data-confirm-title="Solicitar horas extra fuera de plazo" data-confirm="Las horas extra se enviarán a RRHH para su autorización." data-confirm-ok="Enviar a RRHH">
            @csrf
            <input type="hidden" name="worker_id" value="{{ old('worker_id') }}">
            <input type="hidden" name="project_work_id" value="{{ old('project_work_id') }}">
            <input type="hidden" name="date" value="{{ old('date') }}">
            <input type="hidden" name="worker_name" value="{{ old('worker_name') }}">
            <div class="modal-header">
                <h5 class="modal-title" id="createLateOvertimeLabel">HE fuera de plazo</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <p class="mb-3" data-late-summary></p>
                @foreach(['worker_id', 'project_work_id', 'date'] as $field)
                    @error($field, 'lateOvertime')<div class="alert alert-danger" role="alert">{{ $message }}</div>@enderror
                @endforeach
                <div class="mb-3">
                    <label class="form-label" for="late_hours">Horas</label>
                    <input id="late_hours" name="hours" type="number" min="1" max="16" step="0.5" value="{{ old('hours') }}" required
                           class="form-control @error('hours', 'lateOvertime') is-invalid @enderror">
                    @error('hours', 'lateOvertime')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <label class="form-label" for="late_reason">Motivo</label>
                <textarea id="late_reason" name="reason" class="form-control @error('reason', 'lateOvertime') is-invalid @enderror" maxlength="500" rows="3" required>{{ old('reason') }}</textarea>
                @error('reason', 'lateOvertime')<div class="invalid-feedback">{{ $message }}</div>@enderror
                <div class="form-text">RH aprueba o rechaza la solicitud. Al aprobarla, estas horas reemplazan las que hubiera ese día.</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary">Solicitar a RH</button>
            </div>
        </form>
    </div>
</div>
@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const modal = document.getElementById('createLateOvertimeModal');
            const form = modal.querySelector('form');
            const summary = () => {
                const [year, month, day] = form.elements.date.value.split('-');
                modal.querySelector('[data-late-summary]').textContent = `${form.elements.worker_name.value} · ${day}/${month}/${year}`;
            };
            modal.addEventListener('show.bs.modal', event => {
                const trigger = event.relatedTarget;
                if (trigger) {
                    form.elements.worker_id.value = trigger.dataset.lateWorkerId;
                    form.elements.worker_name.value = trigger.dataset.lateWorkerName;
                    form.elements.project_work_id.value = trigger.dataset.lateWorkId;
                    form.elements.date.value = trigger.dataset.lateDate;
                    form.elements.hours.value = '';
                    form.elements.reason.value = '';
                }
                summary();
            });
            @if($late_errors->any())
                bootstrap.Modal.getOrCreateInstance(modal).show();
            @endif
        });
    </script>
@endpush
