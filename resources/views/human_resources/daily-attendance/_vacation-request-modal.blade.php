<div class="modal fade" id="vacation-request-modal" wire:ignore.self tabindex="-1" aria-labelledby="vacation-request-modal-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <form class="modal-content" wire:submit="requestVacation" data-confirm-title="Solicitar vacaciones" data-confirm="La solicitud de vacaciones se enviará a RRHH para su autorización." data-confirm-ok="Enviar a RRHH">
            <div class="modal-header">
                <h2 class="modal-title fs-5" id="vacation-request-modal-title">Solicitar vacaciones</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <p>{{ count($selected) }} persona(s) seleccionada(s) de {{ $work->name }}.</p>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="vacation-start-date">Inicio</label>
                        <input id="vacation-start-date" type="date" min="{{ today()->toDateString() }}"
                               class="form-control @error('vacation_start_date') is-invalid @enderror" wire:model="vacation_start_date" required>
                        @error('vacation_start_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="vacation-end-date">Fin</label>
                        <input id="vacation-end-date" type="date" min="{{ $vacation_start_date ?: today()->toDateString() }}"
                               class="form-control @error('vacation_end_date') is-invalid @enderror" wire:model="vacation_end_date" required>
                        @error('vacation_end_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="vacation-notes">Notas (opcional)</label>
                        <textarea id="vacation-notes" class="form-control @error('vacation_notes') is-invalid @enderror"
                                  wire:model="vacation_notes" maxlength="1000" rows="2"></textarea>
                        @error('vacation_notes')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
                <hr>
                <h3 class="fs-6">Días de vacaciones en {{ today()->year }}</h3>
                <ul class="mb-0">
                    @foreach($vacation_selected_workers as $selectedWorker)
                        <li>{{ $selectedWorker['name'] }}:
                            {{ $selectedWorker['days']['taken'] }} tomados ·
                            {{ $selectedWorker['days']['scheduled'] }} programados ·
                            {{ $selectedWorker['days']['pending'] }} pendientes
                        </li>
                    @endforeach
                </ul>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-success" wire:loading.attr="disabled">Enviar solicitud</button>
            </div>
        </form>
    </div>
</div>
