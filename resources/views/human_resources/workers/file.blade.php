@extends('layouts.app')

@section('page_title', 'Expediente')

@section('breadcrumbs')<li class="breadcrumb-item"><a href="{{ route('human_resources.workers.index') }}">Trabajadores</a></li><li class="breadcrumb-item"><a href="{{ route('human_resources.workers.show', $worker) }}">{{ $worker->first_name }} {{ $worker->last_name }}</a></li><li class="breadcrumb-item active">Expediente</li>@endsection

@section('content')
@include('human_resources.partials.flash')
@php($documents = [
	'ine_path' => ['label' => 'INE', 'expiration' => 'ine_expiration_date', 'worker_expiration' => true],
	'birth_certificate_path' => ['label' => 'Acta de nacimiento', 'expiration' => 'birth_certificate_expiration_date'],
	'address_proof_path' => ['label' => 'Comprobante de domicilio', 'expiration' => 'address_proof_expiration_date'],
	'nss_path' => ['label' => 'Comprobante NSS', 'expiration' => 'nss_expiration_date'],
	'license_path' => ['label' => 'Licencia', 'expiration' => 'license_expiration_date'],
	'tax_status_path' => ['label' => 'Constancia fiscal', 'expiration' => 'tax_status_expiration_date'],
	'medical_certificate_path' => ['label' => 'Certificado médico', 'expiration' => 'medical_certificate_expiration_date', 'worker_expiration' => true],
	'cv_path' => ['label' => 'Currículum', 'expiration' => 'cv_expiration_date'],
	'emergency_contact_ine_path' => ['label' => 'INE contacto de emergencia', 'expiration' => 'emergency_contact_ine_expiration_date'],
	'professional_title_path' => ['label' => 'Título profesional (opcional)'],
	'professional_license_path' => ['label' => 'Cédula profesional (opcional)'],
	'curp_path' => ['label' => 'CURP (PDF)', 'pdf_only' => true],
	'imss_registration_path' => ['label' => 'Alta del seguro (PDF)', 'pdf_only' => true],
])
<div class="card">
	<div class="card-header d-flex justify-content-between align-items-center">
		<div>
			<h4 class="card-title mb-0">Expediente de {{ $worker->first_name }} {{ $worker->last_name }}</h4>
			<span class="text-muted fs-12">Los documentos se almacenan de forma privada.</span>
		</div>
		<div class="d-flex flex-wrap gap-2">
			<a class="btn btn-outline-primary btn-sm" href="{{ route('human_resources.workers.file.download-all', $worker) }}"><i class="ri-file-pdf-2-line me-1"></i>Descargar documentación (PDF)</a>
			<a class="btn btn-light btn-sm" href="{{ route('human_resources.workers.show', $worker) }}">Volver al trabajador</a>
		</div>
	</div>
	<div class="card-body">
		@if($canManageWorkerFile)
		<form method="POST" enctype="multipart/form-data" action="{{ route('human_resources.workers.file.update', $worker) }}">
			@csrf
			@method('PUT')
		@endif
			<div class="row g-3">
				@foreach($documents as $field => $document)
					<div class="col-lg-6">
						<div class="border rounded p-3 h-100">
							<div class="d-flex justify-content-between align-items-center mb-2">
								<label class="form-label mb-0" for="{{ $field }}">{{ $document['label'] }}</label>
								@if($workerFile->{$field})
									<a class="btn btn-light btn-sm" href="{{ route('human_resources.workers.file.download', [$worker, $field]) }}" title="Descargar {{ $document['label'] }}"><i class="ri-download-2-line"></i></a>
								@endif
							</div>
							@if($canManageWorkerFile)
								<input id="{{ $field }}" name="{{ $field }}" type="file" accept="{{ ($document['pdf_only'] ?? false) ? '.pdf,application/pdf' : '.pdf,.jpg,.jpeg,.png' }}" class="form-control mb-2">
							@endif
							@if($canManageWorkerFile && isset($document['expiration']))
								<label class="form-label fs-12" for="{{ $document['expiration'] }}">Fecha de vencimiento</label>
								<input id="{{ $document['expiration'] }}" name="{{ $document['expiration'] }}" type="date" class="form-control" value="{{ old($document['expiration'], ($document['worker_expiration'] ?? false ? $worker->{$document['expiration']} : $workerFile->{$document['expiration']})?->format('Y-m-d')) }}">
							@endif
						</div>
					</div>
				@endforeach
				@if($canManageWorkerFile)<div class="col-12">
					<label class="form-label" for="notes">Notas</label>
					<textarea id="notes" name="notes" class="form-control" rows="3">{{ old('notes', $workerFile->notes) }}</textarea>
				</div>@endif
			</div>
			@if($canManageWorkerFile)<div class="mt-4"><button class="btn btn-primary" type="submit">Guardar expediente</button></div>@endif
		@if($canManageWorkerFile)</form>@endif
	</div>
