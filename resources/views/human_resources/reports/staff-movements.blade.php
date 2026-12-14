@extends('layouts.app')

@section('page_title', 'Altas y bajas')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Inicio</a></li>
    <li class="breadcrumb-item active">Altas y bajas</li>
@endsection

@section('content')
    @include('human_resources.partials.flash')

    <div class="page-title-box">
        <h4 class="mb-0 fw-semibold">Altas y bajas</h4>
        <p class="text-muted mb-0">Reporte de movimientos de personal. No incluye montos.</p>
    </div>

    <livewire:human-resources.staff-movements-report />
@endsection
