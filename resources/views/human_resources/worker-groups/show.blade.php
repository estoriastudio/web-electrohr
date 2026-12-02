@extends('layouts.app')

@section('page_title', 'Cuadrilla')

@section('breadcrumbs')<li class="breadcrumb-item"><a href="{{ route('human_resources.worker-groups.index') }}">Cuadrillas</a></li><li class="breadcrumb-item active">{{ $workerGroup->name }}</li>@endsection

@section('content')
@include('human_resources.partials.flash')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
	<div>
		<h4 class="mb-1">{{ $workerGroup->name }}</h4>
		<span class="text-muted"><i class="ri-building-line me-1"></i>{{ $workerGroup->projectWork?->name ?: 'Sin obra asignada' }}</span>
	</div>
	<div class="d-flex flex-wrap align-items-center gap-2">
		@if($canManageWorkerGroup)
		<a class="btn btn-outline-secondary" href="{{ route('human_resources.worker-groups.edit', $workerGroup) }}">Editar</a>
		@endif
		@if($canManageWorkerGroup && $workerGroup->status === 'active')
			<a class="btn btn-primary" href="#workerGroupMemberPanel"><i class="ri-user-add-line me-1"></i> Agregar integrante</a>
		@endif
	</div>
</div>

<div class="row g-3">
	<div class="col-12">
		<div class="card">
			<div class="card-header d-flex justify-content-between align-items-center">
				<div><h5 class="card-title mb-0">Resumen de integrantes activos</h5><span class="text-muted fs-12">Personal actualmente asignado a esta cuadrilla.</span></div>
				<span id="workerGroupMembersCount" class="badge bg-primary-subtle text-primary">{{ $workerGroup->activeMembers->count() }}</span>
			</div>
			<div class="table-responsive">
				<table class="table align-middle mb-0">
					<thead class="bg-light-subtle"><tr><th>Trabajador</th><th>Puesto</th><th>Ingreso</th>@if($canManageWorkerGroup)<th class="text-end">Acción</th>@endif</tr></thead>
					<tbody id="workerGroupMembersTbody">
						@forelse($workerGroup->activeMembers as $member)
							<tr class="worker-group-member-row" data-worker-id="{{ $member->id }}">
								<td><a href="{{ route('human_resources.workers.show', $member) }}" class="text-dark">{{ $member->first_name }} {{ $member->last_name }}</a></td>
								<td>{{ $member->positionCategory?->name ?: '—' }}</td>
								<td>{{ $member->pivot->joined_at?->format('d/m/Y') }}</td>
								@if($canManageWorkerGroup)<td class="text-end">
									<form class="d-inline-flex gap-2" method="POST" action="{{ route('human_resources.worker-groups.members.remove', [$workerGroup, $member]) }}">
										@csrf
										@method('DELETE')
										<input type="date" name="left_at" value="{{ now()->format('Y-m-d') }}" class="form-control form-control-sm" required>
										<button class="btn btn-sm btn-outline-danger" title="Remover"><i class="ri-user-unfollow-line"></i></button>
									</form>
								</td>@endif
							</tr>
						@empty
							<tr id="workerGroupMembersEmpty"><td colspan="{{ $canManageWorkerGroup ? 4 : 3 }}" class="text-center text-muted py-4">No hay integrantes activos.</td></tr>
						@endforelse
					</tbody>
				</table>
			</div>

			@if($canManageWorkerGroup && $workerGroup->status === 'active')
				<div class="border-top px-3 py-3" id="workerGroupMemberPanel">
					<div id="workerGroupMemberSearchState">
						<p class="text-muted fs-12 mb-2 fw-medium"><i class="ri-user-search-line me-1 text-primary"></i>Buscar trabajador disponible</p>
						<div class="position-relative">
							<div class="input-group input-group-lg">
								<span class="input-group-text bg-light border-end-0"><i class="ri-search-line text-muted"></i></span>
								<input type="search" id="workerGroupMemberSearch" class="form-control border-start-0 ps-0" placeholder="Buscar por nombre, apellido o número de cuenta..." autocomplete="off">
							</div>
							<ul id="workerGroupMemberResults" class="list-group position-absolute w-100 shadow d-none" style="top:100%;left:0;max-height:280px;overflow-y:auto;z-index:1050"></ul>
						</div>
					</div>

					<div id="workerGroupMemberSelectedState" class="d-none">
						<div class="d-flex justify-content-between align-items-center mb-2">
							<span class="text-success fs-13 fw-medium"><i class="ri-checkbox-circle-line me-1"></i>Trabajador seleccionado</span>
							<button type="button" id="workerGroupMemberChange" class="btn btn-link btn-sm p-0 text-muted text-decoration-none"><i class="ri-close-line me-1"></i>Cambiar</button>
						</div>
						<div class="rounded-2 border bg-primary-subtle p-3 mb-3">
							<p class="fw-bold mb-1 fs-15" id="workerGroupMemberName"></p>
							<p class="mb-0 text-body-secondary fs-13" id="workerGroupMemberDetails"></p>
						</div>
						<div class="row g-2 align-items-end">
							<div class="col-md-6">
								<label class="form-label fw-medium" for="workerGroupMemberJoinedAt">Fecha de ingreso <span class="text-danger">*</span></label>
								<input id="workerGroupMemberJoinedAt" type="date" class="form-control" value="{{ now()->format('Y-m-d') }}" required>
							</div>
							<div class="col-md-6 d-grid">
								<button type="button" id="workerGroupMemberAdd" class="btn btn-primary"><i class="ri-user-add-line me-1"></i>Asignar a cuadrilla</button>
							</div>
						</div>
					</div>
					<div id="workerGroupMemberError" class="text-danger fs-12 mt-2 d-none"></div>
				</div>
			@endif
		</div>
	</div>
</div>

@endsection

@push('scripts')
<script>
window.workerGroupMembersConfig = {
	searchUrl: '{{ route('human_resources.worker-groups.members.search', $workerGroup) }}',
	storeUrl: '{{ route('human_resources.worker-groups.members.add', $workerGroup) }}',
	workerShowBaseUrl: '{{ url('/human_resources/workers') }}',
	removeUrlBase: '{{ url('/human_resources/worker-groups/' . $workerGroup->id . '/members') }}',
	csrfToken: '{{ csrf_token() }}',
};
</script>
<script src="{{ asset('assets/js/worker_group_members.js') }}"></script>
@endpush