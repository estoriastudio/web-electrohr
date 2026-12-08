<div class="card mt-3">
    <div class="card-header d-flex justify-content-between align-items-center border-bottom gap-2">
        <h4 class="card-title mb-0">Descuentos fijos y caja de ahorro</h4>
        @can('hr_loans.update')
            <button class="btn btn-soft-primary btn-sm" type="button" data-bs-toggle="modal" data-bs-target="#editStandingDeductions{{ $worker->id }}">Editar…</button>
        @endcan
    </div>
    <div class="card-body">
        <div class="row g-3 mb-3">
            @foreach(\App\Models\StandingDeduction::LABELS as $type => $label)
                <div class="col-md-4">
                    <span class="text-muted d-block">{{ $label }} por semana</span>
                    <strong>${{ number_format((float) ($current_deductions->get($type)?->weekly_amount ?? 0), 2) }}</strong>
                </div>
            @endforeach
        </div>
        <details>
            <summary>Historial de descuentos</summary>
            <div class="table-responsive mt-2">
                <table class="table align-middle text-nowrap table-hover table-centered mb-0">
                    <thead class="bg-light-subtle"><tr><th>Tipo</th><th>Monto semanal</th><th>Desde</th><th>Hasta (exclusivo)</th><th>Motivo</th><th>Registró</th></tr></thead>
                    <tbody>
                        @forelse($worker->standingDeductions as $deduction)
                            <tr>
                                <td>{{ \App\Models\StandingDeduction::LABELS[$deduction->type] }}</td>
                                <td>${{ number_format((float) $deduction->weekly_amount, 2) }}</td>
                                <td>{{ $deduction->from_period_start->format('d/m/Y') }}</td>
                                <td>{{ $deduction->until_period_start?->format('d/m/Y') ?? 'Vigente' }}</td>
                                <td class="text-wrap">{{ $deduction->reason ?? '—' }}</td>
                                <td>{{ $deduction->createdBy->name }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-muted text-center py-3">No hay descuentos registrados.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </details>
    </div>
</div>
@can('hr_loans.update')
    @include('human_resources.standing-deductions._edit-modal', ['deduction_worker' => $worker, 'deductions' => $current_deductions])
@endcan