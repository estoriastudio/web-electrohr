<!doctype html>
<html lang="es">
<head><meta charset="UTF-8"><title>Recibo de nómina</title></head>
<body>
    <h1>Recibo de nómina</h1>
    <p>{{ $entries->first()->frozen_row['name'] }} · {{ $period->start_date->format('d/m/Y') }}–{{ $period->end_date->format('d/m/Y') }}</p>
    @php($money = fn ($amount) => ((float) $amount < 0 ? '-' : '').'$'.number_format(abs((float) $amount), 2))
    @foreach($entries as $entry)
        @php($row = $entry->frozen_row)
        <h2>{{ $entry->payrollProject->project->name }}</h2>
        <table>
            <tbody>
                <tr><th>Días pagados</th><td>{{ $money(array_sum($row['day_amounts'] ?? [])) }}</td></tr>
                @foreach(['overtime_amount' => 'Horas extra', 'incentive_amount' => 'Incentivo', 'reimbursement' => 'Reembolsos', 'savings_payout' => 'Devolución de caja', 'adjustments' => 'Ajustes', 'loan' => 'Abono préstamo', 'material' => 'Material', 'alimony' => 'Pensión', 'infonavit' => 'Infonavit', 'savings' => 'Caja de ahorro', 'other' => 'Otras deducciones'] as $key => $label)
                    @if(($row[$key] ?? 0) != 0)
                        <tr><th>{{ $label }}</th><td>{{ $money($row[$key]) }}</td></tr>
                    @endif
                @endforeach
                <tr><th>Salario final</th><td>{{ $money($row['final_amount']) }}</td></tr>
            </tbody>
        </table>
    @endforeach
    <p><strong>Total: {{ $money($entries->sum(fn ($entry) => \App\Services\PayrollDispersionService::cents($entry->frozen_row['final_amount'])) / 100) }}</strong></p>
</body>
</html>
