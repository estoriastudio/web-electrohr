<header class="">
    <div class="topbar">
    <div class="container-fluid">
        <div class="navbar-header">
                <div class="d-flex align-items-center gap-2 topbar-search-group">
                    <!-- Menu Toggle Button -->
                    <div class="topbar-item">
                        <button type="button" class="button-toggle-menu topbar-button">
                            <i class="ri-menu-2-line fs-24"></i>
                        </button>
                    </div>

                    {{-- Búsqueda por folio de SOLMAT, SOLCOM y OC: quien consulta alguno de esos módulos. --}}
                    @canany(['material_requests.view', 'purchase_requests.view', 'purchase_orders.view'])
                    <form method="GET" action="{{ route('global_search') }}" class="app-search general-search" role="search" aria-label="Buscar por folio">
                        <div class="d-flex align-items-center general-search-controls">
                            <div class="general-search-field">
                                <input type="search" name="search_folio" class="form-control border-0 {{ $errors->generalSearch->any() ? 'is-invalid' : '' }}"
                                       placeholder="Folio" aria-label="Folio" required maxlength="255" autocomplete="off"
                                       value="{{ old('search_folio', request('search_folio')) }}"
                                       @if ($errors->generalSearch->any()) aria-invalid="true" aria-describedby="general-search-error" @endif>
                                <button type="submit" class="search-widget-icon border-0 bg-transparent p-0" title="Buscar" aria-label="Buscar">
                                    <i class="ri-search-line" aria-hidden="true"></i>
                                </button>
                                @if ($errors->generalSearch->any())
                                    <div id="general-search-error" class="invalid-tooltip" role="alert">{{ $errors->generalSearch->first() }}</div>
                                @endif
                            </div>
                            <select name="search_resource" class="form-select border-0 general-search-resource" aria-label="Tipo de recurso">
                                <option value="solmat" @selected(old('search_resource', request('search_resource', 'purchase_order')) === 'solmat')>SOLMAT</option>
                                <option value="solcom" @selected(old('search_resource', request('search_resource')) === 'solcom')>SOLCOM</option>
                                <option value="purchase_order" @selected(old('search_resource', request('search_resource', 'purchase_order')) === 'purchase_order')>Órdenes de Compra</option>
                            </select>
                        </div>
                    </form>
                    @endcanany
                </div>

                <div class="d-flex align-items-center gap-1">
                    <!-- Theme Color (Light/Dark) -->
                    <div class="topbar-item">
                        <button type="button" class="topbar-button" id="light-dark-mode">
                            <i class="ri-moon-line fs-24 light-mode"></i>
                            <i class="ri-sun-line fs-24 dark-mode"></i>
                        </button>
                    </div>

                    <!-- Category -->
                    <div class="dropdown topbar-item d-none d-lg-flex">
                        <button type="button" class="topbar-button" data-toggle="fullscreen">
                            <i class="ri-fullscreen-line fs-24 fullscreen"></i>
                            <i class="ri-fullscreen-exit-line fs-24 quit-fullscreen"></i>
                        </button>
                    </div>

                    <!-- Recipient Notifications -->
                    @if (!Auth::user()->hasRole('supplier_portal_access'))
                    @if(request()->routeIs('human_resources.*'))
                        @can('hr_attendances.view')
                            <x-human-resources.attendance-notices />
                        @endcan
                    @endif
                    <div class="dropdown topbar-item">
                        <button type="button" class="topbar-button position-relative" id="page-header-recipient-notifications-dropdown" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false" title="Notificaciones personales">
                            <i class="ri-mail-line fs-24"></i>
                            @if ($topbarRecipientUnreadCount > 0)
                                <span id="recipient-notif-badge" class="position-absolute topbar-badge fs-10 translate-middle badge bg-danger rounded-pill">
                                    {{ $topbarRecipientUnreadCount > 99 ? '99+' : $topbarRecipientUnreadCount }}
                                    <span class="visually-hidden">notificaciones personales sin leer</span>
                                </span>
                            @else
                                <span id="recipient-notif-badge" class="d-none position-absolute topbar-badge fs-10 translate-middle badge bg-danger rounded-pill"></span>
                            @endif
                        </button>
                        <div class="dropdown-menu py-0 dropdown-lg dropdown-menu-end" aria-labelledby="page-header-recipient-notifications-dropdown">
                            <div class="p-3 border-top-0 border-start-0 border-end-0 border-dashed border">
                                <div class="row align-items-center">
                                    <div class="col">
                                        <h6 class="m-0 fs-16 fw-semibold">Notificaciones personales</h6>
                                    </div>
                                    <div class="col-auto">
                                        <button id="btn-mark-recipient-read" type="button" class="btn btn-link p-0 text-dark text-decoration-underline fs-12"
                                            data-url="{{ route('notifications.markAllRead') }}">
                                            <small>Marcar como leídas</small>
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <div id="recipient-notif-list" data-simplebar style="max-height: 280px;">
                                @forelse ($topbarRecipientNotifications as $notif)
                                    <a href="{{ route('notifications.inbox') }}" class="dropdown-item py-3 border-bottom text-wrap">
                                        <div class="d-flex align-items-start gap-2">
                                            <div class="avatar-xs bg-primary bg-opacity-10 rounded-circle d-flex align-items-center justify-content-center flex-shrink-0 mt-1">
                                                @php
                                                    $actionIcons = [
                                                        'create' => ['icon' => 'ri-add-line',       'color' => 'success'],
                                                        'update' => ['icon' => 'ri-edit-line',       'color' => 'warning'],
                                                        'delete' => ['icon' => 'ri-delete-bin-line', 'color' => 'danger'],
                                                    ];
                                                    $ai = $actionIcons[$notif->model_action] ?? ['icon' => 'ri-information-line', 'color' => 'secondary'];
                                                @endphp
                                                <i class="{{ $ai['icon'] }} text-{{ $ai['color'] }} fs-14"></i>
                                            </div>
                                            <div class="flex-grow-1">
                                                <p class="mb-0 fs-13">
                                                    <span class="fw-medium">{{ $notif->user?->name ?? 'Sistema' }}</span>
                                                    {{ $notif->data }}
                                                </p>
                                                <span class="text-muted fs-11">{{ $notif->created_at->diffForHumans() }}</span>
                                            </div>
                                        </div>
                                    </a>
                                @empty
                                    <div id="recipient-notif-empty" class="text-center text-muted py-4">
                                        <i class="ri-checkbox-circle-line fs-24 d-block mb-1"></i>
                                        <span class="fs-13">Sin notificaciones personales pendientes</span>
                                    </div>
                                @endforelse
                            </div>

                            <div class="text-center py-3">
                                <a href="{{ route('notifications.inbox') }}" class="btn btn-primary btn-sm">
                                    Ver mis notificaciones <i class="ri-arrow-right-line ms-1"></i>
                                </a>
                            </div>
                        </div>
                    </div>

                    <!-- Global Notifications: es la auditoría (matriz: Dirección y admin) -->
                    @can('notifications_audit.view')
                    <div class="dropdown topbar-item">
                        <button type="button" class="topbar-button position-relative" id="page-header-notifications-dropdown" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false" title="Notificaciones globales">
                            <i class="ri-notification-3-line fs-24"></i>
                            @if ($topbarGlobalUnreadCount > 0)
                                <span id="global-notif-badge" class="position-absolute topbar-badge fs-10 translate-middle badge bg-danger rounded-pill">
                                    {{ $topbarGlobalUnreadCount > 99 ? '99+' : $topbarGlobalUnreadCount }}
                                    <span class="visually-hidden">notificaciones sin leer</span>
                                </span>
                            @else
                                <span id="global-notif-badge" class="d-none position-absolute topbar-badge fs-10 translate-middle badge bg-danger rounded-pill"></span>
                            @endif
                        </button>
                        <div class="dropdown-menu py-0 dropdown-lg dropdown-menu-end" aria-labelledby="page-header-notifications-dropdown">
                            <div class="p-3 border-top-0 border-start-0 border-end-0 border-dashed border">
                                <div class="row align-items-center">
                                    <div class="col">
                                        <h6 class="m-0 fs-16 fw-semibold">Notificaciones globales</h6>
                                    </div>
                                </div>
                            </div>

                            <div data-simplebar style="max-height: 280px;">
                                @forelse ($topbarGlobalNotifications as $notif)
                                    <a href="{{ route('notifications.index') }}" class="dropdown-item py-3 border-bottom text-wrap">
                                        <div class="d-flex align-items-start gap-2">
                                            <div class="avatar-xs bg-primary bg-opacity-10 rounded-circle d-flex align-items-center justify-content-center flex-shrink-0 mt-1">
                                                @php
                                                    $actionIcons = [
                                                        'create' => ['icon' => 'ri-add-line',       'color' => 'success'],
                                                        'update' => ['icon' => 'ri-edit-line',       'color' => 'warning'],
                                                        'delete' => ['icon' => 'ri-delete-bin-line', 'color' => 'danger'],
                                                    ];
                                                    $ai = $actionIcons[$notif->model_action] ?? ['icon' => 'ri-information-line', 'color' => 'secondary'];
                                                @endphp
                                                <i class="{{ $ai['icon'] }} text-{{ $ai['color'] }} fs-14"></i>
                                            </div>
                                            <div class="flex-grow-1">
                                                <p class="mb-0 fs-13">
                                                    <span class="fw-medium">{{ $notif->user?->name ?? 'Sistema' }}</span>
                                                    {{ $notif->data }}
                                                </p>
                                                <span class="text-muted fs-11">{{ $notif->created_at->diffForHumans() }}</span>
                                            </div>
                                        </div>
                                    </a>
                                @empty
                                    <div class="text-center text-muted py-4">
                                        <i class="ri-checkbox-circle-line fs-24 d-block mb-1"></i>
                                        <span class="fs-13">Sin notificaciones pendientes</span>
                                    </div>
                                @endforelse
                            </div>

                            <div class="text-center py-3">
                                <a href="{{ route('notifications.index') }}" class="btn btn-primary btn-sm">
                                    Ver toda la actividad <i class="ri-arrow-right-line ms-1"></i>
                                </a>
                            </div>
                        </div>
                    </div>
                    @endcan
                    @endif

                    <!-- Simulación de accesos: solo el admin configurado y con ACCESS_SIMULATION_ENABLED -->
                    @inject('accessSimulation', 'App\Services\AccessSimulation')
                    @if ($accessSimulation->realUser())
                    @php
                        $simulatedRole = $accessSimulation->simulatedUser()?->roles->first()?->name ?? $accessSimulation->roleName();
                    @endphp
                    <div class="dropdown topbar-item">
                        <button type="button" class="topbar-button position-relative {{ $accessSimulation->isActive() ? 'text-warning' : '' }}" id="access-simulation-dropdown"
                                data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-haspopup="true" aria-expanded="false" title="Simular acceso">
                            <i class="ri-user-shared-line fs-24"></i>
                            @if ($accessSimulation->isActive())
                                <span class="position-absolute topbar-badge translate-middle badge bg-warning rounded-pill p-1"><span class="visually-hidden">Simulación activa</span></span>
                            @endif
                        </button>
                        <div class="dropdown-menu dropdown-menu-end p-3 access-simulation-menu" aria-labelledby="access-simulation-dropdown">
                            <h6 class="fs-15 fw-semibold mb-1">Simular acceso</h6>
                            <p class="text-muted fs-12 mb-3">Ve el sistema como un rol o entra como un usuario. Lo que guardes queda a nombre del usuario elegido.</p>
                            <form method="POST" action="{{ route('access_simulation.start') }}">
                                @csrf
                                <label class="form-label fs-13 mb-1" for="access-simulation-role">Rol</label>
                                <select class="form-select form-select-sm mb-2" id="access-simulation-role" name="role" required>
                                    @foreach ($accessSimulation->availableRoles() as $simulationRole)
                                        <option value="{{ $simulationRole->name }}" @selected($simulatedRole === $simulationRole->name)>{{ $simulationRole->name }}</option>
                                    @endforeach
                                </select>
                                <label class="form-label fs-13 mb-1" for="access-simulation-user">Usuario <span class="text-muted">(opcional)</span></label>
                                <select class="form-select form-select-sm mb-3" id="access-simulation-user" name="user_id">
                                    <option value="">Solo el rol, con mi usuario</option>
                                    @foreach ($accessSimulation->availableUsers() as $simulationUser)
                                        <option value="{{ $simulationUser['id'] }}" data-roles="{{ implode('|', $simulationUser['roles']) }}"
                                                @selected($accessSimulation->simulatedUser()?->id === $simulationUser['id'])>{{ $simulationUser['name'] }}</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="btn btn-primary btn-sm w-100">Simular</button>
                            </form>
                            @if ($accessSimulation->isActive())
                                <form method="POST" action="{{ route('access_simulation.stop') }}" class="mt-2">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-light btn-sm w-100">Volver a admin</button>
                                </form>
                            @endif
                        </div>
                    </div>
                    @endif

                    <!-- Theme Setting -->
                    <div class="topbar-item d-none d-md-flex">
                        <button type="button" class="topbar-button" id="theme-settings-btn" data-bs-toggle="offcanvas" data-bs-target="#theme-settings-offcanvas" aria-controls="theme-settings-offcanvas">
                            <i class="ri-settings-4-line fs-24"></i>
                        </button>
                    </div>

                    <!-- User -->
                    <div class="dropdown topbar-item">
                        <a type="button" class="topbar-button" id="page-header-user-dropdown" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                            <span class="d-flex align-items-center">
                                @php
                                    $gravatarHash = md5(strtolower(trim(Auth::user()->email)));
                                    $gravatarUrl  = "https://www.gravatar.com/avatar/{$gravatarHash}?s=64&d=identicon";
                                @endphp
                                <img class="rounded-circle" width="32" height="32"
                                     src="{{ $gravatarUrl }}"
                                     alt="{{ Auth::user()->name }}">
                                <span class="ms-2 fw-semibold footer-text text-nowrap d-none d-md-inline-block" style="max-width: 170px;">
                                    {{ Auth::user()->name }}
                                </span>
                            </span>
                        </a>
                        <div class="dropdown-menu dropdown-menu-end">
                            <h6 class="dropdown-header">{{ Auth::user()->name }}</h6>

                            <a class="dropdown-item" href="{{ route('usuarios.show', Auth::user()) }}">
                                <iconify-icon icon="solar:settings-broken" class="align-middle me-2 fs-18"></iconify-icon>
                                <span class="align-middle">Configuración</span>
                            </a>

                            <div class="dropdown-divider my-1"></div>

                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="dropdown-item text-danger w-100 text-start">
                                    <iconify-icon icon="solar:logout-3-broken" class="align-middle me-2 fs-18"></iconify-icon>
                                    <span class="align-middle">Cerrar Sesión</span>
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
    </div></div>
