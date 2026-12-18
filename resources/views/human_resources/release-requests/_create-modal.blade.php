@php($release_errors = $errors->getBag('releaseRequest'))
<div class="modal fade" id="createReleaseModal" tabindex="-1" aria-labelledby="createReleaseLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form id="create-release-form" class="modal-content" method="POST" action="{{ route('human_resources.release-requests.store') }}" data-confirm-title="Reportar salida de obra" data-confirm="La salida de obra se enviará a RRHH para que la resuelva." data-confirm-ok="Enviar a RRHH">
            @csrf
            @isset($release_worker)
                <input type="hidden" name="worker_ids[]" value="{{ $release_worker->id }}">
            @else
                <div id="release-worker-ids"></div>
            @endisset
            <div class="modal-header">
                <h5 class="modal-title" id="createReleaseLabel">Ya no está en mi Obra</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                @isset($release_worker)
                    <p class="mb-3">{{ $release_worker->first_name }} {{ $release_worker->last_name }}</p>
                @else
                    <p class="mb-3" id="release-selection-summary"></p>
                @endisset
                @foreach($release_errors->get('worker_ids*') as $messages)
                    @foreach($messages as $message)
                        <div class="alert alert-danger" role="alert">{{ $message }}</div>
                    @endforeach
                @endforeach
                <div class="mb-3">
                    <label class="form-label" for="release_last_day">Último día en la Obra</label>
                    <input id="release_last_day" name="last_day" type="date" max="{{ today()->toDateString() }}" value="{{ old('last_day', today()->toDateString()) }}" class="form-control @error('last_day', 'releaseRequest') is-invalid @enderror" required>
                    @error('last_day', 'releaseRequest')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="mb-3">
                    <label class="form-label" for="release_report_reason">Motivo</label>
                    <select id="release_report_reason" name="reason" class="form-select @error('reason', 'releaseRequest') is-invalid @enderror" required>
                        <option value="">Selecciona un motivo</option>
                        @foreach(\App\Models\WorkerReleaseRequest::REASONS as $value => $label)
                            <option value="{{ $value }}" @selected(old('reason') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('reason', 'releaseRequest')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <label class="form-label" for="release_note">Nota</label>
                <textarea id="release_note" name="note" class="form-control @error('note', 'releaseRequest') is-invalid @enderror" maxlength="500" rows="3">{{ old('note') }}</textarea>
                @error('note', 'releaseRequest')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary">Avisar a RH</button>
            </div>
        </form>
    </div>
</div>
@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const modal = document.getElementById('createReleaseModal');
            const summary = document.getElementById('release-selection-summary');
            if (summary) {
                modal.addEventListener('show.bs.modal', () => {
                    const selected = [...document.querySelectorAll('.worker-selection:checked[data-can-release="1"]')];
                    const hiddenInputs = selected.map((checkbox) => {
                        const input = document.createElement('input');
                        input.type = 'hidden';
                        input.name = 'worker_ids[]';
                        input.value = checkbox.value;
                        return input;
                    });
                    document.getElementById('release-worker-ids').replaceChildren(...hiddenInputs);
                    const count = selected.length;
                    summary.textContent = count ? `${count} persona(s) seleccionada(s).` : 'Selecciona al menos una persona en el listado.';
                    modal.querySelector('[type="submit"]').disabled = !count;
                });
            }
            @if($release_errors->any())
                bootstrap.Modal.getOrCreateInstance(modal).show();
            @endif
        });
    </script>
@endpush
