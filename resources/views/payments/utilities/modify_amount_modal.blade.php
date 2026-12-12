{{--
    Modal "Modificar monto" de un PAY por autorizar o autorizado sin SPEI (Dirección y admin).
    No genera resto ni abonos: el total del hito no puede excederse.

    Variables: $payment, $currency.
--}}
<div class="modal fade" id="modalModifyPaymentAmount{{ $payment->id }}" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form action="{{ route('payments.modify_amount', $payment) }}" method="POST">
                @csrf @method('PATCH')
                <div class="modal-header">
                    <h5 class="modal-title"><i class="ri-edit-line me-1"></i> Modificar monto de {{ $payment->folio }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted fs-13">
                        Monto actual: <strong>{{ $currency }} {{ number_format($payment->amount, 2) }}</strong>.
                        Solo cambia el monto de este PAY: no genera resto ni abonos. Si el hito queda con pagos
                        pendientes que ya no caben, el sistema los sustituye por uno solo por el saldo.
                    </p>
                    <label for="modifyAmount{{ $payment->id }}" class="form-label fw-medium">Nuevo monto <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <span class="input-group-text">{{ $currency }}</span>
                        <input type="number" id="modifyAmount{{ $payment->id }}" name="amount" class="form-control"
                               step="0.01" min="0.01" value="{{ number_format($payment->amount, 2, '.', '') }}" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-warning">
                        <i class="ri-save-line me-1"></i> Guardar monto
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
