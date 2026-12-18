<div class="modal fade" id="changeAttendanceCorrectionModal" wire:ignore.self tabindex="-1" aria-labelledby="changeAttendanceCorrectionTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="{{ route('human_resources.attendance-corrections.store') }}" class="modal-content" data-confirm-title="Solicitar corrección" data-confirm="La corrección de asistencia se enviará a RRHH para su autorización." data-confirm-ok="Enviar a RRHH">
            @csrf
            <input type="hidden" name="type" value="change">
            <input type="hidden" name="worker_id" id="change_correction_worker_id" value="{{ old('worker_id') }}">
            <input type="hidden" name="project_work_id" id="change_correction_work_id" value="{{ old('project_work_id') }}">
            <input type="hidden" name="dates[]" id="change_correction_date" value="{{ old('dates.0') }}">
            <input type="hidden" name="worker_name" id="change_correction_worker_name_input" value="{{ old('worker_name') }}">
            <div class="modal-header">
                <h2 class="modal-title fs-5" id="changeAttendanceCorrectionTitle">Solicitar corrección de captura</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted">Trabajador: <strong id="change_correction_worker_name">{{ old('worker_name') }}</strong> · Fecha: <strong id="change_correction_date_label">{{ old('dates.0') }}</strong></p>
                <div class="mb-3">
                    <label class="form-label" for="change_correction_incident">Incidencia correcta</label>
                    <select id="change_correction_incident" name="new_incident" class="form-select" required>
                        <option value="">Selecciona una incidencia</option>
                        @foreach($incidents as $code => $incident)
                            <option value="{{ $code }}" @selected(old('new_incident') === $code)>{{ $incident['label'] }}</option>
                        @endforeach
                    </select>
                    @error('new_incident')<div class="text-danger small">{{ $message }}</div>@enderror
                </div>
                <div>
                    <label class="form-label" for="change_correction_reason">Motivo</label>
                    <textarea id="change_correction_reason" name="reason" class="form-control" rows="3" maxlength="500" required>{{ old('reason') }}</textarea>
                    @error('reason')<div class="text-danger small">{{ $message }}</div>@enderror
                </div>
                @error('dates')<div class="text-danger small mt-2">{{ $message }}</div>@enderror
                @error('worker_id')<div class="text-danger small mt-2">{{ $message }}</div>@enderror
                @if(session('error'))<div class="text-danger small mt-2">{{ session('error') }}</div>@endif
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary">Enviar a RH</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="retroAttendanceCorrectionModal" wire:ignore.self tabindex="-1" aria-labelledby="retroAttendanceCorrectionTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form method="POST" action="{{ route('human_resources.attendance-corrections.store') }}" class="modal-content" data-confirm-title="Solicitar corrección" data-confirm="La corrección de asistencia se enviará a RRHH para su autorización." data-confirm-ok="Enviar a RRHH">
            @csrf
            <input type="hidden" name="type" value="retro">
            <input type="hidden" name="project_work_id" value="{{ $work?->id }}">
            <div class="modal-header">
                <h2 class="modal-title fs-5" id="retroAttendanceCorrectionTitle">Registrar captura retroactiva</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted">Solicita a RH agregar una incidencia para una persona que no estaba en el padrón de esta Obra.</p>
                <div class="mb-3">
                    <label class="form-label" for="retro_correction_worker">Trabajador</label>
                    <select id="retro_correction_worker" name="worker_id" class="form-select" required>
                        <option value="">Selecciona un trabajador</option>
                        @foreach($correction_workers as $correctionWorker)
                            <option value="{{ $correctionWorker->id }}" @selected((string) old('worker_id') === (string) $correctionWorker->id)>
                                {{ $correctionWorker->last_name }}, {{ $correctionWorker->first_name }}{{ $correctionWorker->nickname ? " ({$correctionWorker->nickname})" : '' }}
                            </option>
                        @endforeach
                    </select>
                    @error('worker_id')<div class="text-danger small">{{ $message }}</div>@enderror
                </div>
                <div class="mb-3">
                    <label class="form-label">Días a solicitar</label>
                    <div data-correction-date-list>
                        @foreach(old('dates', ['']) as $dateValue)
                            <div class="input-group mb-2">
                                <input type="date" name="dates[]" value="{{ $dateValue }}" max="{{ today()->subDay()->toDateString() }}" class="form-control" required>
                                @if(!$loop->first)
                                    <button type="button" class="btn btn-outline-danger" aria-label="Quitar fecha" data-remove-correction-date>Quitar</button>
                                @endif
                            </div>
                        @endforeach
                    </div>
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-add-correction-date>Agregar otro día</button>
                    @error('dates')<div class="text-danger small">{{ $message }}</div>@enderror
                    @foreach($errors->get('dates.*') as $messages)
                        @foreach($messages as $message)<div class="text-danger small">{{ $message }}</div>@endforeach
                    @endforeach
                </div>
                <div class="mb-3">
                    <label class="form-label" for="retro_correction_incident">Incidencia</label>
                    <select id="retro_correction_incident" name="new_incident" class="form-select" required>
                        <option value="">Selecciona una incidencia</option>
                        @foreach($incidents as $code => $incident)
                            <option value="{{ $code }}" @selected(old('new_incident') === $code)>{{ $incident['label'] }}</option>
                        @endforeach
                    </select>
                    @error('new_incident')<div class="text-danger small">{{ $message }}</div>@enderror
                </div>
                <div>
                    <label class="form-label" for="retro_correction_reason">Motivo</label>
                    <textarea id="retro_correction_reason" name="reason" class="form-control" rows="3" maxlength="500" required>{{ old('reason') }}</textarea>
                    @error('reason')<div class="text-danger small">{{ $message }}</div>@enderror
                </div>
                @if(session('error'))<div class="text-danger small mt-2">{{ session('error') }}</div>@endif
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary">Enviar a RH</button>
            </div>
        </form>
    </div>
</div>
