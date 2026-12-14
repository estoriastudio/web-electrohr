@php
    $first_friday = today()->startOfWeek(\Carbon\Carbon::FRIDAY)->addWeek()->toDateString();
    $loan_errors = old('loan_form') === 'create';
@endphp
<div class="modal fade" id="createLoanModal" tabindex="-1" aria-labelledby="createLoanTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form method="POST" action="{{ route('human_resources.worker-loans.store') }}" class="modal-content" id="createLoanForm">
            @csrf
            <input type="hidden" name="loan_form" value="create">
            <div class="modal-header">
                <h5 class="modal-title" id="createLoanTitle">Nuevo préstamo</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body row g-3">
                <div class="col-md-6">
                    <label for="loan-worker" class="form-label">Trabajador</label>
                    @if(isset($loan_worker))
                        <input type="hidden" name="worker_id" value="{{ $loan_worker->id }}">
                        <div class="form-control-plaintext" id="loan-worker">{{ $loan_worker->fullName() }}</div>
                        @error('worker_id')<div class="text-danger">{{ $message }}</div>@enderror
                    @else
                        <select class="form-select @error('worker_id') is-invalid @enderror" id="loan-worker" name="worker_id" required>
                            <option value="">Selecciona un trabajador</option>
                            @foreach($loan_workers as $option)
                                <option value="{{ $option->id }}" @selected(old('worker_id') == $option->id)>{{ $option->fullName() }}</option>
                            @endforeach
                        </select>
                        @error('worker_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    @endif
                </div>
                <div class="col-md-6">
                    <label for="loan-source" class="form-label">Origen</label>
                    <select class="form-select @error('source') is-invalid @enderror" id="loan-source" name="source">
                        <option value="module">Módulo</option>
                        <option value="legacy" @selected(old('source') === 'legacy')>Anterior al módulo</option>
                    </select>
                    @error('source')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-8">
                    <label for="loan-concept" class="form-label">Concepto</label>
                    <input class="form-control @error('concept') is-invalid @enderror" id="loan-concept" name="concept" maxlength="255" value="{{ old('concept') }}" placeholder="Préstamo personal">
                    @error('concept')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-4">
                    <label for="loan-amount" class="form-label" id="loan-amount-label">Importe</label>
                    <input class="form-control @error('amount') is-invalid @enderror" id="loan-amount" name="amount" type="number" min="0.01" max="99999999.99" step="0.01" value="{{ old('amount') }}" required>
                    @error('amount')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-12">
                    <p class="text-muted mb-0">Captura el abono por periodo o el número de periodos; se calcula el otro valor.</p>
                </div>
                <div class="col-md-6">
                    <label for="loan-installment" class="form-label">Abono por periodo</label>
                    <input class="form-control @error('installment') is-invalid @enderror" id="loan-installment" name="installment" type="number" min="0.01" step="0.01" value="{{ old('installment') }}">
                    @error('installment')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label for="loan-periods" class="form-label">Número de periodos</label>
                    <input class="form-control @error('periods') is-invalid @enderror" id="loan-periods" name="periods" type="number" min="1" max="4294967295" value="{{ old('periods') }}">
                    @error('periods')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <output class="col-12 text-muted" id="loan-preview" aria-live="polite"></output>
                <div class="col-md-6" data-loan-disbursement>
                    <label for="loan-first-period" class="form-label">Primer periodo de abono (viernes)</label>
                    <input class="form-control @error('first_installment_period_start') is-invalid @enderror" id="loan-first-period" name="first_installment_period_start" type="date" min="{{ $first_friday }}" step="7" value="{{ old('first_installment_period_start', $first_friday) }}">
                    @error('first_installment_period_start')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6" data-loan-disbursement>
                    <label for="loan-payee-type" class="form-label">Dispersar a</label>
                    <select class="form-select @error('payee_type') is-invalid @enderror" id="loan-payee-type" name="payee_type">
                        <option value="self">El trabajador</option>
                        <option value="worker" @selected(old('payee_type') === 'worker')>Otro trabajador</option>
                        <option value="payee" @selected(old('payee_type') === 'payee')>Una cuenta registrada</option>
                    </select>
                    @error('payee_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6" data-loan-recipient="worker">
                    <label for="loan-payee-worker" class="form-label">Trabajador que recibe</label>
                    <select class="form-select @error('payee_worker_id') is-invalid @enderror" id="loan-payee-worker" name="payee_worker_id">
                        <option value="">Selecciona otro trabajador</option>
                        @foreach($loan_workers as $option)
                            <option value="{{ $option->id }}" @selected(old('payee_worker_id') == $option->id)>{{ $option->fullName() }}</option>
                        @endforeach
                    </select>
                    @error('payee_worker_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6" data-loan-recipient="payee">
                    <label for="loan-payee" class="form-label">Cuenta registrada</label>
                    <select class="form-select @error('payee_id') is-invalid @enderror" id="loan-payee" name="payee_id">
                        <option value="">Selecciona una cuenta</option>
                        @foreach($loan_payees as $option)
                            <option value="{{ $option->id }}" @selected(old('payee_id') == $option->id)>{{ $option->name }}</option>
                        @endforeach
                    </select>
                    @error('payee_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cerrar</button>
                <button type="submit" class="btn btn-primary">Registrar préstamo</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const form = document.getElementById('createLoanForm');
            const {amount, installment, periods, source, payee_type, worker_id, payee_worker_id} = form.elements;
            const preview = document.getElementById('loan-preview');
            const money = new Intl.NumberFormat('es-MX', {style: 'currency', currency: 'MXN'});
            const update = () => {
                const legacy = source.value === 'legacy';
                document.getElementById('loan-amount-label').textContent = legacy ? 'Saldo actual' : 'Importe';
                for (const field of form.querySelectorAll('[data-loan-disbursement], [data-loan-recipient]')) {
                    field.hidden = legacy || (field.dataset.loanRecipient && field.dataset.loanRecipient !== payee_type.value);
                    field.querySelector('input, select').disabled = field.hidden;
                }
                for (const option of payee_worker_id.options) {
                    option.disabled = option.value !== '' && option.value === worker_id.value;
                    if (option.disabled && option.selected) payee_worker_id.value = '';
                }
                const cents = Math.round(Number(amount.value) * 100);
                const payment = Math.min(cents, Math.round(Number(installment.value) * 100));
                const count = Number(periods.value);
                preview.textContent = cents <= 0 ? '' : payment > 0
                    ? `${Math.ceil(cents / payment)} periodo(s) · ${money.format(payment / 100)} por periodo`
                    : count > 0 ? `Abono por periodo: ${money.format(Math.min(cents, Math.ceil(cents / (100 * count)) * 100) / 100)}` : '';
            };
            installment.addEventListener('input', () => { if (installment.value) periods.value = ''; });
            periods.addEventListener('input', () => { if (periods.value) installment.value = ''; });
            form.addEventListener('input', update);
            update();
            @if($loan_errors)
                bootstrap.Modal.getOrCreateInstance(document.getElementById('createLoanModal')).show();
            @endif
        });
    </script>
@endpush