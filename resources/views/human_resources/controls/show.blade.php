@extends('layouts.app')

@section('page_title', 'Controles semanales')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Inicio</a></li>
    <li class="breadcrumb-item"><a href="{{ route('human_resources.controls.index') }}">Incongruencias</a></li>
    <li class="breadcrumb-item active">Controles semanales</li>
@endsection

@section('content')
@include('human_resources.partials.flash')

<div class="page-title-box">
    <h4 class="mb-0 fw-semibold">Controles semanales</h4>
    <p class="text-muted mb-0">Revisa patrones del periodo y una muestra de incidencias para verificar en campo.</p>
</div>

<div class="alert alert-info">{{ $dailySummary }}</div>
@if($weeklyNotice)
    <div class="alert alert-warning">{{ $weeklyNotice }}</div>
@endif

<div class="card">
    <div class="card-body">
        <form method="GET" action="{{ route('human_resources.controls.weekly') }}" class="row g-2 align-items-end">
            <div class="col-md-6">
                <label for="period" class="form-label">Periodo de nómina</label>
                <select id="period" name="period" class="form-select" required>
                    @foreach($periods as $payrollPeriod)
                        <option value="{{ $payrollPeriod->start_date->toDateString() }}" @selected($period?->id === $payrollPeriod->id)>
                            {{ $payrollPeriod->start_date->format('d/m/Y') }} – {{ $payrollPeriod->end_date->format('d/m/Y') }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2 d-grid"><button class="btn btn-primary" type="submit">Consultar</button></div>
        </form>
    </div>
</div>

@if(! $period)
    <div class="alert alert-info">No hay periodos de nómina disponibles.</div>
@else
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center border-bottom">
            <div>
                <h4 class="card-title mb-0">Alertas del periodo</h4>
                <span class="text-muted fs-12">{{ $period->start_date->format('d/m/Y') }} al {{ $period->end_date->format('d/m/Y') }} · {{ $alerts->count() }} alerta(s)</span>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table align-middle table-hover table-centered mb-0">
                    <thead class="bg-light-subtle"><tr><th>Alerta</th><th>Detalle</th><th>Revisión</th></tr></thead>
                    <tbody>
                        @forelse($alerts as $alert)
                            @php($review = $reviews->get($alert['key']))
                            <tr>
                                <td><span class="fw-medium">{{ $alert['title'] }}</span><div class="text-muted fs-12">{{ $alert['subject'] }}</div></td>
                                <td>{{ $alert['detail'] }}</td>
                                <td>
                                    @if($review)
                                        <span class="badge bg-success-subtle text-success py-1 px-2 fs-12">Revisada</span>
                                        <div class="fs-12 mt-1">{{ $review->note }}</div>
                                        <div class="text-muted fs-12">{{ $review->reviewedBy?->name }} · {{ $review->reviewed_at->format('d/m/Y H:i') }}</div>
                                    @else
                                        <form method="POST" action="{{ route('human_resources.controls.reviews.store') }}" class="min-w-250">
                                            @csrf
                                            <input type="hidden" name="period_start" value="{{ $period->start_date->toDateString() }}">
                                            <input type="hidden" name="alert_key" value="{{ $alert['key'] }}">
                                            <label class="form-label form-label-sm" for="review-note-{{ $loop->index }}">Nota</label>
                                            <textarea id="review-note-{{ $loop->index }}" name="note" rows="2" maxlength="500" required class="form-control form-control-sm @error('note') is-invalid @enderror">{{ old('note') }}</textarea>
                                            @error('note')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                            <button class="btn btn-outline-primary btn-sm mt-2" type="submit">Marcar como revisada</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="text-center text-muted py-4">No se detectaron alertas en este periodo.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2 border-bottom">
            <div>
                <h4 class="card-title mb-0">Muestra de auditoría en campo</h4>
                <span class="text-muted fs-12">Hasta 8 trabajador-día del periodo, seleccionados de forma determinista.</span>
            </div>
            @if(! $sampleGenerated)
                <form method="POST" action="{{ route('human_resources.controls.sample.store') }}">
                    @csrf
                    <input type="hidden" name="period_start" value="{{ $period->start_date->toDateString() }}">
                    <button class="btn btn-primary" type="submit">Generar muestra</button>
                </form>
            @endif
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table align-middle table-hover table-centered mb-0">
                    <thead class="bg-light-subtle"><tr><th>Fecha</th><th>Persona</th><th>Obra</th><th>Incidencia</th><th>Resultado de campo</th></tr></thead>
                    <tbody>
                        @forelse($sampleItems as $item)
                            @php($attendance = $item->workerAttendance)
                            <tr>
                                <td>{{ $attendance->date->format('d/m/Y') }}</td>
                                <td>{{ $attendance->worker?->first_name }} {{ $attendance->worker?->last_name }}</td>
                                <td>{{ $attendance->projectWork?->name }}</td>
                                <td>{{ \App\Models\WorkerAttendance::INCIDENTS[$attendance->incident]['label'] ?? $attendance->incident }}</td>
                                <td>
                                    <form method="POST" action="{{ route('human_resources.controls.sample.update', $item) }}" class="row g-2 align-items-end">
                                        @csrf
                                        @method('PATCH')
                                        <div class="col-md-4">
                                            <label class="form-label form-label-sm" for="result-{{ $item->id }}">Resultado</label>
                                            <select id="result-{{ $item->id }}" name="result" class="form-select form-select-sm @error('result') is-invalid @enderror" required>
                                                <option value="">Selecciona</option>
                                                <option value="ok" @selected($item->result === 'ok')>Coincide</option>
                                                <option value="mismatch" @selected($item->result === 'mismatch')>Discrepancia</option>
                                            </select>
                                        </div>
                                        <div class="col-md-5">
                                            <label class="form-label form-label-sm" for="note-{{ $item->id }}">Nota</label>
                                            <input id="note-{{ $item->id }}" name="note" value="{{ $item->note }}" maxlength="500" class="form-control form-control-sm @error('note') is-invalid @enderror">
                                        </div>
                                        <div class="col-md-3 d-grid"><button class="btn btn-outline-primary btn-sm" type="submit">Guardar</button></div>
                                    </form>
                                    @error('result')<div class="text-danger fs-12 mt-1">{{ $message }}</div>@enderror
                                    @error('note')<div class="text-danger fs-12 mt-1">{{ $message }}</div>@enderror
                                    @if($item->checkedBy)
                                        <div class="text-muted fs-12 mt-1">Verificó {{ $item->checkedBy->name }} · {{ $item->checked_at?->format('d/m/Y H:i') }}</div>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted py-4">{{ $sampleGenerated ? 'La muestra no tiene registros.' : 'Aún no se ha generado una muestra para este periodo.' }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endif
@endsection
