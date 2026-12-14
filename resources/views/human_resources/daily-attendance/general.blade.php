@extends('layouts.app')

@section('page_title', 'Captura general de RH')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Inicio</a></li>
    <li class="breadcrumb-item">Recursos Humanos</li>
    <li class="breadcrumb-item"><a href="{{ route('human_resources.daily-attendance.index') }}">Asistencias</a></li>
    <li class="breadcrumb-item active">Captura general</li>
@endsection

@section('content')
    @include('human_resources.partials.flash', ['listen_for_livewire' => true])
    @include('human_resources.daily-attendance._tabs', ['active' => 'general'])
    <livewire:human-resources.general-attendance :filters="$filters" />
@endsection