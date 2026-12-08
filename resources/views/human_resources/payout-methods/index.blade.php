@extends('layouts.app')

@section('page_title', 'Préstamos y caja de ahorro')

@section('breadcrumbs')
    <li class="breadcrumb-item active">Préstamos y caja de ahorro</li>
@endsection

@section('content')
@include('human_resources.partials.flash')

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h4 class="mb-1">Préstamos y caja de ahorro</h4>
        <p class="text-muted mb-0">Beneficiarios y formas de pago del personal activo.</p>
    </div>
    @can('hr_loans.update')
        <button class="btn btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#registerPayeeModal">
            <i class="ri-bank-card-line me-1"></i>Registrar cuenta de otra persona
        </button>
    @endcan
</div>

@include('human_resources.payout-methods._tabs')

@php
    $workerTableColumns = auth()->user()->can('hr_loans.update') ? 5 : 4;
@endphp
<div class="card mb-3">
    <div class="card-body">
        <form method="GET" action="{{ route('human_resources.payout-methods.index') }}" class="row g-2 align-items-end">
            <div class="col-md-5">
                <label class="form-label" for="payout-search">Nombre</label>
                <input class="form-control" id="payout-search" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Buscar trabajador">
            </div>
            <div class="col-md-4">
                <label class="form-label" for="payout-method-filter">Forma de pago</label>
                <select class="form-select" id="payout-method-filter" name="method">
                    <option value="">Todas</option>
                    <option value="own" @selected(($filters['method'] ?? '') === 'own')>Su cuenta</option>
                    <option value="worker" @selected(($filters['method'] ?? '') === 'worker')>Otro trabajador</option>
                    <option value="payee" @selected(($filters['method'] ?? '') === 'payee')>Otra persona</option>
                    <option value="cash" @selected(($filters['method'] ?? '') === 'cash')>Efectivo</option>
                    <option value="undefined" @selected(($filters['method'] ?? '') === 'undefined')>Sin forma de pago definida</option>
                </select>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button class="btn btn-primary" type="submit"><i class="ri-search-line me-1"></i>Filtrar</button>
                <a class="btn btn-light" href="{{ route('human_resources.payout-methods.index') }}">Limpiar</a>
            </div>
        </form>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center border-bottom">
        <h4 class="card-title mb-0">Forma de pago por trabajador</h4>
        <span class="text-muted fs-13">{{ $workers->total() }} trabajador(es)</span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table align-middle text-nowrap table-hover table-centered mb-0">
                <thead class="bg-light-subtle">
                    <tr>
                        <th>Trabajador</th>
                        <th>Forma de pago</th>
                        <th>Recibe</th>
                        <th>Cuenta</th>
                        @can('hr_loans.update')<th class="text-end">Acciones</th>@endcan
                    </tr>
                </thead>
                <tbody>
                    @forelse($workers as $worker)
                        @php
                            $payout = $worker->latestPayoutMethod;
                            $resolvedMethod = $payout?->method ?? (filled($worker->employee_code) ? 'own' : null);
                            $methodLabels = ['own' => 'Su cuenta', 'worker' => 'Otro trabajador', 'payee' => 'Otra persona', 'cash' => 'Efectivo'];
                            $receiverName = match ($resolvedMethod) {
                                'worker' => $payout?->payeeWorker ? trim($payout->payeeWorker->first_name . ' ' . $payout->payeeWorker->last_name) : 'Sin cuenta registrada',
                                'payee' => $payout?->payee?->name ?? 'Cuenta no disponible',
                                'own', 'cash' => trim($worker->first_name . ' ' . $worker->last_name),
                                default => '—',
                            };
                            $accountNumber = match ($resolvedMethod) {
                                'worker' => $payout?->payeeWorker?->employee_code,
                                'payee' => $payout?->payee?->bank_account,
                                'own' => $worker->employee_code,
                                default => null,
                            };
                        @endphp
                        <tr>
                            <td>
                                <a class="fw-medium" href="{{ route('human_resources.workers.show', $worker) }}">{{ $worker->first_name }} {{ $worker->last_name }}</a>
                                @if($worker->nickname)<span class="d-block text-muted fs-12">{{ $worker->nickname }}</span>@endif
                            </td>
                            <td>
                                @if($resolvedMethod)
                                    <span class="badge {{ $resolvedMethod === 'cash' ? 'bg-info-subtle text-info' : 'bg-primary-subtle text-primary' }} py-1 px-2 fs-12">{{ $methodLabels[$resolvedMethod] }}</span>
                                @else
                                    <span class="badge bg-warning-subtle text-warning py-1 px-2 fs-12">Sin forma de pago definida</span>
                                @endif
                            </td>
                            <td>{{ $receiverName }}</td>
                            <td>{{ $accountNumber ?: ($resolvedMethod === 'cash' ? 'No requiere cuenta' : 'Sin cuenta registrada') }}</td>
                            @can('hr_loans.update')
                                <td class="text-end">
                                    <button class="btn btn-soft-primary btn-sm" type="button" data-bs-toggle="modal" data-bs-target="#changePayoutMethod{{ $worker->id }}">
                                        <i class="ri-edit-line align-middle fs-18"></i> Cambiar forma de pago
                                    </button>
                                </td>
                            @endcan
                        </tr>
                    @empty
                        <tr><td colspan="{{ $workerTableColumns }}" class="text-center text-muted py-4">No hay trabajadores que coincidan con los filtros.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="card-footer border-top">{{ $workers->links() }}</div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center border-bottom">
        <h4 class="card-title mb-0">Cuentas registradas</h4>
        <span class="text-muted fs-13">{{ $activePayees->count() }} cuenta(s) activa(s)</span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table align-middle text-nowrap table-hover table-centered mb-0">
                <thead class="bg-light-subtle">
                    <tr><th>Titular</th><th>Cuenta</th><th>Banco</th><th>Relación</th>@can('hr_loans.update')<th class="text-end">Acciones</th>@endcan</tr>
                </thead>
                <tbody>
                    @forelse($payees as $payee)
                        <tr>
                            <td>{{ $payee->name }} @unless($payee->is_active)<span class="badge bg-secondary-subtle text-secondary py-1 px-2 fs-12">Desactivada</span>@endunless</td>
                            <td>{{ $payee->bank_account }}</td>
                            <td>{{ $payee->bank ?: '—' }}</td>
                            <td>{{ $payee->relation ?: '—' }}</td>
                            @if($payee->is_active && auth()->user()->can('hr_loans.update'))
                                <td class="text-end">
                                    <form method="POST" action="{{ route('human_resources.payout-methods.payees.deactivate', $payee) }}" onsubmit="return confirm('¿Desactivar esta cuenta? Se conservará en el historial y no podrá seleccionarse para nuevos cambios.')">
                                        @csrf
                                        @method('PATCH')
                                        <button class="btn btn-soft-danger btn-sm" type="submit"><i class="ri-forbid-2-line align-middle fs-18"></i> Desactivar</button>
                                    </form>
                                </td>
                            @elseif(auth()->user()->can('hr_loans.update'))
                                <td></td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="{{ $workerTableColumns }}" class="text-center text-muted py-4">No hay cuentas de terceros registradas.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

@can('hr_loans.update')
    @foreach($workers as $worker)
        @include('human_resources.payout-methods._change-modal', ['worker' => $worker])
    @endforeach
    <div class="modal fade" id="registerPayeeModal" tabindex="-1" aria-labelledby="registerPayeeModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <form method="POST" action="{{ route('human_resources.payout-methods.store') }}">
                    @csrf
                    <input type="hidden" name="action" value="register_payee">
                    <div class="modal-header">
                        <h5 class="modal-title" id="registerPayeeModalLabel">Registrar cuenta de otra persona</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <div class="modal-body">
                        @include('human_resources.payout-methods._account-fields', ['accountFieldId' => 'registered-payee'])
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary"><i class="ri-save-line me-1"></i>Registrar cuenta</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endcan

@if($errors->any())
    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                const modalId = @json(old('action') === 'register_payee' ? 'registerPayeeModal' : ('changePayoutMethod' . old('worker_id')));
                const modal = document.getElementById(modalId);
                if (modal) {
                    bootstrap.Modal.getOrCreateInstance(modal).show();
                }
            });
        </script>
    @endpush
@endif
@endsection