<div class="modal fade" id="rest-proposal-modal" wire:ignore.self tabindex="-1" aria-labelledby="rest-proposal-modal-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <form class="modal-content" wire:submit="proposeRest" data-confirm-title="Proponer descanso" data-confirm="La propuesta de descanso se enviará a RRHH para su autorización." data-confirm-ok="Enviar a RRHH">
            <div class="modal-header">
                <h2 class="modal-title fs-5" id="rest-proposal-modal-title">Proponer descanso</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <p>Seleccionaste {{ count($selected) }} persona(s) de {{ $work->name }}.</p>
                <fieldset class="mb-3">
                    <legend class="form-label">Días de descanso (hoy y las próximas 2 semanas)</legend>
                    <div class="row g-2">
                        @foreach(range(0, 13) as $offset)
                            @php($optionDate = today()->addDays($offset))
                            <div class="col-6">
                                <label class="form-check">
                                    <input class="form-check-input" type="checkbox" wire:model="rest_dates" value="{{ $optionDate->toDateString() }}">
                                    <span class="form-check-label">{{ $optionDate->format('d/m/Y') }}</span>
                                </label>
                            </div>
                        @endforeach
                    </div>
                    @error('rest_dates')<div class="text-danger small">{{ $message }}</div>@enderror
                    @error('rest_dates.*')<div class="text-danger small">{{ $message }}</div>@enderror
                </fieldset>
                <label for="rest-proposal-reason" class="form-label">Motivo (opcional)</label>
                <textarea id="rest-proposal-reason" class="form-control @error('rest_reason') is-invalid @enderror" wire:model="rest_reason" maxlength="255" rows="2"></textarea>
                @error('rest_reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
                @if($can_propose_rest)
                    <hr>
                    <h3 class="fs-6">Último descanso de las personas visibles</h3>
                    <ul class="mb-0">
                        @foreach($rest_selected_workers as $selectedWorker)
                                @php($lastRest = $selectedWorker['last_rest'])
                                <li>{{ $selectedWorker['name'] }}:
                                    @if($lastRest['date']){{ $lastRest['date']->format('d/m/Y') }} · {{ $lastRest['work'] ?: 'Obra sin registro' }} · hace {{ $lastRest['days_ago'] }} días
                                    ({{ $lastRest['days_worked'] }} días trabajados desde entonces)
                                    @else sin descanso registrado ({{ $lastRest['days_worked'] }} días trabajados registrados) @endif
                                </li>
                        @endforeach
                    </ul>
                @endif
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">Enviar propuesta</button>
            </div>
        </form>
    </div>
</div>
