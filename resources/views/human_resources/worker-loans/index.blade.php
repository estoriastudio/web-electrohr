@extends('layouts.app')

@section('page_title', 'Préstamos y caja de ahorro')

@section('breadcrumbs')
    <li class="breadcrumb-item active">Préstamos y caja de ahorro</li>
@endsection

@section('content')
    @include('human_resources.partials.flash')
    @include('human_resources.payout-methods._tabs')

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center border-bottom">
            <h4 class="card-title mb-0">Préstamos</h4>
            @can('hr_loans.create')
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createLoanModal">
                    <i class="ri-add-line me-1"></i>Nuevo préstamo
                </button>
            @endcan
        </div>
        <div class="card-body border-bottom">
            <form method="GET" action="{{ route('human_resources.worker-loans.index') }}" class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label for="loan-name-filter" class="form-label">Nombre</label>
                    <input class="form-control" id="loan-name-filter" name="name" value="{{ $filters['name'] ?? '' }}" maxlength="255">
                </div>
                <div class="col-md-3">
                    <label for="loan-concept-filter" class="form-label">Concepto</label>
                    <input class="form-control" id="loan-concept-filter" name="concept" value="{{ $filters['concept'] ?? '' }}" maxlength="255">
                </div>
                <div class="col-md-3">
                    <label for="loan-status-filter" class="form-label">Estatus</label>
                    <select class="form-select" id="loan-status-filter" name="status">
                        <option value="">Todos</option>
                        <option value="active" @selected(($filters['status'] ?? '') === 'active')>Activo</option>
                        <option value="settled" @selected(($filters['status'] ?? '') === 'settled')>Liquidado</option>
                        <option value="cancelled" @selected(($filters['status'] ?? '') === 'cancelled')>Cancelado</option>
                    </select>
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button class="btn btn-primary" type="submit"><i class="ri-search-line me-1"></i>Filtrar</button>
                    <a class="btn btn-light" href="{{ route('human_resources.worker-loans.index') }}">Limpiar</a>
                </div>
            </form>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table align-middle text-nowrap table-hover table-centered mb-0">
                    <thead class="bg-light-subtle">
                        <tr><th>Trabajador</th><th>Concepto</th><th>Importe</th><th>Abono</th><th>Periodos</th><th>Saldo</th><th>Estatus</th><th>Beneficiario de dispersión</th><th>Origen</th><th class="text-end">Acciones</th></tr>
                    </thead>
                    <tbody>
                        @forelse($loans as $loan)
                            @php($balance = $loan->balanceInCents())
                            <tr>
                                <td>{{ $loan->worker->fullName() }}</td>
                                <td>{{ $loan->concept }}</td>
                                <td>${{ number_format((float) $loan->amount, 2) }}</td>
                                <td>${{ number_format((float) $loan->installment, 2) }}</td>
                                <td>{{ $loan->periods }}</td>
                                <td>${{ number_format($balance / 100, 2) }}</td>
                                <td>
                                    @if($loan->status === 'cancelled')
                                        <span class="badge bg-secondary-subtle text-secondary py-1 px-2 fs-12">Cancelado</span>
                                    @elseif($balance === 0)
                                        <span class="badge bg-success-subtle text-success py-1 px-2 fs-12">Liquidado</span>
                                    @else
                                        <span class="badge bg-primary-subtle text-primary py-1 px-2 fs-12">Activo</span>
                                    @endif
                                </td>
                                <td>{{ $loan->recipientName() ?? ($loan->source === 'legacy' ? 'No aplica' : 'No disponible') }}</td>
                                <td>{{ $loan->source === 'legacy' ? 'Anterior al módulo' : 'Módulo' }}</td>
                                <td class="text-end"><a class="btn btn-light btn-sm" href="{{ route('human_resources.worker-loans.show', $loan) }}">Movimientos</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="10" class="text-center text-muted py-4">No hay préstamos que coincidan con los filtros.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <div class="card-footer border-top">{{ $loans->links() }}</div>
    </div>

    @can('hr_loans.create')
        @include('human_resources.worker-loans._create-modal')
    @endcan
@endsection