</header>

<style>
.topbar-search-group {
    flex: 1;
    min-width: 0;
}

.general-search {
    width: 420px;
    max-width: 100%;
    min-width: 0;
    padding-right: 8px;
}

.general-search .general-search-resource {
    flex: 0 0 155px;
    width: 155px;
    height: 38px;
    background-color: var(--bs-topbar-search-bg);
    color: var(--bs-topbar-item-color);
    border-top-left-radius: 0;
    border-bottom-left-radius: 0;
    font-size: 14px;
}

.access-simulation-menu {
    width: 320px;
    max-width: calc(100vw - 32px);
}

.general-search-controls {
    background-color: var(--bs-topbar-search-bg);
    border-radius: var(--bs-border-radius);
}

.general-search-field {
    flex: 1;
    min-width: 0;
    position: relative;
}

.general-search .form-control {
    min-width: 0;
    border-top-right-radius: 0;
    border-bottom-right-radius: 0;
}

@media (max-width: 767.98px) {
    .topbar {
        height: auto;
        position: relative;
    }

    .topbar .topbar-item {
        height: 40px;
    }

    .topbar .navbar-header {
        flex-wrap: wrap;
        height: auto;
        padding-top: 8px;
        padding-bottom: 8px;
        gap: 8px;
    }

    .topbar-search-group {
        flex-basis: 100%;
        order: 2;
    }

    .topbar-search-group > .topbar-item {
        position: absolute;
        top: 8px;
        left: 12px;
    }

    .topbar-search-group + div {
        margin-left: auto;
    }

    .general-search {
        flex: 1;
        width: auto;
        padding-right: 0;
    }

    .general-search .general-search-resource {
        flex-basis: 135px;
        width: 135px;
        font-size: 12px;
    }
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const searchResource = document.querySelector('.general-search-resource');
    if (searchResource) {
        const cookieName = 'general_search_resource';
        const savedResource = document.cookie.split('; ').find(cookie => cookie.startsWith(`${cookieName}=`))?.split('=')[1];

        if (Array.from(searchResource.options).some(option => option.value === savedResource)) {
            searchResource.value = savedResource;
        }

        searchResource.addEventListener('change', function () {
            const secure = location.protocol === 'https:' ? '; Secure' : '';
            document.cookie = `${cookieName}=${searchResource.value}; Path=/; SameSite=Lax${secure}`;
        });
    }

    // Simulación de accesos: el selector de usuario solo ofrece usuarios con el rol elegido.
    const simulationRole = document.getElementById('access-simulation-role');
    const simulationUser = document.getElementById('access-simulation-user');
    if (simulationRole && simulationUser) {
        const filterUsers = function () {
            Array.from(simulationUser.options).forEach(function (option) {
                if (!option.value) return;
                const matches = option.dataset.roles.split('|').includes(simulationRole.value);
                option.hidden = !matches;
                option.disabled = !matches;
            });
            if (simulationUser.selectedOptions[0]?.disabled) simulationUser.value = '';
        };
        simulationRole.addEventListener('change', filterUsers);
        filterUsers();
    }

    const btn = document.getElementById('btn-mark-recipient-read');
    if (!btn) return;

    btn.addEventListener('click', function () {
        fetch(btn.dataset.url, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                'Accept': 'application/json',
            },
        })
        .then(res => res.json())
        .then(data => {
            if (!data.success) return;

            const list = document.getElementById('recipient-notif-list');
            list.innerHTML = `
                <div class="text-center text-muted py-4">
                    <i class="ri-checkbox-circle-line fs-24 d-block mb-1"></i>
                    <span class="fs-13">Sin notificaciones personales pendientes</span>
                </div>`;

            const badge = document.getElementById('recipient-notif-badge');
            badge.classList.add('d-none');
            badge.textContent = '';
        });
    });
});
</script>