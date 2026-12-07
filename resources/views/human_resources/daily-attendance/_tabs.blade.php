<ul class="nav nav-tabs mb-3">
    <li class="nav-item">
        <a class="nav-link {{ $active === 'general' ? 'active' : '' }}" href="{{ route('human_resources.daily-attendance.general') }}">
            Captura general
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link {{ $active === 'work' ? 'active' : '' }}" href="{{ route('human_resources.daily-attendance.index') }}">
            Consulta por Obra
        </a>
    </li>
</ul>