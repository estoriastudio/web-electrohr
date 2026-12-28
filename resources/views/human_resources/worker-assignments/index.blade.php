@extends('layouts.app')

@section('page_title', 'Bandeja de personal')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Inicio</a></li>
    <li class="breadcrumb-item active">Bandeja de personal</li>
@endsection

@section('content')
@include('human_resources.partials.flash')

@php($queues = [
    'pending' => ['group' => 'Obras y cambios', 'label' => 'Solicitudes de personal', 'hint' => 'Dar visto bueno envía a las personas pedidas a la Obra.', 'count' => $pendingCount, 'show' => auth()->user()->can('hr_staff_requests.view'), 'states' => true],
    'conflicts' => ['group' => 'Obras y cambios', 'label' => 'Conflictos entre Obras', 'hint' => 'Decide dónde queda cada persona que piden dos Obras.', 'count' => $conflictCount, 'show' => auth()->user()->can('hr_staff_requests.view')],
    'releases' => ['group' => 'Obras y cambios', 'label' => 'Salidas de Obra', 'hint' => 'La Obra avisó que alguien ya no está. Decide qué pasa con la persona.', 'count' => $release_count, 'show' => auth()->user()->can('hr_release_requests.view'), 'states' => true],
    'altas' => ['group' => 'Obras y cambios', 'label' => 'Altas en obra', 'hint' => 'Completa los datos para activar a quien la Obra registró.', 'count' => $field_registration_count, 'show' => auth()->user()->can('hr_workers.update')],
    'corrections' => ['group' => 'Asistencia y tiempo', 'label' => 'Correcciones', 'hint' => 'Aprobar cambia la captura y ajusta la nómina si ya se pagó.', 'count' => $correctionCount, 'show' => auth()->user()->canAny(['hr_corrections.view', 'hr_corrections.authorize']), 'states' => true],
    'late_overtime' => ['group' => 'Asistencia y tiempo', 'label' => 'Horas extra fuera de plazo', 'hint' => 'Horas que se capturaron después del corte.', 'count' => $late_count, 'show' => auth()->user()->can('hr_overtime.view'), 'states' => true],
    'rests' => ['group' => 'Asistencia y tiempo', 'label' => 'Descansos', 'hint' => 'Propuestas de las Obras. Los días que ya pasaron no se aprueban.', 'count' => $rest_count, 'show' => auth()->user()->canAny(['hr_rest_requests.view', 'hr_rest_requests.authorize']), 'states' => true],
    'vacations' => ['group' => 'Asistencia y tiempo', 'label' => 'Vacaciones', 'hint' => 'Revisa los días disponibles antes de aprobar.', 'count' => $vacation_count, 'show' => auth()->user()->canAny(['hr_vacations.view', 'hr_vacations.authorize']), 'states' => true],
    'unassigned' => ['group' => 'Consultar', 'label' => 'Sin asignación', 'hint' => 'Personas activas que no están en ninguna Obra.', 'count' => $unassignedCount, 'show' => auth()->user()->can('hr_assignments.view'), 'info' => true],
    'history' => ['group' => 'Consultar', 'label' => 'Historial de asignaciones', 'hint' => 'Quién estuvo en qué Obra y cuándo.', 'count' => $historyCount, 'show' => auth()->user()->can('hr_assignments.view'), 'info' => true],
])
@php($queues = array_filter($queues, fn (array $queue) => $queue['show']))

<div class="row g-3">
<div class="col-xl-3">
    @include('human_resources.worker-assignments._rail')
</div>
<div class="col-xl-9">
<div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2 border-bottom">
        <div>
            <h4 class="card-title mb-1">{{ $queues[$tab]['label'] ?? 'Bandeja de personal' }}</h4>
            <span class="text-muted fs-13">{{ $queues[$tab]['hint'] ?? '' }}</span>
        </div>
        @if($queues[$tab]['states'] ?? false)
            <ul class="nav nav-pills" aria-label="Estado">
                @foreach(['open' => 'Por resolver', 'resolved' => 'Resueltas'] as $key => $label)
                    <li class="nav-item"><a class="nav-link py-1 {{ $state === $key ? 'active' : '' }}" href="{{ route('human_resources.worker-assignments.index', ['tab' => $tab, 'state' => $key]) }}" @if($state === $key) aria-current="true" @endif>{{ $label }}</a></li>
                @endforeach
            </ul>
        @endif
    </div>

    @if($tab === 'unassigned')
        @include('human_resources.worker-assignments._unassigned')
    @elseif($tab === 'history')
        @include('human_resources.worker-assignments._history')
    @elseif($tab === 'pending')
        @include('human_resources.staff-requests._inbox')
    @elseif($tab === 'releases')
        @include('human_resources.release-requests._inbox')
    @elseif($tab === 'late_overtime')
        @include('human_resources.late-overtime-requests._inbox')
    @elseif($tab === 'rests')
        @include('human_resources.rest-requests._inbox')
    @elseif($tab === 'vacations')
        @include('human_resources.vacations._inbox')
    @elseif($tab === 'altas')
        @include('human_resources.worker-assignments._field-registrations')
    @elseif($tab === 'corrections')
        @include('human_resources.attendance-corrections._inbox')
    @elseif($tab === 'conflicts')
        @include('human_resources.staff-requests._conflicts')
    @endif
