@extends('layouts.app')

@section('page_title', 'Nómina por persona')

@section('breadcrumbs')
    <li class="breadcrumb-item active">Por persona</li>
@endsection

@section('content')
    @include('human_resources.partials.flash')
    <livewire:human-resources.payroll-people-report :default-period-id="$period_id" />
@endsection
