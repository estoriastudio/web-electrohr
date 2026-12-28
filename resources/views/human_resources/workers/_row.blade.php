@php($currentGroup = $worker->groups->first())
@php($currentProjectWork = $worker->currentAssignment?->projectWork)
@php($pendingRelease = $section !== 'terminated' && $worker->currentAssignment?->pendingReleaseRequest)
@php($status = ['pre_registered' => ['Pre-registro', 'warning'], 'active' => ['Activo', 'success'], 'terminated' => ['Baja', 'danger']][$worker->status] ?? ['Sin definir', 'secondary'])
@php($detailId = 'worker-detail-'.$worker->id)
<tr>
    @if($show_worker_selection)
        <td class="pe-0">
            @if($currentProjectWork)
                @php($canSelectForRelease = in_array($currentProjectWork->id, $release_work_ids, true) && ! $worker->currentAssignment->pendingReleaseRequest)
                <input class="form-check-input worker-selection" type="checkbox" value="{{ $worker->id }}" data-work-id="{{ $currentProjectWork->id }}" data-group-id="{{ $currentGroup?->id }}" data-can-release="{{ $canSelectForRelease ? '1' : '0' }}" aria-label="Seleccionar {{ $worker->first_name }} {{ $worker->last_name }}" @checked(in_array($worker->id, (array) old('worker_ids', [])))>
            @endif
        </td>
    @endif
    <td>
        <div class="d-flex align-items-center gap-2">
            <div class="avatar-sm bg-primary-subtle text-primary rounded-circle d-flex align-items-center justify-content-center flex-shrink-0 overflow-hidden">
                @if($worker->profile_photo_path)
                    <img src="{{ route('human_resources.workers.profile-photo', $worker) }}" alt="" class="w-100 h-100 object-fit-cover">
                @else
                    <span class="fw-semibold">{{ mb_strtoupper(mb_substr($worker->first_name, 0, 1).mb_substr($worker->last_name, 0, 1)) }}</span>
                @endif
            </div>
            <div>
                <button type="button" class="btn btn-link p-0 text-dark fw-medium text-decoration-none" data-bs-toggle="offcanvas" data-bs-target="#workerPanel" data-worker-detail="{{ $detailId }}">{{ $worker->last_name }}, {{ $worker->first_name }}</button>
                <div class="text-muted fs-12">@if($worker->nickname)“{{ $worker->nickname }}” · @endif NSS {{ $worker->nss }}</div>
            </div>
        </div>
    </td>
    <td>
        {{ $worker->positionCategory?->name ?: '—' }}
        <div class="text-muted fs-12">{{ $currentGroup?->name ?: 'Sin cuadrilla' }}</div>
    </td>
    <td>
        @if($currentProjectWork)
            <span class="d-inline-block text-truncate align-middle" style="max-width: 16rem" title="{{ $currentProjectWork->name }}">{{ $currentProjectWork->name }}</span>
        @else
            <span class="badge bg-warning-subtle text-warning py-1 px-2 fs-12">Sin obra asignada</span>
        @endif
    </td>
    @if($canSeeAmounts)
        <td class="text-end">{{ $worker->agreed_weekly_salary !== null ? '$'.number_format((float) $worker->agreed_weekly_salary, 2) : '—' }}</td>
    @endif
    <td>
        @if($worker->status === 'pre_registered')<span class="badge bg-warning-subtle text-warning py-1 px-2 fs-12">Pre-registro</span>@endif
        @if($pendingRelease)<span class="badge bg-warning-subtle text-warning py-1 px-2 fs-12">Salida en RH</span>@endif
        @if($worker->file_incomplete)<span class="badge bg-warning-subtle text-warning py-1 px-2 fs-12">Expediente incompleto</span>@endif
        @if($worker->field_registered_at)<span class="badge bg-info-subtle text-info py-1 px-2 fs-12">Alta en Obra</span>@endif
    </td>
    <td class="text-end">
        <div class="dropdown">
            <button type="button" class="btn btn-light btn-sm" data-bs-toggle="dropdown" data-row-menu aria-expanded="false" aria-label="Acciones de {{ $worker->first_name }} {{ $worker->last_name }}"><i class="ri-more-2-fill align-middle fs-18"></i></button>
            <ul class="dropdown-menu dropdown-menu-end worker-row-menu">
                <li><a class="dropdown-item" href="{{ route('human_resources.workers.show', $worker) }}"><i class="ri-eye-line me-2"></i>Ver ficha</a></li>
                <li><a class="dropdown-item" href="{{ route('human_resources.workers.file.show', $worker) }}"><i class="ri-folder-line me-2"></i>Expediente</a></li>
                @can('hr_workers.update')
                    <li><a class="dropdown-item" href="{{ route('human_resources.workers.edit', $worker) }}"><i class="ri-edit-line me-2"></i>Editar</a></li>
                @endcan
                @can('hr_workers.cancel')
                    <li><hr class="dropdown-divider"></li>
                    <li>
                        <form method="POST" action="{{ route('human_resources.workers.destroy', $worker) }}" data-confirm-title="Eliminar trabajador" data-confirm="¿Eliminar a {{ $worker->first_name }} {{ $worker->last_name }}?" data-confirm-ok="Eliminar">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="dropdown-item text-danger"><i class="ri-delete-bin-line me-2"></i>Eliminar trabajador…</button>
                        </form>
                    </li>
                @endcan
            </ul>
        </div>

        <template id="{{ $detailId }}">
            <h5 class="mb-1">{{ $worker->first_name }} {{ $worker->last_name }}</h5>
            <span class="badge bg-{{ $status[1] }}-subtle text-{{ $status[1] }} py-1 px-2 fs-12">{{ $status[0] }}</span>
            @if($pendingRelease)<span class="badge bg-warning-subtle text-warning py-1 px-2 fs-12">Salida en RH</span>@endif

            <dl class="row mt-3 pt-3 border-top mb-3">
                <dt class="col-5 text-muted fw-normal">NSS</dt><dd class="col-7">{{ $worker->nss }}</dd>
                <dt class="col-5 text-muted fw-normal">CURP</dt><dd class="col-7 text-break">{{ $worker->curp ?: '—' }}</dd>
                <dt class="col-5 text-muted fw-normal">Apodo</dt><dd class="col-7">{{ $worker->nickname ?: '—' }}</dd>
                <dt class="col-5 text-muted fw-normal">Puesto</dt><dd class="col-7">{{ $worker->positionCategory?->name ?: '—' }}</dd>
                <dt class="col-5 text-muted fw-normal">Cuadrilla actual</dt><dd class="col-7">{{ $currentGroup?->name ?: 'Sin cuadrilla' }}</dd>
                <dt class="col-5 text-muted fw-normal">Obra</dt><dd class="col-7">{{ $currentProjectWork?->name ?: 'Sin asignar' }}</dd>
                <dt class="col-5 text-muted fw-normal">Origen</dt>
                <dd class="col-7">
                    @if($worker->field_registered_at)
                        Alta en Obra
                        <div class="text-muted fs-12">{{ $worker->fieldProjectWork?->name ?: 'Obra no disponible' }} · {{ $worker->fieldRegisteredBy?->name ?: '—' }}</div>
                        <div class="text-muted fs-12">{{ $worker->field_registered_at->format('d/m/Y') }} · primer día {{ $worker->field_start_date?->format('d/m/Y') ?: '—' }}</div>
                    @else
                        Alta por RH
                    @endif
                </dd>
                <dt class="col-5 text-muted fw-normal">Expediente</dt><dd class="col-7">{{ $worker->file_incomplete ? 'Incompleto' : 'Completo' }}</dd>
                @if($canSeeAmounts)
                    <dt class="col-5 text-muted fw-normal">Sueldo acordado</dt><dd class="col-7">{{ $worker->agreed_weekly_salary !== null ? '$'.number_format((float) $worker->agreed_weekly_salary, 2) : '—' }}</dd>
                @endif
            </dl>

            <div class="d-flex flex-wrap gap-2">
                <a class="btn btn-primary btn-sm" href="{{ route('human_resources.workers.show', $worker) }}">Ver ficha completa</a>
                <a class="btn btn-outline-secondary btn-sm" href="{{ route('human_resources.workers.file.show', $worker) }}">Expediente</a>
                @can('hr_workers.update')
                    <a class="btn btn-outline-secondary btn-sm" href="{{ route('human_resources.workers.edit', $worker) }}">Editar</a>
                @endcan
            </div>
            @can('hr_workers.cancel')
                <form method="POST" action="{{ route('human_resources.workers.destroy', $worker) }}" class="mt-3" data-confirm-title="Eliminar trabajador" data-confirm="¿Eliminar a {{ $worker->first_name }} {{ $worker->last_name }}?" data-confirm-ok="Eliminar">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-soft-danger btn-sm"><i class="ri-delete-bin-line me-1"></i>Eliminar trabajador…</button>
                </form>
            @endcan
        </template>
    </td>
</tr>
