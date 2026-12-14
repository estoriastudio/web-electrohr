@extends('layouts.app')

@section('page_title', 'Autorización de dispersión')
@section('breadcrumbs')
    <li class="breadcrumb-item active">Autorización de dispersión</li>
@endsection

@section('content')
    @include('human_resources.partials.flash')
    @php($money = fn ($cents) => ($cents < 0 ? '-' : '').'$'.number_format(abs($cents) / 100, 2))
    <div class="card">
        <div class="card-body">
            <form method="GET" action="{{ route('human_resources.payroll-periods.authorization') }}" class="d-flex flex-wrap align-items-end gap-2">
                <div>
                    <label for="authorization-period" class="form-label">Periodo</label>
                    <select id="authorization-period" name="period" class="form-select" required>
                        @foreach($periods as $item)
                            <option value="{{ $item->id }}" @selected($period?->is($item))>
                                {{ $item->start_date->format('d/m/Y') }}–{{ $item->end_date->format('d/m/Y') }} · {{ \App\Models\PayrollPeriod::STATUS_LABELS[$item->status] }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <button class="btn btn-primary" @disabled(!$period)>Consultar</button>
            </form>
        </div>
    </div>
    @if(!$period)
        <div class="alert alert-info" role="status">No hay periodos de nómina.</div>
    @else
        @if($period->early_cutoff_date)
            <div class="alert alert-info" role="status">Pago anticipado: hasta el {{ $period->early_cutoff_date->format('d/m') }} ({{ $period->early_cutoff_reason }})</div>
        @endif
        @if($preview_error)
            <div class="alert alert-danger" role="alert">{{ $preview_error }}</div>
        @endif
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center border-bottom flex-wrap gap-2">
                <h5 class="card-title mb-0">Nómina por Proyecto</h5>
                <div class="d-flex flex-wrap gap-2">
                    <a class="btn btn-light btn-sm" href="{{ route('human_resources.payroll-periods.authorization-summary', $period) }}">Resumen de autorización (CSV)</a>
                    @if(in_array($period->status, ['closed', 'authorized', 'paid'], true))
                        <a class="btn btn-light btn-sm" href="{{ route('human_resources.payroll-periods.fiscal-payroll', $period) }}">Prenómina fiscal (CSV)</a>
                    @endif
                    @if($period->dispersion !== null)
                        <a id="dispersion-download" class="btn btn-soft-primary btn-sm" href="{{ route('human_resources.payroll-periods.dispersion', $period) }}">Descargar Excel</a>
                    @endif
                </div>
            </div>
            <div class="card-body p-0 table-responsive">
                <table class="table align-middle text-nowrap table-hover table-centered mb-0">
                    <thead class="bg-light-subtle"><tr><th>Proyecto / Gerente</th><th>Estatus</th><th>Trabajadores</th><th>Obras revisadas</th><th>Propuesto</th><th>Diferencia</th><th>Total</th><th>Acciones</th></tr></thead>
                    <tbody>
                        @forelse($projects as $item)
                            @php($project = $item['project'])
                            <tr>
                                <td>{{ $project->project->name }}<small class="d-block text-muted">{{ $project->project->manager?->name ?? 'Sin Gerente' }}</small></td>
                                <td>
                                    {{ $item['status'] }}
                                    @if($project->closed_at)<small class="d-block">{{ $project->closedBy?->name ?? '—' }} · {{ $project->closed_at->format('d/m/Y H:i') }}</small>@endif
                                    @if($project->returned_comment)<small class="d-block text-wrap">{{ $project->returned_comment }}</small>@endif
                                </td>
                                <td>{{ $item['workers'] }}</td><td>{{ $item['reviewed'] }}/{{ $item['sites'] }}</td>
                                <td>{{ $money($item['proposed']) }}</td><td>{{ $money($item['difference']) }}</td><td>{{ $money($item['total']) }}</td>
                                <td>
                                    @can('hr_payroll.authorize')
                                        @if($project->status === 'closed' && !in_array($period->status, ['authorized', 'paid'], true))
                                            <button class="btn btn-soft-primary btn-sm" type="button" data-bs-toggle="modal" data-bs-target="#return-payroll-{{ $project->id }}">Devolver a RH jefe</button>
                                        @endif
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-center text-muted py-4">No hay Proyectos de nómina.</td></tr>
                        @endforelse
                    </tbody>
                    <tfoot><tr><th colspan="4">Total</th><th>{{ $money($projects->sum('proposed')) }}</th><th>{{ $money($projects->sum('difference')) }}</th><th>{{ $money($total * 100) }}</th><td></td></tr></tfoot>
                </table>
            </div>
        </div>
        @can('hr_payroll.authorize')
            @foreach($projects as $item)
                @php($project = $item['project'])
                @if($project->status === 'closed' && !in_array($period->status, ['authorized', 'paid'], true))
                    <div class="modal fade" id="return-payroll-{{ $project->id }}" tabindex="-1" aria-labelledby="return-payroll-title-{{ $project->id }}" aria-hidden="true">
                        <div class="modal-dialog modal-lg modal-dialog-centered">
                            <form class="modal-content" method="POST" action="{{ route('human_resources.payroll-projects.return-to-hr', $project) }}">
                                @csrf
                                <div class="modal-header">
                                    <h5 class="modal-title" id="return-payroll-title-{{ $project->id }}">Devolver {{ $project->project->name }} a RH jefe</h5>
                                    <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                                </div>
                                <div class="modal-body">
                                    <input type="hidden" name="return_project" value="{{ $project->id }}">
                                    <label class="form-label" for="return-comment-{{ $project->id }}">Comentario</label>
                                    <textarea id="return-comment-{{ $project->id }}" name="returned_comment" class="form-control {{ old('return_project') == $project->id && $errors->has('returned_comment') ? 'is-invalid' : '' }}" required maxlength="1000" rows="3">{{ old('return_project') == $project->id ? old('returned_comment') : '' }}</textarea>
                                    @if(old('return_project') == $project->id) @error('returned_comment')<div class="invalid-feedback">{{ $message }}</div>@enderror @endif
                                </div>
                                <div class="modal-footer">
                                    <button class="btn btn-light" type="button" data-bs-dismiss="modal">Cancelar</button>
                                    <button class="btn btn-primary">Devolver Proyecto</button>
                                </div>
                            </form>
                        </div>
                    </div>
                @endif
            @endforeach
        @endcan
        <div class="row">
            <div class="col-lg-6">
                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">Totales por Gerente</h5></div>
                    <ul class="list-group list-group-flush">
                        @forelse($managers as $items)
                            <li class="list-group-item d-flex justify-content-between"><span>{{ $items->first()['project']->project->manager?->name ?? 'Sin Gerente' }}</span><strong>{{ $money($items->sum('total')) }}</strong></li>
                        @empty
                            <li class="list-group-item text-muted">No hay totales.</li>
                        @endforelse
                    </ul>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">Cuatro semanas anteriores</h5></div>
                    <ul class="list-group list-group-flush">
                        @foreach($history as $date => $amount)
                            <li class="list-group-item d-flex justify-content-between"><span>{{ \Carbon\Carbon::parse($date)->format('d/m/Y') }}</span><span>{{ $amount === null ? '—' : $money($amount * 100) }}</span></li>
                        @endforeach
                        <li class="list-group-item d-flex justify-content-between"><span>Promedio disponible</span><span>{{ $baseline === null ? '—' : $money($baseline * 100) }}</span></li>
                        <li class="list-group-item d-flex justify-content-between"><span>Variación frente al promedio</span><strong @class(['text-danger' => $variation !== null && abs($variation) >= 10])>{{ $variation === null ? '—' : number_format($variation, 2).' %' }}</strong></li>
                    </ul>
                </div>
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h5 class="card-title mb-0">Cambios después de la revisión</h5></div>
            <ul class="list-group list-group-flush">
                @forelse($projects->filter(fn ($item) => $item['changes'] !== []) as $item)
                    <li class="list-group-item">
                        <strong>{{ $item['project']->project->name }}</strong>
                        @foreach($item['changes'] as $change)<div>{{ $change }}</div>@endforeach
                    </li>
                @empty
                    <li class="list-group-item text-muted">No hay cambios registrados.</li>
                @endforelse
            </ul>
        </div>
        @include('human_resources.payroll-periods._dispersion')
        @php($adjustmentRows = $projects->flatMap(fn ($item) => $item['rows'])->filter(fn ($row) => !empty($row['adjustment_details'])))
        @if($adjustmentRows->isNotEmpty())
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Ajustes de nómina</h5></div>
                <ul class="list-group list-group-flush">
                    @foreach($adjustmentRows as $row)
                        @foreach($row['adjustment_details'] as $adjustment)
                            <li class="list-group-item">
                                {{ $row['name'] }} · {{ $money($adjustment['amount'] * 100) }} · {{ $adjustment['concept'] }}
                                <small class="d-block">Origen: {{ $adjustment['origin'] }} · {{ $adjustment['reason'] }}</small>
                            </li>
                        @endforeach
                    @endforeach
                </ul>
            </div>
        @endif
        @can('hr_payroll.authorize')
            @unless(in_array($period->status, ['authorized', 'paid'], true))
                <form method="POST" action="{{ route('human_resources.payroll-periods.authorize', $period) }}" onsubmit="return confirm('¿Autorizar y congelar la dispersión de este periodo?')">
                    @csrf
                    <button class="btn btn-primary" @disabled($blocked || $preview_error)>Autorizar dispersión</button>
                    @if($blocked)<p class="text-muted mt-2">{{ $blocked }}</p>@endif
                </form>
            @endunless
        @endcan
    @endif
@endsection

@push('scripts')
    @if($period && session('download_dispersion') === $period->id)
        <script>
            document.addEventListener('DOMContentLoaded', () => document.getElementById('dispersion-download')?.click());
        </script>
    @endif
    @if($errors->has('returned_comment') && ctype_digit((string) old('return_project')))
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                const modal = document.getElementById(@json('return-payroll-'.old('return_project')));
                if (modal) bootstrap.Modal.getOrCreateInstance(modal).show();
            });
        </script>
    @endif
@endpush
