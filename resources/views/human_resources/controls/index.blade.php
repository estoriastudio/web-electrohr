@extends('layouts.app')

@section('page_title', 'Incongruencias')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Inicio</a></li>
    <li class="breadcrumb-item active">Incongruencias</li>
@endsection

@section('content')
@include('human_resources.partials.flash')

@if($weeklyNotice)
    <div class="alert alert-warning">{{ $weeklyNotice }}</div>
@endif

@include('human_resources.controls._tabs', ['active' => 'daily', 'inconsistencyTotal' => array_sum($counts)])

@php($typeLabels = ['' => 'Todos', 'unassigned' => 'Sin asignación', 'multiple_requests' => 'Pedido por varias Obras', 'pending_correction' => 'Corrección por aprobar'])
@php($canAssign = auth()->user()->can('hr_assignments.update'))
@php($selectable = $canAssign && $rows->getCollection()->contains('type', 'unassigned'))

<div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2 border-bottom">
        <ul class="nav nav-pills gap-1" aria-label="Tipo de incongruencia">
            @foreach($typeLabels as $key => $label)
                @php($count = $key === '' ? array_sum($counts) : $counts[$key])
                <li class="nav-item">
                    <a class="nav-link py-1 {{ $type === $key ? 'active' : '' }}" href="{{ route('human_resources.controls.index', array_filter(['type' => $key, 'q' => $search])) }}" @if($type === $key) aria-current="true" @endif>
                        {{ $label }} <span class="ms-1 {{ $count ? 'fw-bold' : 'opacity-50' }}">{{ $count }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
        <form method="GET" class="d-flex gap-2" role="search">
            @if($type !== '')<input type="hidden" name="type" value="{{ $type }}">@endif
            <input name="q" type="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Buscar persona" aria-label="Buscar persona">
            <button class="btn btn-soft-primary btn-sm" type="submit">Buscar</button>
        </form>
    </div>
    @if($selectable)
        <div class="card-body border-bottom py-2">
            <label class="form-check-label d-inline-flex align-items-center gap-2 text-muted fs-13">
                <input type="checkbox" class="form-check-input mt-0" data-select-all> Seleccionar a todas las personas sin asignación de esta página
            </label>
        </div>
    @endif
    <ul class="list-group list-group-flush">
        @forelse($rows as $row)
            @include('human_resources.controls._row')
        @empty
            <li class="list-group-item text-center text-muted py-5">
                <i class="ri-checkbox-circle-line fs-24 d-block mb-1 text-success"></i>
                {{ $search !== '' ? 'Nadie con ese nombre tiene casos abiertos.' : ($type === '' ? 'Al día: no hay incongruencias.' : 'Al día: no hay casos de este tipo.') }}
            </li>
        @endforelse
    </ul>
    @if($rows->hasPages())<div class="card-footer d-flex justify-content-end">{{ $rows->links('pagination::bootstrap-5') }}</div>@endif
</div>

@if($selectable)
    <x-human-resources.floating-selection-bar selector=".unassigned-selection">
        <form id="assign-many-form" method="POST" action="{{ route('human_resources.worker-assignments.assign-many') }}" class="d-flex flex-wrap gap-2 align-items-center justify-content-center" data-confirm-title="Asignar en grupo" data-confirm="Las personas seleccionadas quedarán asignadas a la Obra elegida." data-confirm-ok="Asignar">
            @csrf
            <select name="project_work_id" class="form-select form-select-sm w-auto" style="max-width: 18rem" aria-label="Obra destino" required>
                <option value="">Selecciona una Obra</option>
                @foreach($projectWorks as $projectWork)
                    <option value="{{ $projectWork->id }}">{{ $projectWork->project?->name }} / {{ $projectWork->name }}</option>
                @endforeach
            </select>
            <input name="start_date" type="date" value="{{ today()->toDateString() }}" class="form-control form-control-sm w-auto" aria-label="Fecha de inicio" required>
            <button type="submit" class="btn btn-primary btn-sm">Asignar a esta Obra</button>
        </form>
    </x-human-resources.floating-selection-bar>
@endif
@endsection
