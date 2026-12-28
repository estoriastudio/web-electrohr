@extends('layouts.app')

@section('page_title', 'Controles semanales')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Inicio</a></li>
    <li class="breadcrumb-item"><a href="{{ route('human_resources.controls.index') }}">Incongruencias</a></li>
    <li class="breadcrumb-item active">Controles semanales</li>
@endsection

@section('content')
@include('human_resources.partials.flash')

@if($weeklyNotice)
    <div class="alert alert-warning">{{ $weeklyNotice }}</div>
@endif

@include('human_resources.controls._tabs', ['active' => 'weekly'])

@if(! $period)
    <div class="alert alert-info">No hay periodos de nómina disponibles.</div>
@else
    <form method="GET" action="{{ route('human_resources.controls.weekly') }}" class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <label for="period" class="form-label mb-0">Periodo de nómina</label>
        <select id="period" name="period" class="form-select form-select-sm w-auto" onchange="this.form.requestSubmit()">
            @foreach($periods as $payrollPeriod)
                <option value="{{ $payrollPeriod->start_date->toDateString() }}" @selected($period->id === $payrollPeriod->id)>
                    {{ $payrollPeriod->start_date->format('d/m/Y') }} – {{ $payrollPeriod->end_date->format('d/m/Y') }}
                </option>
            @endforeach
        </select>
        <noscript><button class="btn btn-soft-primary btn-sm" type="submit">Consultar</button></noscript>
    </form>

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center border-bottom">
            <h4 class="card-title mb-0">Alertas del periodo</h4>
            <span class="text-muted fs-13">{{ $alerts->count() }} alerta(s)</span>
        </div>
        <ul class="list-group list-group-flush">
            @forelse($alerts as $alert)
                @php($review = $reviews->get($alert['key']))
                @php($reopen = old('alert_key') === $alert['key'])
                <li class="list-group-item">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div>
                            <span class="fw-medium text-dark">{{ $alert['title'] }}</span> · {{ $alert['subject'] }}
                            <div class="text-muted fs-12">{{ $alert['detail'] }}</div>
                        </div>
                        @if($review)
                            <span class="badge bg-success-subtle text-success py-1 px-2 fs-12"><i class="ri-check-line me-1"></i>Revisada</span>
                        @else
                            @can('hr_controls.update')
                                <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="collapse" data-bs-target="#alert-{{ $loop->index }}" aria-expanded="{{ $reopen ? 'true' : 'false' }}">Revisar…</button>
                            @endcan
                        @endif
                    </div>
                    @if($review)
                        <div class="fs-12 text-muted mt-1">“{{ $review->note }}” · {{ $review->reviewedBy?->name }} · {{ $review->reviewed_at->format('d/m/Y H:i') }}</div>
                    @else
                        @can('hr_controls.update')
                            <div class="collapse {{ $reopen ? 'show' : '' }}" id="alert-{{ $loop->index }}">
                                <form method="POST" action="{{ route('human_resources.controls.reviews.store') }}" class="pt-2">
                                    @csrf
                                    <input type="hidden" name="period_start" value="{{ $period->start_date->toDateString() }}">
                                    <input type="hidden" name="alert_key" value="{{ $alert['key'] }}">
                                    <label class="form-label fs-12" for="review-note-{{ $loop->index }}">Qué encontraste</label>
                                    <textarea id="review-note-{{ $loop->index }}" name="note" rows="2" maxlength="500" required class="form-control form-control-sm">{{ $reopen ? old('note') : '' }}</textarea>
                                    <button class="btn btn-primary btn-sm mt-2" type="submit">Marcar como revisada</button>
                                </form>
                            </div>
                        @endcan
                    @endif
                </li>
            @empty
                <li class="list-group-item text-center text-muted py-4">No se detectaron alertas en este periodo.</li>
            @endforelse
        </ul>
    </div>

    @php($verified = $sampleItems->whereNotNull('result')->count())
    <div class="card">
        <div class="card-header border-bottom">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <h4 class="card-title mb-0">Muestra de auditoría en campo</h4>
                    <span class="text-muted fs-12">Hasta 8 trabajador-día del periodo, seleccionados de forma determinista.</span>
                </div>
                @if($sampleGenerated)
                    <span class="text-muted fs-13">{{ $verified }} de {{ $sampleItems->count() }} verificados</span>
                @else
                    @can('hr_controls.update')
                        <form method="POST" action="{{ route('human_resources.controls.sample.store') }}">
                            @csrf
                            <input type="hidden" name="period_start" value="{{ $period->start_date->toDateString() }}">
                            <button class="btn btn-primary btn-sm" type="submit">Generar muestra</button>
                        </form>
                    @endcan
                @endif
            </div>
            @if($sampleGenerated)
                <div class="progress progress-sm mt-2" role="progressbar" aria-label="Avance de la verificación" aria-valuenow="{{ $verified }}" aria-valuemin="0" aria-valuemax="{{ $sampleItems->count() }}">
                    <div class="progress-bar bg-success" style="width: {{ $verified / $sampleItems->count() * 100 }}%"></div>
                </div>
            @endif
        </div>
        <ul class="list-group list-group-flush">
            @forelse($sampleItems as $item)
                @php($attendance = $item->workerAttendance)
                @php($person = trim($attendance->worker?->first_name.' '.$attendance->worker?->last_name))
                <li class="list-group-item">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div>
                            <span class="fw-medium text-dark">{{ $person }}</span>
                            <div class="text-muted fs-12">{{ $attendance->date->format('d/m/Y') }} · {{ $attendance->projectWork?->name }} · {{ \App\Models\WorkerAttendance::INCIDENTS[$attendance->incident]['label'] ?? $attendance->incident }}</div>
                        </div>
                        @can('hr_controls.update')
                            <div class="d-flex gap-1" role="group" aria-label="Resultado de campo de {{ $person }}">
                                <form method="POST" action="{{ route('human_resources.controls.sample.update', $item) }}">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="result" value="ok">
                                    <button type="submit" class="btn btn-sm {{ $item->result === 'ok' ? 'btn-success' : 'btn-outline-success' }}" aria-pressed="{{ $item->result === 'ok' ? 'true' : 'false' }}">Coincide</button>
                                </form>
                                <button type="button" class="btn btn-sm {{ $item->result === 'mismatch' ? 'btn-danger' : 'btn-outline-danger' }}" data-bs-toggle="collapse" data-bs-target="#mismatch-{{ $item->id }}" aria-expanded="false">Discrepancia…</button>
                            </div>
                        @endcan
                    </div>
                    @if($item->result === 'mismatch' && $item->note)
                        <div class="fs-12 text-danger mt-1">“{{ $item->note }}”</div>
                    @endif
                    @if($item->checkedBy)
                        <div class="text-muted fs-12">Verificó {{ $item->checkedBy->name }} · {{ $item->checked_at?->format('d/m/Y H:i') }}</div>
                    @endif
                    @can('hr_controls.update')
                        <div class="collapse" id="mismatch-{{ $item->id }}">
                            <form method="POST" action="{{ route('human_resources.controls.sample.update', $item) }}" class="pt-2">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="result" value="mismatch">
                                <div class="input-group input-group-sm">
                                    <input name="note" value="{{ $item->note }}" maxlength="500" required class="form-control" placeholder="Qué no coincide (obligatorio)" aria-label="Nota de la discrepancia">
                                    <button type="submit" class="btn btn-primary">Guardar discrepancia</button>
                                </div>
                            </form>
                        </div>
                    @endcan
                </li>
            @empty
                <li class="list-group-item text-center text-muted py-4">{{ $sampleGenerated ? 'La muestra no tiene registros.' : 'Aún no se ha generado una muestra para este periodo.' }}</li>
            @endforelse
        </ul>
    </div>
@endif
@endsection
