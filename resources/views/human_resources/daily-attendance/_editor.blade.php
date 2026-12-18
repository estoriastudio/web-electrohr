<div class="modal fade" id="daily-attendance-editor" wire:ignore.self tabindex="-1" aria-labelledby="daily-attendance-editor-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        @if($editor_worker)
            <form class="modal-content" wire:key="attendance-editor-{{ $editor }}-{{ $editor_worker->id }}" wire:submit="{{ ['incident' => 'capture', 'support' => 'saveSupport', 'departure' => 'reportDeparture'][$editor] }}"
                  @if($editor === 'departure') data-confirm-title="Reportar salida de obra" data-confirm="La salida de obra se enviará a RRHH para que la resuelva." data-confirm-ok="Enviar a RRHH" @endif>
                <div class="modal-header">
                    <h2 class="modal-title fs-5" id="daily-attendance-editor-title">{{ ['incident' => 'Incidencia', 'support' => 'Apoyo', 'departure' => 'Ya no está en mi Obra'][$editor] }}</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <p>{{ $editor_worker->first_name }} {{ $editor_worker->last_name }}</p>
                    @error('editor')<div class="alert alert-danger" role="alert">{{ $message }}</div>@enderror
                    @if($editor === 'incident')
                        <label for="attendance-row-incident" class="form-label">Incidencia</label>
                        <select id="attendance-row-incident" class="form-select @error('incident') is-invalid @enderror" wire:model="incident" required>
                            <option value="">Selecciona una incidencia</option>
                            @foreach($attendance->allowedIncidents($editor_worker) as $code)
                                <option value="{{ $code }}">{{ $incidents[$code]['label'] }}</option>
                            @endforeach
                        </select>
                        @error('incident')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <label for="attendance-row-reason" class="form-label mt-3">Motivo (si cambia una incidencia)</label>
                        <textarea id="attendance-row-reason" class="form-control @error('reason') is-invalid @enderror" wire:model="reason" maxlength="500" rows="2"></textarea>
                        @error('reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    @elseif($editor === 'support')
                        <label for="attendance-destination" class="form-label">Obra destino</label>
                        <select id="attendance-destination" class="form-select @error('destination') is-invalid @enderror" wire:model="destination" required>
                            <option value="">Selecciona una Obra</option>
                            @foreach($destinations as $option)<option value="{{ $option->id }}">{{ $option->name }}</option>@endforeach
                        </select>
                        @error('destination')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <label for="attendance-fraction" class="form-label mt-3">Duración</label>
                        <select id="attendance-fraction" class="form-select @error('fraction') is-invalid @enderror" wire:model="fraction" required>
                            <option value="">Selecciona una duración</option>
                            <option value="half">Medio día</option>
                            <option value="full">Día completo</option>
                        </select>
                        @error('fraction')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    @else
                        <label for="attendance-last-day" class="form-label">Último día en la Obra</label>
                        <input id="attendance-last-day" type="date" class="form-control @error('last_day') is-invalid @enderror" wire:model="last_day" max="{{ today()->toDateString() }}" required>
                        @error('last_day')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <label for="attendance-departure-reason" class="form-label mt-3">Motivo</label>
                        <select id="attendance-departure-reason" class="form-select @error('departure_reason') is-invalid @enderror" wire:model="departure_reason" required>
                            <option value="">Selecciona un motivo</option>
                            @foreach(\App\Models\WorkerReleaseRequest::REASONS as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                        </select>
                        @error('departure_reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <label for="attendance-departure-note" class="form-label mt-3">Nota</label>
                        <textarea id="attendance-departure-note" class="form-control @error('note') is-invalid @enderror" wire:model="note" maxlength="500" rows="2"></textarea>
                        @error('note')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    @endif
                </div>
                <div class="modal-footer">
                    @if($editor === 'support' && $supports->has($editor_worker->id))
                        <button type="button" class="btn btn-outline-danger me-auto" wire:click="saveSupport(true)" wire:confirm="¿Quitar este apoyo?">Quitar apoyo</button>
                    @endif
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">{{ $editor === 'departure' ? 'Avisar a RH' : 'Guardar' }}</button>
                </div>
            </form>
        @endif
    </div>
</div>
