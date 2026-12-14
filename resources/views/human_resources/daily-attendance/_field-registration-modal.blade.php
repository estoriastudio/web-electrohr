<div class="modal fade" id="fieldRegistrationModal" tabindex="-1" aria-labelledby="fieldRegistrationModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <form method="POST" action="{{ route('human_resources.workers.field-registration') }}" class="modal-content">
            @csrf
            <input type="hidden" name="_form" value="field_registration">
            <input type="hidden" name="project_work_id" value="{{ $work->id }}">
            <div class="modal-header">
                <h5 class="modal-title" id="fieldRegistrationModalLabel">Alta en obra · {{ $work->name }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted fs-13">La persona quedará en pre-registro con una asignación provisional. La fecha de inicio debe estar dentro de la semana activa.</p>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="field_first_name">Nombre(s) <span class="text-danger">*</span></label>
                        <input id="field_first_name" name="first_name" class="form-control @error('first_name') is-invalid @enderror" value="{{ old('first_name') }}" required>
                        @error('first_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="field_last_name">Apellidos <span class="text-danger">*</span></label>
                        <input id="field_last_name" name="last_name" class="form-control @error('last_name') is-invalid @enderror" value="{{ old('last_name') }}" required>
                        @error('last_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="field_nickname">Apodo <span class="text-danger">*</span></label>
                        <input id="field_nickname" name="nickname" class="form-control @error('nickname') is-invalid @enderror" value="{{ old('nickname') }}" required>
                        @error('nickname')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="field_position_category_id">Cargo <span class="text-danger">*</span></label>
                        <select id="field_position_category_id" name="position_category_id" class="form-select @error('position_category_id') is-invalid @enderror" required>
                            <option value="">Selecciona un cargo</option>
                            @foreach($positions as $position)
                                <option value="{{ $position->id }}" @selected((string) old('position_category_id') === (string) $position->id)>{{ $position->name }}</option>
                            @endforeach
                        </select>
                        @error('position_category_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="field_worker_group_id">Cuadrilla <span class="text-muted fw-normal">(opcional)</span></label>
                        <select id="field_worker_group_id" name="worker_group_id" class="form-select @error('worker_group_id') is-invalid @enderror">
                            <option value="">Sin cuadrilla</option>
                            @foreach($groups as $group)
                                <option value="{{ $group->id }}" @selected((string) old('worker_group_id') === (string) $group->id)>{{ $group->name }}</option>
                            @endforeach
                        </select>
                        @error('worker_group_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="field_start_date">Fecha de inicio <span class="text-danger">*</span></label>
                        <input id="field_start_date" name="field_start_date" type="date" min="{{ $field_registration_min_date }}" max="{{ today()->toDateString() }}" class="form-control @error('field_start_date') is-invalid @enderror" value="{{ old('field_start_date', today()->toDateString()) }}" required>
                        @error('field_start_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="field_salary">Sueldo semanal acordado <span class="text-danger">*</span></label>
                        <input id="field_salary" name="agreed_weekly_salary" type="number" min="0" step="0.01" class="form-control @error('agreed_weekly_salary') is-invalid @enderror" value="{{ old('agreed_weekly_salary') }}" required>
                        @error('agreed_weekly_salary')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="field_nss">NSS <span class="text-danger">*</span></label>
                        <input id="field_nss" name="nss" type="text" inputmode="numeric" class="form-control @error('nss') is-invalid @enderror" value="{{ old('nss') }}" required>
                        @error('nss')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="field_curp">CURP <span class="text-danger">*</span></label>
                        <input id="field_curp" name="curp" type="text" maxlength="18" class="form-control text-uppercase @error('curp') is-invalid @enderror" value="{{ old('curp') }}" required>
                        @error('curp')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary">Registrar alta en obra</button>
            </div>
        </form>
    </div>
</div>
