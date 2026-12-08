<div>
    @php
        use App\Services\PayrollLaborCostReport;

        $period_options = $periods->map(fn ($period) => $period->start_date->format('d/m/Y').' – '.$period->end_date->format('d/m/Y'));
        $columns = ['name' => $group_label, ...PayrollLaborCostReport::COLUMNS];
        $selects = [
            'from' => ['Desde (periodo)', $period_options, null],
            'to' => ['Hasta (periodo)', $period_options, null],
            'manager' => ['Gerente', $managers, 'Todos'],
            'project' => ['Proyecto', $projects->pluck('name', 'id'), 'Todos'],
            'site' => ['Obra', $sites->pluck('name', 'id'), 'Todas'],
            'group' => ['Agrupar por', PayrollLaborCostReport::GROUPS, null],
        ];
    @endphp

    <div class="card">
        <div class="card-body">
            <div class="row g-3">
                @foreach($selects as $key => [$label, $options, $placeholder])
                    <div class="col-xl-2 col-md-4 col-sm-6">
                        <label class="form-label" for="cost-{{ $key }}">{{ $label }}</label>
                        <select id="cost-{{ $key }}" class="form-select" wire:model.live="{{ $key }}">
                            @if($placeholder)
                                <option value="">{{ $placeholder }}</option>
                            @endif
                            @foreach($options as $value => $name)
                                <option value="{{ $value }}">{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center border-bottom">
            <h4 class="card-title mb-0">Costos de mano de obra</h4>
            @if($from && $to)
                <a class="btn btn-sm btn-soft-primary" href="{{ route('human_resources.payroll.costs.export', $filters) }}" wire:loading.remove>
                    <i class="ri-download-2-line me-1"></i> Exportar CSV
                </a>
            @endif
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table align-middle text-nowrap table-hover table-centered mb-0">
                    <thead class="bg-light-subtle">
                        <tr>
                            @foreach($columns as $key => $label)
                                <th scope="col" @if($key === $sort) aria-sort="{{ $direction === 'asc' ? 'ascending' : 'descending' }}" @endif>
                                    <button type="button" class="btn btn-sm btn-light" wire:click="sortBy('{{ $key }}')">
                                        {{ $label }}
                                        @if($key === $sort)
                                            <i class="{{ $direction === 'asc' ? 'ri-arrow-up-line' : 'ri-arrow-down-line' }}" aria-hidden="true"></i>
                                        @endif
                                    </button>
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($page_rows as $row)
                            <tr wire:key="labor-cost-{{ $filters['group'] }}-{{ $row['key'] }}">
                                <td class="fw-medium">
                                    {{ $row['name'] }}
                                    @if($row['indirect'])
                                        <span class="badge bg-secondary-subtle text-secondary py-1 px-2 fs-12">Indirecto</span>
                                    @endif
                                </td>
                                @foreach(PayrollLaborCostReport::COLUMNS as $key => $label)
                                    <td>{{ in_array($key, ['workers', 'days'], true) ? $row[$key] : ($row[$key] < 0 ? '-' : '').'$'.number_format(abs($row[$key]) / 100, 2) }}</td>
                                @endforeach
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ count($columns) }}" class="text-center text-muted py-4">
                                    {{ $periods->isEmpty() ? 'No hay periodos de nómina.' : 'No hay costos con estos filtros.' }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <div class="card-footer border-top">
            <p class="text-muted mb-0">El apoyo enviado ya está descontado del costo propio. Los descuentos de nómina no son costo.</p>
            {{ $page_rows->links() }}
        </div>
    </div>
</div>
