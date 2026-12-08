@extends('layouts.app')

@section('page_title', 'Resumen de revisión')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('human_resources.payroll-projects.index', ['period' => $payrollProject->payrollPeriod->start_date->toDateString(), 'project' => $payrollProject->project_id]) }}">Revisión de incidencias</a></li>
    <li class="breadcrumb-item active">{{ $payrollProject->project->name }}</li>
@endsection

@section('content')
    @include('human_resources.partials.flash')
    <div class="card">
        <div class="card-header border-bottom">
            <h4 class="card-title mb-0">{{ $payrollProject->project->name }} · {{ $payrollProject->payrollPeriod->start_date->format('d/m/Y') }}–{{ $payrollProject->payrollPeriod->end_date->format('d/m/Y') }}</h4>
        </div>
        <div class="card-body">
            <p>{{ \App\Models\PayrollProject::STATUS_LABELS[$payrollProject->status] }}</p>
            @if($payrollProject->reviewed_at)
                <p>Revisó: {{ $payrollProject->reviewedBy?->name }} · {{ $payrollProject->reviewed_at->format('d/m/Y H:i') }}</p>
            @endif
            <h5>Obras revisadas</h5>
            <ul class="mb-0">
                @forelse($site_reviews as $site_id => $review)
                    <li>{{ $sites[$site_id] ?? 'Obra no disponible' }} · {{ $reviewers[$review['by']] ?? 'Usuario no disponible' }} · {{ $review['at'] }}</li>
                @empty
                    <li>No hay Obras marcadas como revisadas.</li>
                @endforelse
            </ul>
        </div>
    </div>
    @can('hr_payroll.view')
        @if($payrollProject->review_snapshot !== null)
            <div class="card">
                <div class="card-header border-bottom"><h4 class="card-title mb-0">Cambios después de la revisión</h4></div>
                <ul class="list-group list-group-flush">
                    @forelse($changes as $change)
                        <li class="list-group-item">{{ $change }}</li>
                    @empty
                        <li class="list-group-item text-muted">No hay cambios desde la revisión.</li>
                    @endforelse
                </ul>
            </div>
        @endif
    @endcan
@endsection