</div>

<div class="card mt-3">
	<div class="card-header border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
		<div>
			<h4 class="card-title mb-0"><i class="ri-award-line me-2 text-primary"></i>Certificaciones DC3</h4>
			<span class="text-muted fs-12">{{ $worker->dc3s->count() }} certificación(es) registrada(s)</span>
		</div>
	</div>
	<div class="card-body">
		@if($worker->dc3s->isNotEmpty())
			<div class="list-group mb-3">
				@foreach($worker->dc3s as $dc3)
					@php($dc3Expired = $dc3->valid_until?->isBefore(today()) ?? false)
					<div class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2">
						<div class="flex-grow-1">
							<div class="fw-medium">{{ $dc3->course ?: $dc3->label }} <span class="text-muted fs-12">({{ $dc3->label }})</span></div>
							<div class="text-muted fs-12">
								@if($dc3->area){{ $dc3->area }} · @endif
								@if($dc3->hours){{ $dc3->hours }} h · @endif
								@if($dc3->provider){{ $dc3->provider }} · @endif
								@if($dc3->issued_at)Emitida {{ $dc3->issued_at->format('d/m/Y') }} · @endif
								@if($dc3->valid_until)
									<span class="{{ $dc3Expired ? 'text-danger' : 'text-success' }}">{{ $dc3Expired ? 'Vencida el' : 'Vigente hasta' }} {{ $dc3->valid_until->format('d/m/Y') }}</span>
								@else
									<span>Vigencia sin fecha registrada</span>
								@endif
							</div>
							<div class="text-muted fs-12">Registrado {{ $dc3->created_at->format('d/m/Y') }}</div>
						</div>
						<div class="d-flex gap-1">
							<a class="btn btn-light btn-sm" href="{{ route('human_resources.workers.file.dc3.download', [$worker, $dc3]) }}" title="Descargar {{ $dc3->label }}"><i class="ri-download-2-line"></i></a>
							@if($canManageWorkerFile)<button class="btn btn-soft-primary btn-sm" type="button" data-bs-toggle="modal" data-bs-target="#editDc3Modal-{{ $dc3->id }}" title="Editar {{ $dc3->label }}"><i class="ri-edit-line"></i></button>@endif
							@if($canManageWorkerFile)<form method="POST" action="{{ route('human_resources.workers.file.dc3.destroy', [$worker, $dc3]) }}" onsubmit="return confirm('¿Eliminar esta certificación DC3?')">@csrf @method('DELETE')<button class="btn btn-soft-danger btn-sm" type="submit" title="Eliminar {{ $dc3->label }}"><i class="ri-delete-bin-line"></i></button></form>@endif
						</div>
					</div>
					@if($canManageWorkerFile)
						<div class="modal fade" id="editDc3Modal-{{ $dc3->id }}" tabindex="-1" aria-labelledby="editDc3ModalLabel-{{ $dc3->id }}" aria-hidden="true">
							<div class="modal-dialog modal-lg modal-dialog-scrollable">
								<form class="modal-content" method="POST" enctype="multipart/form-data" action="{{ route('human_resources.workers.file.dc3.update', [$worker, $dc3]) }}">
									@csrf
									@method('PUT')
									<input type="hidden" name="dc3_id" value="{{ $dc3->id }}">
									<div class="modal-header"><h5 class="modal-title" id="editDc3ModalLabel-{{ $dc3->id }}">Editar DC3: {{ $dc3->label }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
									<div class="modal-body">
										@if(old('dc3_id') == $dc3->id && $errors->any())
											<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
										@endif
										<div class="row g-3">
											<div class="col-md-6"><label class="form-label" for="dc3_label_{{ $dc3->id }}">Identificador</label><input id="dc3_label_{{ $dc3->id }}" name="label" type="text" class="form-control" value="{{ old('dc3_id') == $dc3->id ? old('label', $dc3->label) : $dc3->label }}" maxlength="100" required></div>
											<div class="col-md-6"><label class="form-label" for="dc3_course_{{ $dc3->id }}">Curso</label><input id="dc3_course_{{ $dc3->id }}" name="course" type="text" class="form-control" value="{{ old('dc3_id') == $dc3->id ? old('course', $dc3->course) : $dc3->course }}" maxlength="255"></div>
											<div class="col-md-6"><label class="form-label" for="dc3_area_{{ $dc3->id }}">Área o norma</label><input id="dc3_area_{{ $dc3->id }}" name="area" type="text" class="form-control" value="{{ old('dc3_id') == $dc3->id ? old('area', $dc3->area) : $dc3->area }}" maxlength="255"></div>
											<div class="col-md-6"><label class="form-label" for="dc3_provider_{{ $dc3->id }}">Agente capacitador</label><input id="dc3_provider_{{ $dc3->id }}" name="provider" type="text" class="form-control" value="{{ old('dc3_id') == $dc3->id ? old('provider', $dc3->provider) : $dc3->provider }}" maxlength="255"></div>
											<div class="col-md-4"><label class="form-label" for="dc3_hours_{{ $dc3->id }}">Horas</label><input id="dc3_hours_{{ $dc3->id }}" name="hours" type="number" min="1" step="1" class="form-control" value="{{ old('dc3_id') == $dc3->id ? old('hours', $dc3->hours) : $dc3->hours }}"></div>
											<div class="col-md-4"><label class="form-label" for="dc3_issued_at_{{ $dc3->id }}">Fecha de emisión</label><input id="dc3_issued_at_{{ $dc3->id }}" name="issued_at" type="date" class="form-control" value="{{ old('dc3_id') == $dc3->id ? old('issued_at', $dc3->issued_at?->format('Y-m-d')) : $dc3->issued_at?->format('Y-m-d') }}"></div>
											<div class="col-md-4"><label class="form-label" for="dc3_valid_until_{{ $dc3->id }}">Vigencia hasta</label><input id="dc3_valid_until_{{ $dc3->id }}" name="valid_until" type="date" class="form-control" value="{{ old('dc3_id') == $dc3->id ? old('valid_until', $dc3->valid_until?->format('Y-m-d')) : $dc3->valid_until?->format('Y-m-d') }}"></div>
											<div class="col-12"><label class="form-label" for="dc3_file_{{ $dc3->id }}">Reemplazar archivo (opcional)</label><input id="dc3_file_{{ $dc3->id }}" name="file" type="file" accept=".pdf,.jpg,.jpeg,.png" class="form-control"></div>
										</div>
									</div>
									<div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button><button type="submit" class="btn btn-primary">Guardar cambios</button></div>
								</form>
							</div>
						</div>
					@endif
				@endforeach
			</div>
		@endif
		@if($canManageWorkerFile)<form method="POST" enctype="multipart/form-data" action="{{ route('human_resources.workers.file.dc3.store', $worker) }}" class="row g-3 align-items-end">
			@csrf
			<div class="col-md-3"><label class="form-label" for="dc3_label">Identificador</label><input id="dc3_label" name="label" type="text" class="form-control @error('label') is-invalid @enderror" value="{{ old('label') }}" placeholder="DC3-1" required>@error('label')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
			<div class="col-md-3"><label class="form-label" for="dc3_course">Curso</label><input id="dc3_course" name="course" type="text" class="form-control @error('course') is-invalid @enderror" value="{{ old('course') }}" maxlength="255" required>@error('course')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
			<div class="col-md-3"><label class="form-label" for="dc3_area">Área o norma</label><input id="dc3_area" name="area" type="text" class="form-control @error('area') is-invalid @enderror" value="{{ old('area') }}" maxlength="255">@error('area')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
			<div class="col-md-3"><label class="form-label" for="dc3_provider">Agente capacitador</label><input id="dc3_provider" name="provider" type="text" class="form-control @error('provider') is-invalid @enderror" value="{{ old('provider') }}" maxlength="255">@error('provider')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
			<div class="col-md-3"><label class="form-label" for="dc3_hours">Horas</label><input id="dc3_hours" name="hours" type="number" min="1" step="1" class="form-control @error('hours') is-invalid @enderror" value="{{ old('hours') }}">@error('hours')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
			<div class="col-md-3"><label class="form-label" for="dc3_issued_at">Fecha de emisión</label><input id="dc3_issued_at" name="issued_at" type="date" class="form-control @error('issued_at') is-invalid @enderror" value="{{ old('issued_at') }}">@error('issued_at')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
			<div class="col-md-3"><label class="form-label" for="dc3_valid_until">Vigencia hasta</label><input id="dc3_valid_until" name="valid_until" type="date" class="form-control @error('valid_until') is-invalid @enderror" value="{{ old('valid_until') }}">@error('valid_until')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
			<div class="col-md-6"><label class="form-label" for="dc3_file">Archivo</label><input id="dc3_file" name="file" type="file" accept=".pdf,.jpg,.jpeg,.png" class="form-control @error('file') is-invalid @enderror" required>@error('file')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
			<div class="col-md-3 d-grid"><button class="btn btn-primary" type="submit"><i class="ri-upload-2-line me-1"></i>Adjuntar</button></div>
		</form>@endif
	</div>
</div>
@if(old('dc3_id'))
	@push('scripts')
		<script>
			document.addEventListener('DOMContentLoaded', () => {
				const modal = document.getElementById('editDc3Modal-{{ old('dc3_id') }}');
				if (modal) bootstrap.Modal.getOrCreateInstance(modal).show();
			});
		</script>
	@endpush
@endif
@endsection