<div>
    <div class="card mb-3">
        <div class="card-body">
            <div class="row g-3 align-items-end">
                <div class="col-lg-5">
                    <label class="form-label" for="staff_request_project_work">Proyecto / Obra</label>
                    <select id="staff_request_project_work" wire:model.live="projectWorkId" class="form-select @error('projectWorkId') is-invalid @enderror">
                        <option value="">Selecciona una Obra a tu cargo</option>
                        @foreach($projectWorks as $projectWork)
                            <option value="{{ $projectWork->id }}">{{ $projectWork->project?->name }} / {{ $projectWork->name }}</option>
                        @endforeach
                    </select>
                    @error('projectWorkId')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-4 col-lg-3">
                    <label class="form-label" for="staff_request_start_date">A partir de</label>
                    <input id="staff_request_start_date" type="date" wire:model="startDate" min="{{ $periodStart->toDateString() }}" max="{{ $periodEnd->toDateString() }}" class="form-control @error('startDate') is-invalid @enderror">
                    @error('startDate')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="form-text">Periodo vigente: {{ $periodStart->format('d/m') }} a {{ $periodEnd->format('d/m') }}.</div>
                </div>
                <div class="col-md-4 col-lg-2">
                    <label class="form-label" for="staff_request_location">Ubicación actual</label>
                    <select id="staff_request_location" wire:model.live="locationId" class="form-select">
                        <option value="">Todas</option>
                        @foreach($locations as $location)
                            <option value="{{ $location->id }}">{{ $location->project?->name }} / {{ $location->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4 col-lg-2">
                    <label class="form-label" for="staff_request_situation">Situación</label>
                    <select id="staff_request_situation" wire:model.live="situation" class="form-select">
                        <option value="">Todas</option>
                        <option value="unassigned">Sin asignación</option>
                        <option value="assigned">Asignado en otra Obra</option>
                        <option value="requested">Solicitado por otra Obra</option>
                        <option value="same_work">Ya está en esta Obra</option>
                        <option value="pre_registered">Pre-registro</option>
                    </select>
                </div>
            </div>
        </div>
    </div>

    @if($requestedAwayCount > 0)
        <div class="alert alert-warning" role="alert">
            Otra Obra está solicitando a {{ $requestedAwayCount }} trabajador(es) de tu personal.
        </div>
    @endif

    @if($selectedWork)
        <div class="row g-3">
            <div class="col-xl-8">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center border-bottom">
                        <div>
                            <h4 class="card-title mb-0">Personal disponible</h4>
                            <span class="text-muted fs-12">{{ $selectedWork->project?->name }} / {{ $selectedWork->name }} · {{ $workerCount }} personas</span>
                        </div>
                    </div>
                    <div class="card-body border-bottom">
                        <div class="row g-2 align-items-end">
                            <div class="col-md-5">
                                <label class="form-label" for="staff_request_search">Nombre o apodo</label>
                                <input id="staff_request_search" type="search" wire:model.live.debounce.300ms="search" class="form-control" placeholder="Buscar persona">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="staff_request_group">Cuadrilla</label>
                                <select id="staff_request_group" wire:model.live="workerGroupId" class="form-select">
                                    <option value="">Todas las cuadrillas</option>
                                    @foreach($workerGroups as $workerGroup)
                                        <option value="{{ $workerGroup->id }}">{{ $workerGroup->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label" for="staff_request_position">Cargo</label>
                                <select id="staff_request_position" wire:model.live="positionCategoryId" class="form-select">
                                    <option value="">Todos los cargos</option>
                                    @foreach($positionCategories as $positionCategory)
                                        <option value="{{ $positionCategory->id }}">{{ $positionCategory->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12 d-flex justify-content-end">
                                <button type="button" class="btn btn-soft-primary btn-sm" wire:click="addSelectedGroup" wire:loading.attr="disabled" @disabled($workerGroupId === '')>
                                    <i class="ri-team-line me-1"></i>Seleccionar cuadrilla
                                </button>
                            </div>
                        </div>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table align-middle text-nowrap table-hover table-centered mb-0">
                                <thead class="bg-light-subtle">
                                    <tr>
                                        <th style="width: 32px;"></th>
                                        <th>Trabajador</th>
                                        <th>Cuadrilla</th>
                                        <th>Cargo</th>
                                        <th>Situación</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($workers as $worker)
                                        @php($currentGroup = $worker->groups->first())
                                        @php($situation = $situations->get($worker->id))
                                        <tr wire:key="staff-request-worker-{{ $worker->id }}">
                                            <td>
                                                <input class="form-check-input" type="checkbox" value="{{ $worker->id }}" wire:model="selectedWorkerIds" aria-label="Seleccionar {{ $worker->first_name }} {{ $worker->last_name }}" @disabled($situation['disabled'])>
                                            </td>
                                            <td>
                                                <span class="text-dark fw-medium">{{ $worker->last_name }}, {{ $worker->first_name }}</span>
                                                @if($worker->nickname)<div class="text-muted fs-12">{{ $worker->nickname }}</div>@endif
                                            </td>
                                            <td>{{ $currentGroup?->name ?: 'Sin cuadrilla' }}</td>
                                            <td>{{ $worker->positionCategory?->name ?: '—' }}</td>
                                            <td>{{ $situation['label'] }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="5" class="text-center text-muted py-4">No hay personas con estos filtros.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                        <div class="card-footer border-top d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <span class="text-muted fs-12">Mostrando {{ $workers->count() }} de {{ $workerCount }} personas.</span>
                            <div class="d-flex gap-2">
                                @if($workerCount > $workers->count())
                                    <button type="button" class="btn btn-light btn-sm" wire:click="loadMoreWorkers">Ver más</button>
                                @endif
                                <button type="button" class="btn btn-primary btn-sm" wire:click="addSelectedWorkers" wire:loading.attr="disabled" @disabled($selectedWorkerIds === [])>
                                    <i class="ri-add-line me-1"></i>Agregar seleccionados
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-xl-4">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center border-bottom">
                        <h4 class="card-title mb-0">Borrador</h4>
                        <span class="badge bg-secondary-subtle text-secondary py-1 px-2 fs-12">{{ $draft?->lines->count() ?? 0 }}</span>
                    </div>
                    @if($draft)
                        <div class="card-body p-0">
                            <ul class="list-group list-group-flush">
                                @forelse($draft->lines as $line)
                                    <li class="list-group-item d-flex justify-content-between align-items-center gap-2" wire:key="draft-line-{{ $line->id }}">
                                        <div>
                                            <span class="fw-medium">{{ $line->worker->first_name }} {{ $line->worker->last_name }}</span>
                                            <div class="text-muted fs-12">{{ $line->workerGroup?->name ?: 'Sin cuadrilla' }}</div>
                                        </div>
                                        <button type="button" class="btn btn-soft-danger btn-sm" wire:click="removeDraftLine({{ $line->id }})" wire:confirm="¿Quitar a esta persona del borrador?">
                                            <i class="ri-close-line align-middle fs-18"></i>
                                        </button>
                                    </li>
                                @empty
                                    <li class="list-group-item text-center text-muted py-4">Agrega personas para preparar la solicitud.</li>
                                @endforelse
                            </ul>
                        </div>
                        <div class="card-body border-top">
                            <label class="form-label" for="draft_start_date">A partir de</label>
                            <input id="draft_start_date" type="date" wire:model="startDate" min="{{ $periodStart->toDateString() }}" max="{{ $periodEnd->toDateString() }}" class="form-control @error('startDate') is-invalid @enderror">
                            @error('startDate')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            <div class="d-grid gap-2 mt-3">
                                <button type="button" class="btn btn-primary" wire:click="sendDraft" data-confirm-title="Solicitar personal" data-confirm="La solicitud de personal se enviará a RRHH para que asigne a las personas." data-confirm-ok="Enviar a RRHH" wire:loading.attr="disabled" @disabled($draft->lines->isEmpty())>
                                    <i class="ri-send-plane-line me-1"></i>Enviar solicitud a RH
                                </button>
                                <button type="button" class="btn btn-outline-danger btn-sm" wire:click="discardDraft" wire:confirm="¿Descartar este borrador y sus personas?">
                                    Descartar borrador
                                </button>
                            </div>
                        </div>
                    @else
                        <div class="card-body text-center text-muted py-4">Selecciona personas para crear un borrador.</div>
                    @endif
                </div>
            </div>
        </div>
    @else
        <div class="alert alert-info" role="alert">Selecciona una Obra a tu cargo para consultar y solicitar personal.</div>
    @endif

    <div class="card mt-3">
        <div class="card-header d-flex justify-content-between align-items-center border-bottom">
            <h4 class="card-title mb-0">Solicitudes enviadas</h4>
            <span class="text-muted fs-13">{{ $sentRequests->total() }} solicitudes</span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table align-middle text-nowrap table-hover table-centered mb-0">
                    <thead class="bg-light-subtle">
                        <tr><th>Proyecto / Obra</th><th>Enviada</th><th>A partir de</th><th>Personas pendientes</th><th>Estado</th><th>Detalle</th></tr>
                    </thead>
                    <tbody>
                        @forelse($sentRequests as $staffRequest)
                            <tr wire:key="sent-request-{{ $staffRequest->id }}">
                                <td>{{ $staffRequest->projectWork->project?->name }} / {{ $staffRequest->projectWork->name }}</td>
                                <td>{{ $staffRequest->sent_at?->format('d/m/Y H:i') ?: '—' }}</td>
                                <td>{{ $staffRequest->start_date?->format('d/m/Y') ?: '—' }}</td>
                                <td>{{ $staffRequest->pending_lines_count }}</td>
                                <td><span class="badge {{ $staffRequest->status === 'sent' ? 'bg-warning-subtle text-warning' : 'bg-success-subtle text-success' }} py-1 px-2 fs-12">{{ $staffRequest->status === 'sent' ? 'Enviada a RH' : 'Cerrada' }}</span></td>
                                <td><a href="{{ route('human_resources.staff-requests.show', $staffRequest) }}" class="btn btn-light btn-sm"><i class="ri-eye-line align-middle fs-18"></i></a></td>
                            </tr>
                            @foreach($staffRequest->lines as $line)
                                <tr wire:key="sent-request-line-{{ $line->id }}">
                                    <td colspan="3" class="ps-4">
                                        <span class="text-muted">{{ $line->worker->first_name }} {{ $line->worker->last_name }}</span>
                                        @if($line->resolution)<div class="text-muted fs-12">{{ $line->resolution }}</div>@endif
                                    </td>
                                    <td>
                                        <span class="badge {{ ['pending' => 'bg-warning-subtle text-warning', 'approved' => 'bg-success-subtle text-success', 'rejected' => 'bg-danger-subtle text-danger', 'withdrawn' => 'bg-secondary-subtle text-secondary'][$line->status] }} py-1 px-2 fs-12">
                                            {{ ['pending' => 'Pendiente', 'approved' => 'Aprobada', 'rejected' => 'Rechazada', 'withdrawn' => 'Retirada'][$line->status] }}
                                        </span>
                                    </td>
                                    <td>
                                        @if($line->status === 'pending')
                                            <button type="button" class="btn btn-soft-danger btn-sm" wire:click="withdrawLine({{ $line->id }})" wire:confirm="¿Retirar a esta persona de la solicitud?">Retirar</button>
                                        @endif
                                    </td>
                                    <td></td>
                                </tr>
                            @endforeach
                        @empty
                            <tr><td colspan="6" class="text-center text-muted py-4">Aún no has enviado solicitudes.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if($sentRequests->hasPages())
            <div class="card-footer border-top d-flex justify-content-end">{{ $sentRequests->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
</div>
