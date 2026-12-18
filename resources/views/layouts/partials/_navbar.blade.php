<!-- ========== App Menu Start ========== -->
<div class="main-nav">
    <!-- Sidebar Logo -->
    <div class="logo-box">
        <a href="{{ route('dashboard') }}" class="logo-dark">
            <img src="{{ asset('assets/images/logo-sm.png') }}" class="logo-sm" alt="logo sm">
            <img src="{{ asset('assets/images/logo-dark.png') }}" class="logo-lg" alt="logo dark">
        </a>

        <a href="{{ route('dashboard') }}" class="logo-light">
            <img src="{{ asset('assets/images/logo-sm.png') }}" class="logo-sm" alt="logo sm">
            <img src="{{ asset('assets/images/logo-light.png') }}" class="logo-lg" alt="logo light">
        </a>
    </div>

    <!-- Menu Toggle Button (sm-hover) -->
    <button type="button" class="button-sm-hover" aria-label="Show Full Sidebar">
        <i class="ri-menu-2-line fs-24 button-sm-hover-icon"></i>
    </button>

    <div class="scrollbar" data-simplebar>
        <ul class="navbar-nav" id="navbar-nav">
            <li class="menu-title">Menu</li>

            <li class="nav-item">
                <a class="nav-link" href="{{ auth()->user()->hasRole('supplier_portal_access') ? route('supplier_portal.dashboard') : route('dashboard') }}">
                    <span class="nav-icon">
                        <i class="ri-dashboard-2-line"></i>
                    </span>
                    <span class="nav-text">Vista General</span>
                </a>
            </li>

            @hasanyrole('supplier_portal_access')
            <li class="menu-title">Portal Proveedor</li>

            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('supplier_portal.purchase_orders.*') ? 'active' : '' }}"
                   href="{{ route('supplier_portal.purchase_orders.index') }}">
                    <span class="nav-icon">
                        <i class="ri-file-list-3-line"></i>
                    </span>
                    <span class="nav-text">Mis Órdenes de Compra</span>
                </a>
            </li>

            @if ($hasMaterialVouchers)
                <li class="nav-item">
                    <a class="nav-link {{ request()->routeIs('supplier_portal.material_vouchers.*') ? 'active' : '' }}"
                       href="{{ route('supplier_portal.material_vouchers.index') }}">
                        <span class="nav-icon">
                            <i class="ri-receipt-line"></i>
                        </span>
                        <span class="nav-text">Mis Vales de Material</span>
                    </a>
                </li>
            @endif

            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('supplier_portal.account_statement.*') ? 'active' : '' }}"
                   href="{{ route('supplier_portal.account_statement.index') }}">
                    <span class="nav-icon">
                        <i class="ri-bank-card-line"></i>
                    </span>
                    <span class="nav-text">Estado de Cuenta</span>
                </a>
            </li>
            @endhasanyrole

            {{-- Fase 3: espacios propios --}}
            @can('direction_authorizations.authorize')
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('direction.inbox') ? 'active' : '' }}" href="{{ route('direction.inbox') }}">
                    <span class="nav-icon"><i class="ri-inbox-archive-line"></i></span>
                    <span class="nav-text">Bandeja de Dirección</span>
                    @if(($paymentsToAuthorizeCount ?? 0) > 0)
                        <span class="badge bg-warning badge-pill">{{ $paymentsToAuthorizeCount }}</span>
                    @endif
                </a>
            </li>
            @endcan

            @if(auth()->user()->can('suppliers.view') || (! auth()->user()->hasRole('supplier_portal_access') && auth()->user()->can('supplier_account_statements.view')))
                    <li class="nav-item">
                        <a class="nav-link menu-arrow {{ request()->routeIs('suppliers.*') ? 'active' : '' }}"
                           href="#sidebarSuppliers" data-bs-toggle="collapse" role="button"
                           aria-expanded="{{ request()->routeIs('suppliers.*') ? 'true' : 'false' }}" aria-controls="sidebarSuppliers">
                            <span class="nav-icon">
                                <i class="ri-shapes-line"></i>
                            </span>
                            <span class="nav-text">Proveedores</span>
                        </a>
                        <div class="collapse {{ request()->routeIs('suppliers.*') ? 'show' : '' }}" id="sidebarSuppliers">
                            <ul class="nav sub-navbar-nav">
                                @can('suppliers.view')
                                <li class="sub-nav-item">
                                    <a class="sub-nav-link {{ request()->routeIs('suppliers.*') && !request()->routeIs('suppliers.account_statement.*') ? 'active' : '' }}"
                                       href="{{ route('suppliers.index') }}">Listado</a>
                                </li>
                                @endcan
                                @unlessrole('supplier_portal_access')
                                @can('supplier_account_statements.view')
                                <li class="sub-nav-item">
                                    <a class="sub-nav-link {{ request()->routeIs('suppliers.account_statement.*') ? 'active' : '' }}"
                                       href="{{ route('suppliers.account_statement.index') }}">Estado de Cuenta</a>
                                </li>
                                @endcan
                                @endunlessrole
                            </ul>
                        </div>
                    </li>
            @endif

            @can('mobile_assets.view')
                    <li class="nav-item">
                        <a class="nav-link" href="{{ route('mobile_assets.index') }}">
                            <span class="nav-icon">
                                <i class="ri-shapes-line"></i>
                            </span>
                            <span class="nav-text">Bienes Móviles</span>
                        </a>
                    </li>
            @endcan

            @canany(['tools.view', 'tool_controls.view', 'tool_categories.view'])
                    <li class="nav-item">
                        <a class="nav-link menu-arrow {{ request()->routeIs('tools.*') || request()->routeIs('tool_categories.*') ? 'active' : '' }}" href="#sidebarTools" data-bs-toggle="collapse" role="button" aria-expanded="false" aria-controls="sidebarTools">
                            <span class="nav-icon">
                                <i class="ri-hammer-line"></i>
                            </span>
                            <span class="nav-text"> Herramientas </span>
                        </a>
                        <div class="collapse" id="sidebarTools">
                            <ul class="nav sub-navbar-nav">
                                @can('tools.view')
                                <li class="sub-nav-item">
                                    <a class="sub-nav-link {{ request()->routeIs('tools.*') ? 'active' : '' }}" href="{{ route('tools.index') }}">Registro</a>
                                </li>
                                @endcan
                                @can('tool_controls.view')
                                <li class="sub-nav-item">
                                    <a class="sub-nav-link {{ request()->routeIs('tool_controls.*') ? 'active' : '' }}" href="{{ route('tool_controls.index') }}">Control de uso</a>
                                </li>
                                @endcan
                                @can('tool_categories.view')
                                <li class="sub-nav-item">
                                    <a class="sub-nav-link {{ request()->routeIs('tool_categories.*') ? 'active' : '' }}" href="{{ route('tool_categories.index') }}">Categorias</a>
                                </li>
                                @endcan
                            </ul>
                        </div>
                    </li>
            @endcanany

            @if($canSeeAllProjects)
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('projects.*', 'project_works.*') ? 'active' : '' }}" href="{{ route('projects.index') }}">
                    <span class="nav-icon">
                        <i class="ri-building-2-line"></i>
                    </span>
                    <span class="nav-text">Proyectos</span>
                    @if($activeProjectsCount > 0)
                        <span class="badge bg-success badge-pill">{{ $activeProjectsCount }}</span>
                    @endif
                </a>
            </li>
            @endif

            @if($showMyProjects)
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('my-projects.*') ? 'active' : '' }}" href="{{ route('my-projects.index') }}">
                    <span class="nav-icon">
                        <i class="ri-building-2-line"></i>
                    </span>
                    <span class="nav-text">Mis Proyectos</span>
                    @if($myActiveProjectsCount > 0)
                        <span class="badge bg-success badge-pill">{{ $myActiveProjectsCount }}</span>
                    @endif
                </a>
            </li>
            @endif

            {{-- Fase 4: confirmar en obra lo que envía Almacén --}}
            @can('site_delivery_confirmations.view')
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('site_deliveries.*') ? 'active' : '' }}" href="{{ route('site_deliveries.index') }}">
                    <span class="nav-icon"><i class="ri-truck-line"></i></span>
                    <span class="nav-text">Entregas en obra</span>
                </a>
            </li>
            @endcan

            @php
                $hrMenuUser = auth()->user();
                $hrMenuAdmin = $hrMenuUser->hasRole('admin');
                $hrMenuWorkers = $hrMenuAdmin || $hrMenuUser->hasAnyRole(['Supervisor', 'Gerente de Proyecto', 'RH Jefe', 'Recursos Humanos', 'RH Ayudante']);
                $hrMenuMyWorkers = $hrMenuUser->hasAnyRole(['Supervisor', 'Gerente de Proyecto']);
                $hrMenuPayrollReview = $hrMenuUser->canAny(['hr_payroll_review.view', 'hr_payroll.view']);
                $hrMenuPayrollHr = $hrMenuUser->canAny(['hr_payroll.view', 'hr_payroll.update']) && $hrMenuUser->can('hr_amounts.view');
                $hrMenuDispersion = $hrMenuUser->can('hr_amounts.view') && $hrMenuUser->canAny(['hr_payroll.view', 'hr_payroll.authorize']);
                $hrMenuPeopleReport = $hrMenuUser->can('hr_reports.view') && $hrMenuUser->can('hr_amounts.view');
            @endphp
            @if($hrMenuPayrollReview || $hrMenuPayrollHr || $hrMenuDispersion || $hrMenuPeopleReport || ($hrMenuWorkers && $hrMenuUser->can('hr_workers.view')) || ($hrMenuAdmin && $hrMenuUser->canAny(['hr_worker_groups.view', 'hr_terminations.view', 'hr_position_categories.view'])) || ($hrMenuUser->can('hr_loans.view') && $hrMenuUser->can('hr_amounts.view')) || $hrMenuUser->canAny(['hr_vacations.view', 'hr_vacations.create', 'hr_vacations.authorize', 'hr_payroll_settings.view', 'hr_assignments.view', 'hr_release_requests.view', 'hr_attendances.view', 'hr_overtime.create', 'hr_overtime.authorize', 'hr_rest_requests.view', 'hr_rest_requests.authorize', 'hr_rest_requests.create', 'hr_controls.view', 'hr_movements_report.view', 'hr_audit_log.view']))
            <li class="menu-title">Recursos Humanos</li>

            @if($hrMenuPayrollReview)
                <li class="nav-item">
                    <a @class(['nav-link', 'active' => request()->routeIs('human_resources.payroll-projects.index', 'human_resources.payroll-projects.show')]) href="{{ route('human_resources.payroll-projects.index') }}">
                        <span class="nav-icon"><i class="ri-survey-line"></i></span>
                        <span class="nav-text">Revisión de incidencias</span>
                    </a>
                </li>
            @endif
            @if($hrMenuPayrollHr)
                <li class="nav-item">
                    <a @class(['nav-link', 'active' => request()->routeIs('human_resources.payroll-projects.hr')]) href="{{ route('human_resources.payroll-projects.hr') }}">
                        <span class="nav-icon"><i class="ri-money-dollar-circle-line"></i></span>
                        <span class="nav-text">Nómina de RH jefe</span>
                    </a>
                </li>
            @endif

            @if($hrMenuDispersion)
                <li class="nav-item">
                    <a @class(['nav-link', 'active' => request()->routeIs('human_resources.payroll-periods.authorization')]) href="{{ route('human_resources.payroll-periods.authorization') }}">
                        <span class="nav-icon"><i class="ri-bank-line"></i></span>
                        <span class="nav-text">Autorización de dispersión</span>
                    </a>
                </li>
            @endif
            @if($hrMenuPeopleReport)
                <li class="nav-item">
                    <a @class(['nav-link', 'active' => request()->routeIs('human_resources.payroll.people*')]) href="{{ route('human_resources.payroll.people') }}">
                        <span class="nav-icon"><i class="ri-group-line"></i></span>
                        <span class="nav-text">Por persona</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a @class(['nav-link', 'active' => request()->routeIs('human_resources.payroll.costs*')]) href="{{ route('human_resources.payroll.costs') }}">
                        <span class="nav-icon"><i class="ri-bar-chart-box-line"></i></span>
                        <span class="nav-text">Costos</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a @class(['nav-link', 'active' => request()->routeIs('human_resources.payroll.integrity')]) href="{{ route('human_resources.payroll.integrity') }}">
                        <span class="nav-icon"><i class="ri-shield-check-line"></i></span>
                        <span class="nav-text">Integridad</span>
                    </a>
                </li>
            @endif

            @if($hrMenuWorkers)
            @can('hr_workers.view')
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('human_resources.workers.*') ? 'active' : '' }}" href="{{ route('human_resources.workers.index') }}">
                    <span class="nav-icon">
                        <i class="ri-user-3-line"></i>
                    </span>
                    <span class="nav-text">{{ $hrMenuMyWorkers ? 'Mis trabajadores' : 'Trabajadores' }}</span>
                </a>
            </li>
            @endcan
            @endif

            @if($hrMenuUser->can('hr_loans.view') && $hrMenuUser->can('hr_amounts.view'))
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('human_resources.worker-loans.*', 'human_resources.payout-methods.*') ? 'active' : '' }}" href="{{ route('human_resources.worker-loans.index') }}">
                    <span class="nav-icon"><i class="ri-bank-card-line"></i></span>
                    <span class="nav-text">Préstamos y caja de ahorro</span>
                </a>
            </li>
            <li class="nav-item">
                <a @class(['nav-link', 'active' => request()->routeIs('human_resources.standing-deductions.*')]) href="{{ route('human_resources.standing-deductions.index') }}">
                    <span class="nav-icon"><i class="ri-safe-2-line"></i></span>
                    <span class="nav-text">Caja de ahorro</span>
                </a>
            </li>
            @endif

            @canany(['hr_assignments.view', 'hr_workers.update'])
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('human_resources.worker-assignments.*') && !in_array(request()->query('tab'), ['releases', 'late_overtime', 'rests', 'vacations'], true) ? 'active' : '' }}" href="{{ route('human_resources.worker-assignments.index', auth()->user()->can('hr_assignments.view') ? [] : ['tab' => 'altas']) }}">
                    <span class="nav-icon"><i class="ri-user-location-line"></i></span>
                    <span class="nav-text">Bandeja de personal</span>
                </a>
            </li>
            @endcanany

            @can('hr_attendances.view')
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('human_resources.daily-attendance.*') ? 'active' : '' }}" href="{{ auth()->user()->hasFullAccessScope('hr_attendances', 'update') ? route('human_resources.daily-attendance.general') : route('human_resources.daily-attendance.index') }}">
                    <span class="nav-icon"><i class="ri-calendar-check-line"></i></span>
                    <span class="nav-text">Asistencias</span>
                </a>
            </li>
            @endcan

            @can('hr_controls.view')
            @php($hrControlsCount = app(\App\Services\AttendanceControlsService::class)->inconsistencyCount())
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('human_resources.controls.index') ? 'active' : '' }}" href="{{ route('human_resources.controls.index') }}">
                    <span class="nav-icon"><i class="ri-alarm-warning-line"></i></span>
                    <span class="nav-text">Incongruencias</span>
                    @if($hrControlsCount > 0)<span class="badge bg-warning badge-pill">{{ $hrControlsCount }}</span>@endif
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('human_resources.controls.weekly') ? 'active' : '' }}" href="{{ route('human_resources.controls.weekly') }}">
                    <span class="nav-icon"><i class="ri-calendar-check-line"></i></span>
                    <span class="nav-text">Controles semanales</span>
                </a>
            </li>
            @endcan

            @can('hr_movements_report.view')
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('human_resources.reports.staff-movements') ? 'active' : '' }}" href="{{ route('human_resources.reports.staff-movements') }}">
                    <span class="nav-icon"><i class="ri-bar-chart-line"></i></span>
                    <span class="nav-text">Altas y bajas</span>
                </a>
            </li>
            @endcan

            @can('hr_audit_log.view')
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('human_resources.audit-log') ? 'active' : '' }}" href="{{ route('human_resources.audit-log') }}">
                    <span class="nav-icon"><i class="ri-history-line"></i></span>
                    <span class="nav-text">Bitácora de RH</span>
                </a>
            </li>
            @endcan

            @can('hr_staff_requests.create')
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('human_resources.staff-requests.*') ? 'active' : '' }}" href="{{ route('human_resources.staff-requests.index') }}">
                    <span class="nav-icon"><i class="ri-user-add-line"></i></span>
                    <span class="nav-text">Solicitud de personal</span>
                </a>
            </li>
            @endcan

            @can('hr_release_requests.view')
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('human_resources.release-requests.*') || (request()->routeIs('human_resources.worker-assignments.index') && request()->query('tab') === 'releases') ? 'active' : '' }}" href="{{ route('human_resources.release-requests.index') }}">
                    <span class="nav-icon"><i class="ri-logout-box-r-line"></i></span>
                    <span class="nav-text">Salidas de Obra</span>
                </a>
            </li>
            @endcan

            @canany(['hr_overtime.create', 'hr_overtime.authorize'])
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('human_resources.late-overtime-requests.*') || (request()->routeIs('human_resources.worker-assignments.index') && request()->query('tab') === 'late_overtime') ? 'active' : '' }}" href="{{ route('human_resources.late-overtime-requests.index') }}">
                    <span class="nav-icon"><i class="ri-time-line"></i></span>
                    <span class="nav-text">HE fuera de plazo</span>
                </a>
            </li>
            @endcanany

            @canany(['hr_rest_requests.view', 'hr_rest_requests.authorize', 'hr_rest_requests.create'])
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('human_resources.rest-requests.*') || (request()->routeIs('human_resources.worker-assignments.index') && request()->query('tab') === 'rests') ? 'active' : '' }}" href="{{ route('human_resources.rest-requests.index') }}">
                    <span class="nav-icon"><i class="ri-calendar-event-line"></i></span>
                    <span class="nav-text">Descansos</span>
                </a>
            </li>
            @endcanany

            @canany(['hr_corrections.view', 'hr_corrections.authorize', 'hr_corrections.create'])
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('human_resources.attendance-corrections.*') ? 'active' : '' }}" href="{{ route('human_resources.attendance-corrections.index') }}">
                    <span class="nav-icon"><i class="ri-edit-2-line"></i></span>
                    <span class="nav-text">Correcciones de asistencia</span>
                </a>
            </li>
            @endcanany

            @if($hrMenuAdmin)
            @can('hr_worker_groups.view')
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('human_resources.worker-groups.*') ? 'active' : '' }}" href="{{ route('human_resources.worker-groups.index') }}">
                    <span class="nav-icon">
                        <i class="ri-team-line"></i>
                    </span>
                    <span class="nav-text">Cuadrillas</span>
                </a>
            </li>
            @endcan
            @endif

            @can('hr_vacations.view')
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('human_resources.worker-vacations.*') ? 'active' : '' }}" href="{{ route('human_resources.worker-vacations.index') }}">
                    <span class="nav-icon">
                        <i class="ri-calendar-event-line"></i>
                    </span>
                    <span class="nav-text">Vacaciones</span>
                </a>
            </li>
            @endcan

            @if($hrMenuAdmin)

            @can('hr_terminations.view')
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('human_resources.worker-terminations.*') ? 'active' : '' }}" href="{{ route('human_resources.worker-terminations.index') }}">
                    <span class="nav-icon">
                        <i class="ri-user-unfollow-line"></i>
                    </span>
                    <span class="nav-text">Bajas</span>
                </a>
            </li>
            @endcan

            @can('hr_position_categories.view')
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('human_resources.position-categories.*') ? 'active' : '' }}" href="{{ route('human_resources.position-categories.index') }}">
                    <span class="nav-icon">
                        <i class="ri-briefcase-4-line"></i>
                    </span>
                    <span class="nav-text">Categorías de puesto</span>
                </a>
            </li>
            @endcan
            @endif

            @can('hr_payroll_settings.view')
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('human_resources.payroll-settings.*') ? 'active' : '' }}" href="{{ route('human_resources.payroll-settings.index') }}">
                    <span class="nav-icon"><i class="ri-settings-3-line"></i></span>
                    <span class="nav-text">Configuración de nómina</span>
                </a>
            </li>
            @endcan

            @endif

            @canany(['material_requests.view', 'material_vouchers.view', 'material_voucher_authorizations.authorize', 'material_request_changes.view', 'material_request_queue.view'])
            <li class="menu-title">Almacén</li>

            {{-- Gerente y Supervisor ven sus SOLMAT en Mis Proyectos. --}}
            @if(auth()->user()->can('material_requests.view') && auth()->user()->hasFullAccessScope('material_requests'))
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('material_requests.*') ? 'active' : '' }}"
                   href="{{ route('material_requests.index') }}">
                    <span class="nav-icon">
                        <i class="ri-file-add-line"></i>
                    </span>
                    <span class="nav-text">SOLMATs</span>
                </a>
            </li>
            @endif

            @can('material_vouchers.view')
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('material_vouchers.*') && ! request()->routeIs('material_vouchers.pending_authorization') ? 'active' : '' }}"
                   href="{{ route('material_vouchers.index') }}">
                    <span class="nav-icon">
                        <i class="ri-receipt-line"></i>
                    </span>
                    <span class="nav-text">Vales de Material</span>
                </a>
            </li>
            @endcan

            @can('material_voucher_authorizations.authorize')
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('material_vouchers.pending_authorization') ? 'active' : '' }}"
                   href="{{ route('material_vouchers.pending_authorization') }}">
                    <span class="nav-icon">
                        <i class="ri-quill-pen-line"></i>
                    </span>
                    <span class="nav-text">Vales por autorizar</span>
                    @if(($vouchersToAuthorizeCount ?? 0) > 0)
                        <span class="badge bg-info badge-pill">{{ $vouchersToAuthorizeCount }}</span>
                    @endif
                </a>
            </li>
            @endcan

            @can('material_request_changes.view')
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('material_request_changes.*') ? 'active' : '' }}"
                   href="{{ route('material_request_changes.index') }}">
                    <span class="nav-icon">
                        <i class="ri-edit-circle-line"></i>
                    </span>
                    <span class="nav-text">Cambios SOLMAT</span>
                    @if(($materialRequestChangesPendingCount ?? 0) > 0)
                        <span class="badge bg-warning badge-pill">{{ $materialRequestChangesPendingCount }}</span>
                    @endif
                </a>
            </li>
            @endcan

            @can('material_request_queue.view')
                <li class="nav-item">
                    <a class="nav-link {{ request()->routeIs('warehouse.solmat_pile') ? 'active' : '' }}"
                       href="{{ route('warehouse.solmat_pile') }}">
                        <span class="nav-icon">
                            <i class="ri-inbox-2-line"></i>
                        </span>
                        <span class="nav-text">Pila SOLMAT</span>
                    </a>
                </li>
            @endcan
            @endcanany

            @can('purchase_order_receipts.register')
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('purchase_orders.delivery_report') ? 'active' : '' }}"
                   href="{{ route('purchase_orders.delivery_report') }}">
                    <span class="nav-icon">
                        <i class="ri-file-list-3-line"></i>
                    </span>
                    <span class="nav-text">Buscar OCs</span>
                </a>
            </li>
            @endcan

            @canany(['stocks.view', 'stock_entries.view', 'stock_exits.view'])
            <li class="menu-title">Inventario</li>
            @can('stocks.view')
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('stocks.index') ? 'active' : '' }}" href="{{ route('stocks.index') }}">
                    <span class="nav-icon"><i class="ri-archive-line"></i></span>
                    <span class="nav-text">Consulta</span>
                </a>
            </li>
            @endcan
            @can('stock_entries.view')
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('stocks.entries.*') ? 'active' : '' }}" href="{{ route('stocks.entries.index') }}">
                    <span class="nav-icon"><i class="ri-inbox-line"></i></span>
                    <span class="nav-text">Entradas</span>
                </a>
            </li>
            @endcan
            @can('stock_exits.view')
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('stocks.exits.*') ? 'active' : '' }}" href="{{ route('stocks.exits.index') }}">
                    <span class="nav-icon"><i class="ri-arrow-right-circle-line"></i></span>
                    <span class="nav-text">Salidas</span>
                </a>
            </li>
            @endcan
            @endcanany

            @unlessrole('supplier_portal_access')
            @canany(['purchase_requests.view', 'purchase_request_changes.view', 'purchase_request_queue.view', 'purchasing_workload.view', 'purchase_orders.view', 'event_followups.view'])
            <li class="menu-title">Compras</li>
            @endcanany
            @endunlessrole

            {{-- Gerente y Supervisor consultan SOLCOM y OC de sus proyectos en Mis Proyectos. --}}
            @if(auth()->user()->can('purchase_requests.view') && auth()->user()->hasFullAccessScope('purchase_requests'))
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('purchase_requests.*') ? 'active' : '' }}"
                   href="{{ route('purchase_requests.index') }}">
                    <span class="nav-icon">
                        <i class="ri-shopping-cart-2-line"></i>
                    </span>
                    <span class="nav-text">SOLCOMs</span>
                </a>
            </li>
            @endif

            @can('purchase_request_changes.view')
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('purchase_request_changes.*') ? 'active' : '' }}"
                   href="{{ route('purchase_request_changes.index') }}">
                    <span class="nav-icon">
                        <i class="ri-edit-circle-line"></i>
                    </span>
                    <span class="nav-text">Cambios SOLCOM</span>
                    @if(($purchaseRequestChangesPendingCount ?? 0) > 0)
                        <span class="badge bg-warning badge-pill">{{ $purchaseRequestChangesPendingCount }}</span>
                    @endif
                </a>
            </li>
            @endcan

            @can('purchase_request_queue.view')
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('purchasing.solcom_pile') ? 'active' : '' }}"
                   href="{{ route('purchasing.solcom_pile') }}">
                    <span class="nav-icon">
                        <i class="ri-stack-line"></i>
                    </span>
                    <span class="nav-text">Pila SOLCOM</span>
                </a>
            </li>
            @endcan

            @can('event_followups.view')
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('event_followups.*') ? 'active' : '' }}" href="{{ route('event_followups.index') }}">
                    <span class="nav-icon"><i class="ri-route-line"></i></span>
                    <span class="nav-text">Seguimiento de eventos</span>
                </a>
            </li>
            @endcan

            @can('purchasing_workload.view')
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('purchasing.workload') ? 'active' : '' }}"
                   href="{{ route('purchasing.workload') }}">
                    <span class="nav-icon">
                        <i class="ri-bar-chart-grouped-line"></i>
                    </span>
                    <span class="nav-text">Carga de Trabajo</span>
                </a>
            </li>
            @endcan

            @if(auth()->user()->hasFullAccessScope('purchase_orders') || auth()->user()->can('purchase_orders.create'))
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('purchase_orders.*') ? 'active' : '' }}"
                   href="{{ route('purchase_orders.index') }}">
                    <span class="nav-icon">
                        <i class="ri-file-list-3-line"></i>
                    </span>
                    <span class="nav-text">Órdenes de Compra</span>
                </a>
            </li>
            @endif

            

            @canany(['invoices.view', 'invoice_intake.view'])
            <li class="nav-item">
                <a class="nav-link menu-arrow {{ request()->routeIs('invoices.*', 'payments.alta_facturas') ? 'active' : '' }}" href="#sidebarInvoices" data-bs-toggle="collapse" role="button" aria-expanded="{{ request()->routeIs('invoices.*', 'payments.alta_facturas') ? 'true' : 'false' }}" aria-controls="sidebarInvoices">
                    <span class="nav-icon">
                        <i class="ri-file-list-3-line"></i>
                    </span>
                    <span class="nav-text">Facturas</span>
                </a>
                <div class="collapse {{ request()->routeIs('invoices.*', 'payments.alta_facturas') ? 'show' : '' }}" id="sidebarInvoices">
                    <ul class="nav sub-navbar-nav">
                        @can('invoice_intake.view')
                        <li class="sub-nav-item">
                            <a class="sub-nav-link {{ request()->routeIs('payments.alta_facturas') ? 'active' : '' }}" href="{{ route('payments.alta_facturas') }}">Alta de facturas</a>
                        </li>
                        @endcan
                        @can('invoices.view')
                        <li class="sub-nav-item">
                            <a class="sub-nav-link {{ request()->routeIs('invoices.*') && request('payment_condition') === 'contado' ? 'active' : '' }}" href="{{ route('invoices.index', ['payment_condition' => 'contado']) }}">Contado</a>
                        </li>
                        <li class="sub-nav-item">
                            <a class="sub-nav-link {{ request()->routeIs('invoices.*') && request('payment_condition') === 'credito' ? 'active' : '' }}" href="{{ route('invoices.index', ['payment_condition' => 'credito']) }}">Crédito</a>
                        </li>
                        <li class="sub-nav-item">
                            <a class="sub-nav-link {{ request()->routeIs('invoices.*') && !in_array(request('payment_condition'), ['contado', 'credito'], true) ? 'active' : '' }}" href="{{ route('invoices.index') }}">Ver Todas</a>
                        </li>
                        @endcan
                    </ul>
                </div>
            </li>
            @endcanany

            @canany(['payment_authorizations.view', 'payments_payable.view', 'payments_paid.view'])
            <li class="menu-title">Pagos</li>
                @can('payment_authorizations.view')
                <li class="nav-item">
                    <a class="nav-link {{ request()->routeIs('payments.index') || request()->routeIs('payments.interactive') ? 'active' : '' }}"
                    href="{{ route('payments.index') }}">
                        <span class="nav-icon">
                            <i class="ri-shield-check-line"></i>
                        </span>
                        <span class="nav-text">Autorizaciones</span>
                        @if(($paymentsToAuthorizeCount ?? 0) > 0)
                            <span class="badge bg-warning badge-pill">{{ $paymentsToAuthorizeCount }}</span>
                        @endif
                    </a>
                </li>
                @endcan

                @can('payments_payable.view')
                <li class="nav-item">
                    <a class="nav-link {{ request()->routeIs('payments.payable') ? 'active' : '' }}"
                    href="{{ route('payments.payable') }}">
                        <span class="nav-icon">
                            <i class="ri-money-dollar-circle-line"></i>
                        </span>
                        <span class="nav-text">Por Pagar</span>
                        @if(($paymentsToPayCount ?? 0) > 0)
                            <span class="badge bg-info badge-pill">{{ $paymentsToPayCount }}</span>
                        @endif
                    </a>
                </li>
                @endcan

                @can('payments_paid.view')
                <li class="nav-item">
                    <a class="nav-link {{ request()->routeIs('payments.paid') ? 'active' : '' }}" href="{{ route('payments.paid') }}">
                        <span class="nav-icon">
                            <i class="ri-file-chart-line"></i>
                        </span>
                        <span class="nav-text">Pagado</span>
                    </a>
                </li>
                @endcan
            @endcanany

            @canany(['concepts.view', 'awarded_prices.view', 'concept_categories.view', 'users.view', 'notifications_audit.view'])
            <li class="menu-title">Configuración</li>

                @canany(['concepts.view', 'awarded_prices.view', 'concept_categories.view'])

                <li class="nav-item">
                    <a class="nav-link menu-arrow {{ request()->routeIs('concepts.*') || request()->routeIs('concept_categories.*') ? 'active' : '' }}" href="#sidebarConcepts" data-bs-toggle="collapse" role="button" aria-expanded="false" aria-controls="sidebarConcepts">
                        <span class="nav-icon">
                            <i class="ri-pages-line"></i>
                        </span>
                        <span class="nav-text"> Suministros </span>
                    </a>
                    <div class="collapse" id="sidebarConcepts">
                        <ul class="nav sub-navbar-nav">
                            @can('concepts.view')
                            <li class="sub-nav-item">
                                <a class="sub-nav-link {{ request()->routeIs('concepts.*') ? 'active' : '' }}" href="{{ route('concepts.index') }}">Conceptos</a>
                            </li>
                            @endcan
                            @can('awarded_prices.view')
                            <li class="sub-nav-item">
                                <a class="sub-nav-link {{ request()->routeIs('concepts.awarded_prices') ? 'active' : '' }}" href="{{ route('concepts.awarded_prices') }}">Precios adjudicados</a>
                            </li>
                            @endcan
                            @can('concept_categories.view')
                            <li class="sub-nav-item">
                                <a class="sub-nav-link {{ request()->routeIs('concept_categories.*') ? 'active' : '' }}" href="{{ route('concept_categories.index') }}">Familias</a>
                            </li>
                            @endcan
                        </ul>
                    </div>
                </li>
                @endcanany

                @can('users.view')
                <li class="nav-item">
                    <a class="nav-link" href="{{ route('usuarios.index') }}">
                        <span class="nav-icon">
                            <i class="ri-pages-line"></i>
                        </span>
                        <span class="nav-text">Usuarios</span>
                    </a>
                </li>
                @endcan

                @can('notifications_audit.view')
                <li class="nav-item">
                    <a class="nav-link" href="{{ route('notifications.index') }}">
                        <span class="nav-icon">
                            <i class="ri-shapes-line"></i>
                        </span>
                        <span class="nav-text">Notificaciones</span>
                        <span class="badge bg-danger badge-pill text-end">Hot</span>
                    </a>
                </li>
                @endcan
            @endcanany
        </ul>
    </div>
