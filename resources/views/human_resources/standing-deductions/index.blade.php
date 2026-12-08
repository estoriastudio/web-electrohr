@extends('layouts.app')

@section('page_title', 'Caja de ahorro')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('human_resources.worker-loans.index') }}">Préstamos y caja de ahorro</a></li>
    <li class="breadcrumb-item active">Caja de ahorro</li>
@endsection

@section('content')
    @include('human_resources.partials.flash')
    @include('human_resources.payout-methods._tabs')
    <div class="card">
        <div class="card-header border-bottom"><h4 class="card-title mb-0">Caja de ahorro por trabajador</h4></div>
        <div class="card-body border-bottom">
            <form method="GET" action="{{ route('human_resources.standing-deductions.index') }}" class="row g-2 align-items-end">
                <div class="col-md-4">
                    <label for="deduction-name" class="form-label">Nombre</label>
                    <input class="form-control" id="deduction-name" name="name" maxlength="255" value="{{ $filters['name'] ?? '' }}">
                </div>
                <div class="col-md-4">
                    <label for="deduction-type" class="form-label">Tipo de descuento vigente</label>
                    <select class="form-select" id="deduction-type" name="type">
                        <option value="">Todos</option>
                        @foreach(\App\Models\StandingDeduction::LABELS as $type => $label)
                            <option value="{{ $type }}" @selected(($filters['type'] ?? '') === $type)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4 d-flex gap-2">
                    <button type="submit" class="btn btn-primary">Filtrar</button>
                    <a class="btn btn-light" href="{{ route('human_resources.standing-deductions.index') }}">Limpiar</a>
                </div>
            </form>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table align-middle text-nowrap table-hover table-centered mb-0">
                    <thead class="bg-light-subtle"><tr><th>Trabajador</th><th>Aportación semanal</th><th>Acumulado</th><th>Próxima devolución anual</th><th class="text-end">Acciones</th></tr></thead>
                    <tbody>
                        @forelse($workers as $worker)
                            <tr>
                                <td>{{ $worker->fullName() }}</td>
                                <td>${{ number_format((float) ($worker->standingDeductions->firstWhere('type', 'savings')?->weekly_amount ?? 0), 2) }}</td>
                                <td>${{ number_format($worker->savings_in - $worker->savings_out, 2) }}</td>
                                <td>{{ $next_payout->format('d/m/Y') }}</td>
                                <td class="text-end">
                                    <a class="btn btn-light btn-sm" href="{{ route('human_resources.standing-deductions.index', array_merge(request()->only('name', 'type', 'page'), ['history' => $worker->id])) }}#savings-history">Movimientos</a>
                                    @can('hr_loans.update')
                                        <button class="btn btn-soft-primary btn-sm" type="button" data-bs-toggle="modal" data-bs-target="#editStandingDeductions{{ $worker->id }}">Editar descuentos fijos</button>
                                        @unless($worker->has_opening)
                                            <button class="btn btn-soft-primary btn-sm" type="button" data-bs-toggle="modal" data-bs-target="#openSavings{{ $worker->id }}">Saldo inicial</button>
                                        @endunless
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-muted text-center py-4">No hay trabajadores que coincidan con los filtros.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <div class="card-footer border-top">{{ $workers->links() }}</div>
    </div>

    @if($history_worker)
        @include('human_resources.standing-deductions._history')
    @endif

    @can('hr_loans.update')
        @foreach($workers as $worker)
            @include('human_resources.standing-deductions._edit-modal', ['deduction_worker' => $worker, 'deductions' => $worker->standingDeductions->keyBy('type')])
            @php
                $opening_id = 'openSavings' . $worker->id;
                $opening_submitted = old('deduction_form') === $opening_id;
            @endphp
            @if(! $worker->has_opening || $opening_submitted)
                <div class="modal fade" id="{{ $opening_id }}" tabindex="-1" aria-labelledby="{{ $opening_id }}Title" aria-hidden="true">
                    <div class="modal-dialog modal-lg modal-dialog-centered">
                        <form class="modal-content" method="POST" action="{{ route('human_resources.standing-deductions.opening.store', $worker) }}">
                            @csrf
                            <input type="hidden" name="deduction_form" value="{{ $opening_id }}">
                            <div class="modal-header">
                                <h5 class="modal-title" id="{{ $opening_id }}Title">Saldo inicial · {{ $worker->fullName() }}</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                            </div>
                            <div class="modal-body">
                                <p class="text-muted">Este saldo se registra una sola vez por persona y no se puede editar.</p>
                                <label class="form-label" for="{{ $opening_id }}-amount">Monto</label>
                                <input class="form-control {{ $opening_submitted && $errors->has('opening_amount') ? 'is-invalid' : '' }}"
                                       id="{{ $opening_id }}-amount" type="number" min="0.01" max="99999999.99" step="0.01"
                                       name="opening_amount" required value="{{ $opening_submitted ? old('opening_amount') : '' }}">
                                @if($opening_submitted) @error('opening_amount')<div class="invalid-feedback">{{ $message }}</div>@enderror @endif
                                <label class="form-label mt-3" for="{{ $opening_id }}-reason">Motivo</label>
                                <textarea class="form-control {{ $opening_submitted && $errors->has('opening_reason') ? 'is-invalid' : '' }}"
                                          id="{{ $opening_id }}-reason" name="opening_reason" rows="2" maxlength="500" required>{{ $opening_submitted ? old('opening_reason') : '' }}</textarea>
                                @if($opening_submitted) @error('opening_reason')<div class="invalid-feedback">{{ $message }}</div>@enderror @endif
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cerrar</button>
                                <button type="submit" class="btn btn-primary" @disabled($worker->has_opening)>Registrar saldo</button>
                            </div>
                        </form>
                    </div>
                </div>
            @endif
            @if($opening_submitted && $errors->any())
                @push('scripts')
                    <script>
                        document.addEventListener('DOMContentLoaded', () => {
                            bootstrap.Modal.getOrCreateInstance(document.getElementById(@js($opening_id))).show();
                        });
                    </script>
                @endpush
            @endif
        @endforeach
    @endcan
@endsection