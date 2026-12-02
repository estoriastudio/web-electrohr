@extends('layouts.app')
@section('page_title', 'Periodos de nómina')
@section('breadcrumbs')<li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Inicio</a></li><li class="breadcrumb-item active">Nómina</li>@endsection
@section('content')
@include('human_resources.partials.flash')
<div class="card">
	<div class="card-header">
		<h5 class="card-title mb-1">Periodos</h5>
		<p class="text-muted fs-12 mb-0">Consulta de periodos y registro de autorización o pago.</p>
	</div>
	<div class="table-responsive">
		<table class="table table-hover align-middle mb-0">
			<thead class="bg-light-subtle"><tr><th>Semana</th><th>Rango</th><th>Estatus</th><th class="text-end">Acciones</th></tr></thead>
			<tbody>
				@forelse($payrollPeriods as $period)
					<tr>
						<td class="fw-medium">{{ $period->week_number }}/{{ $period->year }}</td>
						<td>{{ $period->start_date->format('d/m/Y') }} - {{ $period->end_date->format('d/m/Y') }}</td>
						<td><span class="badge {{ ['open' => 'bg-success-subtle text-success', 'closed' => 'bg-warning-subtle text-warning', 'authorized' => 'bg-info-subtle text-info'][$period->status] ?? 'bg-primary-subtle text-primary' }}">{{ \App\Models\PayrollPeriod::STATUS_LABELS[$period->status] ?? $period->status }}</span></td>
						<td class="text-end">
							@if($period->status === 'closed')
								@can('hr_payroll.authorize')
									<form class="d-inline" method="POST" action="{{ route('human_resources.payroll-periods.authorize', $period) }}">@csrf<button class="btn btn-light btn-sm text-info" title="Autorizar nómina"><i class="ri-shield-check-line me-1"></i>Autorizar</button></form>
								@endcan
							@elseif($period->status === 'authorized')
								@can('hr_payroll.update')
									<form class="d-inline" method="POST" action="{{ route('human_resources.payroll-periods.mark-paid', $period) }}">@csrf<button class="btn btn-light btn-sm text-success" title="Marcar como pagado"><i class="ri-checkbox-circle-line me-1"></i>Marcar pagado</button></form>
								@endcan
							@endif
						</td>
					</tr>
				@empty
					<tr><td colspan="4" class="text-center text-muted py-4">No hay periodos de nómina.</td></tr>
				@endforelse
			</tbody>
		</table>
	</div>
	@if($payrollPeriods->hasPages())<div class="card-footer">{{ $payrollPeriods->links('pagination::bootstrap-5') }}</div>@endif
</div>
@endsection
