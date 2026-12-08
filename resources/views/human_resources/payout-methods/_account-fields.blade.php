@php
    $accountFieldPrefix = $accountFieldPrefix ?? 'payee';
    $accountFieldId = $accountFieldId ?? 'payee';
    $accountValue = fn (string $field) => old($accountFieldPrefix . '.' . $field);
@endphp
<div class="mb-3">
    <label class="form-label" for="{{ $accountFieldId }}-name">Titular de la cuenta</label>
    <input class="form-control @error($accountFieldPrefix . '.name') is-invalid @enderror"
        id="{{ $accountFieldId }}-name" name="{{ $accountFieldPrefix }}[name]" value="{{ $accountValue('name') }}" maxlength="255">
    @error($accountFieldPrefix . '.name')<div class="invalid-feedback">{{ $message }}</div>@enderror
</div>
<div class="mb-3">
    <label class="form-label" for="{{ $accountFieldId }}-account">Cuenta / CLABE</label>
    <input class="form-control @error($accountFieldPrefix . '.bank_account') is-invalid @enderror"
        id="{{ $accountFieldId }}-account" name="{{ $accountFieldPrefix }}[bank_account]" value="{{ $accountValue('bank_account') }}" maxlength="18">
    @error($accountFieldPrefix . '.bank_account')<div class="invalid-feedback">{{ $message }}</div>@enderror
</div>
<div class="row">
    <div class="col-md-6 mb-3">
        <label class="form-label" for="{{ $accountFieldId }}-bank">Banco</label>
        <input class="form-control @error($accountFieldPrefix . '.bank') is-invalid @enderror"
            id="{{ $accountFieldId }}-bank" name="{{ $accountFieldPrefix }}[bank]" value="{{ $accountValue('bank') }}" maxlength="255">
        @error($accountFieldPrefix . '.bank')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-6 mb-3">
        <label class="form-label" for="{{ $accountFieldId }}-relation">Parentesco o relación</label>
        <input class="form-control @error($accountFieldPrefix . '.relation') is-invalid @enderror"
            id="{{ $accountFieldId }}-relation" name="{{ $accountFieldPrefix }}[relation]" value="{{ $accountValue('relation') }}" maxlength="255">
        @error($accountFieldPrefix . '.relation')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
</div>