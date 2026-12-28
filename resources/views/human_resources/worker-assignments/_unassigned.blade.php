<div class="card-body border-bottom py-2">
    <form method="GET" class="row g-2">
        <input type="hidden" name="tab" value="unassigned">
        <div class="col-md"><input name="search" type="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Nombre, apodo, cargo o cuadrilla" aria-label="Buscar"></div>
        <div class="col-md-3">
            <select name="position_category_id" class="form-select form-select-sm" aria-label="Cargo">
                <option value="">Todos los cargos</option>
                @foreach($positionCategories as $positionCategory)<option value="{{ $positionCategory->id }}" @selected((string) $positionCategoryId === (string) $positionCategory->id)>{{ $positionCategory->name }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-3">
            <select name="worker_group_id" class="form-select form-select-sm" aria-label="Cuadrilla">
                <option value="">Todas las cuadrillas</option>
                @foreach($workerGroups as $workerGroup)<option value="{{ $workerGroup->id }}" @selected((string) $workerGroupId === (string) $workerGroup->id)>{{ $workerGroup->name }}</option>@endforeach
            </select>
        </div>
        <div class="col-auto"><button class="btn btn-soft-primary btn-sm" type="submit">Filtrar</button></div>
    </form>
</div>
@php($can_assign = auth()->user()->can('hr_assignments.update'))
@if($can_assign && $unassignedWorkers->isNotEmpty())
    @include('human_resources.worker-assignments._select-all')
@endif
<ul class="list-group list-group-flush">
    @forelse($unassignedWorkers as $worker)
        @php($group = $worker->groups->first())
        @php($last = $lastAssignments->get($worker->id))
        <li class="list-group-item py-2">
            <div class="row g-2 align-items-center">
                <div class="col-lg-4 d-flex align-items-center gap-2">
                    @if($can_assign)
                        <input type="checkbox" class="form-check-input flex-shrink-0 mt-0 unassigned-selection" name="worker_ids[]" value="{{ $worker->id }}" form="assign-many-form" aria-label="Seleccionar {{ $worker->first_name }} {{ $worker->last_name }}">
                    @endif
                    <div>
                        <a class="text-dark fw-medium" href="{{ route('human_resources.workers.show', $worker) }}">{{ $worker->last_name }}, {{ $worker->first_name }}</a>
                        <div class="text-muted fs-12">@if($worker->nickname)“{{ $worker->nickname }}” · @endif{{ $worker->positionCategory?->name ?: 'Sin puesto' }} · {{ $group?->name ?: 'Sin cuadrilla' }}</div>
                    </div>
                </div>
                <div class="col-lg-5 text-muted fs-13">
                    @if($last)
                        Última Obra: <span class="text-dark">{{ $last->projectWork?->name ?: 'Obra no disponible' }}</span>@if($last->end_date), hasta el {{ $last->end_date->format('d/m/Y') }}@endif
                    @else
                        Sin asignaciones anteriores
                    @endif
                </div>
                <div class="col-lg-3 d-flex justify-content-lg-end">
                    @if($can_assign)
                        <button type="button" class="btn btn-soft-primary btn-sm" data-bs-toggle="collapse" data-bs-target="#assign-{{ $worker->id }}" aria-expanded="false"><i class="ri-map-pin-add-line me-1"></i>Asignar…</button>
                    @endif
                </div>
            </div>
            @if($can_assign)
                <div class="collapse {{ (int) old('worker_id') === $worker->id ? 'show' : '' }}" id="assign-{{ $worker->id }}">
                    <form method="POST" action="{{ route('human_resources.worker-assignments.assign') }}" class="row g-2 align-items-end pt-2">
                        @csrf
                        <input type="hidden" name="assignment_form" value="assign">
                        <input type="hidden" name="worker_id" value="{{ $worker->id }}">
                        <div class="col-md-6">
                            <label class="form-label fs-12" for="assign-work-{{ $worker->id }}">Proyecto / Obra</label>
                            <select id="assign-work-{{ $worker->id }}" name="project_work_id" class="form-select form-select-sm" required>
                                <option value="">Selecciona una Obra</option>
                                @foreach($projectWorks as $projectWork)<option value="{{ $projectWork->id }}" @selected((int) old('project_work_id', $last?->project_work_id) === $projectWork->id)>{{ $projectWork->project?->name }} / {{ $projectWork->name }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fs-12" for="assign-date-{{ $worker->id }}">Fecha de inicio</label>
                            <input id="assign-date-{{ $worker->id }}" name="start_date" type="date" value="{{ old('start_date', today()->toDateString()) }}" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-auto"><button type="submit" class="btn btn-primary btn-sm">Asignar</button></div>
                    </form>
                </div>
            @endif
        </li>
    @empty
        @include('human_resources.worker-assignments._empty', ['message' => $search !== '' || $positionCategoryId || $workerGroupId ? 'Nadie coincide con estos filtros.' : 'Al día: todas las personas activas tienen Obra.'])
    @endforelse
</ul>
@if($unassignedWorkers->hasPages())<div class="card-footer border-top d-flex justify-content-end">{{ $unassignedWorkers->links('pagination::bootstrap-5') }}</div>@endif
@if($can_assign && $unassignedWorkers->isNotEmpty())
    @push('floating-bar')
        <x-human-resources.floating-selection-bar selector=".unassigned-selection">
            <form id="assign-many-form" method="POST" action="{{ route('human_resources.worker-assignments.assign-many') }}" class="d-flex flex-wrap gap-2 align-items-center justify-content-center" data-confirm-title="Asignar en grupo" data-confirm="Las personas seleccionadas quedarán asignadas a la Obra elegida." data-confirm-ok="Asignar">
                @csrf
                <select name="project_work_id" class="form-select form-select-sm w-auto" style="max-width: 18rem" aria-label="Obra destino" required>
                    <option value="">Selecciona una Obra</option>
                    @foreach($projectWorks as $projectWork)<option value="{{ $projectWork->id }}">{{ $projectWork->project?->name }} / {{ $projectWork->name }}</option>@endforeach
                </select>
                <input name="start_date" type="date" value="{{ today()->toDateString() }}" class="form-control form-control-sm w-auto" aria-label="Fecha de inicio" required>
                <button type="submit" class="btn btn-primary btn-sm">Asignar a esta Obra</button>
            </form>
        </x-human-resources.floating-selection-bar>
    @endpush
@endif
