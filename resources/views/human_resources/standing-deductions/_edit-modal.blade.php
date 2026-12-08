@php
    $modal_id = 'editStandingDeductions' . $deduction_worker->id;
    $is_submitted = old('deduction_form') === $modal_id;
@endphp
<div class="modal fade" id="{{ $modal_id }}" tabindex="-1" aria-labelledby="{{ $modal_id }}Title" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form class="modal-content" method="POST" action="{{ route('human_resources.standing-deductions.store') }}">
            @csrf
            <input type="hidden" name="worker_id" value="{{ $deduction_worker->id }}">
            <input type="hidden" name="deduction_form" value="{{ $modal_id }}">
            <div class="modal-header">
                <h5 class="modal-title" id="{{ $modal_id }}Title">Editar descuentos fijos · {{ $deduction_worker->fullName() }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted">Los cambios se aplican desde el periodo en curso. Captura 0 para dar de baja un descuento.</p>
                @foreach(\App\Models\StandingDeduction::LABELS as $type => $label)
                    @php($field = 'amounts.' . $type)
                    <div class="mb-3">
                        <label class="form-label" for="{{ $modal_id }}-{{ $type }}">{{ $label }} por semana</label>
                        <input class="form-control {{ $is_submitted && $errors->has($field) ? 'is-invalid' : '' }}"
                               id="{{ $modal_id }}-{{ $type }}" name="amounts[{{ $type }}]" type="number"
                               min="0" max="99999999.99" step="0.01" required
                               value="{{ $is_submitted ? old($field) : ($deductions->get($type)?->weekly_amount ?? '0.00') }}">
                        @if($is_submitted) @error($field)<div class="invalid-feedback">{{ $message }}</div>@enderror @endif
                    </div>
                @endforeach
                <label class="form-label" for="{{ $modal_id }}-reason">Motivo del cambio</label>
                <textarea class="form-control {{ $is_submitted && $errors->has('reason') ? 'is-invalid' : '' }}"
                          id="{{ $modal_id }}-reason" name="reason" rows="2" maxlength="500">{{ $is_submitted ? old('reason') : '' }}</textarea>
                @if($is_submitted) @error('reason')<div class="invalid-feedback">{{ $message }}</div>@enderror @endif
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cerrar</button>
                <button type="submit" class="btn btn-primary">Guardar cambios</button>
            </div>
        </form>
    </div>
</div>
@if($is_submitted && $errors->any())
    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                bootstrap.Modal.getOrCreateInstance(document.getElementById(@js($modal_id))).show();
            });
        </script>
    @endpush
@endif