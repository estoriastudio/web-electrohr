@extends('layouts.app')

@section('page_title', 'Costos de mano de obra')

@section('breadcrumbs')
    <li class="breadcrumb-item active">Costos</li>
@endsection

@section('content')
    @include('human_resources.partials.flash')
    <livewire:human-resources.payroll-labor-cost-table />
@endsection
