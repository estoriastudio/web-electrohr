<div class="modal fade" id="payrollAdjustmentModal" tabindex="-1" aria-labelledby="payrollAdjustmentTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="{{ route('human_resources.payroll-periods.adjustments.store', $period) }}">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title" id="payrollAdjustmentTitle">Registrar ajuste</h5>
                    <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted">Se aplicará en el Proyecto principal de la persona en el periodo seleccionado.</p>
                    @error('adjustment', 'payrollAdjustment')
                        <div class="alert alert-danger" role="alert">{{ $message }}</div>
                    @enderror
                    <div class="mb-3">
                        <label class="form-label" for="adjustment-worker">Trabajador</label>
                        <select id="adjustment-worker" name="worker_id" class="form-select @error('worker_id', 'payrollAdjustment') is-invalid @enderror" required>
                            <option value="">Selecciona un trabajador</option>
                            @foreach($adjustment_workers as $worker)
                                <option value="{{ $worker->id }}" @selected(old('worker_id') == $worker->id)>{{ $worker->fullName() }}</option>
                            @endforeach
                        </select>
                        @error('worker_id', 'payrollAdjustment')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="adjustment-origin">Periodo de origen</label>
                        <select id="adjustment-origin" name="origin_payroll_period_id" class="form-select @error('origin_payroll_period_id', 'payrollAdjustment') is-invalid @enderror" required>
                            <option value="">Selecciona un periodo anterior</option>
                            @foreach($origin_periods as $origin)
                                <option value="{{ $origin->id }}" @selected(old('origin_payroll_period_id') == $origin->id)>
                                    {{ $origin->start_date->format('d/m/Y') }}–{{ $origin->end_date->format('d/m/Y') }}
                                </option>
                            @endforeach
                        </select>
                        @error('origin_payroll_period_id', 'payrollAdjustment')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="adjustment-amount">Importe (positivo o negativo)</label>
                        <input id="adjustment-amount" name="amount" type="number" step="0.01" min="-99999999.99" max="99999999.99" required
                            class="form-control @error('amount', 'payrollAdjustment') is-invalid @enderror" value="{{ old('amount') }}">
                        @error('amount', 'payrollAdjustment')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="adjustment-concept">Concepto</label>
                        <input id="adjustment-concept" name="concept" maxlength="255" required
                            class="form-control @error('concept', 'payrollAdjustment') is-invalid @enderror" value="{{ old('concept') }}">
                        @error('concept', 'payrollAdjustment')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div>
                        <label class="form-label" for="adjustment-reason">Motivo</label>
                        <textarea id="adjustment-reason" name="reason" rows="3" maxlength="500" required
                            class="form-control @error('reason', 'payrollAdjustment') is-invalid @enderror">{{ old('reason') }}</textarea>
                        @error('reason', 'payrollAdjustment')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-light" type="button" data-bs-dismiss="modal">Cancelar</button>
                    <button class="btn btn-primary" type="submit">Registrar ajuste</button>
                </div>
            </form>
        </div>
    </div>
</div>
