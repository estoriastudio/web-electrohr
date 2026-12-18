@if($vacationProjectWorks->isNotEmpty())
    <div class="modal fade" id="bulkWorkerVacationModal" tabindex="-1" aria-labelledby="bulkWorkerVacationModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" method="POST" action="{{ route('human_resources.worker-vacations.store') }}" data-confirm-title="Solicitar vacaciones" data-confirm="Las solicitudes de vacaciones se enviarán a RRHH para su autorización." data-confirm-ok="Enviar a RRHH">
                @csrf
                <input type="hidden" name="return_to_workers" value="1">
                <input type="hidden" name="return_to_workers_action" value="vacation">
                <div id="bulk-vacation-worker-ids"></div>
                <div class="modal-header">
                    <h2 class="modal-title fs-5" id="bulkWorkerVacationModalLabel">Solicitar vacaciones</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    @if(old('return_to_workers_action') === 'vacation' && $errors->any())
                        <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
                    @endif
                    <label class="form-label" for="bulkVacationProjectWork">Obra</label>
                    <select id="bulkVacationProjectWork" name="project_work_id" class="form-select mb-3" required>
                        @foreach($vacationProjectWorks as $projectWork)
                            <option value="{{ $projectWork->id }}" @selected((string) old('project_work_id') === (string) $projectWork->id)>{{ $projectWork->name }}</option>
                        @endforeach
                    </select>
                    <p class="small text-muted" id="bulk-vacation-selection-summary"></p>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="bulkVacationStartDate">Inicio</label>
                            <input id="bulkVacationStartDate" name="start_date" type="date" min="{{ today()->toDateString() }}" value="{{ old('start_date') }}" class="form-control" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="bulkVacationEndDate">Fin</label>
                            <input id="bulkVacationEndDate" name="end_date" type="date" min="{{ today()->toDateString() }}" value="{{ old('end_date') }}" class="form-control" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="bulkVacationNotes">Notas</label>
                            <textarea id="bulkVacationNotes" name="notes" class="form-control" maxlength="1000" rows="3">{{ old('notes') }}</textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Enviar solicitudes</button>
                </div>
            </form>
        </div>
    </div>
@endif

@if($restProjectWorks->isNotEmpty())
    <div class="modal fade" id="bulkWorkerRestModal" tabindex="-1" aria-labelledby="bulkWorkerRestModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <form class="modal-content" method="POST" action="{{ route('human_resources.rest-requests.store') }}" data-confirm-title="Proponer descanso" data-confirm="La propuesta de descanso se enviará a RRHH para su autorización." data-confirm-ok="Enviar a RRHH">
                @csrf
                <input type="hidden" name="return_to_workers" value="1">
                <input type="hidden" name="return_to_workers_action" value="rest">
                <div id="bulk-rest-worker-ids"></div>
                <div class="modal-header">
                    <h2 class="modal-title fs-5" id="bulkWorkerRestModalLabel">Proponer descanso</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    @if(old('return_to_workers_action') === 'rest' && $errors->any())
                        <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
                    @endif
                    <label class="form-label" for="bulkRestProjectWork">Obra</label>
                    <select id="bulkRestProjectWork" name="project_work_id" class="form-select mb-3" required>
                        @foreach($restProjectWorks as $projectWork)
                            <option value="{{ $projectWork->id }}" @selected((string) old('project_work_id') === (string) $projectWork->id)>{{ $projectWork->name }}</option>
                        @endforeach
                    </select>
                    <p class="small text-muted" id="bulk-rest-selection-summary"></p>
                    <fieldset>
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
                    </fieldset>
                    <label class="form-label mt-3" for="bulkRestReason">Motivo (opcional)</label>
                    <textarea id="bulkRestReason" name="reason" class="form-control" maxlength="255" rows="2">{{ old('reason') }}</textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Enviar propuestas</button>
                </div>
            </form>
        </div>
    </div>
@endif

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const checkboxes = () => [...document.querySelectorAll('.worker-selection:checked')];
            const selectionCount = document.getElementById('worker-selection-count');
            const updateCount = () => {
                const count = checkboxes().length;
                if (selectionCount) selectionCount.textContent = `${count} persona(s) seleccionada(s)`;
                const vacationButton = document.getElementById('bulkVacationButton');
                if (vacationButton) vacationButton.textContent = `Solicitar vacaciones (${count})…`;
            };

            document.querySelectorAll('.worker-selection').forEach((checkbox) => checkbox.addEventListener('change', updateCount));

            const groupSelect = document.getElementById('selectWorkerGroup');
            const groupButton = document.getElementById('selectWorkerGroupButton');
            if (groupSelect && groupButton) {
                groupButton.addEventListener('click', () => {
                    if (!groupSelect.value) return;
                    document.querySelectorAll('.worker-selection').forEach((checkbox) => {
                        if (checkbox.dataset.groupId === groupSelect.value) checkbox.checked = true;
                    });
                    updateCount();
                });
            }

            const bindBulkModal = (modalId, workSelectId, containerId, summaryId) => {
                const modal = document.getElementById(modalId);
                const workSelect = document.getElementById(workSelectId);
                const container = document.getElementById(containerId);
                const summary = document.getElementById(summaryId);
                if (!modal || !workSelect || !container || !summary) return;

                const updateTargets = () => {
                    const selected = checkboxes();
                    const matching = selected.filter((checkbox) => checkbox.dataset.workId === workSelect.value);
                    container.replaceChildren(...matching.map((checkbox) => {
                        const input = document.createElement('input');
                        input.type = 'hidden';
                        input.name = 'worker_ids[]';
                        input.value = checkbox.value;
                        return input;
                    }));
                    summary.textContent = `${matching.length} de ${selected.length} persona(s) seleccionada(s) pertenecen a la Obra elegida.`;
                    modal.querySelector('[type="submit"]').disabled = matching.length === 0;
                };

                modal.addEventListener('show.bs.modal', updateTargets);
                workSelect.addEventListener('change', updateTargets);
            };

            bindBulkModal('bulkWorkerVacationModal', 'bulkVacationProjectWork', 'bulk-vacation-worker-ids', 'bulk-vacation-selection-summary');
            bindBulkModal('bulkWorkerRestModal', 'bulkRestProjectWork', 'bulk-rest-worker-ids', 'bulk-rest-selection-summary');

            @if(old('return_to_workers') && old('worker_ids'))
                const oldWorkerIds = @json(array_map('strval', (array) old('worker_ids', [])));
                document.querySelectorAll('.worker-selection').forEach((checkbox) => {
                    checkbox.checked = oldWorkerIds.includes(checkbox.value);
                });
                updateCount();
                const modalToShow = document.getElementById(@json(old('return_to_workers_action') === 'rest' ? 'bulkWorkerRestModal' : 'bulkWorkerVacationModal'))
                    || document.querySelector('#bulkWorkerRestModal, #bulkWorkerVacationModal');
                if (modalToShow) bootstrap.Modal.getOrCreateInstance(modalToShow).show();
            @endif
        });
    </script>
@endpush
