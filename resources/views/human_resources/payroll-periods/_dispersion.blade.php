@if($preview !== null)
    @php($lines = collect($preview)->flatten(1))
    <div class="card">
        <div class="card-header"><h5 class="card-title mb-0">Dispersión {{ $period->dispersion === null ? 'prevista' : 'autorizada' }}</h5></div>
        <div class="card-body">
            @foreach(['bank' => 'Banco', 'cash' => 'Efectivo', 'problems' => 'Problemas'] as $key => $label)
                <div>{{ $label }}: {{ count($preview[$key]) }} · {{ $money(collect($preview[$key])->sum('amount') * 100) }}</div>
            @endforeach
            <div><strong>Total: {{ $money($lines->sum('amount') * 100) }}</strong></div>
            @if($period->dispersion_checksum)
                <div>Nómina autorizada: {{ $money($period->authorized_amount * 100) }} · Préstamos: {{ $money($period->loans_amount * 100) }}</div>
                <div>Autorizó {{ $period->authorizedBy?->name ?? '—' }} · {{ $period->authorized_at?->format('d/m/Y H:i') }}</div>
                <small class="text-muted text-break">Suma de verificación: {{ $period->dispersion_checksum }}</small>
            @endif
        </div>
        @if($preview['problems'] !== [])
            <ul class="list-group list-group-flush">
                @foreach($preview['problems'] as $line)
                    <li class="list-group-item">{{ $line['worker'] }} · {{ $line['concept'] }} · {{ $money($line['amount'] * 100) }} · {{ $line['reason'] }}</li>
                @endforeach
            </ul>
        @endif
    </div>
    <div class="card">
        <div class="card-header"><h5 class="card-title mb-0">Préstamos que se dispersan este periodo</h5></div>
        <div class="card-body p-0 table-responsive">
            <table class="table align-middle text-nowrap table-hover table-centered mb-0">
                <thead class="bg-light-subtle"><tr><th>Persona</th><th>Recibe</th><th>Cuenta</th><th>Importe</th></tr></thead>
                <tbody>
                    @forelse($lines->where('concept', '!=', 'Nómina') as $line)
                        <tr><td>{{ $line['worker'] }} · {{ $line['concept'] }}</td><td>{{ $line['name'] }}</td><td>{{ $line['account'] ?? ($line['reason'] ?? 'Efectivo') }}</td><td>{{ $money($line['amount'] * 100) }}</td></tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted py-4">No hay préstamos para dispersar.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@elseif(in_array($period->status, ['authorized', 'paid'], true))
    <div class="alert alert-info" role="status">Este periodo se autorizó antes de registrar la dispersión congelada.</div>
@endif
