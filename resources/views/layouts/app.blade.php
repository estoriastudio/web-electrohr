<!DOCTYPE html>
<html lang="en">

<head>
    <!-- Title Meta -->
    <meta charset="utf-8" />
    <title>Bienvenido | Intranet ElectroHR</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="A fully responsive premium admin dashboard template, Real Estate Management Admin Template" />
    <meta name="author" content="Techzaa" />
    <meta http-equiv="X-UA-Compatible" content="IE=edge" />

    <!-- App favicon -->
    <link rel="icon" type="image/png" href="{{ asset('favicon-96x96.png') }}" sizes="96x96" />
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}" />
    <link rel="shortcut icon" href="{{ asset('favicon.ico') }}" />
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}" />
    <meta name="apple-mobile-web-app-title" content="ElectroHR" />
    <link rel="manifest" href="{{ asset('site.webmanifest') }}" />

    <!-- Vendor css (Require in all Page) -->
    <link href="{{ asset('assets/css/vendor.min.css') }}" rel="stylesheet" type="text/css" />

    <!-- Icons css (Require in all Page) -->
    <link href="{{ asset('assets/css/icons.min.css') }}" rel="stylesheet" type="text/css" />

    <!-- App css (Require in all Page) -->
    <link href="{{ asset('assets/css/app.css') }}" rel="stylesheet" type="text/css" />
    <link href="{{ asset('assets/css/erp-ui.css') }}?v={{ filemtime(public_path('assets/css/erp-ui.css')) }}" rel="stylesheet" type="text/css" />

    <!-- Theme Config js (Require in all Page) -->
    <script src="{{ asset('assets/js/config.min.js') }}"></script>

    <meta name="csrf-token" content="{{ csrf_token() }}">

    <style>
        .app-list-table thead th {
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: .02em;
        }
        .app-list-table tbody td {
            font-size: 13px;
            white-space: nowrap;
        }
        .hover-marquee {
            --marquee-width: 210px;
            max-width: var(--marquee-width);
            overflow: hidden;
            white-space: nowrap;
        }
        .hover-marquee .track {
            display: inline-flex;
            gap: 1.5rem;
            min-width: 100%;
        }
        .hover-marquee:not(:hover) .track {
            display: block;
        }
        .hover-marquee:not(:hover) .track span + span {
            display: none;
        }
        .hover-marquee:not(:hover) .track span {
            display: block;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .hover-marquee:hover .track {
            animation: table-hover-marquee 9s linear infinite;
        }
        @keyframes table-hover-marquee {
            from { transform: translateX(0); }
            to { transform: translateX(calc(-50% - 0.75rem)); }
        }
    </style>

    @stack('styles')
</head>

<body>
     <!-- START Wrapper -->
     <div class="wrapper">
          <!-- ========== Topbar Start ========== -->
          @include('layouts.partials._topbar')
          @include('layouts.partials._sidebar')
          <!-- ========== Topbar End ========== -->

          @include('layouts.partials._navbar')
          
          <!-- ==================================================== -->
          <!-- Start right Content here -->
          <!-- ==================================================== -->
          <div class="page-content">

               <!-- Start Container Fluid -->
               <div class="container-fluid">
                    
                    <!-- Start here.... -->
                    <!-- ========== Page Title Start ========== -->
                    <div class="row">
                        <div class="col-12">
                            <div class="page-title-box">
                                <h4 class="mb-0 fw-semibold">@yield('page_title', 'Dashboard')</h4>
                                <ol class="breadcrumb mb-0">
                                    @yield('breadcrumbs')
                                </ol>
                            </div>
                        </div>
                    </div>
                    <!-- ========== Page Title End ========== -->

                    @inject('accessSimulation', 'App\Services\AccessSimulation')
                    @if ($accessSimulation->isActive())
                        <div class="alert alert-warning d-flex flex-wrap align-items-center justify-content-between gap-2" role="status">
                            <div>
                                <i class="ri-user-shared-line me-1"></i>
                                @if ($accessSimulation->simulatedUser())
                                    Estás navegando como <strong>{{ $accessSimulation->simulatedUser()->name }}</strong>
                                    ({{ $accessSimulation->roleName() ?: 'sin rol' }}). Lo que guardes queda a su nombre.
                                @else
                                    Estás viendo el sistema como <strong>{{ $accessSimulation->roleName() }}</strong> con tu usuario.
                                    Los listados por proyecto u obra asignados pueden salir vacíos: para verlos, elige también un usuario.
                                @endif
                            </div>
                            <form method="POST" action="{{ route('access_simulation.stop') }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-warning btn-sm">Volver a admin</button>
                            </form>
                        </div>
                    @endif

                    @yield('content')
               </div>
               <!-- End Container Fluid -->

               <!-- ========== Footer Start ========== -->
               @include('layouts.partials._footer')
               
               <!-- ========== Footer End ========== -->

          </div>
          <!-- ==================================================== -->
          <!-- End Page Content -->
          <!-- ==================================================== -->

     </div>
     <!-- END Wrapper -->

    @if ($errors->any() || session('error'))
    <div class="modal fade" id="validationFeedbackModal" tabindex="-1" aria-labelledby="validationFeedbackModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="validationFeedbackModalLabel">
                        <i class="ri-error-warning-line text-danger me-1"></i>No se pudo completar la operación
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    @if (session('error'))
                        <div class="alert alert-danger mb-{{ $errors->any() ? '3' : '0' }}" role="alert">
                            {{ session('error') }}
                        </div>
                    @endif
                    @if ($errors->any())
                        <ul class="mb-0 ps-3">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    @endif
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-primary" data-bs-dismiss="modal">Entendido</button>
                </div>
            </div>
        </div>
    </div>
    @endif

     <!-- Vendor Javascript (Require in all Page) -->
     <script src="{{ asset('assets/js/vendor.js') }}"></script>

     <!-- jQuery CDN -->
     <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

     <!-- App Javascript (Require in all Page) -->
     <script src="{{ asset('assets/js/app.js') }}"></script>
     <script src="{{ asset('assets/js/erp-ui.js') }}?v={{ filemtime(public_path('assets/js/erp-ui.js')) }}"></script>

    @if ($errors->any() || session('error'))
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var modalElement = document.getElementById('validationFeedbackModal');
            if (modalElement) {
                bootstrap.Modal.getOrCreateInstance(modalElement).show();
            }
        });
    </script>
    @endif

    @stack('scripts')
</body>

</html>