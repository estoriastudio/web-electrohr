<div class="modal fade" id="resolveReleaseModal" tabindex="-1" aria-labelledby="resolveReleaseLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form class="modal-content" method="POST" action="{{ route('human_resources.release-requests.resolve') }}">
            @csrf
            @method('PATCH')
            <input type="hidden" name="action">
            <div data-release-ids></div>
            <div class="modal-header">
                <h5 class="modal-title" id="resolveReleaseLabel">Resolver salida de Obra</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <p data-release-summary></p>
                @foreach($errors->getBag('releaseResolution')->all() as $message)
                    <div class="alert alert-danger" role="alert">{{ $message }}</div>
                @endforeach
                @if(old('action') && session('error'))
                    <div class="alert alert-danger" role="alert">{{ session('error') }}</div>
                @endif
                <fieldset data-release-fields="reassigned" hidden disabled>
                    <div class="mb-3">
                        <label class="form-label" for="release_destination">Obra destino</label>
                        <select id="release_destination" name="project_work_id" class="form-select" required>
                            <option value="">Selecciona Obra</option>
                            @foreach($projectWorks as $work)
                                <option value="{{ $work->id }}" @selected((string) old('project_work_id') === (string) $work->id)>{{ $work->project?->name }} / {{ $work->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <label class="form-label" for="release_start_date">Fecha de inicio</label>
                    <input id="release_start_date" name="start_date" type="date" value="{{ old('start_date', today()->toDateString()) }}" class="form-control" required>
                </fieldset>
                <fieldset data-release-fields="terminated" hidden disabled>
                    <div class="mb-3">
                        <label class="form-label" for="release_termination_type">Tipo de baja</label>
                        <select id="release_termination_type" name="termination_type" class="form-select" required>
                            <option value="">Selecciona el tipo de baja</option>
                            @foreach(['resignation' => 'Renuncia', 'dismissal' => 'Despido', 'rest' => 'Descanso'] as $value => $label)
                                <option value="{{ $value }}" @selected(old('termination_type') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <label class="form-label" for="release_termination_reason">Nota de RH</label>
                    <textarea id="release_termination_reason" name="termination_reason" class="form-control" maxlength="248" rows="3">{{ old('termination_reason') }}</textarea>
                    <div class="form-text">Si no se indica una nota, se usará el motivo del aviso.</div>
                </fieldset>
                <fieldset data-release-fields="rejected" hidden disabled>
                    <label class="form-label" for="release_rejection">Motivo del rechazo</label>
                    <textarea id="release_rejection" name="resolution" class="form-control" maxlength="500" rows="3" required>{{ old('resolution') }}</textarea>
                </fieldset>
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
            const modal = document.getElementById('resolveReleaseModal');
            const form = modal.querySelector('form');
            const all = document.getElementById('select-all-releases');
            const checkboxes = Array.from(document.querySelectorAll('[data-release-selection]'));
            const labels = {
                reassigned: 'Reasignar',
                terminated: 'Registrar baja',
                unassigned: 'Dejar sin asignación',
                rejected: 'Rechazar',
            };
            const oldAction = @js(old('action'));
            const oldIds = @js(array_values((array) old('release_ids', [])));
            all.disabled = !checkboxes.length;
            all.addEventListener('change', () => checkboxes.forEach(input => input.checked = all.checked));
            checkboxes.forEach(input => input.addEventListener('change', () => {
                const count = checkboxes.filter(input => input.checked).length;
                all.checked = count === checkboxes.length;
                all.indeterminate = count > 0 && !all.checked;
            }));

            modal.addEventListener('show.bs.modal', event => {
                const trigger = event.relatedTarget;
                const action = trigger?.dataset.releaseAction ?? oldAction;
                const ids = trigger
                    ? (trigger.dataset.releaseId ? [trigger.dataset.releaseId] : checkboxes.filter(input => input.checked).map(input => input.value))
                    : oldIds;
                const row = Array.from(document.querySelectorAll('[data-release-id]')).find(button => button.dataset.releaseId === String(ids[0]));
                form.elements.action.value = action;
                modal.querySelector('#resolveReleaseLabel').textContent = labels[action] ?? 'Resolver salida de Obra';
                modal.querySelector('[data-release-summary]').textContent = ids.length
                    ? `${ids.length} aviso(s) seleccionado(s).${action === 'terminated' && row ? ` Fecha de baja: ${row.dataset.releaseDate}.` : ''}`
                    : 'Selecciona al menos un aviso pendiente.';
                modal.querySelector('[data-release-ids]').replaceChildren(...ids.map(id => {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'release_ids[]';
                    input.value = id;
                    return input;
                }));
                modal.querySelectorAll('[data-release-fields]').forEach(fields => {
                    fields.hidden = fields.disabled = fields.dataset.releaseFields !== action;
                });
                if (action === 'terminated' && trigger) {
                    form.elements.termination_type.value = row?.dataset.releaseReason === 'quit' ? 'resignation' : '';
                }
                modal.querySelector('[type="submit"]').disabled = !ids.length;
            });
            @if($errors->getBag('releaseResolution')->any() || (old('action') && session('error')))
                bootstrap.Modal.getOrCreateInstance(modal).show();
            @endif
        });
    </script>
@endpush
