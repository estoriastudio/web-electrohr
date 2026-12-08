<div>
    <div class="card">
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-3">
                    <label class="form-label" for="movements-from">Desde</label>
                    <input id="movements-from" type="date" class="form-control @error('from') is-invalid @enderror" wire:model.live="from">
                    @error('from')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="movements-to">Hasta</label>
                    <input id="movements-to" type="date" class="form-control @error('to') is-invalid @enderror" wire:model.live="to">
                    @error('to')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="movements-type">Tipo</label>
                    <select id="movements-type" class="form-select" wire:model.live="type">
                        <option value="all">Altas y bajas</option>
                        <option value="hire">Altas</option>
                        <option value="termination">Bajas</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="movements-project">Proyecto</label>
                    <select id="movements-project" class="form-select" wire:model.live="projectId">
                        <option value="">Todos</option>
                        @foreach($options['projects'] as $project)
                            <option value="{{ $project->id }}">{{ $project->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="movements-work">Obra</label>
                    <select id="movements-work" class="form-select" wire:model.live="projectWorkId">
                        <option value="">Todas</option>
                        @foreach($options['projectWorks'] as $work)
                            <option value="{{ $work->id }}">{{ $work->project?->name }} · {{ $work->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="movements-group">Cuadrilla</label>
                    <select id="movements-group" class="form-select" wire:model.live="workerGroupId">
                        <option value="">Todas</option>
                        @foreach($options['workerGroups'] as $group)
                            <option value="{{ $group->id }}">{{ $group->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="movements-position">Cargo</label>
                    <select id="movements-position" class="form-select" wire:model.live="positionCategoryId">
                        <option value="">Todos</option>
                        @foreach($options['positionCategories'] as $category)
                            <option value="{{ $category->id }}">{{ $category->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="movements-reason">Motivo</label>
                    <input id="movements-reason" type="search" class="form-control" wire:model.live.debounce.300ms="reason" placeholder="Filtrar por motivo">
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="movements-group-by">Filas por</label>
                    <select id="movements-group-by" class="form-select" wire:model.live="groupBy">
                        @foreach($groupLabels as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="movements-period">Columnas por</label>
                    <select id="movements-period" class="form-select" wire:model.live="periodBy">
                        <option value="week">Semana (viernes a jueves)</option>
                        <option value="month">Mes</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="movements-measure">Medida</label>
                    <select id="movements-measure" class="form-select" wire:model.live="measure">
                        <option value="both">Altas, bajas y neto</option>
                        <option value="hires">Altas</option>
                        <option value="terminations">Bajas</option>
                        <option value="net">Neto</option>
                    </select>
                </div>
            </div>
            @error('to')<div class="text-danger mt-2">{{ $message }}</div>@enderror
        </div>
    </div>

    <div class="card">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2 border-bottom">
            <div>
                <h4 class="card-title mb-0">Resumen de movimientos</h4>
                <span class="text-muted fs-13">{{ $report['totals']['hires'] }} altas · {{ $report['totals']['terminations'] }} bajas · Neto {{ $report['totals']['net'] }}</span>
            </div>
            <button type="button" class="btn btn-sm btn-primary" wire:click="exportCsv" wire:loading.attr="disabled" wire:target="exportCsv">
                <i class="ri-download-2-line me-1"></i>Exportar CSV
            </button>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table align-middle text-nowrap table-hover table-centered mb-0">
                    <thead class="bg-light-subtle">
                        <tr>
                            <th>{{ $groupLabels[$groupBy] }}</th>
                            @foreach($report['buckets'] as $bucket)
                                <th>{{ $bucket['label'] }}</th>
                            @endforeach
                            @if($measure === 'both' || $measure === 'hires')<th>Total altas</th>@endif
                            @if($measure === 'both' || $measure === 'terminations')<th>Total bajas</th>@endif
                            @if($measure === 'both' || $measure === 'net')<th>Total neto</th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($report['rows'] as $row)
                            <tr>
                                <td>{{ $row['label'] }}</td>
                                @foreach($report['buckets'] as $bucket)
                                    @php($cell = $row['cells'][$bucket['key']])
                                    <td>
                                        @if($measure === 'both')
                                            <span class="text-success">A {{ $cell['hires'] }}</span>
                                            <span class="text-muted mx-1">·</span>
                                            <span class="text-danger">B {{ $cell['terminations'] }}</span>
                                            <span class="text-muted mx-1">·</span>
                                            <span>N {{ $cell['net'] }}</span>
                                        @elseif($measure === 'hires')
                                            {{ $cell['hires'] }}
                                        @elseif($measure === 'terminations')
                                            {{ $cell['terminations'] }}
                                        @else
                                            {{ $cell['net'] }}
                                        @endif
                                    </td>
                                @endforeach
                                @if($measure === 'both' || $measure === 'hires')<td>{{ $row['totals']['hires'] }}</td>@endif
                                @if($measure === 'both' || $measure === 'terminations')<td>{{ $row['totals']['terminations'] }}</td>@endif
                                @if($measure === 'both' || $measure === 'net')<td>{{ $row['totals']['net'] }}</td>@endif
                            </tr>
                        @empty
                            <tr><td colspan="{{ count($report['buckets']) + 1 + ($measure === 'both' ? 3 : 1) }}" class="text-center text-muted py-4">No hay movimientos con estos filtros.</td></tr>
                        @endforelse
                    </tbody>
                    <tfoot class="bg-light-subtle fw-semibold">
                        <tr>
                            <td>Totales</td>
                            @foreach($report['buckets'] as $bucket)
                                @php($cell = $report['column_totals'][$bucket['key']])
                                <td>
                                    @if($measure === 'both')
                                        <span class="text-success">A {{ $cell['hires'] }}</span>
                                        <span class="text-muted mx-1">·</span>
                                        <span class="text-danger">B {{ $cell['terminations'] }}</span>
                                        <span class="text-muted mx-1">·</span>
                                        <span>N {{ $cell['net'] }}</span>
                                    @elseif($measure === 'hires')
                                        {{ $cell['hires'] }}
                                    @elseif($measure === 'terminations')
                                        {{ $cell['terminations'] }}
                                    @else
                                        {{ $cell['net'] }}
                                    @endif
                                </td>
                            @endforeach
                            @if($measure === 'both' || $measure === 'hires')<td>{{ $report['totals']['hires'] }}</td>@endif
                            @if($measure === 'both' || $measure === 'terminations')<td>{{ $report['totals']['terminations'] }}</td>@endif
                            @if($measure === 'both' || $measure === 'net')<td>{{ $report['totals']['net'] }}</td>@endif
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center border-bottom">
            <h4 class="card-title mb-0">Detalle de movimientos</h4>
            <span class="text-muted fs-13">{{ $report['events']->count() }} registros</span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table align-middle text-nowrap table-hover table-centered mb-0">
                    <thead class="bg-light-subtle">
                        <tr><th>Fecha</th><th>Tipo</th><th>Persona</th><th>Obra</th><th>Cuadrilla</th><th>Cargo</th><th>Motivo</th></tr>
                    </thead>
                    <tbody>
                        @forelse($report['events'] as $event)
                            <tr>
                                <td>{{ $event['date']->format('d/m/Y') }}</td>
                                <td><span class="badge {{ $event['type'] === 'hire' ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' }} py-1 px-2 fs-12">{{ $event['type_label'] }}</span></td>
                                <td>
                                    {{ trim($event['worker']->first_name.' '.$event['worker']->last_name) }}
                                    @if($event['worker']->status === 'pre_registered')<span class="badge bg-warning-subtle text-warning ms-1">Pre-registro</span>@endif
                                </td>
                                <td>{{ $event['work']?->name ?? 'Sin Obra' }}</td>
                                <td>{{ $event['group']?->name ?? 'Sin cuadrilla' }}</td>
                                <td>{{ $event['category']?->name ?? 'Sin cargo' }}</td>
                                <td>{{ $event['reason'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center text-muted py-4">No hay movimientos con estos filtros.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
