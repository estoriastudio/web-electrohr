@extends('layouts.app')

@section('page_title', 'Revisión de incidencias')

@section('breadcrumbs')
    <li class="breadcrumb-item active">Revisión de incidencias</li>
@endsection

@section('content')
    @include('human_resources.partials.flash', ['listen_for_livewire' => true])
    <div class="card">
        <div class="card-body">
            <form method="GET" action="{{ route('human_resources.payroll-projects.index') }}" class="row g-3 align-items-end">
                <div class="col-md-4">
                    <label class="form-label" for="period-start">Inicio del periodo (viernes)</label>
                    <input class="form-control @error('period') is-invalid @enderror" type="date" id="period-start" name="period"
                        value="{{ $period->start_date->toDateString() }}" max="{{ today()->toDateString() }}" required>
                    @error('period')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-5">
                    <label class="form-label" for="payroll-project">Proyecto</label>
                    <select id="payroll-project" name="project" class="form-select">
                        @forelse($payroll_projects as $payroll)
                            <option value="{{ $payroll->project_id }}" @selected($selected?->is($payroll))>{{ $payroll->project->name }}</option>
                        @empty
                            <option value="">Sin proyectos con personal</option>
                        @endforelse
                    </select>
                </div>
                <div class="col-md-3">
                    <button class="btn btn-primary" type="submit">Consultar</button>
                </div>
            </form>
        </div>
    </div>
    @can('hr_payroll_review.view')
        @php
            $pending = $payroll_projects->where('status', 'open');
        @endphp
        @if($pending->isNotEmpty())
            <div class="alert alert-info" role="status">
                {{ $period->start_date->format('d/m') }}–{{ $period->end_date->format('d/m') }}:
                {{ $pending->count() }} Proyecto(s) por revisar ({{ $pending->pluck('project.name')->implode(', ') }}).
            </div>
        @endif
        @foreach($pending->whereNotNull('returned_comment') as $returned)
            <div class="alert alert-warning" role="status">
                RH regresó {{ $returned->project->name }} ({{ $period->start_date->format('d/m') }}–{{ $period->end_date->format('d/m') }}) a revisión: {{ $returned->returned_comment }}
            </div>
        @endforeach
    @endcan

    @if($selected)
        <div class="d-flex justify-content-between align-items-center mb-3">
            <span class="badge bg-primary-subtle text-primary py-1 px-2 fs-12">{{ \App\Models\PayrollProject::STATUS_LABELS[$selected->status] }}</span>
            <a class="btn btn-light btn-sm" href="{{ route('human_resources.payroll-projects.show', $selected) }}">Ver resumen</a>
        </div>
        <livewire:human-resources.payroll-project-review :payroll_project_id="$selected->id" :key="$selected->id" />
    @else
        <div class="alert alert-info">No hay Proyectos con asignaciones o incidencias para este periodo.</div>
    @endif
@endsection