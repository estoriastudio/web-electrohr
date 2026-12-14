@extends('layouts.app')

@section('page_title', 'Asistencias')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Inicio</a></li>
    <li class="breadcrumb-item">Recursos Humanos</li>
    <li class="breadcrumb-item active">Asistencias</li>
@endsection

@section('content')
    @include('human_resources.partials.flash', ['listen_for_livewire' => true])
    @if(auth()->user()->hasFullAccessScope('hr_attendances', 'update'))
        @include('human_resources.daily-attendance._tabs', ['active' => 'work'])
    @endif
    <livewire:human-resources.daily-attendance-table />
    @can('hr_overtime.create')
        @cannot('hr_overtime.authorize')
            @include('human_resources.late-overtime-requests._create-modal')
        @endcannot
    @endcan
@endsection
