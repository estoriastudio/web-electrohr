<ul class="nav nav-tabs mb-3" aria-label="Controles de asistencia">
    <li class="nav-item">
        <a class="nav-link {{ $active === 'daily' ? 'active' : '' }}" href="{{ route('human_resources.controls.index') }}" @if($active === 'daily') aria-current="page" @endif>
            <i class="ri-error-warning-line me-1"></i>Por resolver hoy
            <span class="badge rounded-pill bg-warning-subtle text-warning ms-1">{{ $inconsistencyTotal }}</span>
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link {{ $active === 'weekly' ? 'active' : '' }}" href="{{ route('human_resources.controls.weekly') }}" @if($active === 'weekly') aria-current="page" @endif>
            <i class="ri-calendar-check-line me-1"></i>Controles semanales
            <span class="badge rounded-pill bg-warning-subtle text-warning ms-1" title="Pendientes del último periodo terminado">{{ $weeklyPending }}</span>
        </a>
    </li>
</ul>
