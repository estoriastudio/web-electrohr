<div class="card mt-3" id="savings-history">
    <div class="card-header border-bottom">
        <h4 class="card-title mb-0">Movimientos de caja · {{ $history_worker->fullName() }}</h4>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table align-middle text-nowrap table-hover table-centered mb-0">
                <thead class="bg-light-subtle"><tr><th>Movimiento</th><th>Periodo</th><th>Proyecto</th><th>Monto</th><th>Motivo</th><th>Registró</th></tr></thead>
                <tbody>
                    @forelse($movements as $movement)
                        <tr>
                            <td>{{ match ($movement->type) { 'opening' => 'Saldo inicial', 'contribution' => 'Aportación', 'payout' => 'Devolución', 'reversal' => 'Reversa' } }}</td>
                            <td>{{ $movement->period_start->format('d/m/Y') }}</td>
                            <td>{{ $movement->project?->name ?? '—' }}</td>
                            <td>${{ number_format((float) $movement->amount, 2) }}</td>
                            <td class="text-wrap">{{ $movement->reason ?? $movement->payout_reason ?? '—' }}</td>
                            <td>{{ $movement->user->name }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-muted text-center py-3">No hay movimientos registrados.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="card-footer border-top">{{ $movements->fragment('savings-history')->links() }}</div>
</div>