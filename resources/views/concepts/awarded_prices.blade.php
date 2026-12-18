@extends('layouts.app')

@section('page_title', 'Precios Adjudicados')

@section('breadcrumbs')
	<li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Inicio</a></li>
	<li class="breadcrumb-item"><a href="{{ route('concepts.index') }}">Conceptos</a></li>
	<li class="breadcrumb-item active">Precios adjudicados</li>
@endsection

@section('content')

@if (session('success'))
	<div class="alert alert-success alert-dismissible fade show" role="alert">
		{{ session('success') }}
		<button type="button" class="btn-close" data-bs-dismiss="alert"></button>
	</div>
@endif

@if (session('error'))
	<div class="alert alert-danger alert-dismissible fade show" role="alert">
		{{ session('error') }}
		<button type="button" class="btn-close" data-bs-dismiss="alert"></button>
	</div>
@endif

<div class="row">
	<div class="col-xl-12">
		<div class="card">
			<div class="card-header d-flex justify-content-between align-items-center border-bottom">
				<div>
					<h4 class="card-title mb-0">Precios adjudicados de suministros</h4>
				</div>
				<a href="{{ route('concepts.index') }}" class="btn btn-sm btn-light">
					<i class="ri-arrow-left-line me-1"></i> Volver a conceptos
				</a>
			</div>

			<div class="card-body border-bottom py-3">
				<form method="GET" action="{{ route('concepts.awarded_prices') }}" class="row g-2 align-items-end">
					<div class="col-md-10">
						<label class="form-label mb-1">Suministro (concepto)</label>
						<div class="input-group input-group-sm">
							<span class="input-group-text bg-light">
								<i class="ri-search-line text-muted"></i>
							</span>
							<input type="text"
								   name="search"
								   value="{{ $search }}"
								   class="form-control"
								   placeholder="Buscar por nombre o código del suministro..."
								   autocomplete="off">
						</div>
					</div>
					<div class="col-md-2 d-flex gap-1">
						<button type="submit" class="btn btn-primary btn-sm flex-fill">Buscar</button>
						@if ($search !== '')
							<a href="{{ route('concepts.awarded_prices') }}" class="btn btn-outline-secondary btn-sm" title="Limpiar búsqueda">
								<i class="ri-close-line"></i>
							</a>
						@endif
					</div>
				</form>
			</div>

			<div class="card-body p-0">
				<div class="table-responsive">
					{{-- Se ajusta al ancho del contenedor: los textos largos hacen salto de línea en lugar de desbordar. --}}
					<table class="table align-middle table-hover table-centered mb-0 w-100 awarded-prices-table">
						<colgroup>
							<col style="width: 8%">
							<col style="width: 11%">
							<col style="width: 33%">
							<col style="width: 17%">
							<col style="width: 17%">
							<col style="width: 6%">
							<col style="width: 8%">
						</colgroup>
						<thead class="bg-light-subtle">
							<tr>
								<th class="text-nowrap">Folio OC</th>
								<th class="text-nowrap">Fecha OC</th>
								<th>Concepto</th>
								<th>Proyecto</th>
								<th>Proveedor</th>
								<th class="text-nowrap">Unidad</th>
								<th class="text-end">Precio adjudicado</th>
							</tr>
						</thead>
						<tbody>
							@if ($search === '')
								<tr>
									<td colspan="7" class="text-center text-muted py-4">
										<i class="ri-search-line fs-24 d-block mb-1 opacity-50"></i>
										Escribe el nombre del suministro para ver su histórico de precios.
									</td>
								</tr>
							@else
								@forelse ($items as $item)
									<tr>
										<td class="text-nowrap">
											@if($item->purchaseOrder)
												<a href="{{ route('purchase_orders.show', $item->purchaseOrder) }}" class="fw-semibold">
													#{{ $item->purchaseOrder->folio ?? $item->purchaseOrder->id }}
												</a>
											@else
												<span class="text-muted">—</span>
											@endif
										</td>
										<td class="text-nowrap">
											@if($item->purchaseOrder?->created_at)
												{{ $item->purchaseOrder->created_at->format('d/m/Y H:i') }}
											@else
												<span class="text-muted">—</span>
											@endif
										</td>
										<td class="text-break">
											@if ($item->concept?->code)
												<span class="badge bg-light text-dark border me-1">{{ $item->concept->code }}</span>
											@endif
											{{ $item->concept?->description ?? $item->description }}
										</td>
										<td class="text-break">{{ $item->purchaseOrder?->projectRelation?->name ?? $item->purchaseOrder?->project ?? 'Sin proyecto' }}</td>
										<td class="text-break">
											{{ $item->purchaseOrder?->supplier?->rfc_name
												?? $item->purchaseOrder?->supplier?->commercial_name
												?? 'Sin proveedor' }}
										</td>
										
										<td class="text-nowrap">{{ $item->unit ?: '—' }}</td>
										<td class="text-end fw-semibold text-nowrap">${{ number_format((float) $item->unit_price, 2) }} {{ $item->purchaseOrder?->currency ?: '—' }}</td>
									</tr>
								@empty
									<tr>
										<td colspan="7" class="text-center text-muted py-4">
											<i class="ri-file-search-line fs-24 d-block mb-1 opacity-50"></i>
											No se encontraron órdenes de compra para "{{ $search }}".
										</td>
									</tr>
								@endforelse
							@endif
						</tbody>
					</table>
				</div>
			</div>

			@if ($search !== '' && $items->hasPages())
				<div class="card-footer d-flex justify-content-end">
					{{ $items->links('pagination::bootstrap-5') }}
				</div>
			@endif
		</div>
	</div>
</div>

@endsection

@push('styles')
<style>
	.awarded-prices-table { table-layout: fixed; }
	@media (max-width: 991.98px) {
		/* En pantallas angostas vuelve al ancho natural con desplazamiento horizontal. */
		.awarded-prices-table { table-layout: auto; min-width: 900px; }
	}
</style>
@endpush
