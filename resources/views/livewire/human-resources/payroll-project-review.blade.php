<div>
    <div class="card">
        <div class="card-header border-bottom d-flex flex-wrap justify-content-between align-items-start gap-2">
            <div>
                <h4 class="card-title mb-1">Obras del Proyecto</h4>
                <p class="text-muted fs-12 mb-0">Verifica la incidencia y las horas extra de cada día, aprueba las HE y confirma la letra del incentivo. Aquí no se ven montos: RH jefe los pone después.</p>
            </div>
            @can('hr_payroll_review.authorize')
                <form method="POST" action="{{ route('human_resources.payroll-projects.review', $payrollProject) }}" class="text-end">
                    @csrf
                    <button class="btn btn-primary" type="submit" @disabled($blocked)>Revisar Proyecto</button>
                    @if($blocked)<div class="text-muted fs-12 mt-1" style="max-width: 360px">{{ $blocked }}</div>@endif
                </form>
            @endcan
        </div>
        <div class="card-body">
            <div class="hr-status-list">
                @forelse($sites as $site)
                    @php($site_review = $site_reviews[$site->id] ?? null)
                    <div @class(['hr-status-card', 'is-done' => $site_review]) wire:key="payroll-site-{{ $site->id }}">
                        <h5>{{ $site->name }}</h5>
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                            @if($site_review)
                                <span class="fs-12"><span class="badge bg-success-subtle text-success">Revisada</span> {{ $reviewers[$site_review['by']] ?? 'usuario no disponible' }}</span>
                            @else
                                <span class="badge bg-warning-subtle text-warning">Pendiente</span>
                            @endif
                            @if($can_review && $period_ended)
                                <form method="POST" action="{{ route('human_resources.payroll-projects.site-reviewed', $payrollProject) }}">
                                    @csrf
                                    <input type="hidden" name="site_id" value="{{ $site->id }}">
                                    <input type="hidden" name="reviewed" value="{{ $site_review ? 0 : 1 }}">
                                    <button class="btn btn-soft-primary btn-sm" type="submit">{{ $site_review ? 'Quitar revisión' : 'Marcar como revisada' }}</button>
                                </form>
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="text-muted">No hay Obras con personal.</div>
                @endforelse
            </div>
        </div>
    </div>

    <div class="hr-kpis mb-3">
        <div class="hr-kpi"><span>Trabajadores</span><strong>{{ number_format($summary['workers']) }}</strong></div>
        <div @class(['hr-kpi', 'is-alert' => $summary['missing_days'] > 0])><span>Días sin captura</span><strong>{{ number_format($summary['missing_days']) }}</strong></div>
        <div class="hr-kpi"><span>HE registradas</span><strong>{{ rtrim(rtrim(number_format($summary['registered_overtime'], 2), '0'), '.') }} h</strong></div>
        <div class="hr-kpi"><span>HE aprobadas</span><strong>{{ rtrim(rtrim(number_format($summary['approved_overtime'], 2), '0'), '.') }} h</strong></div>
    </div>

    <div class="card">
        <div class="card-header border-bottom d-flex justify-content-between align-items-center">
            <h4 class="card-title mb-0">Incidencias, horas extra e incentivo</h4>
            <a class="btn btn-light btn-sm" href="{{ route('human_resources.payroll-projects.export', [$payrollProject, 'site_id' => $site_id, 'worker_group_id' => $worker_group_id, 'q' => $q]) }}">Exportar CSV</a>
        </div>
        <div class="card-body border-bottom">
            <div class="row g-3">
                <div class="col-md-4">
                    <label for="review-site" class="form-label">Obra</label>
                    <select wire:model.live="site_id" class="form-select" id="review-site">
                        <option value="">Todas</option>
                        @foreach($sites as $site)<option value="{{ $site->id }}">{{ $site->name }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label for="review-group" class="form-label">Cuadrilla</label>
                    <select wire:model.live="worker_group_id" class="form-select" id="review-group">
                        <option value="">Todas</option>
                        @foreach($groups as $group)<option value="{{ $group['id'] }}">{{ $group['name'] }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label for="review-worker" class="form-label">Nombre</label>
                    <input wire:model.live.debounce.300ms="q" class="form-control" id="review-worker" maxlength="255">
                </div>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="hr-grid">
                <table class="table align-middle text-nowrap table-centered mb-0">
                    <thead>
                        <tr>
                            <th class="hr-sticky-col">Trabajador</th><th>Cuadrilla</th>
                            @foreach($dates as $date)
                                <th title="{{ config('payroll.holidays')[$date] ?? '' }}">
                                    {{ \Carbon\Carbon::parse($date)->format('d/m') }} @if(isset(config('payroll.holidays')[$date])) ★ @endif
                                    @if(in_array($date, $carried_dates, true))<small class="d-block text-muted">sem. ant.</small>@endif
                                    @if(in_array($date, $deferred_dates, true))<small class="d-block text-muted">se paga la semana siguiente</small>@endif
                                </th>
                            @endforeach
                            <th>HE registradas</th><th>HE tardías</th><th>HE aprobadas</th><th>Incentivo</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($rows as $row)
                            <tr wire:key="payroll-worker-{{ $row['worker_id'] }}">
                                <th scope="row" class="hr-sticky-col">{{ $row['name'] }}</th><td>{{ $row['worker_group'] ?? '—' }}</td>
                                @foreach($row['days'] as $day)
                                    <td @class(['hr-day', 'text-muted' => $day['other_project']])>
                                        @if($day['deferred'])
                                            @if($day['other_project'])
                                                <span class="inc inc-other" title="Registrado en otra Obra">{{ $day['site'] }}</span>
                                            @else
                                                <x-hr.incident :code="$day['incident']" />
                                            @endif
                                            <small class="d-block">Se paga la semana siguiente</small>
                                        @elseif($day['other_project'])
                                            <span class="inc inc-other" title="Registrado en otra Obra">{{ $day['site'] }}</span>
                                        @elseif($day['missing'])
                                            <x-hr.incident missing />
                                        @else
                                            <x-hr.incident :code="$day['incident']" />
                                        @endif
                                        @if($day['carried'])<small class="d-block">sem. ant.</small>@endif
                                        @if($day['overtime'] > 0)<small class="d-block">{{ $day['overtime'] }} HE</small>@endif
                                        @if($day['pending'])<small class="d-block text-warning">Corrección pendiente</small>@endif
                                    </td>
                                @endforeach
                                <td>{{ $row['registered_overtime'] }}</td>
                                <td>{{ $row['late_overtime'] }}</td>
                                <td>
                                    @if($can_review)
                                        <label class="visually-hidden" for="review-he-{{ $row['worker_id'] }}">HE ordinarias aprobadas de {{ $row['name'] }}</label>
                                        <input type="number" min="0" max="{{ $row['registered_overtime'] - $row['late_overtime'] }}" step="0.01"
                                            id="review-he-{{ $row['worker_id'] }}" value="{{ $row['approved_ordinary'] }}"
                                            class="form-control form-control-sm @error('hours.'.$row['worker_id']) is-invalid @enderror"
                                            wire:change="saveOvertime({{ $row['worker_id'] }}, $event.target.value)">
                                        @error('hours.'.$row['worker_id'])<div class="invalid-feedback">{{ $message }}</div>@enderror
                                        <small class="text-muted">Total con tardías: {{ $row['approved_overtime'] }}</small>
                                    @else
                                        {{ $row['approved_overtime'] }}
                                    @endif
                                </td>
                                <td>
                                    @if($can_review && $row['approved_overtime'] == 0)
                                        <label class="visually-hidden" for="review-incentive-{{ $row['worker_id'] }}">Incentivo de {{ $row['name'] }}</label>
                                        <select class="form-select form-select-sm @error('letter.'.$row['worker_id']) is-invalid @enderror"
                                            id="review-incentive-{{ $row['worker_id'] }}" wire:change="saveIncentive({{ $row['worker_id'] }}, $event.target.value)">
                                            <option value="">Propuesta{{ $row['incentive'] ? '' : ' sin definir' }}</option>
                                            @foreach(['A', 'B', 'C', 'D', 'NA'] as $letter)
                                                <option value="{{ $letter }}" @selected($letter === $row['incentive'])>{{ $letter === 'NA' ? 'N/A' : $letter }}</option>
                                            @endforeach
                                        </select>
                                        @error('letter.'.$row['worker_id'])<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    @else
                                        {{ $row['incentive'] === 'NA' ? 'N/A' : ($row['incentive'] ?? '—') }}
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="13" class="text-center text-muted py-4">No hay personas que coincidan con los filtros.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <div class="card-footer border-top">{{ $rows->links() }}</div>
    </div>
</div>