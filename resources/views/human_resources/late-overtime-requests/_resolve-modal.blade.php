@php($late_errors = $errors->getBag('lateOvertimeResolution'))
<div class="modal fade" id="resolveLateModal" tabindex="-1" aria-labelledby="resolveLateLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="POST" action="{{ route('human_resources.late-overtime-requests.resolve') }}">
            @csrf
            @method('PATCH')
            <input type="hidden" name="action">
            <div data-late-ids></div>
            <div class="modal-header">
                <h5 class="modal-title" id="resolveLateLabel">Resolver HE fuera de plazo</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <p data-late-summary></p>
                @foreach($late_errors->get('request_ids*') as $messages)
                    @foreach($messages as $message)
                        <div class="alert alert-danger" role="alert">{{ $message }}</div>
                    @endforeach
                @endforeach
                <label class="form-label" for="late_resolution" data-late-note-label>Nota de RH</label>
                <textarea id="late_resolution" name="resolution" class="form-control @error('resolution', 'lateOvertimeResolution') is-invalid @enderror" maxlength="500" rows="3">{{ old('resolution') }}</textarea>
                @error('resolution', 'lateOvertimeResolution')<div class="invalid-feedback">{{ $message }}</div>@enderror
                <div class="form-text" data-late-note-help></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary">Confirmar</button>
            </div>
        </form>
    </div>
</div>
@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const modal = document.getElementById('resolveLateModal');
            const form = modal.querySelector('form');
            const all = document.getElementById('select-all-late');
            const checkboxes = Array.from(document.querySelectorAll('[data-late-selection]'));
            const oldAction = @js(old('action'));
            const oldIds = @js(array_values((array) old('request_ids', [])));
            all.disabled = !checkboxes.length;
            all.addEventListener('change', () => checkboxes.forEach(input => input.checked = all.checked));
            checkboxes.forEach(input => input.addEventListener('change', () => {
                const count = checkboxes.filter(input => input.checked).length;
                all.checked = count === checkboxes.length;
                all.indeterminate = count > 0 && !all.checked;
            }));

            modal.addEventListener('show.bs.modal', event => {
                const trigger = event.relatedTarget;
                const action = trigger?.dataset.lateAction ?? oldAction;
                const ids = trigger
                    ? (trigger.dataset.lateId ? [trigger.dataset.lateId] : checkboxes.filter(input => input.checked).map(input => input.value))
                    : oldIds;
                const rejecting = action === 'rejected';
                form.elements.action.value = action;
                form.elements.resolution.required = rejecting;
                modal.querySelector('#resolveLateLabel').textContent = rejecting ? 'Rechazar HE fuera de plazo' : 'Aprobar HE fuera de plazo';
                modal.querySelector('[data-late-note-label]').textContent = rejecting ? 'Motivo del rechazo' : 'Nota de RH';
                modal.querySelector('[data-late-note-help]').textContent = rejecting
                    ? 'Se envía a quien pidió las horas.'
                    : 'Opcional. Las horas aprobadas reemplazan las que hubiera ese día.';
                modal.querySelector('[data-late-summary]').textContent = ids.length
                    ? `${ids.length} solicitud(es) seleccionada(s).`
                    : 'Selecciona al menos una solicitud pendiente.';
                modal.querySelector('[data-late-ids]').replaceChildren(...ids.map(id => {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'request_ids[]';
                    input.value = id;
                    return input;
                }));
                modal.querySelector('[type="submit"]').disabled = !ids.length;
            });
            @if($late_errors->any())
                bootstrap.Modal.getOrCreateInstance(modal).show();
            @endif
        });
    </script>
@endpush
