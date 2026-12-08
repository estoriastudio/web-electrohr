@extends('layouts.app')

@section('page_title', 'Verificación de integridad de nómina')

@section('breadcrumbs')
    <li class="breadcrumb-item active">Integridad</li>
@endsection

@section('content')
    @include('human_resources.partials.flash')

    <div class="card">
        <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-3">
            <p class="mb-0 text-muted">Verifica el historial completo de nómina sin modificar registros.</p>
            <form method="GET" action="{{ route('human_resources.payroll.integrity') }}">
                <button type="submit" name="verify" value="1" class="btn btn-primary">
                    <i class="ri-shield-check-line me-1" aria-hidden="true"></i> Verificar ahora
                </button>
            </form>
        </div>
    </div>

    @if($checks !== null)
        <div class="row">
            @foreach($checks as $label => $check)
                <div class="col-lg-6">
                    <div class="card">
                        <div class="card-header d-flex justify-content-between align-items-center border-bottom">
                            <h4 class="card-title mb-0">{{ $label }}</h4>
                            @if($check['issues'] === [])
                                <span class="badge bg-success-subtle text-success py-1 px-2 fs-12">Correcto</span>
                            @else
                                <span class="badge bg-danger-subtle text-danger py-1 px-2 fs-12">Con diferencias</span>
                            @endif
                        </div>
                        <div class="card-body">
                            @if($check['issues'] === [])
                                <p class="mb-0">{{ $check['summary'] }}</p>
                            @else
                                <ul class="mb-0">
                                    @foreach($check['issues'] as $issue)
                                        <li>{{ $issue }}</li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
@endsection
