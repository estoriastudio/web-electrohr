@extends('layouts.app')

@section('page_title', 'Configuración de nómina')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Inicio</a></li>
    <li class="breadcrumb-item active">Configuración de nómina</li>
@endsection

@section('content')
    @include('human_resources.partials.flash')

    <div class="row">
        <div class="col-xl-8">
            <div class="card mb-3">
                <div class="card-header d-flex justify-content-between align-items-center border-bottom">
                    <h4 class="card-title mb-0">Parámetros semanales</h4>
                </div>
                <div class="card-body">
                    <form action="{{ route('human_resources.payroll-settings.update') }}" method="POST">
                        @csrf
                        @method('PUT')

                        <div class="row g-3">
                            @foreach (['a' => 'A', 'b' => 'B', 'c' => 'C'] as $key => $label)
                                @php($field = "day_off_{$key}_pct")
                                <div class="col-md-4">
                                    <label for="{{ $field }}" class="form-label">Libranza {{ $label }} (%)</label>
                                    <input type="number" step="0.01" min="0" max="100"
                                           class="form-control @error($field) is-invalid @enderror"
                                           id="{{ $field }}" name="{{ $field }}"
                                           value="{{ old($field, $setting->$field) }}"
                                           placeholder="Por definir">
                                    @error($field)<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    <div class="form-text">Déjalo vacío si está por definir; en ese caso paga 100 %.</div>
                                </div>
                            @endforeach

                            <div class="col-md-4">
                                <label for="overtime_deadline_hour" class="form-label">Hora límite de horas extra</label>
                                <div class="input-group">
                                    <input type="number" step="1" min="0" max="23"
                                           class="form-control @error('overtime_deadline_hour') is-invalid @enderror"
                                           id="overtime_deadline_hour" name="overtime_deadline_hour"
                                           value="{{ old('overtime_deadline_hour', $setting->overtime_deadline_hour) }}" required>
                                    <span class="input-group-text">:00</span>
                                    @error('overtime_deadline_hour')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                                <div class="form-text">Hora del día siguiente (formato de 24 horas).</div>
                            </div>

                            <div class="col-md-4">
                                <label for="sunday_divisor" class="form-label">Divisor del domingo</label>
                                <input type="number" step="0.01" min="1"
                                       class="form-control @error('sunday_divisor') is-invalid @enderror"
                                       id="sunday_divisor" name="sunday_divisor"
                                       value="{{ old('sunday_divisor', $setting->sunday_divisor) }}" required>
                                @error('sunday_divisor')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                <div class="form-text">Sueldo semanal dividido entre este valor.</div>
                            </div>

                            <div class="col-md-4">
                                <label for="sunday_bonus" class="form-label">Bono del domingo</label>
                                <div class="input-group">
                                    <span class="input-group-text">$</span>
                                    <input type="number" step="0.01" min="0"
                                           class="form-control @error('sunday_bonus') is-invalid @enderror"
                                           id="sunday_bonus" name="sunday_bonus"
                                           value="{{ old('sunday_bonus', $setting->sunday_bonus) }}" required>
                                    @error('sunday_bonus')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                            </div>

                            <div class="col-md-6">
                                <label for="savings_payout_day" class="form-label">Fecha anual de devolución de caja de ahorro</label>
                                <input type="text" inputmode="numeric" maxlength="5" placeholder="12-15"
                                       class="form-control @error('savings_payout_day') is-invalid @enderror"
                                       id="savings_payout_day" name="savings_payout_day"
                                       value="{{ old('savings_payout_day', $setting->savings_payout_day) }}" required>
                                @error('savings_payout_day')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                <div class="form-text">Mes y día con formato MM-DD.</div>
                            </div>

                            <div class="col-12">
                                <label for="change_reason" class="form-label">Motivo del cambio</label>
                                <textarea class="form-control @error('change_reason') is-invalid @enderror"
                                          id="change_reason" name="change_reason" rows="2" maxlength="500"
                                          placeholder="Obligatorio cuando cambies algún parámetro">{{ old('change_reason') }}</textarea>
                                @error('change_reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                        </div>

                        <div class="d-flex justify-content-end mt-3">
                            <button type="submit" class="btn btn-primary">
                                <i class="ri-save-line me-1"></i> Guardar configuración
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-xl-4">
            <div class="card mb-3">
                <div class="card-header border-bottom">
                    <h4 class="card-title mb-0">Porcentajes de incentivo</h4>
                </div>
                <div class="card-body">
                    <p class="text-muted fs-13">Estos valores son de solo lectura y se administran en la configuración del sistema.</p>
                    <ul class="list-group list-group-flush">
                        @foreach ($incentiveRates as $letter => $rate)
                            <li class="list-group-item d-flex justify-content-between align-items-center px-0">
                                <span>Incentivo {{ $letter }}</span>
                                <span class="fw-semibold">{{ rtrim(rtrim(number_format($rate, 2), '0'), '.') }} %</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>

            <div class="card">
                <div class="card-header border-bottom">
                    <h4 class="card-title mb-0">Último cambio</h4>
                </div>
                <div class="card-body">
                    <p class="mb-1">{{ $setting->updatedBy?->name ?? 'Configuración inicial' }}</p>
                    @if ($setting->change_reason)
                        <p class="text-muted fs-13 mb-0">{{ $setting->change_reason }}</p>
                    @else
                        <p class="text-muted fs-13 mb-0">Valores iniciales del sistema.</p>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center border-bottom">
                    <h4 class="card-title mb-0">Historial de cambios</h4>
                    <span class="text-muted fs-13">{{ $changeHistory->count() }} cambios</span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table align-middle text-nowrap table-hover table-centered mb-0">
                            <thead class="bg-light-subtle">
                                <tr>
                                    <th>Fecha</th>
                                    <th>Usuario</th>
                                    <th>Antes, después y motivo</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($changeHistory as $change)
                                    <tr>
                                        <td>{{ $change->created_at->format('d/m/Y H:i') }}</td>
                                        <td>{{ $change->user?->name ?? 'Usuario eliminado' }}</td>
                                        <td class="text-wrap">{{ $change->data }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="3" class="text-center text-muted py-4">
                                            <i class="ri-inbox-line fs-24 d-block mb-1"></i>
                                            Aún no hay cambios registrados.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
