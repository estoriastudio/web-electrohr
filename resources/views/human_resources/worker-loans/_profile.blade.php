<div class="card mt-3">
    <div class="card-header d-flex justify-content-between align-items-center border-bottom gap-2">
        <h4 class="card-title mb-0"><i class="ri-money-dollar-circle-line me-2 text-primary"></i>Préstamos</h4>
        @if($can_create_loan)
            <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#createLoanModal">
                <i class="ri-add-line me-1"></i>Nuevo préstamo
            </button>
        @endif
    </div>
    <div class="list-group list-group-flush">
        @forelse($worker->loans as $loan)
            <a class="list-group-item list-group-item-action d-flex justify-content-between gap-2" href="{{ route('human_resources.worker-loans.show', $loan) }}">
                <span>{{ $loan->concept }} @if($loan->status === 'cancelled') · Cancelado @endif</span>
                <span>Saldo: ${{ number_format($loan->balanceInCents() / 100, 2) }}</span>
            </a>
        @empty
            <div class="list-group-item text-muted">No hay préstamos registrados.</div>
        @endforelse
    </div>
</div>

@if($can_create_loan)
    @include('human_resources.worker-loans._create-modal', ['loan_worker' => $worker, 'loan_payees' => $activePayees])
@endif