</div>
</div>
</div>

@stack('floating-bar')

@can('hr_assignments.update')
    @if($tab === 'history')
        <?php
            $reassignAction = old('assignment_form') === 'reassign' && old('assignment_id')
                ? route('human_resources.worker-assignments.reassign', old('assignment_id'))
                : '';
            $voidAction = old('assignment_form') === 'void' && old('assignment_id')
                ? route('human_resources.worker-assignments.void', old('assignment_id'))
                : '';
            $voidDays = $assignments->firstWhere('id', (int) old('assignment_id'))?->captured_days ?? 0;
        ?>
        <div class="modal fade" id="reassignModal" tabindex="-1" aria-labelledby="reassignModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-centered">
                <form method="POST" action="{{ $reassignAction }}" id="reassignForm" class="modal-content">
                    @csrf
                    <input type="hidden" name="assignment_form" value="reassign">
                    <input type="hidden" name="assignment_id" id="reassign_assignment_id" value="{{ old('assignment_id') }}">
                    <div class="modal-header">
                        <h5 class="modal-title" id="reassignModalLabel">Reasignar trabajador</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <div class="modal-body">
                        <p class="text-muted">Trabajador: <strong id="reassign_worker_name">Selecciona una asignación.</strong></p>
                        <div class="mb-3">
                            <label class="form-label" for="reassign_project_work_id">Proyecto / Obra destino</label>
                            <select id="reassign_project_work_id" name="project_work_id" class="form-select @error('project_work_id') is-invalid @enderror" required>
                                <option value="">Selecciona una Obra</option>
                                @foreach($projectWorks as $projectWork)
                                    <option value="{{ $projectWork->id }}" @selected((string) old('project_work_id') === (string) $projectWork->id)>{{ $projectWork->project?->name }} / {{ $projectWork->name }}</option>
                                @endforeach
                            </select>
                            @error('project_work_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div>
                            <label class="form-label" for="reassign_start_date">Fecha de inicio</label>
                            <input id="reassign_start_date" name="start_date" type="date" value="{{ old('start_date', today()->format('Y-m-d')) }}" class="form-control @error('start_date') is-invalid @enderror" required>
                            @error('start_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary">Reasignar</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="modal fade" id="voidModal" tabindex="-1" aria-labelledby="voidModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <form method="POST" action="{{ $voidAction }}" id="voidForm" class="modal-content">
                    @csrf
                    <input type="hidden" name="assignment_form" value="void">
                    <input type="hidden" name="assignment_id" id="void_assignment_id" value="{{ old('assignment_id') }}">
                    <div class="modal-header">
                        <h5 class="modal-title" id="voidModalLabel">Anular asignación</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <div class="modal-body">
                        <p>¿Anular la asignación de <strong id="void_worker_name">este trabajador</strong>?</p>
                        <p class="text-warning mb-3">También se anulan sus <strong id="void_captured_days">{{ $voidDays }}</strong> días capturados.</p>
                        <label class="form-label" for="void_reason">Motivo</label>
                        <textarea id="void_reason" name="void_reason" rows="3" maxlength="500" class="form-control @error('void_reason') is-invalid @enderror" required>{{ old('void_reason') }}</textarea>
                        @error('void_reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-danger">Anular asignación</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
@endcan
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', () => {
        const reassignModal = document.getElementById('reassignModal');
        reassignModal?.addEventListener('show.bs.modal', (event) => {
            const button = event.relatedTarget;
            if (!button) return;
            document.getElementById('reassignForm').action = button.dataset.action;
            document.getElementById('reassign_assignment_id').value = button.dataset.assignmentId;
            document.getElementById('reassign_worker_name').textContent = button.dataset.workerName;
        });

        const voidModal = document.getElementById('voidModal');
        voidModal?.addEventListener('show.bs.modal', (event) => {
            const button = event.relatedTarget;
            if (!button) return;
            document.getElementById('voidForm').action = button.dataset.action;
            document.getElementById('void_assignment_id').value = button.dataset.assignmentId;
            document.getElementById('void_worker_name').textContent = button.dataset.workerName;
            document.getElementById('void_captured_days').textContent = button.dataset.capturedDays;
        });

        @if(($errors->any() || session()->has('error')) && old('assignment_form') === 'reassign')
            bootstrap.Modal.getOrCreateInstance(reassignModal).show();
        @elseif(($errors->any() || session()->has('error')) && old('assignment_form') === 'void')
            bootstrap.Modal.getOrCreateInstance(voidModal).show();
        @endif
    });
</script>
@endpush