</div>
<script>
    // Secciones del menú colapsables (ajustes RH 2026-12-18). El estado se guarda en una cookie de sesión:
    // se comparte entre pestañas y se borra al cerrar el navegador. Corre aquí, justo después del menú, para que no parpadee.
    (function () {
        var nav = document.getElementById('navbar-nav');
        if (!nav) return;
        var cookieName = 'erp_sidebar_collapsed';
        var read = function () {
            var match = document.cookie.match(new RegExp('(?:^|; )' + cookieName + '=([^;]*)'));
            try { return match ? JSON.parse(decodeURIComponent(match[1])) : []; } catch (e) { return []; }
        };
        var write = function (list) {
            document.cookie = cookieName + '=' + encodeURIComponent(JSON.stringify(list)) + '; path=/; SameSite=Lax';
        };
        var collapsed = read();
        var titles = Array.prototype.filter.call(nav.children, function (el) { return el.classList.contains('menu-title'); });

        titles.forEach(function (title, index) {
            if (index === 0) return; // "Menu": Vista General siempre visible.
            var items = [];
            for (var el = title.nextElementSibling; el && !el.classList.contains('menu-title'); el = el.nextElementSibling) {
                if (el.tagName === 'LI') items.push(el);
            }
            if (!items.length) return;

            var name = title.textContent.trim();
            var hasActive = items.some(function (li) { return li.querySelector('.active'); });
            var label = document.createElement('span');
            label.textContent = name;
            var count = document.createElement('span');
            count.className = 'erp-section-count';
            count.textContent = items.length;
            title.textContent = '';
            title.appendChild(label);
            title.appendChild(count);
            title.classList.add('erp-section-toggle');
            title.setAttribute('role', 'button');
            title.setAttribute('tabindex', '0');
            title.setAttribute('title', 'Mostrar u ocultar ' + name);

            var apply = function (expanded) {
                title.setAttribute('aria-expanded', expanded ? 'true' : 'false');
                items.forEach(function (li) { li.classList.toggle('erp-section-collapsed', !expanded); });
            };
            // La sección de la página actual siempre se abre.
            apply(hasActive || collapsed.indexOf(name) === -1);

            var toggle = function () {
                var expanded = title.getAttribute('aria-expanded') !== 'true';
                apply(expanded);
                var list = read().filter(function (item) { return item !== name; });
                if (!expanded) list.push(name);
                write(list);
            };
            title.addEventListener('click', toggle);
            title.addEventListener('keydown', function (event) {
                if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); toggle(); }
            });
        });
    })();
</script>
<!-- ========== App Menu End ========== -->