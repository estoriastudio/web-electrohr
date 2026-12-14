@php($workerVacation = $workerVacation ?? null)
<div class="row g-3">
    <div class="col-md-6">
        <label class="form-label" for="worker_id">Trabajador</label>
        <select id="worker_id" name="worker_id" class="form-select @error('worker_id') is-invalid @enderror" required>
            @foreach($workers as $worker)
                <option value="{{ $worker->id }}" @selected((string) old('worker_id', $workerVacation?->worker_id) === (string) $worker->id)>
                    {{ $worker->last_name }}, {{ $worker->first_name }}
                </option>
            @endforeach
        </select>
        @error('worker_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-6">
        <label class="form-label" for="request_date">Fecha de solicitud</label>
        <input id="request_date" name="request_date" type="date" class="form-control @error('request_date') is-invalid @enderror"
               value="{{ old('request_date', $workerVacation?->request_date?->format('Y-m-d') ?? today()->toDateString()) }}" required>
        @error('request_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-6">
        <label class="form-label" for="start_date">Inicio</label>
        <input id="start_date" name="start_date" type="date" min="{{ today()->toDateString() }}"
               class="form-control @error('start_date') is-invalid @enderror"
               value="{{ old('start_date', $workerVacation?->start_date?->format('Y-m-d')) }}" required>
        @error('start_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-6">
        <label class="form-label" for="end_date">Fin</label>
        <input id="end_date" name="end_date" type="date" min="{{ old('start_date', today()->toDateString()) }}"
               class="form-control @error('end_date') is-invalid @enderror"
               value="{{ old('end_date', $workerVacation?->end_date?->format('Y-m-d')) }}" required>
        @error('end_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    @if($workerVacation)
        <input type="hidden" name="status" value="requested">
        <div class="col-12">
            <label class="form-label" for="notes">Notas</label>
            <textarea id="notes" name="notes" class="form-control @error('notes') is-invalid @enderror" maxlength="1000" rows="3">{{ old('notes', $workerVacation->notes) }}</textarea>
            @error('notes')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="col-12">
            <p class="mb-1"><strong>Solicitó:</strong> {{ $workerVacation->requestedBy?->name ?: 'Sin registro' }}</p>
            <p class="mb-1"><strong>Resolución:</strong> {{ $workerVacation->resolution ?: 'Pendiente' }}</p>
            <p class="mb-0"><strong>Resolvió:</strong> {{ $workerVacation->resolvedBy?->name ?: '—' }} · {{ $workerVacation->resolved_at?->format('d/m/Y H:i') ?: '—' }}</p>
        </div>
    @else
        <div class="col-12">
            <label class="form-label" for="notes">Notas</label>
            <textarea id="notes" name="notes" class="form-control @error('notes') is-invalid @enderror" maxlength="1000" rows="3">{{ old('notes') }}</textarea>
            @error('notes')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
    @endif
</div>
