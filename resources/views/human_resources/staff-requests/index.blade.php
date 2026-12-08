@extends('layouts.app')

@section('page_title', 'Solicitud de personal')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Inicio</a></li>
    <li class="breadcrumb-item"><a href="{{ route('human_resources.workers.index') }}">Recursos Humanos</a></li>
    <li class="breadcrumb-item active">Solicitud de personal</li>
@endsection

@section('content')
    @include('human_resources.partials.flash')
    <livewire:human-resources.staff-request-workspace />
@endsection
