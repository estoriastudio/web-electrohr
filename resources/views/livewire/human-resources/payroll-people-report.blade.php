<div>
    @php($money = fn ($cents) => ($cents < 0 ? '-' : '').'$'.number_format(abs($cents) / 100, 2))
    <div class="card">
        <div class="card-body">
            <div class="row g-3 align-items-end">
                <div class="col-xl-3 col-md-6">
                    <label class="form-label" for="people-period">Periodo</label>
                    <select id="people-period" class="form-select" wire:model.live="periodId">
                        <option value="0">Selecciona un periodo</option>
                        @foreach($periods as $item)
                            <option value="{{ $item->id }}">
                                {{ $item->start_date->format('d/m/Y') }}–{{ $item->end_date->format('d/m/Y') }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-xl-3 col-md-6">
                    <label class="form-label" for="people-search">Persona</label>
                    <input id="people-search" type="search" class="form-control" placeholder="Nombre o apodo"
                        wire:model.live.debounce.300ms="search">
                </div>
                <div class="col-xl-2 col-md-4">
                    <label class="form-label" for="people-project">Proyecto</label>
                    <select id="people-project" class="form-select" wire:model.live="projectId">
                        <option value="">Todos</option>
                        @foreach($projects as $item)
                            <option value="{{ $item['id'] }}">{{ $item['name'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-xl-2 col-md-4">
                    <label class="form-label" for="people-site">Obra</label>
                    <select id="people-site" class="form-select" wire:model.live="siteId">
                        <option value="">Todas</option>
                        @foreach($sites as $item)
                            <option value="{{ $item['id'] }}">{{ $item['name'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-xl-2 col-md-4">
                    <label class="form-label" for="people-group">Cuadrilla</label>
                    <select id="people-group" class="form-select" wire:model.live="workerGroupId">
                        <option value="">Todas</option>
                        @foreach($groups as $item)
                            <option value="{{ $item['id'] }}">{{ $item['name'] }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-md-6 col-xl-3">
            <div class="card">
                <div class="card-body">
                    <h5 class="card-title mb-2">Personas</h5>
                    <p class="text-muted fw-medium fs-22 mb-0">{{ $people_count }}</p>
                </div>
            </div>
        </div>
        <div class="col-md-6 col-xl-3">
            <div class="card">
                <div class="card-body">
                    <h5 class="card-title mb-2">Total final</h5>
                    <p class="text-muted fw-medium fs-22 mb-0">{{ $money($total_final_cents) }}</p>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center border-bottom flex-wrap gap-2">
            <h4 class="card-title mb-0">Nómina por persona</h4>
            @if($period)
                <a class="btn btn-sm btn-soft-primary"
                    href="{{ route('human_resources.payroll.people.export', [
                        'period' => $periodId,
                        'project' => $projectId ?: null,
                        'site' => $siteId ?: null,
                        'worker_group' => $workerGroupId ?: null,
                        'q' => $search ?: null,
                    ]) }}">
                    <i class="ri-download-2-line me-1"></i> Exportar CSV
                </a>
            @endif
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table align-middle text-nowrap table-hover table-centered mb-0">
                    <thead class="bg-light-subtle">
                        <tr>
                            <th>Persona</th><th>Cuadrilla</th><th>Obras</th><th>Días pagados</th><th>Importe días</th>
                            <th>HE horas</th><th>HE importe</th><th>Incentivo</th><th>Ajustes</th><th>Reembolsos</th>
                            <th>Devolución caja</th><th>Préstamo</th><th>Material</th><th>Pensión</th><th>Infonavit</th>
                            <th>Caja ahorro</th><th>Otros</th><th>Propuesto</th><th>Final</th><th>Diferencia</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($worker_page as $person)
                            @php($totals = $person['totals'])
                            <tr wire:key="payroll-person-{{ $person['worker_id'] }}">
                                <td class="text-wrap">
                                    <details>
                                        <summary class="text-dark fw-medium">{{ $person['name'] }}</summary>
                                        <div class="mt-2">
                                            @if($person['nickname'])<div>Apodo: {{ $person['nickname'] }}</div>@endif
                                            @if($person['nss'])<div>NSS: {{ $person['nss'] }}</div>@endif
                                            @if($person['position'])<div>Cargo: {{ $person['position'] }}</div>@endif
                                            @foreach($person['projects'] as $project)
                                                <div class="mt-3">
                                                    <strong>{{ $project['project'] }}</strong>
                                                    @if($project['group'])<span class="text-muted"> · {{ $project['group'] }}</span>@endif
                                                    <div class="table-responsive mt-2">
                                                        <table class="table table-sm table-bordered mb-0">
                                                            <thead class="bg-light-subtle">
                                                                <tr><th>Fecha</th><th>Obra</th><th>Incidencia</th><th>HE</th><th>Importe del día</th></tr>
                                                            </thead>
                                                            <tbody>
                                                                @foreach($project['days'] as $day)
                                                                    <tr>
                                                                        <td>{{ \Carbon\Carbon::parse($day['date'])->format('d/m/Y') }}</td>
                                                                        <td>{{ $day['site'] }}</td><td>{{ $day['incident'] }}</td>
                                                                        <td>{{ number_format($day['hours'], 2) }}</td>
                                                                        <td>{{ $money($day['amount_cents']) }}</td>
                                                                    </tr>
                                                                @endforeach
                                                            </tbody>
                                                        </table>
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                    </details>
                                </td>
                                <td class="text-wrap">{{ $person['groups']->implode(', ') ?: '—' }}</td>
                                <td class="text-wrap">{{ $person['sites']->implode(', ') ?: '—' }}</td>
                                <td>{{ $totals['days_paid'] }}</td>
                                <td>{{ $money($totals['days_amount_cents']) }}</td>
                                <td>{{ number_format($totals['overtime_hours'], 2) }}</td>
                                <td>{{ $money($totals['overtime_cents']) }}</td>
                                <td>{{ $money($totals['incentive_cents']) }}</td>
                                <td>{{ $money($totals['adjustments_cents']) }}</td>
                                <td>{{ $money($totals['reimbursement_cents']) }}</td>
                                <td>{{ $money($totals['savings_payout_cents']) }}</td>
                                <td>{{ $money($totals['loan_cents']) }}</td>
                                <td>{{ $money($totals['material_cents']) }}</td>
                                <td>{{ $money($totals['alimony_cents']) }}</td>
                                <td>{{ $money($totals['infonavit_cents']) }}</td>
                                <td>{{ $money($totals['savings_cents']) }}</td>
                                <td>{{ $money($totals['other_cents']) }}</td>
                                <td>{{ $money($totals['proposed_cents']) }}</td>
                                <td>{{ $money($totals['final_cents']) }}</td>
                                <td>{{ $money($totals['difference_cents']) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="20" class="text-center text-muted py-4">
                                    {{ $period ? 'No hay trabajadores para los filtros seleccionados.' : 'No hay periodos con nómina.' }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if($worker_page->hasPages())
            <div class="card-footer border-top">{{ $worker_page->links() }}</div>
        @endif
    </div>
</div>
