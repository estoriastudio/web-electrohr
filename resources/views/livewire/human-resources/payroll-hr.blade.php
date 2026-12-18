<div>
    @if($project->status === 'reviewed')
        <div class="alert alert-info" role="status">
            {{ $project->project->name }} ({{ $project->payrollPeriod->start_date->format('d/m') }}–{{ $project->payrollPeriod->end_date->format('d/m') }}):
            incidencias revisadas, falta poner montos y cerrar.
        </div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger" role="alert">
            <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    @if($review_changes !== [])
        <div class="alert alert-warning" role="status">
            <strong>Cambios después de la revisión</strong>
            <ul class="mb-0 mt-2">
                @foreach($review_changes as $change)
                    <li>{{ $change['name'] }} · {{ \Carbon\Carbon::parse($change['date'])->format('d/m') }}:
                        {{ $change['change'] }}@if($change['by']) · {{ $change['by'] }}@endif
                        @if($change['reason']) · Motivo: {{ $change['reason'] }}@endif
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="card">
        <div class="card-body">
            <div class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label class="form-label" for="payroll-hr-site">Obra</label>
                    <select id="payroll-hr-site" class="form-select" wire:model.live="site_id">
                        <option value="">Todas las obras</option>
                        @foreach($sites as $site)
                            <option value="{{ $site->id }}">{{ $site->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="payroll-hr-group">Cuadrilla</label>
                    <select id="payroll-hr-group" class="form-select" wire:model.live="worker_group_id">
                        <option value="">Todas las cuadrillas</option>
                        @foreach($groups as $group)
                            <option value="{{ $group['id'] }}">{{ $group['name'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="payroll-hr-search">Buscar trabajador</label>
                    <input id="payroll-hr-search" class="form-control" type="search" wire:model.live.debounce.300ms="q">
                </div>
                <div class="col-md-3">
                    <div class="dropdown">
                        <button class="btn btn-light dropdown-toggle" type="button" data-bs-toggle="dropdown">
                            Columnas visibles
                        </button>
                        <div class="dropdown-menu dropdown-menu-end p-3 overflow-auto">
                            @foreach($columns as $key => $label)
                                <div class="form-check">
                                    <input id="payroll-column-{{ $key }}" class="form-check-input" type="checkbox"
                                        value="{{ $key }}" wire:model.live="hidden_columns">
                                    <label class="form-check-label" for="payroll-column-{{ $key }}">{{ $label }}</label>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @if($blocked && $project->status !== 'closed')
        <div class="alert alert-warning" role="status">{{ $blocked }}</div>
    @endif
    @if($project->status === 'closed')
        <div class="alert alert-info" role="status">
            Nómina cerrada · Total congelado: ${{ number_format((float) $project->frozen_total, 2) }}
            @if(!$can_reopen && in_array($project->payrollPeriod->status, ['authorized', 'paid'], true))
                · No se puede reabrir porque el periodo está autorizado o pagado.
            @endif
        </div>
    @endif

    @if($can_manage && $project->status === 'reviewed')
        <div class="d-flex flex-wrap gap-2 mb-3">
            <form method="POST" action="{{ route('human_resources.payroll-projects.close', $project) }}"
                onsubmit="return confirm('¿Cerrar y congelar la nómina de este Proyecto?')">
                @csrf
                <button class="btn btn-primary" type="submit" @disabled(!$can_close)>
                    <i class="ri-lock-line me-1"></i> Cerrar Proyecto
                </button>
            </form>
            @if(!$can_close && $blocked)
                <span class="align-self-center text-muted">{{ $blocked }}</span>
            @endif
            <button class="btn btn-light" type="button" data-bs-toggle="modal" data-bs-target="#payrollBackModal">
                Regresar al Revisor
            </button>
        </div>
    @elseif($can_reopen)
        <button class="btn btn-warning mb-3" type="button" data-bs-toggle="modal" data-bs-target="#payrollReopenModal">
            <i class="ri-lock-unlock-line me-1"></i> Reabrir Proyecto
        </button>
    @endif

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center border-bottom">
            <div>
                <h4 class="card-title mb-0">Nómina de RH jefe · {{ $project->project->name }}</h4>
                <span class="text-muted fs-13">{{ $project->payrollPeriod->start_date->format('d/m/Y') }}–{{ $project->payrollPeriod->end_date->format('d/m/Y') }}</span>
            </div>
            <span class="badge bg-{{ $project->status === 'closed' ? 'success' : ($project->status === 'reviewed' ? 'primary' : 'warning') }}-subtle text-{{ $project->status === 'closed' ? 'success' : ($project->status === 'reviewed' ? 'primary' : 'warning') }} py-1 px-2 fs-12">
                {{ \App\Models\PayrollProject::STATUS_LABELS[$project->status] ?? $project->status }}
            </span>
        </div>
        <div class="card-body p-0">
            @if($project->status === 'open')
                <div class="p-4 text-center text-muted">El Revisor aún no termina la revisión de este Proyecto.</div>
            @elseif($rows->isEmpty())
                <div class="p-4 text-center text-muted">No hay trabajadores para los filtros seleccionados.</div>
            @else
                @php
                    $payroll_settings = \App\Models\PayrollSetting::current();
                    $sunday_rule = 'sueldo semanal ÷ '.rtrim(rtrim(number_format((float) $payroll_settings->sunday_divisor, 2), '0'), '.')
                        .' + $'.number_format((float) $payroll_settings->sunday_bonus, 2);
                @endphp
                <div class="px-3 py-2 border-bottom text-muted fs-12">
                    <i class="ri-information-line me-1"></i>Día normal = sueldo semanal ÷ 7. Domingo con Asistencia = {{ $sunday_rule }} (prima dominical).
                    Libranza A, B y C pagan su % de Configuración de nómina. Incapacidad y Falta no se pagan.
                </div>
                <div class="hr-grid">
                    <table class="table align-middle text-nowrap table-centered mb-0">
                        <thead>
                            <tr>
                                <th class="hr-sticky-col">Trabajador</th>
                                @if(!$this->columnHidden('salary'))<th>Sueldo</th>@endif
                                @foreach($dates as $date)
                                    @if(!$this->columnHidden('day-'.$date))
                                        <th title="{{ config('payroll.holidays')[$date] ?? '' }}">
                                            {{ \Carbon\Carbon::parse($date)->translatedFormat('D d/m') }}
                                            @if(isset(config('payroll.holidays')[$date])) ★ @endif
                                            @if(\Carbon\Carbon::parse($date)->isSunday() && in_array($date, $schedule['pay_dates'], true))<small class="d-block text-muted" title="Domingo con Asistencia = {{ $sunday_rule }}">prima dominical</small>@endif
                                            @if(in_array($date, $schedule['carried_dates'], true))<small class="d-block text-muted">sem. ant.</small>@endif
                                            @if(in_array($date, $schedule['deferred_dates'], true))<small class="d-block text-muted">se paga la semana siguiente</small>@endif
                                        </th>
                                    @endif
                                @endforeach
                                @if(!$this->columnHidden('days_paid'))<th>Días pagados</th>@endif
                                @if(!$this->columnHidden('days_total'))<th>Importe días</th>@endif
                                @if(!$this->columnHidden('overtime'))<th>HE aprobadas</th>@endif
                                @if(!$this->columnHidden('overtime_rate'))<th>Valor HE</th>@endif
                                @if(!$this->columnHidden('overtime_amount'))<th>Importe HE</th>@endif
                                @if(!$this->columnHidden('incentive'))<th>Incentivo</th>@endif
                                @if(!$this->columnHidden('incentive_amount'))<th>Importe incentivo</th>@endif
                                @if(!$this->columnHidden('reimbursement'))<th>Reembolso / extra</th>@endif
                                @if(!$this->columnHidden('reimbursement_concept'))<th>Descripción</th>@endif
                                @if(!$this->columnHidden('material'))<th>Desc. material</th>@endif
                                @if(!$this->columnHidden('loan'))<th>Desc. préstamo</th>@endif
                                @if(!$this->columnHidden('alimony'))<th>Desc. pensión</th>@endif
                                @if(!$this->columnHidden('infonavit'))<th>Desc. Infonavit</th>@endif
                                @if(!$this->columnHidden('savings'))<th>Caja de ahorro</th>@endif
                                @if(!$this->columnHidden('other'))<th>Otros desc.</th>@endif
                                @if(!$this->columnHidden('other_concept'))<th>Concepto</th>@endif
                                @if(!$this->columnHidden('adjustments'))<th>Ajustes</th>@endif
                                @if(!$this->columnHidden('proposed_amount'))<th>Salario propuesto</th>@endif
                                @if(!$this->columnHidden('final_amount'))<th>Salario final</th>@endif
                                @if(!$this->columnHidden('final_reason'))<th>Motivo salario final</th>@endif
                                @if(!$this->columnHidden('difference'))<th>Diferencia</th>@endif
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($paginator as $row)
                                <tr wire:key="payroll-hr-{{ $row['worker_id'] }}">
                                    <td class="hr-sticky-col">
                                        <div class="fw-medium">{{ $row['name'] }}</div>
                                        @if($row['worker_group'])
                                            <span class="text-muted fs-12">{{ $row['worker_group'] }}</span>
                                        @endif
                                        @if(!$row['principal'])
                                            <span class="badge bg-secondary-subtle text-secondary fs-12">Otro Proyecto principal</span>
                                        @endif
                                        @if($row['proposal_changed'])
                                            <div class="text-warning fs-12">El propuesto cambió: revisa el salario final</div>
                                        @endif
                                        @foreach($row['incomplete'] as $reason)
                                            <div class="text-danger fs-12">{{ $reason }}</div>
                                        @endforeach
                                        @foreach($row['notes'] ?? [] as $note)
                                            <div class="text-muted fs-12">{{ $note }}</div>
                                        @endforeach
                                    </td>
                                    @if(!$this->columnHidden('salary'))
                                        <td>{{ $row['weekly_salary'] === null ? '—' : '$'.number_format($row['weekly_salary'], 2) }}</td>
                                    @endif
                                    @foreach($dates as $date)
                                        @if(!$this->columnHidden('day-'.$date))
                                            @php
                                                $day = $row['days'][$date];
                                                $editable_day = \App\Models\WorkerAttendance::INCIDENTS[$day['incident']]['rh_can_change_day_value'] ?? false;
                                                $day_field = 'day_amounts:'.$date;
                                            @endphp
                                            <td @class(['hr-day', 'text-muted' => $day['other_project']])>
                                                @if($day['deferred'])
                                                    @if($day['other_project'])
                                                        <span class="inc inc-other" title="Registrado en otra Obra">{{ $day['site'] }}</span>
                                                    @else
                                                        <x-hr.incident :code="$day['incident']" />
                                                    @endif
                                                    <small class="d-block">Se paga la semana siguiente</small>
                                                @elseif($can_update && $day['site_id'] && !$day['other_project'])
                                                    {{-- Clic en la etiqueta para cambiar la incidencia con motivo (prototipo v6). --}}
                                                    <button class="btn p-0 border-0 bg-transparent" type="button" title="Cambiar incidencia"
                                                        wire:click="prepareIncidentChange({{ $row['worker_id'] }}, '{{ $date }}')">
                                                        <x-hr.incident :code="$day['incident']" :missing="$day['missing']" class="inc-clickable" />
                                                    </button>
                                                @elseif($day['other_project'])
                                                    <span class="inc inc-other" title="Registrado en otra Obra">{{ $day['site'] }}</span>
                                                @else
                                                    <x-hr.incident :code="$day['incident']" :missing="$day['missing']" />
                                                @endif
                                                @if($day['overtime'] > 0)<small class="d-block">{{ $day['overtime'] }} HE</small>@endif
                                                @if($day['pending'])<small class="d-block text-warning">Corrección pendiente</small>@endif
                                                @if($day['carried'])<small class="d-block">sem. ant.</small>@endif
                                                <div class="fs-12">{{ $day['deferred'] ? '—' : '$'.number_format((float) ($row['day_amounts'][$date] ?? 0), 2) }}</div>
                                                @if($can_update && $editable_day && $day['payable'] && !$day['other_project'])
                                                    <input class="form-control form-control-sm mt-1" type="text" inputmode="decimal"
                                                        aria-label="Importe manual {{ $date }} · {{ $row['name'] }}"
                                                        value="{{ $row['day_amount_overrides'][$date] ?? '' }}"
                                                        data-payroll-cell data-worker="{{ $row['worker_id'] }}" data-field="{{ $day_field }}"
                                                        wire:blur="saveCell({{ $row['worker_id'] }}, '{{ $day_field }}', $event.target.value)">
                                                @endif
                                            </td>
                                        @endif
                                    @endforeach
                                    @if(!$this->columnHidden('days_paid'))<td>{{ $row['days_paid'] ?? 0 }}</td>@endif
                                    @if(!$this->columnHidden('days_total'))
                                        <td>${{ number_format(array_sum($row['day_amounts'] ?? []), 2) }}</td>
                                    @endif
                                    @if(!$this->columnHidden('overtime'))<td>{{ number_format($row['approved_overtime'], 2) }}</td>@endif
                                    @if(!$this->columnHidden('overtime_rate'))
                                        <td>
                                            @if($can_update)
                                                <input class="form-control form-control-sm" type="text" inputmode="decimal"
                                                    value="{{ $row['overtime_rate_override'] ?? '' }}" data-payroll-cell
                                                    data-worker="{{ $row['worker_id'] }}" data-field="overtime_rate"
                                                    wire:blur="saveCell({{ $row['worker_id'] }}, 'overtime_rate', $event.target.value)">
                                            @else
                                                ${{ number_format($row['overtime_rate'] ?? 0, 2) }}
                                            @endif
                                        </td>
                                    @endif
                                    @if(!$this->columnHidden('overtime_amount'))<td>${{ number_format($row['overtime_amount'] ?? 0, 2) }}</td>@endif
                                    @if(!$this->columnHidden('incentive'))<td>{{ $row['incentive'] ?? '—' }}</td>@endif
                                    @if(!$this->columnHidden('incentive_amount'))<td>${{ number_format($row['incentive_amount'] ?? 0, 2) }}</td>@endif
                                    @if(!$this->columnHidden('reimbursement'))
                                        <td>
                                            @if($can_update && $row['principal'])
                                                <input class="form-control form-control-sm" type="text" inputmode="decimal"
                                                    value="{{ $row['deduction_overrides']['reimbursement'] ?? '' }}" data-payroll-cell
                                                    data-worker="{{ $row['worker_id'] }}" data-field="reimbursement"
                                                    wire:blur="saveCell({{ $row['worker_id'] }}, 'reimbursement', $event.target.value)">
                                            @else
                                                ${{ number_format($row['reimbursement'] ?? 0, 2) }}
                                            @endif
                                        </td>
                                    @endif
                                    @if(!$this->columnHidden('reimbursement_concept'))
                                        <td>
                                            @if($can_update && $row['principal'])
                                                <input class="form-control form-control-sm" type="text"
                                                    value="{{ $row['deduction_overrides']['reimbursement_concept'] ?? '' }}" data-payroll-cell
                                                    data-worker="{{ $row['worker_id'] }}" data-field="reimbursement_concept"
                                                    wire:blur="saveCell({{ $row['worker_id'] }}, 'reimbursement_concept', $event.target.value)">
                                            @else
                                                {{ $row['deduction_overrides']['reimbursement_concept'] ?? '—' }}
                                            @endif
                                        </td>
                                    @endif
                                    @foreach(['material', 'loan', 'alimony', 'infonavit', 'savings', 'other'] as $field)
                                        @if(!$this->columnHidden($field))
                                            <td>
                                                @if($can_update && $row['principal'])
                                                    <input class="form-control form-control-sm" type="text" inputmode="decimal"
                                                        value="{{ $row['deduction_overrides'][$field] ?? '' }}" data-payroll-cell
                                                        data-worker="{{ $row['worker_id'] }}" data-field="{{ $field }}"
                                                        wire:blur="saveCell({{ $row['worker_id'] }}, '{{ $field }}', $event.target.value)">
                                                @else
                                                    ${{ number_format($row[$field] ?? 0, 2) }}
                                                @endif
                                                @if($field === 'savings' && ($row['savings_payout'] ?? 0) > 0)
                                                    <div class="text-muted fs-12">
                                                        {{ $row['savings_payout_reason'] ?? 'Devolución' }}: ${{ number_format($row['savings_payout'], 2) }}
                                                    </div>
                                                @endif
                                            </td>
                                        @endif
                                    @endforeach
                                    @if(!$this->columnHidden('other_concept'))
                                        <td>
                                            @if($can_update && $row['principal'])
                                                <input class="form-control form-control-sm" type="text"
                                                    value="{{ $row['deduction_overrides']['other_concept'] ?? '' }}" data-payroll-cell
                                                    data-worker="{{ $row['worker_id'] }}" data-field="other_concept"
                                                    wire:blur="saveCell({{ $row['worker_id'] }}, 'other_concept', $event.target.value)">
                                            @else
                                                {{ $row['deduction_overrides']['other_concept'] ?? '—' }}
                                            @endif
                                        </td>
                                    @endif
                                    @if(!$this->columnHidden('adjustments'))
                                        <td>
                                            ${{ number_format($row['adjustments'] ?? 0, 2) }}
                                            @if(!empty($row['adjustment_details']))
                                                <details class="text-wrap">
                                                    <summary>Ver ajustes</summary>
                                                    <ul class="list-unstyled mb-0">
                                                        @foreach($row['adjustment_details'] as $adjustment)
                                                            <li class="mt-1">
                                                                <strong>${{ number_format((float) $adjustment['amount'], 2) }} · {{ $adjustment['concept'] }}</strong>
                                                                <small class="d-block">Origen: {{ $adjustment['origin'] }} · {{ $adjustment['reason'] }}</small>
                                                            </li>
                                                        @endforeach
                                                    </ul>
                                                </details>
                                            @endif
                                        </td>
                                    @endif
                                    @if(!$this->columnHidden('proposed_amount'))
                                        <td>{{ $row['proposed_amount'] === null ? '—' : '$'.number_format($row['proposed_amount'], 2) }}</td>
                                    @endif
                                    @if(!$this->columnHidden('final_amount'))
                                        <td>
                                            @if($can_update)
                                                <input class="form-control form-control-sm" type="text" inputmode="decimal"
                                                    value="{{ $row['final_amount_override'] ?? '' }}" data-payroll-cell
                                                    data-worker="{{ $row['worker_id'] }}" data-field="final_amount"
                                                    wire:blur="saveCell({{ $row['worker_id'] }}, 'final_amount', $event.target.value)">
                                            @else
                                                ${{ number_format($row['final_amount'] ?? 0, 2) }}
                                            @endif
                                        </td>
                                    @endif
                                    @if(!$this->columnHidden('final_reason'))
                                        <td>
                                            @if($can_update)
                                                <input class="form-control form-control-sm" type="text"
                                                    value="{{ $row['final_reason'] ?? '' }}" data-payroll-cell
                                                    data-worker="{{ $row['worker_id'] }}" data-field="final_reason"
                                                    wire:blur="saveCell({{ $row['worker_id'] }}, 'final_reason', $event.target.value)">
                                            @else
                                                {{ $row['final_reason'] ?? '—' }}
                                            @endif
                                        </td>
                                    @endif
                                    @if(!$this->columnHidden('difference'))
                                        <td class="{{ ($row['difference'] ?? 0) < 0 ? 'text-danger' : '' }}">
                                            {{ ($row['difference'] ?? 0) < 0 ? '-' : '' }}${{ number_format(abs($row['difference'] ?? 0), 2) }}
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        @if($rows->isNotEmpty())
            <div class="card-footer border-top">{{ $paginator->links() }}</div>
        @endif
    </div>

    <div class="modal fade" id="payrollIncidentModal" tabindex="-1" aria-hidden="true" wire:ignore.self>
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form wire:submit="saveIncidentChange">
                    <div class="modal-header">
                        <h5 class="modal-title">Cambiar incidencia</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <div class="modal-body">
                        <label class="form-label" for="payroll-incident-value">Incidencia</label>
                        <select id="payroll-incident-value" class="form-select @error('incident_value') is-invalid @enderror" wire:model="incident_value">
                            <option value="">Selecciona una incidencia</option>
                            @foreach(\App\Models\WorkerAttendance::INCIDENTS as $value => $incident)
                                <option value="{{ $value }}">{{ $incident['label'] }}</option>
                            @endforeach
                        </select>
                        @error('incident_value')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <label class="form-label mt-3" for="payroll-incident-reason">Motivo obligatorio</label>
                        <textarea id="payroll-incident-reason" class="form-control @error('incident_reason') is-invalid @enderror"
                            wire:model="incident_reason" maxlength="500" required></textarea>
                        @error('incident_reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-light" type="button" data-bs-dismiss="modal">Cancelar</button>
                        <button class="btn btn-primary" type="submit" wire:loading.attr="disabled" wire:target="saveIncidentChange">
                            Guardar incidencia
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    @if($can_manage && $project->status === 'reviewed')
        <div class="modal fade" id="payrollBackModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <form method="POST" action="{{ route('human_resources.payroll-projects.back-to-reviewer', $project) }}">
                        @csrf
                        <div class="modal-header"><h5 class="modal-title">Regresar al Revisor</h5></div>
                        <div class="modal-body">
                            <label class="form-label" for="payroll-back-reason">Motivo obligatorio</label>
                            <textarea id="payroll-back-reason" name="reason" class="form-control" maxlength="500" required></textarea>
                        </div>
                        <div class="modal-footer">
                            <button class="btn btn-light" type="button" data-bs-dismiss="modal">Cancelar</button>
                            <button class="btn btn-warning" type="submit">Regresar al Revisor</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif

    @if($can_reopen)
        <div class="modal fade" id="payrollReopenModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <form method="POST" action="{{ route('human_resources.payroll-projects.reopen', $project) }}">
                        @csrf
                        <div class="modal-header"><h5 class="modal-title">Reabrir Proyecto</h5></div>
                        <div class="modal-body">
                            <label class="form-label" for="payroll-reopen-reason">Motivo obligatorio</label>
                            <textarea id="payroll-reopen-reason" name="reason" class="form-control" maxlength="500" required></textarea>
                        </div>
                        <div class="modal-footer">
                            <button class="btn btn-light" type="button" data-bs-dismiss="modal">Cancelar</button>
                            <button class="btn btn-warning" type="submit">Reabrir Proyecto</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif

    @push('scripts')
        <script>
            document.addEventListener('livewire:init', () => {
                Livewire.on('modal', ({ id, action }) => {
                    const element = document.getElementById(id);
                    if (element) bootstrap.Modal.getOrCreateInstance(element)[action]();
                });
            });
            document.addEventListener('paste', (event) => {
                const input = event.target instanceof Element ? event.target.closest('[data-payroll-cell]') : null;
                if (!input || !event.clipboardData) return;
                const componentElement = input.closest('[wire\\:id]');
                const component = componentElement && Livewire.find(componentElement.getAttribute('wire:id'));
                if (!component) return;
                event.preventDefault();
                component.call('pasteBlock', Number(input.dataset.worker), input.dataset.field, event.clipboardData.getData('text'));
            });
        </script>
    @endpush
</div>
