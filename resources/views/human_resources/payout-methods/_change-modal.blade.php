@php($payoutModalId = 'changePayoutMethod' . $worker->id)
<div class="modal fade" id="{{ $payoutModalId }}" tabindex="-1" aria-labelledby="{{ $payoutModalId }}Label" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="{{ route('human_resources.payout-methods.store') }}">
                @csrf
                <input type="hidden" name="worker_id" value="{{ $worker->id }}">
                <div class="modal-header">
                    <h5 class="modal-title" id="{{ $payoutModalId }}Label">Cambiar forma de pago · {{ $worker->first_name }} {{ $worker->last_name }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label" for="{{ $payoutModalId }}-method">Forma de pago</label>
                        <select class="form-select @error('method') is-invalid @enderror" id="{{ $payoutModalId }}-method" name="method" required>
                            <option value="">Selecciona una forma de pago</option>
                            <option value="own" @selected(old('method') === 'own')>Su cuenta</option>
                            <option value="worker" @selected(old('method') === 'worker')>Otro trabajador</option>
                            <option value="payee" @selected(old('method') === 'payee')>Otra persona</option>
                            <option value="cash" @selected(old('method') === 'cash')>Efectivo</option>
                        </select>
                        @error('method')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="{{ $payoutModalId }}-worker">Trabajador que recibe</label>
                        <select class="form-select @error('payee_worker_id') is-invalid @enderror" id="{{ $payoutModalId }}-worker" name="payee_worker_id">
                            <option value="">Selecciona un trabajador con cuenta</option>
                            @foreach($workersWithAccounts as $accountWorker)
                                @if($accountWorker->id !== $worker->id)
                                    <option value="{{ $accountWorker->id }}" @selected((string) old('payee_worker_id') === (string) $accountWorker->id)>
                                        {{ $accountWorker->first_name }} {{ $accountWorker->last_name }}{{ $accountWorker->nickname ? ' · ' . $accountWorker->nickname : '' }}
                                    </option>
                                @endif
                            @endforeach
                        </select>
                        @error('payee_worker_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="{{ $payoutModalId }}-source">Cuenta de otra persona</label>
                        <select class="form-select @error('payee_source') is-invalid @enderror" id="{{ $payoutModalId }}-source" name="payee_source">
                            <option value="">Selecciona una cuenta</option>
                            <option value="registered" @selected(old('payee_source') === 'registered')>Usar una cuenta registrada</option>
                            <option value="new" @selected(old('payee_source') === 'new')>Registrar una cuenta nueva</option>
                        </select>
                        @error('payee_source')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="{{ $payoutModalId }}-payee">Cuenta registrada</label>
                        <select class="form-select @error('payee_id') is-invalid @enderror" id="{{ $payoutModalId }}-payee" name="payee_id">
                            <option value="">Selecciona una cuenta activa</option>
                            @foreach($activePayees as $payee)
                                <option value="{{ $payee->id }}" @selected((string) old('payee_id') === (string) $payee->id)>
                                    {{ $payee->name }} · {{ $payee->bank_account }}
                                </option>
                            @endforeach
                        </select>
                        @error('payee_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <fieldset class="border rounded p-3 mb-3">
                        <legend class="float-none w-auto px-2 fs-13">Nueva cuenta de otra persona</legend>
                        @include('human_resources.payout-methods._account-fields', [
                            'accountFieldId' => $payoutModalId . '-new-payee',
                        ])
                    </fieldset>
                    <div class="mb-0">
                        <label class="form-label" for="{{ $payoutModalId }}-reason">Motivo</label>
                        <textarea class="form-control @error('reason') is-invalid @enderror" id="{{ $payoutModalId }}-reason" name="reason" rows="2" maxlength="1000" required>{{ old('reason') }}</textarea>
                        @error('reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary"><i class="ri-save-line me-1"></i>Guardar cambio</button>
                </div>
            </form>
        </div>
    </div>
</div>