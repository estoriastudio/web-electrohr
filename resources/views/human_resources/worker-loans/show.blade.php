@extends('layouts.app')

@section('page_title', 'Movimientos del préstamo')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('human_resources.worker-loans.index') }}">Préstamos</a></li>
    <li class="breadcrumb-item active">Préstamo #{{ $workerLoan->id }}</li>
@endsection

@section('content')
    @include('human_resources.partials.flash')
    @include('human_resources.payout-methods._tabs')

    <div class="card">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center border-bottom gap-2">
            <div>
                <h4 class="card-title mb-1">{{ $workerLoan->concept }} · {{ $workerLoan->worker->fullName() }}</h4>
                <span class="text-muted">Préstamo #{{ $workerLoan->id }} · Primer abono: {{ $workerLoan->first_installment_period_start->format('d/m/Y') }}</span>
            </div>
            @can('hr_loans.update')
                @if($can_cancel)
                    <button type="button" class="btn btn-soft-danger" data-bs-toggle="modal" data-bs-target="#cancelLoanModal">Cancelar préstamo…</button>
                @endif
            @endcan
        </div>
        @if($workerLoan->status === 'cancelled')
            <div class="card-body border-bottom">
                <strong>Cancelado:</strong> {{ $workerLoan->cancel_reason }}
            </div>
        @elseif($workerLoan->source === 'legacy')
            <div class="card-body border-bottom">
                Saldo inicial de préstamo anterior al módulo: ${{ number_format((float) $workerLoan->amount, 2) }}. Sin dispersión.
            </div>
        @endif
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table align-middle text-nowrap table-hover table-centered mb-0">
                    <thead class="bg-light-subtle">
                        <tr><th>Movimiento</th><th>Periodo</th><th>Proyecto</th><th>Importe</th><th>Saldo después</th><th>Motivo</th><th>Registró</th></tr>
                    </thead>
                    <tbody>
                        @php
                            $running_balance = $workerLoan->source === 'legacy' ? (int) round($workerLoan->amount * 100) : 0;
                        @endphp
                        @forelse($workerLoan->movements->sortBy('id') as $movement)
                            @php
                                $movement_amount = (int) round($movement->amount * 100);
                                $running_balance += $movement->type === 'installment' ? -$movement_amount : $movement_amount;
                            @endphp
                            <tr>
                                <td>{{ match ($movement->type) { 'disbursement' => 'Entrega', 'installment' => 'Abono', 'reversal' => 'Reversa' } }}</td>
                                <td>{{ $movement->period_start->format('d/m/Y') }}</td>
                                <td>{{ $movement->project?->name ?? '—' }}</td>
                                <td>${{ number_format($movement_amount / 100, 2) }}</td>
                                <td>${{ number_format($running_balance / 100, 2) }}</td>
                                <td class="text-wrap">{{ $movement->reason ?? '—' }}</td>
                                <td>{{ $movement->user->name }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center text-muted py-4">Aún no hay movimientos registrados.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    @can('hr_loans.update')
        @if($can_cancel)
            <div class="modal fade" id="cancelLoanModal" tabindex="-1" aria-labelledby="cancelLoanTitle" aria-hidden="true">
                <div class="modal-dialog modal-lg modal-dialog-centered">
                    <form class="modal-content" method="POST" action="{{ route('human_resources.worker-loans.update', $workerLoan) }}">
                        @csrf
                        @method('PATCH')
                        <div class="modal-header">
                            <h5 class="modal-title" id="cancelLoanTitle">Cancelar préstamo #{{ $workerLoan->id }}</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                        </div>
                        <div class="modal-body">
                            <p>El préstamo dejará de incluirse en nómina. Se conservará su historial.</p>
                            <label class="form-label" for="loan-cancel-reason">Motivo de cancelación</label>
                            <textarea class="form-control @error('cancel_reason') is-invalid @enderror" id="loan-cancel-reason" name="cancel_reason" maxlength="500" required>{{ old('cancel_reason') }}</textarea>
                            @error('cancel_reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Volver</button>
                            <button type="submit" class="btn btn-danger">Confirmar cancelación</button>
                        </div>
                    </form>
                </div>
            </div>
            @error('cancel_reason')
                @push('scripts')
                    <script>
                        document.addEventListener('DOMContentLoaded', () => {
                            bootstrap.Modal.getOrCreateInstance(document.getElementById('cancelLoanModal')).show();
                        });
                    </script>
                @endpush
            @enderror
        @endif
    @endcan
@endsection