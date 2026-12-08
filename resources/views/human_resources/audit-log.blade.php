@extends('layouts.app')

@section('page_title', 'Bitácora de RH')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Inicio</a></li>
    <li class="breadcrumb-item active">Bitácora de RH</li>
@endsection

@section('content')
    @include('human_resources.partials.flash')

    <div class="page-title-box">
        <h4 class="mb-0 fw-semibold">Bitácora de RH</h4>
        <p class="text-muted mb-0">Consulta de acciones de Recursos Humanos según tu perfil.</p>
    </div>

    <livewire:human-resources.audit-log-table />
@endsection
