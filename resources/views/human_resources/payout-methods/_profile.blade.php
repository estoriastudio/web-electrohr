@php
    $currentPayout = $worker->latestPayoutMethod;
    $currentPayoutMethod = $currentPayout?->method ?? (filled($worker->employee_code) ? 'own' : null);
    $payoutMethodLabels = ['own' => 'Su cuenta', 'worker' => 'Otro trabajador', 'payee' => 'Otra persona', 'cash' => 'Efectivo'];
    $currentPayoutRecipient = match ($currentPayoutMethod) {
        'worker' => $currentPayout?->payeeWorker ? trim($currentPayout->payeeWorker->first_name . ' ' . $currentPayout->payeeWorker->last_name) : 'Sin cuenta registrada',
        'payee' => $currentPayout?->payee?->name ?? 'Cuenta no disponible',
        'own', 'cash' => trim($worker->first_name . ' ' . $worker->last_name),
        default => 'Sin forma de pago definida',
    };
    $currentPayoutAccount = match ($currentPayoutMethod) {
        'worker' => $currentPayout?->payeeWorker?->employee_code,
        'payee' => $currentPayout?->payee?->bank_account,
        'own' => $worker->employee_code,
        default => null,
    };
@endphp

<div class="card mt-3">
    <div class="card-header border-bottom d-flex justify-content-between align-items-center gap-2">
        <h4 class="card-title mb-0"><i class="ri-bank-card-line me-2 text-primary"></i>Forma de pago</h4>
        @if($canChangePayoutMethod)
            <button class="btn btn-primary btn-sm" type="button" data-bs-toggle="modal" data-bs-target="#changePayoutMethod{{ $worker->id }}">
                <i class="ri-edit-line me-1"></i>Cambiar forma de pago
            </button>
        @endif
    </div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-4">
                <span class="text-muted d-block fs-12 mb-1">Forma</span>
                @if($currentPayoutMethod)
                    <span class="badge {{ $currentPayoutMethod === 'cash' ? 'bg-info-subtle text-info' : 'bg-primary-subtle text-primary' }} py-1 px-2 fs-12">{{ $payoutMethodLabels[$currentPayoutMethod] }}</span>
                @else
                    <span class="badge bg-warning-subtle text-warning py-1 px-2 fs-12">Sin forma de pago definida</span>
                @endif
            </div>
            <div class="col-md-4">
                <span class="text-muted d-block fs-12 mb-1">Recibe</span>
                <span>{{ $currentPayoutRecipient }}</span>
                @if($currentPayout?->payee && ! $currentPayout->payee->is_active)
                    <span class="badge bg-secondary-subtle text-secondary py-1 px-2 fs-12">Cuenta desactivada</span>
                @endif
            </div>
            <div class="col-md-4">
                <span class="text-muted d-block fs-12 mb-1">Cuenta</span>
                <span>{{ $currentPayoutAccount ?: ($currentPayoutMethod === 'cash' ? 'No requiere cuenta' : 'Sin cuenta registrada') }}</span>
            </div>
        </div>

        <hr class="my-4">
        <h6 class="text-muted text-uppercase fs-12 mb-3">Historial de cambios</h6>
        <div class="table-responsive">
            <table class="table align-middle text-nowrap table-hover table-centered mb-0">
                <thead class="bg-light-subtle">
                    <tr><th>Fecha</th><th>Forma</th><th>Recibe</th><th>Cuenta</th><th>Motivo</th><th>Registró</th></tr>
                </thead>
                <tbody>
                    @forelse($worker->payoutMethods as $payoutHistory)
                        @php
                            $historyRecipient = match ($payoutHistory->method) {
                                'worker' => $payoutHistory->payeeWorker ? trim($payoutHistory->payeeWorker->first_name . ' ' . $payoutHistory->payeeWorker->last_name) : 'Trabajador no disponible',
                                'payee' => $payoutHistory->payee?->name ?? 'Cuenta no disponible',
                                'own', 'cash' => trim($worker->first_name . ' ' . $worker->last_name),
                                default => 'Sin definir',
                            };
                            $historyAccount = match ($payoutHistory->method) {
                                'worker' => $payoutHistory->payeeWorker?->employee_code,
                                'payee' => $payoutHistory->payee?->bank_account,
                                'own' => $worker->employee_code,
                                default => null,
                            };
                        @endphp
                        <tr>
                            <td>{{ $payoutHistory->created_at?->format('d/m/Y H:i') ?: '—' }}</td>
                            <td>{{ $payoutMethodLabels[$payoutHistory->method] ?? 'Sin definir' }}</td>
                            <td>{{ $historyRecipient }}</td>
                            <td>{{ $historyAccount ?: ($payoutHistory->method === 'cash' ? 'No requiere cuenta' : 'Sin cuenta registrada') }}</td>
                            <td class="text-wrap">{{ $payoutHistory->reason ?: '—' }}</td>
                            <td>{{ $payoutHistory->setBy?->name ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-3">No hay cambios registrados. Se aplica la cuenta propia si está capturada.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

@if($canChangePayoutMethod)
    @include('human_resources.payout-methods._change-modal', ['worker' => $worker])
    @if(($errors->any() && (string) old('worker_id') === (string) $worker->id)
        || (string) session('open_payout_method') === (string) $worker->id)
        @push('scripts')
            <script>
                document.addEventListener('DOMContentLoaded', () => {
                    const modal = document.getElementById('changePayoutMethod{{ $worker->id }}');
                    if (modal) {
                        bootstrap.Modal.getOrCreateInstance(modal).show();
                    }
                });
            </script>
        @endpush
    @endif
@endif