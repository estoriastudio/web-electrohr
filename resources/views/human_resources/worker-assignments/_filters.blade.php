{{-- Filtros compartidos: Proyecto, Obra y persona. Recibe lo que ya usa la bandeja. --}}
<div class="card-body border-bottom py-2">
    <form method="GET" class="row g-2">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <input type="hidden" name="state" value="{{ $state }}">
        <div class="col-md">
            <input name="search" type="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Buscar persona" aria-label="Buscar persona">
        </div>
        <div class="col-md-3">
            <select name="project_id" class="form-select form-select-sm" aria-label="Proyecto">
                <option value="">Todos los proyectos</option>
                @foreach($filterProjects as $project)<option value="{{ $project->id }}" @selected((string) $projectId === (string) $project->id)>{{ $project->name }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-3">
            <select name="project_work_id" class="form-select form-select-sm" aria-label="Obra">
                <option value="">Todas las Obras</option>
                @foreach($filterWorks as $work)<option value="{{ $work->id }}" @selected((string) $projectWorkId === (string) $work->id)>{{ $work->project?->name }} / {{ $work->name }}</option>@endforeach
            </select>
        </div>
        @isset($withType)
            <div class="col-md-3">
                <select name="correction_type" class="form-select form-select-sm" aria-label="Tipo de corrección">
                    <option value="">Todos los tipos</option>
                    <option value="change" @selected($correctionType === 'change')>Cambio</option>
                    <option value="retro" @selected($correctionType === 'retro')>Retroactiva</option>
                </select>
            </div>
        @endisset
        <div class="col-auto">
            <button class="btn btn-soft-primary btn-sm" type="submit">Filtrar</button>
            @if($search !== '' || $projectId || $projectWorkId)
                <a class="btn btn-link btn-sm" href="{{ route('human_resources.worker-assignments.index', ['tab' => $tab, 'state' => $state]) }}">Quitar filtros</a>
            @endif
        </div>
    </form>
</div>
