@extends('layouts.app')

@section('page_title', 'Nómina de RH jefe')

@section('breadcrumbs')
    <li class="breadcrumb-item active">Nómina de RH jefe</li>
@endsection

@section('content')
    @include('human_resources.partials.flash', ['listen_for_livewire' => true])

    @if($automatic_adjustments)
        <div class="alert alert-info" role="status">{{ $automatic_adjustments }} ajuste(s) automático(s) por cambios en periodos ya cerrados.</div>
    @endif
    @if($pending_compensations)
        <div class="alert alert-warning" role="status">{{ $pending_compensations }} compensación(es) por reapertura pendientes de un periodo abierto.</div>
    @endif

    <div class="card">
        <div class="card-body">
            <form method="GET" action="{{ route('human_resources.payroll-projects.hr') }}" class="row g-3 align-items-end">
                <div class="col-md-4">
                    <label class="form-label" for="hr-payroll-period">Periodo</label>
                    <select id="hr-payroll-period" name="period" class="form-select" required>
                        @foreach($periods as $item)
                            <option value="{{ $item->start_date->toDateString() }}" @selected($period?->is($item))>
                                {{ $item->start_date->format('d/m/Y') }}–{{ $item->end_date->format('d/m/Y') }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-5">
                    <label class="form-label" for="hr-payroll-project">Proyecto</label>
                    <select id="hr-payroll-project" name="project" class="form-select" @disabled($payroll_projects->isEmpty())>
                        @forelse($payroll_projects as $payroll)
                            <option value="{{ $payroll->project_id }}" @selected($selected?->is($payroll))>
                                {{ $payroll->project->name }} · {{ \App\Models\PayrollProject::STATUS_LABELS[$payroll->status] ?? $payroll->status }}
                            </option>
                        @empty
                            <option value="">Sin Proyectos para este periodo</option>
                        @endforelse
                    </select>
                </div>
                <div class="col-md-3">
                    <button class="btn btn-primary" type="submit" @disabled(!$period)>Consultar</button>
                </div>
            </form>
        </div>
    </div>

    @if($period)
        @if($period->status === 'authorized')
            @can('hr_payroll.update')
                <form class="mb-3" method="POST" action="{{ route('human_resources.payroll-periods.mark-paid', $period) }}">
                    @csrf
                    <button class="btn btn-soft-primary">Marcar como pagada</button>
                </form>
            @endcan
        @endif
        <div class="card">
            <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div>
                    <div class="fw-semibold">Pago anticipado</div>
                    @if($period->early_cutoff_date)
                        <div>Se paga hasta el {{ $period->early_cutoff_date->format('d/m/Y') }}.</div>
                        <div class="text-muted fs-13">{{ $period->early_cutoff_reason }}</div>
                    @else
                        <div class="text-muted">Periodo completo, de viernes a jueves.</div>
                    @endif
                    @if($can_change_cutoff && $cutoff_blocked)
                        <div class="text-warning fs-13 mt-1">{{ $cutoff_blocked }}</div>
                    @endif
                </div>
                @if($can_change_cutoff)
                    <button class="btn btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#earlyCutoffModal"
                        @disabled($cutoff_blocked)>
                        <i class="ri-calendar-check-line me-1"></i> Pago anticipado…
                    </button>
                @endif
            </div>
        </div>

        @if($can_change_cutoff)
            <div class="modal fade" id="earlyCutoffModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <form method="POST" action="{{ route('human_resources.payroll-periods.early-cutoff', $period) }}">
                            @csrf
                            <div class="modal-header">
                                <h5 class="modal-title">Pago anticipado</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                            </div>
                            <div class="modal-body">
                                <p class="text-muted">Elige el último día pagado dentro del periodo. Deja la fecha vacía para pagar la semana completa.</p>
                                <div class="mb-3">
                                    <label class="form-label" for="early-cutoff-date">Pagar hasta</label>
                                    <input id="early-cutoff-date" name="early_cutoff_date" type="date"
                                        class="form-control @error('early_cutoff_date') is-invalid @enderror"
                                        min="{{ $period->start_date->toDateString() }}"
                                        max="{{ $period->end_date->toDateString() }}"
                                        value="{{ old('early_cutoff_date', $period->early_cutoff_date?->toDateString()) }}">
                                    @error('early_cutoff_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    <div class="form-text">Elegir el jueves regresa el periodo completo.</div>
                                </div>
                                <div>
                                    <label class="form-label" for="early-cutoff-reason">Motivo</label>
                                    <textarea id="early-cutoff-reason" name="early_cutoff_reason" rows="3" maxlength="500"
                                        class="form-control @error('early_cutoff_reason') is-invalid @enderror">{{ old('early_cutoff_reason', $period->early_cutoff_reason) }}</textarea>
                                    @error('early_cutoff_reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    <div class="form-text">Obligatorio cuando se indica una fecha; máximo 500 caracteres.</div>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button class="btn btn-light" type="button" data-bs-dismiss="modal">Cancelar</button>
                                <button class="btn btn-primary" type="submit">Guardar corte</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        @endif
    @endif

    @if($selected)
        @if($selected->status === 'reviewed' && $selected->returned_comment)
            <div class="alert alert-warning" role="status">Dirección devolvió {{ $selected->project->name }} a RH jefe: {{ $selected->returned_comment }}</div>
        @endif
        @if($can_register_adjustment)
            <div class="mb-3">
                <button class="btn btn-soft-primary" type="button" data-bs-toggle="modal" data-bs-target="#payrollAdjustmentModal">
                    <i class="ri-add-line align-middle"></i> Registrar ajuste
                </button>
            </div>
            @include('human_resources.payroll-projects._adjustment-modal')
        @endif
        <livewire:human-resources.payroll-hr :payroll_project_id="$selected->id" :key="$selected->id" />
    @else
        <div class="alert alert-info" role="status">No hay Proyectos de nómina disponibles para el periodo seleccionado.</div>
    @endif
@endsection

@push('scripts')
    @if($can_register_adjustment && $errors->getBag('payrollAdjustment')->any())
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                bootstrap.Modal.getOrCreateInstance(document.getElementById('payrollAdjustmentModal')).show();
            });
        </script>
    @endif
    @if($errors->has('early_cutoff_date') || $errors->has('early_cutoff_reason'))
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                bootstrap.Modal.getOrCreateInstance(document.getElementById('earlyCutoffModal')).show();
            });
        </script>
    @endif
@endpush
