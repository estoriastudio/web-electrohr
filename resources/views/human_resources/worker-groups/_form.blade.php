@php($workerGroup = $workerGroup ?? null)

<div class="row g-3">
	<div class="col-md-6">
		<label class="form-label" for="name">Nombre</label>
		<input id="name" class="form-control @error('name') is-invalid @enderror" name="name" value="{{ old('name', $workerGroup?->name) }}" maxlength="255" required>
		@error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
	</div>
	<div class="col-md-3">
		<label class="form-label" for="status">Estatus</label>
		<select id="status" class="form-select @error('status') is-invalid @enderror" name="status" required>
			<option value="active" @selected(old('status', $workerGroup?->status ?? 'active') === 'active')>Activa</option>
			<option value="inactive" @selected(old('status', $workerGroup?->status) === 'inactive')>Inactiva</option>
		</select>
		@error('status')<div class="invalid-feedback">{{ $message }}</div>@enderror
	</div>
	<div class="col-12">
		<label class="form-label" for="notes">Notas</label>
		<textarea id="notes" class="form-control @error('notes') is-invalid @enderror" name="notes" rows="3" maxlength="1000">{{ old('notes', $workerGroup?->notes) }}</textarea>
		@error('notes')<div class="invalid-feedback">{{ $message }}</div>@enderror
	</div>
</div>
