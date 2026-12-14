@php($selected_ids = (array) old('capture_supervisor_ids', $selected_ids ?? []))

<label for="capture_supervisor_ids" class="form-label fw-medium">Supervisores de captura</label>
<select class="form-select @error('capture_supervisor_ids*') is-invalid @enderror"
        id="capture_supervisor_ids" name="capture_supervisor_ids[]" multiple
        aria-describedby="capture_supervisors_help">
    @foreach ($engineers as $engineer)
        <option value="{{ $engineer->id }}" @selected(in_array($engineer->id, $selected_ids))>{{ $engineer->name }}</option>
    @endforeach
</select>
@error('capture_supervisor_ids*')<div class="invalid-feedback">{{ $message }}</div>@enderror
<div id="capture_supervisors_help" class="form-text">El supervisor y el residente de la obra se agregan automáticamente.</div>
