<div class="modal fade" id="createRestRequestModal" tabindex="-1" aria-labelledby="createRestRequestModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <form class="modal-content" method="POST" action="{{ route('human_resources.rest-requests.store') }}" data-confirm-title="Proponer descanso" data-confirm="La propuesta de descanso se enviará a RRHH para su autorización." data-confirm-ok="Enviar a RRHH">
            @csrf
            <input type="hidden" name="project_work_id" value="{{ $rest_work->id }}">
            <input type="hidden" name="worker_ids[]" value="{{ $rest_worker->id }}">
            <input type="hidden" name="return_to_worker" value="1">
            <div class="modal-header">
                <h2 class="modal-title fs-5" id="createRestRequestModalLabel">Proponer descanso</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <p>{{ $rest_worker->first_name }} {{ $rest_worker->last_name }} · {{ $rest_work->name }}</p>
                @if($rest_last['date'])
                    <p class="small text-muted">Último descanso: {{ $rest_last['date']->format('d/m/Y') }} · {{ $rest_last['work'] ?: 'Obra sin registro' }} · hace {{ $rest_last['days_ago'] }} días · {{ $rest_last['days_worked'] }} días trabajados desde entonces.</p>
                @else
                    <p class="small text-muted">Sin descanso registrado · {{ $rest_last['days_worked'] }} días trabajados registrados.</p>
                @endif
                @if($rest_last['next'])<p class="small text-info">Próximo descanso aprobado: {{ $rest_last['next']->format('d/m/Y') }}</p>@endif
                <fieldset class="mb-3">
                    <legend class="form-label">Días de descanso (hoy y las próximas 2 semanas)</legend>
                    <div class="row g-2">
                        @foreach(range(0, 13) as $offset)
                            @php($optionDate = today()->addDays($offset))
                            <div class="col-6">
                                <label class="form-check">
                                    <input class="form-check-input" type="checkbox" name="dates[]" value="{{ $optionDate->toDateString() }}" @checked(in_array($optionDate->toDateString(), old('dates', []), true))>
                                    <span class="form-check-label">{{ $optionDate->format('d/m/Y') }}</span>
                                </label>
                            </div>
                        @endforeach
                    </div>
                    @error('dates')<div class="text-danger small">{{ $message }}</div>@enderror
                    @error('dates.*')<div class="text-danger small">{{ $message }}</div>@enderror
                </fieldset>
                <label for="rest-request-reason" class="form-label">Motivo (opcional)</label>
                <textarea id="rest-request-reason" name="reason" class="form-control @error('reason') is-invalid @enderror" maxlength="255" rows="2">{{ old('reason') }}</textarea>
                @error('reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
                @error('worker_ids')<div class="text-danger small">{{ $message }}</div>@enderror
                @error('worker_ids.*')<div class="text-danger small">{{ $message }}</div>@enderror
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary">Enviar propuesta</button>
            </div>
        </form>
    </div>
</div>
@if($errors->any() && old('return_to_worker'))
    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', () => bootstrap.Modal.getOrCreateInstance(document.getElementById('createRestRequestModal')).show());
        </script>
    @endpush
@endif
