@extends('layouts.app')

@section('page_title', 'OC #' . ($purchaseOrder->folio ?? $purchaseOrder->id) . ' — Orden de Compra')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Inicio</a></li>
    @if ($seesOnlyProjectOrders ?? false)
        <li class="breadcrumb-item"><a href="{{ route('my-projects.index') }}">Mis Proyectos</a></li>
    @else
        <li class="breadcrumb-item"><a href="{{ route('purchase_orders.index') }}">Órdenes de Compra</a></li>
    @endif
    <li class="breadcrumb-item active">OC #{{ $purchaseOrder->folio ?? $purchaseOrder->id }}</li>
@endsection

@section('content')

@if (session('success'))
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        {{ session('success') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
@endif

@if (session('warning'))
    <div class="alert alert-warning alert-dismissible fade show" role="alert">
        {{ session('warning') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
@endif

@if (session('error'))
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        {{ session('error') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
@endif

@if ($errors->any())
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <ul class="mb-0">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
@endif

@php
    $seesOnlyProjectOrders = $seesOnlyProjectOrders ?? false;
    $statusMap = [
        'emitida'    => ['label' => 'Emitida',    'class' => 'bg-info-subtle text-info'],
        'pendiente'  => ['label' => 'Pendiente',  'class' => 'bg-warning-subtle text-warning'],
        'autorizada' => ['label' => 'Autorizada', 'class' => 'bg-success-subtle text-success'],
    ];
    $s = $statusMap[$purchaseOrder->status] ?? ['label' => $purchaseOrder->status, 'class' => 'bg-secondary-subtle text-secondary'];

    $tipoLabel = $purchaseOrder->type === 'materiales_servicios' ? 'Materiales / Servicios' : 'Mantenimiento';
    $totalCubierto = $purchaseOrder->saldo_cubierto;
    $importeTotal  = $purchaseOrder->total_with_iva;
    $progressTotal = $importeTotal > 0
        ? min(100, round(($totalCubierto / $importeTotal) * 100, 1))
        : 0;

    $isAdmin = auth()->user()?->hasRole('admin') ?? false;
    // Edita la OC quien tiene E sin alcance (admin) o el comprador asignado con E (matriz: Compras, alcance own_buyer).
    $canManageOrder = auth()->user()->hasFullAccessScope('purchase_orders', 'update') || (auth()->user()->can('purchase_orders.update') && (int) $purchaseOrder->buyer_id === (int) auth()->id());
    $canRecordFulfillment = $canManageOrder;
    $fulfillmentLabels = \App\Models\PurchaseOrderMilestoneFulfillment::TYPE_LABELS;
    $fulfillmentEvidenceHints = \App\Models\PurchaseOrderMilestoneFulfillment::EVIDENCE_HINTS;
    $reopenFulfillmentModal = (old('_fulfillment_form') !== null && $errors->any())
        || $errors->has('item_ids') || $errors->has('item_ids.*') || $errors->has('delivery_evidence')
        || $errors->has('fulfillment_type') || $errors->has('fulfillment_evidence')
        || collect($errors->keys())->contains(fn ($k) => str_starts_with($k, 'quantities'));
    $fulfillmentOldType = old('fulfillment_type') ?: ($reopenFulfillmentModal ? 'physical' : null);
    $canRequestPaymentReactivation = auth()->user()->can('payment_authorizations.view');
    // Entregas y validación de hitos (matriz: Recepción de OC R y validación de hitos); el controlador aplica el alcance.
    // Pagos y montos pagados: solo quien consulta algún módulo de Pagos (Gerente y Supervisor no).
    $canSeePayments = auth()->user()->canAny(['payment_authorizations.view', 'payments_payable.view', 'payments_paid.view']);
    $canCorrectPaid = auth()->user()->can('payments_payable.update')
        && (auth()->user()->can('payment_authorizations.authorize') || auth()->user()->hasRole('Pagos'));
    $canRecordDeliveries = auth()->user()->canAny(['purchase_order_receipts.register', 'milestone_validations.authorize']);
    $canModifyPurchaseOrder = $purchaseOrder->status !== 'autorizada' || $isAdmin;
    $canCreateMilestone = $canModifyPurchaseOrder || $purchaseOrder->is_destajo;
    $orderedMilestones = $purchaseOrder->milestones->sortBy('id')->values();
    $orderedMilestones->each(fn ($milestone) => $milestone->setRelation('purchaseOrder', $purchaseOrder));
    $milestoneAllocatedTotal = round($orderedMilestones->sum(fn ($milestone) => $milestone->effective_amount), 2);
    $canAddMilestone = $importeTotal > 0 && $milestoneAllocatedTotal < $importeTotal - 0.009;
    $milestonePositionMap = $orderedMilestones->pluck('id')->flip()->map(fn ($idx) => $idx + 1);
    $groupedEvidences = $purchaseOrder->evidences
        ->sortByDesc('created_at')
        ->groupBy(fn ($e) => optional($e->created_at)->format('Y-m-d') ?? 'sin-fecha');
    $minDueDate = now()->format('Y-m-d');
    $conceptSearchType = $purchaseOrder->type === 'mantenimiento' ? 'mantenimiento' : 'materiales';
    $deliveryStatus = $purchaseOrder->delivery_status ?: ($purchaseOrder->is_delivered ? 'entregado' : 'por_entregar');
    $deliveryBadgeMap = [
        'por_entregar' => ['label' => 'Por entregar', 'class' => 'bg-warning-subtle text-warning', 'icon' => 'ri-truck-line'],
        'parcial' => ['label' => 'Entrega parcial', 'class' => 'bg-info-subtle text-info', 'icon' => 'ri-truck-line'],
        'entregado' => ['label' => 'Entregado', 'class' => 'bg-success-subtle text-success', 'icon' => 'ri-check-line'],
    ];
    $deliveryBadge = $deliveryBadgeMap[$deliveryStatus] ?? $deliveryBadgeMap['por_entregar'];
    $deliveryTotalItems = $purchaseOrder->items->count();
    $purchaseOrder->loadMissing('items.deliveries.evidence', 'items.deliveries.deliveredByUser');
    $deliveredItemsCount = $purchaseOrder->items->whereNotNull('delivered_at')->count();
    $creditTermsService = app(\App\Services\MilestoneCreditTerms::class);
    $eventStatuses = app(\App\Services\MilestoneEventStatus::class)->forMilestones($purchaseOrder->milestones);
    $economicSummary = app(\App\Services\PurchaseOrderEconomicSummary::class)->forOrder($purchaseOrder);
    $milestoneChecklists = app(\App\Services\PurchaseOrderMilestoneChecklist::class)->forMilestones($purchaseOrder->milestones);
    $deliveryProgress = $purchaseOrder->delivery_progress;
    $fmtQty = fn ($value) => rtrim(rtrim(number_format((float) $value, 4, '.', ''), '0'), '.') ?: '0';
    $hasItemDeliveries = (float) $purchaseOrder->items->sum('delivered_quantity') > 0;
    $pendingDeliveryItems = $purchaseOrder->items->whereNull('delivered_at');
    $supplier = $purchaseOrder->supplier;
    $primarySupplierContact = $supplier?->contacts->firstWhere('is_primary', true) ?? $supplier?->contacts->first();
    $supplierBankDetails = $supplier?->locations->first();
    $purchaseOrderPayments = $orderedMilestones
        ->flatMap(fn ($milestone) => $milestone->payments)
        ->sortBy('id')
        ->values();
@endphp

{{-- ── FLUJO DE EMISIÓN Y AUTORIZACIÓN ── --}}
@if (in_array($purchaseOrder->status, ['emitida', 'pendiente', 'autorizada']))
    <div id="purchaseOrderApproveAlert" class="alert {{ $purchaseOrder->status === 'autorizada' ? 'alert-success' : ($purchaseOrder->status === 'emitida' ? 'alert-warning' : 'alert-info') }} alert-dismissible d-flex align-items-start gap-3 mb-3 oc-approve-alert" role="alert">
        <i class="{{ $purchaseOrder->status === 'autorizada' ? 'ri-checkbox-circle-line text-success' : ($purchaseOrder->status === 'emitida' ? 'ri-shield-check-line text-warning' : 'ri-send-plane-line text-info') }} fs-22 mt-1"></i>
        <div class="flex-grow-1">
            <h6 class="alert-heading mb-1 fw-semibold">
                {{ $purchaseOrder->status === 'autorizada' ? 'Orden de compra autorizada' : ($purchaseOrder->status === 'emitida' ? 'Orden de compra pendiente de autorización' : 'Orden de compra pendiente de emisión') }}
            </h6>
            <p class="mb-0 fs-13">
                Esta OC se encuentra en estatus
                <span class="badge {{ $s['class'] }} py-1 px-2 fs-12 ms-1">{{ $s['label'] }}</span>.
                {{ $purchaseOrder->status === 'autorizada'
                    ? 'Puedes continuar manualmente con la siguiente orden pendiente.'
                    : ($purchaseOrder->status === 'emitida'
                        ? 'Requiere revisión y aprobación de un administrador antes de proceder con los pagos.'
                        : 'Compras debe emitirla antes de enviarla a autorización.') }}
            </p>
            @if ($isAdmin && ($purchaseOrder->status === 'emitida' || $purchaseOrder->status === 'autorizada'))
            <div class="d-flex flex-wrap align-items-center gap-2 mt-2">
                <span class="badge bg-dark-subtle text-dark py-1 px-2 fs-12">
                    Pendientes por autorizar: {{ $pendingAuthCount ?? 0 }}
                </span>
                @if (!empty($nextPendingPurchaseOrder))
                    <a href="{{ route('purchase_orders.show', $nextPendingPurchaseOrder->id) }}"
                       class="btn btn-sm btn-outline-dark py-1 px-2"
                       title="Ir a la siguiente OC pendiente">
                        <i class="ri-arrow-right-line me-1"></i>Siguiente
                    </a>
                @endif
            </div>
            @endif
        </div>
        @if ($purchaseOrder->status === 'pendiente')
        @if ($canManageOrder)
        <form action="{{ route('purchase_orders.emit', $purchaseOrder) }}" method="POST" class="align-self-center">
            @csrf @method('PATCH')
            <button type="submit" class="btn btn-primary btn-sm">
                <i class="ri-send-plane-line me-1"></i> Emitir OC
            </button>
        </form>
        @endif
        @elseif ($purchaseOrder->status === 'emitida')
        @can('purchase_orders.authorize')
        <button type="button" class="btn btn-success btn-sm align-self-center"
                data-bs-toggle="modal" data-bs-target="#modalApprovePurchaseOrder">
            <i class="ri-check-double-line me-1"></i> Autorizar OC
        </button>
        @endcan
        @endif
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
@endif

{{-- ── SOLICITUDES A DIRECCIÓN (Fase 4): cambio o cancelación de una OC autorizada ── --}}
@php
    $pendingChangeRequest = $purchaseOrder->pendingChangeRequest;
    $canAuthorizeOrders = auth()->user()->can('purchase_orders.authorize');
    $canRequestOrderChange = $canManageOrder && $purchaseOrder->status === 'autorizada' && ! $purchaseOrder->is_closed && ! $pendingChangeRequest;
    $resolvedChangeRequests = $purchaseOrder->changeRequests->where('status', '!=', 'pending');
    $showChangeRequestModal = $purchaseOrder->authorizedBy || $pendingChangeRequest || $canRequestOrderChange || $resolvedChangeRequests->isNotEmpty();
@endphp
@if ($showChangeRequestModal)
<div class="modal fade" id="modalChangeRequest" tabindex="-1" aria-labelledby="modalChangeRequestLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title" id="modalChangeRequestLabel"><i class="ri-shield-user-line me-1"></i>Solicitud de cambio</h5>
                    @if ($purchaseOrder->authorizedBy && $purchaseOrder->status === 'autorizada')
                        <span class="fs-12 text-muted">Autorización de Dirección: autorizada por {{ $purchaseOrder->authorizedBy->name }} · {{ $purchaseOrder->authorized_at?->format('d/m/Y H:i') }}</span>
                    @endif
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
        @if ($pendingChangeRequest)
            <div class="alert alert-warning mb-2">
                <div class="fw-semibold">{{ $pendingChangeRequest->typeLabel() }} solicitado por {{ $pendingChangeRequest->requestedBy?->name }} · {{ $pendingChangeRequest->created_at->format('d/m/Y H:i') }}</div>
                <div class="fs-13">{{ $pendingChangeRequest->reason }}</div>
            </div>
            @if ($canAuthorizeOrders)
                <div class="d-flex flex-wrap gap-2">
                    <form action="{{ route('purchase_orders.change_requests.approve', $pendingChangeRequest) }}" method="POST" class="d-flex gap-2 flex-grow-1"
                          onsubmit="return confirm('{{ $pendingChangeRequest->type === 'cancel' ? '¿Autorizar la cancelación? La OC se cancelará.' : '¿Autorizar el cambio? La OC regresará a Emitida.' }}')">
                        @csrf
                        <input type="text" name="decision_note" class="form-control form-control-sm" placeholder="Comentario (opcional)" maxlength="2000">
                        <button type="submit" class="btn btn-success btn-sm text-nowrap"><i class="ri-check-line me-1"></i>Autorizar</button>
                    </form>
                    <form action="{{ route('purchase_orders.change_requests.reject', $pendingChangeRequest) }}" method="POST" class="d-flex gap-2 flex-grow-1">
                        @csrf
                        <input type="text" name="decision_note" class="form-control form-control-sm" placeholder="Motivo del rechazo" required minlength="5" maxlength="2000">
                        <button type="submit" class="btn btn-outline-danger btn-sm text-nowrap"><i class="ri-close-line me-1"></i>Rechazar</button>
                    </form>
                </div>
            @else
                <p class="text-muted fs-13 mb-0">Espera la autorización de Dirección.</p>
            @endif
        @elseif ($canRequestOrderChange)
            <form action="{{ route('purchase_orders.change_requests.store', $purchaseOrder) }}" method="POST" class="row g-2 align-items-end">
                @csrf
                <div class="col-md-3">
                    <label class="form-label fs-12 mb-1">Solicitar a Dirección</label>
                    <select name="type" class="form-select form-select-sm" required>
                        <option value="change">Cambio de la OC</option>
                        @can('purchase_orders.cancel')
                            <option value="cancel">Cancelación de la OC</option>
                        @endcan
                    </select>
                </div>
                <div class="col-md-7">
                    <label class="form-label fs-12 mb-1">Motivo</label>
                    <input type="text" name="reason" class="form-control form-control-sm @error('reason') is-invalid @enderror" required minlength="10" maxlength="2000" value="{{ old('reason') }}">
                    @error('reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-2 d-grid">
                    <button type="submit" class="btn btn-sm btn-outline-primary">Enviar solicitud</button>
                </div>
            </form>
        @endif

        @if ($resolvedChangeRequests->isNotEmpty())
            <ul class="list-unstyled fs-12 text-muted mb-0 mt-2">
                @foreach ($resolvedChangeRequests as $resolved)
                    <li>
                        {{ $resolved->typeLabel() }} {{ $resolved->status === 'approved' ? 'autorizado' : 'rechazado' }}
                        por {{ $resolved->decidedBy?->name }} · {{ $resolved->decided_at?->format('d/m/Y') }}
                        (pidió {{ $resolved->requestedBy?->name }}: {{ \Illuminate\Support\Str::limit($resolved->reason, 80) }})
                        @if ($resolved->decision_note) — {{ $resolved->decision_note }} @endif
                    </li>
                @endforeach
            </ul>
        @endif
            </div>
        </div>
    </div>
</div>
@endif

@if ($showChangeRequestModal && ($errors->has('reason') || $errors->has('decision_note') || $errors->has('type')))
    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                bootstrap.Modal.getOrCreateInstance(document.getElementById('modalChangeRequest')).show();
            });
        </script>
    @endpush
@endif

{{-- ── RESUMEN ECONÓMICO (montos pagados: solo quien consulta Pagos) ── --}}
@if ($canSeePayments)
<div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center py-2 flex-wrap gap-2">
        <span class="fw-semibold fs-14"><i class="ri-bar-chart-box-line me-1"></i>Resumen económico</span>
        <span class="d-flex align-items-center gap-2 flex-wrap">
            @if ($economicSummary['paid_without_invoice'] > 0)
                <a href="{{ route('payments.regularization', ['search' => $purchaseOrder->folio]) }}" class="badge bg-warning-subtle text-warning text-decoration-none">
                    <i class="ri-file-warning-line me-1"></i>Pagado sin factura aceptada: {{ $purchaseOrder->currency }} {{ number_format($economicSummary['paid_without_invoice'], 2) }}
                </a>
            @endif
            <span class="fs-12 text-muted">Importe total de la OC</span>
            <span class="fw-semibold fs-15">{{ $purchaseOrder->currency }} {{ number_format($economicSummary['total'], 2) }}</span>
        </span>
    </div>
    @php
        $billingRows = [
            ['Facturado', $economicSummary['invoiced'], 'text-primary'],
            ['Pendiente de facturar', $economicSummary['pending_invoicing'], 'text-warning'],
        ];
        $paymentRows = [
            ['Pagado (salió del banco)', $economicSummary['paid'], 'text-success'],
            ['Cubierto en hitos', $orderCash['covered'], 'text-primary'],
            ['Saldo por pagar', $orderCash['balance'], 'text-danger'],
            ['Pendiente de pagar', $economicSummary['pending_payment'], 'text-danger'],
            ['Facturado sin pagar', $economicSummary['invoiced_unpaid'], 'text-info'],
            ['Saldo a favor del proveedor', $orderCash['supplier_credit'], 'text-info'],
        ];
        $paidPercent = $economicSummary['total'] > 0 ? min(100, round($economicSummary['paid'] / $economicSummary['total'] * 100, 1)) : 0;
        $invoicedPercent = $economicSummary['total'] > 0 ? min(100, round($economicSummary['invoiced'] / $economicSummary['total'] * 100, 1)) : 0;
    @endphp
    <div class="card-body py-2">
        <div class="row g-3">
            <div class="col-md-5">
                <div class="fs-11 text-muted text-uppercase fw-semibold mb-1"><i class="ri-file-text-line me-1"></i>Facturación</div>
                <div class="progress mb-2" style="height: 6px;" title="Facturado {{ $invoicedPercent }} %">
                    <div class="progress-bar bg-primary" role="progressbar" style="width: {{ $invoicedPercent }}%"></div>
                </div>
                @foreach ($billingRows as [$rowLabel, $rowAmount, $rowClass])
                    <div class="d-flex justify-content-between fs-13 py-1">
                        <span class="text-muted">{{ $rowLabel }}</span>
                        <span class="fw-semibold {{ $rowClass }}">{{ $purchaseOrder->currency }} {{ number_format($rowAmount, 2) }}</span>
                    </div>
                @endforeach
                <div class="form-text mt-1">Considera solo facturas aceptadas, netas de notas de crédito.</div>
            </div>
            <div class="col-md-7">
                <div class="fs-11 text-muted text-uppercase fw-semibold mb-1"><i class="ri-bank-card-line me-1"></i>Pagos</div>
                <div class="progress mb-2" style="height: 6px;" title="Pagado {{ $paidPercent }} %">
                    <div class="progress-bar bg-success" role="progressbar" style="width: {{ $paidPercent }}%"></div>
                </div>
                <div class="row gx-4">
                    @foreach (array_chunk($paymentRows, 3) as $rowGroup)
                        <div class="col-sm-6">
                            @foreach ($rowGroup as [$rowLabel, $rowAmount, $rowClass])
                                <div class="d-flex justify-content-between fs-13 py-1">
                                    <span class="text-muted">{{ $rowLabel }}</span>
                                    <span class="fw-semibold {{ $rowClass }}">{{ $purchaseOrder->currency }} {{ number_format($rowAmount, 2) }}</span>
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                </div>
                <div class="form-text mt-1">Pagado suma el importe de los SPEI; cubierto es lo aplicado a los hitos más los abonos entre hitos.</div>
            </div>
        </div>
        @php
            $toleranceDifferences = collect($economicSummary['tolerance_applied'])->only(['pending_invoicing', 'pending_payment']);
        @endphp
        @if ($toleranceDifferences->isNotEmpty())
            <div class="fs-12 text-success mt-1">
                <i class="ri-checkbox-circle-line me-1"></i>Diferencia dentro de la tolerancia (±{{ number_format($economicSummary['tolerance'], 2) }}) considerada como saldada:
                @foreach ($toleranceDifferences as $toleranceKey => $toleranceAmount)
                    {{ $toleranceKey === 'pending_invoicing' ? 'por facturar' : 'por pagar' }} {{ $purchaseOrder->currency }} {{ number_format($toleranceAmount, 2) }}{{ !$loop->last ? ',' : '' }}
                @endforeach
            </div>
        @endif
    </div>
</div>

@endif

{{-- ── CIERRE DE LA OC ── --}}
@if (! $canSeePayments && ! $canManageOrder)
@elseif ($purchaseOrder->is_closed)
    <div class="alert alert-dark d-flex align-items-start gap-3 mb-3" role="alert">
        <i class="ri-lock-2-line fs-22 mt-1"></i>
        <div class="flex-grow-1">
            <h6 class="alert-heading mb-1 fw-semibold">Orden de compra cerrada</h6>
            <p class="mb-0 fs-13">
                Cerrada el {{ $purchaseOrder->closed_at->format('d/m/Y H:i') }}{{ $purchaseOrder->closer ? ' por ' . $purchaseOrder->closer->name : '' }}.
                Entrega, pagos y facturación quedaron completos; no admite cambios hasta reabrirla.
            </p>
            @if ($purchaseOrder->closure_note)
                <p class="mb-0 fs-12 text-muted mt-1">Nota de cierre: {{ $purchaseOrder->closure_note }}</p>
            @endif
        </div>
        @can('purchase_orders.authorize')
        <button type="button" class="btn btn-outline-dark btn-sm align-self-center" data-bs-toggle="modal" data-bs-target="#modalReopenPurchaseOrder">
            <i class="ri-lock-unlock-line me-1"></i> Reabrir OC
        </button>
        @endcan
    </div>

    @can('purchase_orders.authorize')
    <div class="modal fade" id="modalReopenPurchaseOrder" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form action="{{ route('purchase_orders.reopen', $purchaseOrder) }}" method="POST">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title"><i class="ri-lock-unlock-line me-1"></i> Reabrir orden de compra</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <label for="reopen_reason" class="form-label fw-medium">Motivo de la reapertura <span class="text-danger">*</span></label>
                        <textarea id="reopen_reason" name="reopen_reason" class="form-control" rows="3" minlength="10" maxlength="1000" required></textarea>
                        <div class="form-text">Queda registrado en las notificaciones de la OC.</div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-dark">Reabrir</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    @endcan
@elseif ($purchaseOrder->status === 'autorizada')
    @php
        $closure = app(\App\Services\PurchaseOrderClosureEvaluator::class)->evaluate($purchaseOrder);
        $canCloseOrder = $canManageOrder ?? false;
    @endphp
    <div class="card mb-3 {{ $closure['ready'] ? 'border-success' : '' }}">
        <div class="card-header d-flex justify-content-between align-items-center py-2">
            <span class="fw-semibold fs-14"><i class="ri-lock-2-line me-1"></i>Cierre de la OC</span>
            <span class="badge {{ $closure['ready'] ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' }}">
                {{ $closure['ready'] ? 'Lista para cerrar' : 'Abierta' }}
            </span>
        </div>
        <div class="card-body py-2">
            @foreach ($closure['requirements'] as $requirement)
                <div class="d-flex justify-content-between align-items-start mb-1">
                    <span class="fs-13"><i class="{{ $requirement['met'] ? 'ri-checkbox-circle-line text-success' : 'ri-close-circle-line text-danger' }} me-1"></i>{{ $requirement['label'] }}</span>
                    <span class="fs-12 text-end {{ $requirement['met'] ? 'text-success' : 'text-danger' }}">
                        {{ $requirement['detail'] }}
                        @if ($requirement['key'] === 'documentary' && !$requirement['met'])
                            <a href="{{ route('payments.regularization', ['search' => $purchaseOrder->folio]) }}" class="d-block fs-11">Ver regularización documental</a>
                        @endif
                    </span>
                </div>
            @endforeach
            @if ($canCloseOrder)
                <form action="{{ route('purchase_orders.close', $purchaseOrder) }}" method="POST" class="mt-2 d-flex flex-wrap gap-2 align-items-center"
                      onsubmit="return confirm('¿Cerrar esta orden de compra? No admitirá cambios hasta que un administrador la reabra.')">
                    @csrf
                    <input type="text" name="closure_note" class="form-control form-control-sm" style="max-width:360px;" maxlength="1000"
                           placeholder="Nota de cierre (opcional)" @disabled(!$closure['ready'])>
                    @if ($closure['ready'])
                        <button type="submit" class="btn btn-success btn-sm"><i class="ri-lock-2-line me-1"></i>Cerrar OC</button>
                    @else
                        <span class="d-inline-block" style="cursor:not-allowed;" title="Bloqueado: {{ implode(', ', $closure['pending']) }}">
                            <button type="button" class="btn btn-outline-secondary btn-sm" disabled style="pointer-events:none; opacity:.65; border-style:dashed;">
                                <i class="ri-lock-line me-1"></i>Cerrar OC (pendiente)
                            </button>
                        </span>
                    @endif
                </form>
            @endif
        </div>
    </div>
@endif

@if ($purchaseOrder->status === 'emitida')
@can('purchase_orders.authorize')
<div class="modal fade" id="modalApprovePurchaseOrder" tabindex="-1" aria-labelledby="modalApprovePurchaseOrderLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <form action="{{ route('purchase_orders.approve_with_payments', $purchaseOrder) }}" method="POST">
                @csrf
                @method('PATCH')
                <div class="modal-header">
                    <h5 class="modal-title" id="modalApprovePurchaseOrderLabel">
                        <i class="ri-check-double-line me-1 text-success"></i> Autorizar orden de compra
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted fs-13 mb-3">
                        Selecciona los pagos que también deseas autorizar con la OC #{{ $purchaseOrder->folio ?? $purchaseOrder->id }}. Puedes continuar sin seleccionar pagos.
                    </p>

                    @if ($purchaseOrderPayments->isNotEmpty())
                        <div class="table-responsive border rounded">
                            <table class="table table-sm align-middle mb-0">
                                <thead class="bg-light-subtle">
                                    <tr>
                                        <th class="text-center" style="width:48px;">Autorizar</th>
                                        <th>Hito</th>
                                        <th>Folio</th>
                                        <th>Fecha de pago</th>
                                        <th class="text-end">Monto</th>
                                        <th>Estatus</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($purchaseOrderPayments as $payment)
                                        @php
                                            $paymentChecklist = $milestoneChecklists[$payment->milestone_id] ?? null;
                                            $paymentChecklistBlocked = $paymentChecklist && !$paymentChecklist['complete'];
                                            $canAuthorizePayment = in_array($payment->status, ['por_autorizar', 'pospuesto'], true) && !$paymentChecklistBlocked;
                                            $paymentStatusMap = [
                                                'por_autorizar' => ['label' => 'Por autorizar', 'class' => 'bg-warning-subtle text-warning'],
                                                'pospuesto' => ['label' => 'Pospuesto', 'class' => 'bg-secondary-subtle text-secondary'],
                                                'autorizado' => ['label' => 'Autorizado', 'class' => 'bg-info-subtle text-info'],
                                                'pagado' => ['label' => 'Pagado', 'class' => 'bg-success-subtle text-success'],
                                                'rechazado' => ['label' => 'Rechazado', 'class' => 'bg-danger-subtle text-danger'],
                                            ];
                                            $paymentStatus = $paymentStatusMap[$payment->status] ?? ['label' => $payment->status, 'class' => 'bg-secondary-subtle text-secondary'];
                                        @endphp
                                        <tr>
                                            <td class="text-center">
                                                @if ($canAuthorizePayment)
                                                    <input class="form-check-input" type="checkbox" name="payment_ids[]" value="{{ $payment->id }}" aria-label="Autorizar pago {{ $payment->folio }}">
                                                @else
                                                    <input class="form-check-input" type="checkbox" disabled
                                                           aria-label="Pago no disponible para autorización"
                                                           @if ($paymentChecklistBlocked) title="Checklist pendiente: {{ implode(', ', $paymentChecklist['pending']) }}" @endif>
                                                @endif
                                            </td>
                                            <td>Hito #{{ $milestonePositionMap[$payment->milestone_id] ?? '—' }}</td>
                                            <td class="fw-medium">{{ $payment->folio ?: '—' }}</td>
                                            <td>{{ $payment->payment_date?->format('d/m/Y') ?? '—' }}</td>
                                            <td class="text-end fw-medium">{{ $purchaseOrder->currency }} {{ number_format($payment->amount, 2) }}</td>
                                            <td>
                                                <span class="badge {{ $paymentStatus['class'] }}">{{ $paymentStatus['label'] }}</span>
                                                @if ($paymentChecklistBlocked && in_array($payment->status, ['por_autorizar', 'pospuesto'], true))
                                                    <span class="badge bg-danger-subtle text-danger fs-10 d-block mt-1">Checklist pendiente: {{ implode(', ', $paymentChecklist['pending']) }}</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <div class="form-text">Solo los pagos pendientes pueden seleccionarse para autorización.</div>
                    @else
                        <div class="text-center text-muted py-3">
                            <i class="ri-bank-card-line fs-28 d-block mb-1"></i>
                            Esta orden no tiene pagos registrados.
                        </div>
                    @endif
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-success">
                        <i class="ri-check-double-line me-1"></i> Autorizar OC y pagos seleccionados
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endcan
@endif

{{-- ── ENCABEZADO ── --}}
<div class="row mb-3">
    <div class="col-12">
        <div class="card">
            <div class="card-body">
                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <div>
                        <h5 class="mb-1 fw-semibold">
                            <i class="ri-file-list-3-line me-1 text-primary"></i>
                            Orden de Compra
                            <span class="text-primary">Folio #{{ $purchaseOrder->folio ?? '—' }}</span>
                        </h5>
                        <div class="d-flex flex-wrap gap-2 align-items-center">
                            <span class="badge bg-primary-subtle text-primary py-1 px-2 fs-12">{{ $tipoLabel }}</span>
                            @if ($purchaseOrder->is_destajo)
                                <span class="badge bg-warning-subtle text-warning py-1 px-2 fs-12">
                                    <i class="ri-hammer-line me-1"></i>Destajo
                                </span>
                            @endif
                            <span class="badge {{ $s['class'] }} py-1 px-2 fs-12">{{ $s['label'] }}</span>
                            <span class="badge {{ $deliveryBadge['class'] }} py-1 px-2 fs-12">
                                <i class="{{ $deliveryBadge['icon'] }} me-1"></i>{{ $deliveryBadge['label'] }}
                            </span>
                            <span class="badge bg-light text-dark border py-1 px-2 fs-12">{{ $purchaseOrder->currency }}</span>
                        </div>
                        @if ($supplier && ! auth()->user()->can('suppliers.view'))
                            <div class="mt-2">
                                <span class="fw-semibold text-dark">{{ $supplier->commercial_name ?: 'Sin nombre comercial' }}</span>
                            </div>
                        @elseif ($supplier)
                            <button type="button" class="btn btn-link p-0 mt-2 text-decoration-none text-start"
                                    data-bs-toggle="modal" data-bs-target="#modalSupplierProfileSummary">
                                <span class="fw-semibold text-dark">{{ $supplier->commercial_name ?: 'Sin nombre comercial' }}</span>
                                <span class="text-muted mx-1">|</span>
                                <span class="text-muted fs-13">RFC: {{ $supplier->rfc_num ?: 'Sin RFC' }}</span>
                                <i class="ri-external-link-line ms-1 text-primary"></i>
                            </button>
                        @endif
                            <p class="card-text text-muted fs-13 mb-0 mt-1">
                                <i class="ri-user-line me-1"></i>Elabora Orden:
                                <span class="fw-medium text-dark">{{ $purchaseOrder->buyer?->name ?: ($purchaseOrder->elaborated_by ?: 'Sin comprador asignado') }}</span>
                            </p>
                            @if (!$purchaseOrder->buyer_id)
                                <small class="text-warning">Sin comprador asignado</small>
                            @endif
                            @hasrole('admin')
                            <form action="{{ route('purchase_orders.buyer.update', $purchaseOrder) }}" method="POST" class="d-flex flex-wrap gap-2 mt-2">
                                @csrf
                                @method('PATCH')
                                <label class="visually-hidden" for="assigned_buyer_id">Comprador</label>
                                <select name="buyer_id" id="assigned_buyer_id" class="form-select form-select-sm w-auto" required>
                                    <option value="">Seleccionar comprador...</option>
                                    @foreach ($buyers as $buyer)
                                        <option value="{{ $buyer->id }}" {{ (string) old('buyer_id', $purchaseOrder->buyer_id) === (string) $buyer->id ? 'selected' : '' }}>{{ $buyer->name }} ({{ $buyer->email }})</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="btn btn-sm btn-outline-primary" title="Guardar comprador"><i class="ri-save-line"></i></button>
                            </form>
                            @endhasrole
                        @if ($purchaseOrder->projectRelation || $purchaseOrder->project || $purchaseOrder->site)
                            <p class="card-text text-muted fs-13 mb-0 mt-1">
                                @if ($purchaseOrder->projectRelation)
                                    <span><i class="ri-building-2-line me-1"></i>Proyecto: {{ $purchaseOrder->projectRelation->name }}</span>
                                @elseif ($purchaseOrder->project)
                                    <span><i class="ri-building-2-line me-1"></i>Proyecto: {{ $purchaseOrder->project }}</span>
                                @endif
                                @if (($purchaseOrder->projectRelation || $purchaseOrder->project) && $purchaseOrder->site) &nbsp;·&nbsp; @endif
                                @if ($purchaseOrder->site)<span><i class="ri-tools-line me-1"></i>{{ $purchaseOrder->site }}</span>@endif
                            </p>
                        @endif
                        @if ($purchaseOrder->type === 'mantenimiento' && $purchaseOrder->mobileAsset)
                            <p class="card-text text-muted fs-13 mb-0 mt-1">
                                <span><i class="ri-tools-line me-1"></i>Bien Móvil: <span class="fw-medium text-dark">{{ $purchaseOrder->mobileAsset->name }}{{ $purchaseOrder->mobileAsset->folio ? ' — ' . $purchaseOrder->mobileAsset->folio : '' }}</span></span>
                            </p>
                        @elseif ($purchaseOrder->type === 'mantenimiento')
                            <p class="card-text text-muted fs-13 mb-0 mt-1">
                                <span><i class="ri-tools-line me-1"></i>Bien Móvil: Sin bien móvil asignado</span>
                            </p>
                        @endif

                        <div class="mt-2">
                            @include('layouts.partials._process_map', ['purchaseOrder' => $purchaseOrder])
                        </div>
                    </div>
                    <div class="text-end">
                        <div id="oc_header_total" class="fs-22 fw-semibold text-primary" aria-label="Importe Total de la OC">
                            {{ $purchaseOrder->currency }} {{ number_format($importeTotal, 2) }}
                        </div>
                        @if ($canSeePayments)
                        <div class="text-muted fs-13">
                            Cubierto: <strong>{{ number_format($totalCubierto, 2) }}</strong>
                        </div>
                        <div class="mt-1" style="min-width: 160px;">
                            <div class="progress" style="height: 8px;">º
                                <div class="progress-bar bg-success" style="width: {{ $progressTotal }}%"></div>
                            </div>
                            <small class="text-muted">{{ $progressTotal }}% cubierto</small>
                        </div>
                        @endif
                        <div class="mt-2" style="min-width: 160px;">
                            <div class="progress" style="height: 8px;" role="progressbar" aria-valuenow="{{ $deliveryProgress }}" aria-valuemin="0" aria-valuemax="100" aria-label="Avance de entrega">
                                <div class="progress-bar {{ $deliveryProgress >= 100 ? 'bg-success' : 'bg-info' }}" style="width: {{ $deliveryProgress }}%"></div>
                            </div>
                            <small class="text-muted"><i class="ri-truck-line me-1"></i>{{ $deliveryProgress }}% entregado ({{ $deliveredItemsCount }}/{{ $deliveryTotalItems }})</small>
                        </div>
                    </div>
                    <div class="d-flex flex-column gap-2">
                        @if ((auth()->user()->hasFullAccessScope('purchase_orders', 'download') || (auth()->user()->can('purchase_orders.download') && (int) $purchaseOrder->buyer_id === (int) auth()->id())) && ($purchaseOrder->status === 'emitida' || $purchaseOrder->status === 'autorizada'))
                        <button type="button" class="btn btn-sm btn-outline-danger"
                                data-bs-toggle="modal" data-bs-target="#modalPdfAnnexes">
                            <i class="ri-file-pdf-2-line me-1"></i> Generar PDF
                        </button>
                        @endif
                        @if ($canRecordDeliveries)
                        @if ($purchaseOrder->status === 'autorizada')
                        <button type="button" class="btn btn-sm btn-outline-success"
                                data-bs-toggle="modal" data-bs-target="#modalDeliveryStatus">
                            <i class="ri-truck-line me-1"></i> Entregas
                        </button>
                        @endif
                        @endif
                        @if ($canManageOrder)
                        @if ($canModifyPurchaseOrder)
                        <a href="{{ route('purchase_orders.edit', $purchaseOrder) }}" class="btn btn-sm btn-outline-primary">
                            <i class="ri-edit-line me-1"></i> Editar OC
                        </a>
                        @else
                        <span class="badge bg-success-subtle text-success border border-success py-2 px-3 fs-12">
                            <i class="ri-lock-line me-1"></i>OC Autorizada
                        </span>
                        @endif
                        @endif
                        @if ($showChangeRequestModal)
                            <button type="button" class="btn btn-sm btn-outline-secondary"
                                    data-bs-toggle="modal" data-bs-target="#modalChangeRequest">
                                <i class="ri-shield-user-line me-1"></i> Solicitud de cambio
                                @if ($pendingChangeRequest)
                                    <span class="badge bg-warning text-dark ms-1">1</span>
                                @endif
                            </button>
                        @endif
                        @if ($canManageOrder)
                        @if ($canCreateMilestone)
                            <button type="button" class="btn btn-sm {{ $canAddMilestone ? 'btn-primary' : 'btn-outline-warning' }}"
                                    data-bs-toggle="modal"
                                    data-bs-target="#{{ $canAddMilestone ? 'modalCreateMilestone' : 'modalMilestoneLimitReached' }}">
                                <i class="ri-add-line me-1"></i> Agregar condición de pago
                            </button>
                        @endif
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

@if ($canCreateMilestone && !$canAddMilestone)
<div class="modal fade" id="modalMilestoneLimitReached" tabindex="-1" aria-labelledby="modalMilestoneLimitReachedLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalMilestoneLimitReachedLabel">
                    <i class="ri-error-warning-line me-1 text-warning"></i> Límite de hitos alcanzado
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2">No se puede agregar otra condición de pago porque los hitos actuales ya cubren el total de la orden de compra.</p>
                <div class="alert alert-warning mb-0">
                    <div class="d-flex justify-content-between gap-3">
                        <span>Total de la OC</span>
                        <strong>{{ $purchaseOrder->currency }} {{ number_format($importeTotal, 2) }}</strong>
                    </div>
                    <div class="d-flex justify-content-between gap-3 mt-1">
                        <span>Total asignado a hitos</span>
                        <strong>{{ $purchaseOrder->currency }} {{ number_format($milestoneAllocatedTotal, 2) }}</strong>
                    </div>
                </div>
                <p class="text-muted fs-13 mb-0 mt-3">Ajusta o elimina un hito existente antes de crear uno nuevo.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary" data-bs-dismiss="modal">Entendido</button>
            </div>
        </div>
    </div>
</div>
@endif

@if ($supplier && auth()->user()->can('suppliers.view'))
<div class="modal fade" id="modalSupplierProfileSummary" tabindex="-1" aria-labelledby="modalSupplierProfileSummaryLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalSupplierProfileSummaryLabel">
                    <i class="ri-building-line me-1"></i> Perfil del proveedor
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <h6 class="fw-semibold fs-13 mb-2"><i class="ri-building-line me-1 text-muted"></i> Información general</h6>
                        <dl class="row mb-0 fs-13">
                            <dt class="col-sm-5 text-muted fw-normal">Razón social</dt>
                            <dd class="col-sm-7 fw-medium">{{ $supplier->rfc_name ?: '—' }}</dd>
                            <dt class="col-sm-5 text-muted fw-normal">Nombre comercial</dt>
                            <dd class="col-sm-7 fw-medium">{{ $supplier->commercial_name ?: '—' }}</dd>
                            <dt class="col-sm-5 text-muted fw-normal">RFC</dt>
                            <dd class="col-sm-7 fw-medium">{{ $supplier->rfc_num ?: '—' }}</dd>
                            <dt class="col-sm-5 text-muted fw-normal">Estatus</dt>
                            <dd class="col-sm-7 fw-medium">{{ $supplier->status ? ucfirst($supplier->status) : '—' }}</dd>
                            <dt class="col-sm-5 text-muted fw-normal">Dirección</dt>
                            <dd class="col-sm-7 fw-medium">
                                {{ implode(', ', array_filter([
                                    $supplier->street,
                                    $supplier->colony,
                                    $supplier->postal_code ? 'CP ' . $supplier->postal_code : null,
                                    $supplier->city,
                                    $supplier->state,
                                ])) ?: '—' }}
                            </dd>
                        </dl>
                    </div>
                    <div class="col-md-6">
                        <h6 class="fw-semibold fs-13 mb-2"><i class="ri-contacts-line me-1 text-muted"></i> Contacto principal</h6>
                        <dl class="row mb-3 fs-13">
                            <dt class="col-sm-4 text-muted fw-normal">Nombre</dt>
                            <dd class="col-sm-8 fw-medium">{{ $primarySupplierContact?->name ?: '—' }}</dd>
                            <dt class="col-sm-4 text-muted fw-normal">Teléfono</dt>
                            <dd class="col-sm-8 fw-medium">{{ $primarySupplierContact?->phone ?: '—' }}</dd>
                            <dt class="col-sm-4 text-muted fw-normal">Correo</dt>
                            <dd class="col-sm-8 fw-medium text-break">{{ $primarySupplierContact?->email ?: '—' }}</dd>
                        </dl>
                        <h6 class="fw-semibold fs-13 mb-2"><i class="ri-bank-line me-1 text-muted"></i> Datos bancarios</h6>
                        <dl class="row mb-0 fs-13">
                            <dt class="col-sm-4 text-muted fw-normal">Cuenta</dt>
                            <dd class="col-sm-8 fw-medium">{{ $supplierBankDetails?->name ?: '—' }}</dd>
                            <dt class="col-sm-4 text-muted fw-normal">Banco</dt>
                            <dd class="col-sm-8 fw-medium">{{ $supplierBankDetails?->bank_name ?: '—' }}</dd>
                            <dt class="col-sm-4 text-muted fw-normal">Número</dt>
                            <dd class="col-sm-8 fw-medium">{{ $supplierBankDetails?->bank_account ?: '—' }}</dd>
                            <dt class="col-sm-4 text-muted fw-normal">CLABE</dt>
                            <dd class="col-sm-8 fw-medium">{{ $supplierBankDetails?->bank_clabe ?: '—' }}</dd>
                            <dt class="col-sm-4 text-muted fw-normal">Moneda</dt>
                            <dd class="col-sm-8 fw-medium">{{ $supplierBankDetails?->currency ?: '—' }}</dd>
                        </dl>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <a href="{{ route('suppliers.show', $supplier) }}" class="btn btn-primary">
                    <i class="ri-user-settings-line me-1"></i> Ver perfil completo
                </a>
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>
@endif

{{-- MODAL Subir Evidencia --}}
@if (auth()->user()->can('purchase_order_evidences.create'))
<div class="modal fade" id="modalCreateEvidence" tabindex="-1" aria-labelledby="modalCreateEvidenceLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form action="{{ route('evidences.store') }}" method="POST" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="purchase_order_id" value="{{ $purchaseOrder->id }}">
                <div class="modal-header">
                    <h5 class="modal-title" id="modalCreateEvidenceLabel">
                        <i class="ri-image-add-line me-1 text-info"></i> Subir evidencia — OC #{{ $purchaseOrder->folio ?? $purchaseOrder->id }}
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label fw-medium">Archivo de evidencia <span class="text-danger">*</span></label>
                            <input type="file"
                                   class="form-control @error('evidence_file') is-invalid @enderror"
                                   name="evidence_file"
                                   accept=".pdf,.jpg,.jpeg,.png,.webp"
                                   required>
                            <div class="form-text">Formatos permitidos: PDF, JPG, PNG, WEBP. Máximo 10 MB.</div>
                            @error('evidence_file')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-12">
                            <label class="form-label fw-medium">Hito relacionado</label>
                            <select name="purchase_order_milestone_id" class="form-select @error('purchase_order_milestone_id') is-invalid @enderror">
                                <option value="">Sin hito específico</option>
                                @foreach ($orderedMilestones as $m)
                                    <option value="{{ $m->id }}">
                                        Hito #{{ $loop->iteration }} — {{ $m->concept ?: ($m->type === 'anticipo' ? 'Anticipo' : 'Regular') }}
                                    </option>
                                @endforeach
                            </select>
                            @error('purchase_order_milestone_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-12">
                            <label class="form-label fw-medium">Descripción</label>
                            <input type="text"
                                   name="description"
                                   maxlength="255"
                                   class="form-control @error('description') is-invalid @enderror"
                                   placeholder="Ej. Entrada de almacén y evidencia de recepción">
                            @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-info">
                        <i class="ri-upload-2-line me-1"></i> Subir evidencia
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif

{{-- MODAL Entregas por concepto --}}
@if ($canRecordDeliveries)
<div class="modal fade" id="modalDeliveryStatus" tabindex="-1" aria-labelledby="modalDeliveryStatusLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            {{-- El form envuelve header/body/footer: debe ser flex y poder encogerse para que .modal-body haga scroll --}}
            <form id="fulfillmentForm" action="{{ route('purchase_orders.deliveries.store', $purchaseOrder) }}" method="POST" enctype="multipart/form-data"
                  data-delivery-action="{{ route('purchase_orders.deliveries.store', $purchaseOrder) }}"
                  data-fulfillment-action="{{ route('purchase_orders.fulfillments.store', $purchaseOrder) }}"
                  class="d-flex flex-column" style="min-height:0;max-height:100%;">
                @csrf
                <input type="hidden" name="_fulfillment_form" value="1">
                <input type="hidden" name="fulfillment_type" id="fulfillment_type" value="" disabled>
                <div class="modal-header">
                    <h5 class="modal-title" id="modalDeliveryStatusLabel">
                        <i class="ri-truck-line me-1 text-success"></i> Entregas
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div id="fulfillmentTypePicker">
                        <p class="text-muted mb-3">Seleccione el tipo de cumplimiento para continuar.</p>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <button type="button" class="btn btn-outline-success w-100 py-4 fulfillment-type-choice" data-fulfillment-type="physical">
                                    <i class="ri-truck-line fs-24 d-block mb-2"></i>Recepción física
                                </button>
                            </div>
                            @if ($canRecordFulfillment)
                                <div class="col-md-6">
                                    <button type="button" class="btn btn-outline-primary w-100 py-4 fulfillment-type-choice" data-fulfillment-type="estimation">
                                        <i class="ri-file-chart-line fs-24 d-block mb-2"></i>Estimación o avance
                                    </button>
                                </div>
                                <div class="col-md-6">
                                    <button type="button" class="btn btn-outline-info w-100 py-4 fulfillment-type-choice" data-fulfillment-type="documentary">
                                        <i class="ri-file-text-line fs-24 d-block mb-2"></i>Documental
                                    </button>
                                </div>
                                <div class="col-md-6">
                                    <button type="button" class="btn btn-outline-warning w-100 py-4 fulfillment-type-choice" data-fulfillment-type="advance">
                                        <i class="ri-money-dollar-circle-line fs-24 d-block mb-2"></i>Anticipo
                                    </button>
                                </div>
                            @endif
                        </div>
                    </div>

                    <div id="fulfillmentDetails" class="d-none">
                    <div class="d-flex justify-content-between align-items-center border-bottom pb-3 mb-3">
                        <h6 class="mb-0" id="fulfillmentTypeTitle"></h6>
                        @if ($canRecordFulfillment)
                            <button type="button" class="btn btn-light btn-sm" id="changeFulfillmentType"><i class="ri-arrow-left-line me-1"></i>Cambiar tipo</button>
                        @endif
                    </div>
                    @if ($errors->has('fulfillment_type'))
                        <div class="alert alert-danger py-2 fs-13">{{ $errors->first('fulfillment_type') }}</div>
                    @endif
                    <div data-fulfillment-scope="physical">
                    <p class="text-muted fs-13 mb-3">
                        Selecciona los conceptos que se están entregando de la OC #{{ $purchaseOrder->folio ?? $purchaseOrder->id }} y adjunta la evidencia.
                    </p>
                    @if ($errors->has('item_ids') || $errors->has('item_ids.*'))
                        <div class="alert alert-danger py-2 fs-13">{{ $errors->first('item_ids') ?: $errors->first('item_ids.*') }}</div>
                    @endif
                    @if ($purchaseOrder->items->isEmpty())
                        <div class="text-muted text-center py-3">Esta OC no tiene conceptos.</div>
                    @else
                    <div class="table-responsive border rounded mb-3">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="bg-light-subtle">
                                <tr>
                                    <th style="width:40px;">
                                        <input type="checkbox" class="form-check-input" id="delivery_select_all" title="Seleccionar todos" @disabled($pendingDeliveryItems->isEmpty())>
                                    </th>
                                    <th>Concepto</th>
                                    <th>Unidad</th>
                                    <th class="text-end">Pedido</th>
                                    <th class="text-end">Entregado</th>
                                    <th class="text-end" style="width:140px;">A entregar</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($purchaseOrder->items as $item)
                                    @php
                                        $isItemDelivered = $item->delivered_at !== null;
                                        $oldQuantity = old('quantities.' . $item->id);
                                    @endphp
                                    <tr>
                                        <td>
                                            <input type="checkbox" class="form-check-input delivery-item-checkbox"
                                                   name="item_ids[]" value="{{ $item->id }}" id="delivery_item_{{ $item->id }}"
                                                   {{ $isItemDelivered ? 'checked disabled data-delivered=1' : '' }}
                                                   {{ !$isItemDelivered && in_array($item->id, (array) old('item_ids', [])) ? 'checked' : '' }}>
                                        </td>
                                        <td><label for="delivery_item_{{ $item->id }}" class="mb-0">{{ $item->description }}</label></td>
                                        <td class="fs-12">{{ $item->unit }}</td>
                                        <td class="text-end">{{ $fmtQty($item->quantity) }}</td>
                                        <td class="text-end {{ $isItemDelivered ? 'text-success' : '' }}">{{ $fmtQty($item->delivered_quantity) }}</td>
                                        <td class="text-end">
                                            @if ($isItemDelivered)
                                                <span class="text-success fs-12"><i class="ri-checkbox-circle-line me-1"></i>Completo</span>
                                            @else
                                                <input type="number" step="0.0001" min="0.0001" max="{{ $item->pending_quantity }}"
                                                       class="form-control form-control-sm text-end delivery-qty-input @error('quantities.' . $item->id) is-invalid @enderror"
                                                       name="quantities[{{ $item->id }}]" data-item-id="{{ $item->id }}"
                                                       value="{{ $oldQuantity ?? $fmtQty($item->pending_quantity) }}"
                                                       data-pending="{{ $item->pending_quantity }}" disabled>
                                                @error('quantities.' . $item->id)<div class="invalid-feedback d-block text-start">{{ $message }}</div>@enderror
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if ($deliveryStatus === 'parcial' && !$hasItemDeliveries)
                        <div class="alert alert-info py-2 fs-13">Esta OC ya estaba en entrega parcial sin detalle de conceptos. Marca los conceptos entregados para regularizarla.</div>
                    @endif
                    @endif
                    </div>
                    @if ($orderedMilestones->isNotEmpty())
                        <label for="delivery_milestone_id" class="form-label fw-medium">
                            <span data-fulfillment-scope="physical">Hito que cubre esta entrega</span>
                            <span data-fulfillment-scope="recorded" class="d-none">Hito que se cumple</span>
                            <span class="text-danger">*</span>
                        </label>
                        <select id="delivery_milestone_id" name="milestone_id" required class="form-select mb-3 @error('milestone_id') is-invalid @enderror">
                            <option value="" disabled @selected(old('milestone_id') === null)>Selecciona un hito</option>
                            @foreach ($orderedMilestones as $deliveryMilestone)
                                <option value="{{ $deliveryMilestone->id }}" @selected((string) old('milestone_id') === (string) $deliveryMilestone->id)>
                                    Hito #{{ $milestonePositionMap[$deliveryMilestone->id] ?? $deliveryMilestone->id }}{{ $deliveryMilestone->concept ? ' · ' . $deliveryMilestone->concept : '' }}
                                </option>
                            @endforeach
                        </select>
                        @error('milestone_id')<div class="invalid-feedback d-block mb-2">{{ $message }}</div>@enderror
                    @else
                        <div class="alert alert-warning py-2 fs-13 d-none" data-fulfillment-scope="recorded">Esta OC no tiene hitos; no se puede registrar un cumplimiento.</div>
                    @endif
                    <div data-fulfillment-scope="physical">
                        <label for="delivery_evidence" class="form-label fw-medium">Evidencia <span class="text-danger">*</span></label>
                        <input id="delivery_evidence" name="delivery_evidence" type="file" required class="form-control @error('delivery_evidence') is-invalid @enderror" accept=".pdf,.jpg,.jpeg,.png,.webp">
                        <div class="form-text">PDF, JPG, PNG o WEBP. Máximo 10 MB. Se agregará a la sección Evidencias de esta OC.</div>
                        @error('delivery_evidence')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>
                    <div data-fulfillment-scope="recorded" class="d-none">
                        <label for="fulfillment_evidence" class="form-label fw-medium">Evidencia <span class="text-danger">*</span></label>
                        <input id="fulfillment_evidence" name="fulfillment_evidence" type="file" required class="form-control @error('fulfillment_evidence') is-invalid @enderror" accept=".pdf,.jpg,.jpeg,.png,.webp">
                        <div class="form-text"><span id="fulfillmentEvidenceHint"></span>. PDF, JPG, PNG o WEBP. Máximo 10 MB. Se agregará a la sección Evidencias de esta OC.</div>
                        @error('fulfillment_evidence')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>
                    <div id="fulfillmentCommentField" class="mt-3 d-none">
                        <label for="fulfillment_comment" class="form-label fw-medium">Comentario</label>
                        <textarea id="fulfillment_comment" name="comment" rows="3" maxlength="1000" class="form-control @error('comment') is-invalid @enderror" placeholder="Opcional">{{ old('comment') }}</textarea>
                        @error('comment')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>

                    <div data-fulfillment-scope="physical">
                    @php $deliveryHistory = $purchaseOrder->items->flatMap(fn ($i) => $i->deliveries->each->setRelation('item', $i))->sortByDesc('delivered_at')->values(); @endphp
                    @if ($deliveryHistory->isNotEmpty())
                        <hr>
                        <h6 class="fw-semibold fs-13 mb-2"><i class="ri-history-line me-1"></i>Historial de entregas</h6>
                        <div class="table-responsive border rounded">
                            <table class="table table-sm align-middle mb-0 fs-12">
                                <thead class="bg-light-subtle">
                                    <tr>
                                        <th>Fecha</th>
                                        <th>Concepto</th>
                                        <th>Hito</th>
                                        <th class="text-end">Cantidad</th>
                                        <th>Registró</th>
                                        <th class="text-center">Evidencia</th>
                                        @if ($isAdmin)<th></th>@endif
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($deliveryHistory as $delivery)
                                        <tr>
                                            <td>
                                                {{ $delivery->delivered_at?->format('d/m/Y H:i') }}
                                                <span class="d-block fs-11 text-muted" title="ID del movimiento en la base de datos">ID {{ $delivery->id }}</span>
                                            </td>
                                            <td>{{ $delivery->item->description }}</td>
                                            <td>
                                                @if ($delivery->milestone_id && isset($milestonePositionMap[$delivery->milestone_id]))
                                                    Hito #{{ $milestonePositionMap[$delivery->milestone_id] }}
                                                @else
                                                    —
                                                @endif
                                            </td>
                                            <td class="text-end">{{ $fmtQty($delivery->quantity) }} {{ $delivery->item->unit }}</td>
                                            <td>{{ $delivery->deliveredByUser?->name ?? '—' }}</td>
                                            <td class="text-center">
                                                @if ($delivery->evidence)
                                                    <a href="{{ route('evidences.download', ['evidence' => $delivery->evidence, 'disposition' => 'inline']) }}" target="_blank" title="Ver evidencia"><i class="ri-attachment-2"></i></a>
                                                @else
                                                    —
                                                @endif
                                            </td>
                                            @if ($isAdmin)
                                            <td class="text-end">
                                                <button type="submit" form="deliveryRevertForm" formmethod="POST"
                                                        formaction="{{ route('purchase_orders.deliveries.revert', [$purchaseOrder, $delivery]) }}"
                                                        class="btn btn-link btn-sm p-0 text-danger" title="Revertir entrega"
                                                        onclick="return confirm('¿Revertir esta entrega?');"><i class="ri-arrow-go-back-line"></i></button>
                                            </td>
                                            @endif
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                    </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-success d-none" id="fulfillmentSubmit" data-pending-empty="{{ $pendingDeliveryItems->isEmpty() ? 1 : 0 }}" data-has-milestones="{{ $orderedMilestones->isNotEmpty() ? 1 : 0 }}">
                        <i class="ri-save-line me-1"></i> <span id="fulfillmentSubmitLabel">Registrar entrega</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@if ($isAdmin)
<form id="deliveryRevertForm" method="POST" class="d-none">
    @csrf
    @method('DELETE')
</form>
@endif
@endif

{{-- ── CONCEPTOS ── --}}
<div class="row mb-3">
    <div class="col-12">
        <div class="card">
            <div class="card-header border-bottom d-flex justify-content-between align-items-center py-3">
                <h5 class="card-title mb-0">
                    <i class="ri-list-check me-1 text-primary"></i> Conceptos
                    <span id="oc_items_badge" class="badge bg-primary-subtle text-primary ms-1 fs-12">{{ $purchaseOrder->items->count() }}</span>
                </h5>
                @if ($canManageOrder)
                @if ($canModifyPurchaseOrder)
                <button type="button" class="btn btn-sm btn-primary" id="btn_toggle_add_concept">
                    <i class="ri-add-line me-1"></i> Agregar concepto
                </button>
                @endif
                @endif
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    @php $ocLocked = $purchaseOrder->status === 'autorizada' && !$isAdmin; @endphp

                    <table class="table align-middle table-hover mb-0">
                        <thead class="bg-light-subtle">
                            <tr>
                                <th class="text-muted fs-12">#</th>
                                <th>Concepto</th>
                                <th>Unidad</th>
                                <th class="text-end">Cantidad</th>
                                <th class="text-end">P/U</th>
                                <th class="text-end fw-semibold">Importe</th>
                                <th>Fecha Entrega</th>
                                @if (!$ocLocked)
                                <th></th>
                                @endif
                                <th class="text-center">Entrega</th>
                            </tr>
                        </thead>
                        
                        <tbody id="oc_items_tbody">
                            @forelse ($purchaseOrder->items as $idx => $item)
                                @php
                                    $formattedQty = rtrim(rtrim(number_format((float) $item->quantity, 4, '.', ''), '0'), '.');
                                @endphp
                                <tr class="oc-item-row" data-item-id="{{ $item->id }}">
                                    <td class="oc-row-num text-muted fs-12">{{ $idx + 1 }}</td>
                                    <td>{{ $item->description }}</td>
                                    <td class="fs-12">{{ $item->unit }}</td>
                                    <td class="text-end" style="min-width:120px;">
                                        @if ($canManageOrder)
                                        @if (!$ocLocked)
                                        <input type="number" step="0.0001" min="0"
                                               class="form-control form-control-sm text-end oc-qty-input"
                                               style="max-width:100px;display:inline-block;"
                                               value="{{ $formattedQty }}"
                                               data-item-id="{{ $item->id }}"
                                               data-field="quantity"
                                               data-original="{{ $item->quantity }}">
                                        @else
                                        {{ $formattedQty }}
                                        @endif
                                        @else
                                        {{ $formattedQty }}
                                        @endif
                                    </td>
                                    <td class="text-end" style="min-width:140px;">
                                        @if ($canManageOrder)
                                        @if (!$ocLocked)
                                        <div class="input-group input-group-sm" style="max-width:130px;display:inline-flex;">
                                            <span class="input-group-text py-0 px-2">$</span>
                                              <input type="text" inputmode="decimal" autocomplete="off"
                                                  class="form-control form-control-sm text-end oc-qty-input oc-price-input"
                                                   value="{{ $item->unit_price }}"
                                                   data-item-id="{{ $item->id }}"
                                                   data-field="unit_price"
                                                   data-original="{{ $item->unit_price }}">
                                        </div>
                                        @else
                                        ${{ $item->unit_price }}
                                        @endif
                                        @else
                                        ${{ $item->unit_price }}
                                        @endif
                                    </td>
                                    <td class="text-end fw-semibold oc-importe">
                                        ${{ number_format($item->total, 2) }}
                                    </td>
                                    <td style="min-width:150px;">
                                        @if ($canManageOrder)
                                        @if (!$ocLocked)
                                             <input type="date"
                                               class="form-control form-control-sm oc-delivery-input"
                                               value="{{ $item->delivery_due_date?->format('Y-m-d') ?? '' }}"
                                               data-item-id="{{ $item->id }}"
                                               data-original="{{ $item->delivery_due_date?->format('Y-m-d') ?? '' }}">
                                        @if (!$item->delivery_due_date && $item->delivery_date)
                                            <small class="d-block text-muted mt-1" title="Valor histórico sin fecha confirmada">
                                                {{ $item->delivery_date }}
                                            </small>
                                        @endif
                                        @else
                                        @if ($item->delivery_due_date)
                                            {{ $item->delivery_due_date->format('d/m/Y') }}
                                        @elseif ($item->delivery_date)
                                            <span class="text-muted" title="Valor histórico sin fecha confirmada">{{ $item->delivery_date }}</span>
                                        @else
                                            —
                                        @endif
                                        @endif
                                        @else
                                        @if ($item->delivery_due_date)
                                            {{ $item->delivery_due_date->format('d/m/Y') }}
                                        @elseif ($item->delivery_date)
                                            <span class="text-muted" title="Valor histórico sin fecha confirmada">{{ $item->delivery_date }}</span>
                                        @else
                                            —
                                        @endif
                                        @endif
                                    </td>
                                    @if (!$ocLocked)
                                    <td>
                                        @if ($canManageOrder)
                                        <button type="button" class="btn btn-soft-danger btn-sm oc-item-delete"
                                                data-item-id="{{ $item->id }}" title="Eliminar">
                                            <i class="ri-delete-bin-line"></i>
                                        </button>
                                        @endif
                                    </td>
                                    @endif
                                    <td class="text-center oc-delivery-cell">
                                        @if ($item->delivered_at)
                                            <span class="d-inline-flex align-items-center gap-1 text-success"
                                                  title="Entregado el {{ $item->delivered_at->format('d/m/Y H:i') }}">
                                                <span class="position-relative d-inline-block" style="width:24px;height:20px;">
                                                    <i class="ri-truck-line fs-18"></i>
                                                    <i class="ri-checkbox-circle-fill position-absolute fs-12 bg-white rounded-circle" style="right:-4px;top:-5px;line-height:1;"></i>
                                                </span>
                                            </span>
                                        @elseif ((float) $item->delivered_quantity > 0)
                                            <span class="badge bg-warning-subtle text-warning" title="Entrega parcial: faltan {{ $fmtQty($item->pending_quantity) }} {{ $item->unit }}"><i class="ri-time-line me-1"></i>Parcial {{ $fmtQty($item->delivered_quantity) }}/{{ $fmtQty($item->quantity) }}</span>
                                        @else
                                            <span class="badge bg-warning-subtle text-warning" title="Entrega pendiente"><i class="ri-time-line me-1"></i>Pendiente</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr id="oc_empty_row">
                                    <td colspan="9" class="text-center text-muted py-4">
                                        <i class="ri-inbox-line fs-4 d-block mb-1 opacity-50"></i>
                                        Sin conceptos registrados.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                {{-- Tabla de totales --}}
                <div class="d-flex justify-content-end px-3 py-2 border-top">
                    <table class="table table-sm mb-0" style="width:300px;">
                        <tbody>
                            <tr>
                                <td class="text-muted fs-12">Subtotal</td>
                                <td class="text-end fw-medium" id="oc_subtotal">${{ number_format($purchaseOrder->subtotal, 2) }}</td>
                            </tr>
                            <tr>
                                <td class="text-muted fs-12" id="oc_iva_label">
                                    @if (is_null($purchaseOrder->tax_rate))
                                        Impuesto (Exento)
                                    @else
                                        IVA ({{ rtrim(rtrim(number_format((float)$purchaseOrder->tax_rate, 2), '0'), '.') }}%)
                                    @endif
                                </td>
                                <td class="text-end fw-medium" id="oc_iva">${{ number_format($purchaseOrder->iva, 2) }}</td>
                            </tr>
                            <tr id="oc_isr_row" @if (is_null($purchaseOrder->isr_rate)) style="display:none;" @endif>
                                <td class="text-muted fs-12" id="oc_isr_label">
                                    ISR ({{ rtrim(rtrim(number_format((float) ($purchaseOrder->isr_rate ?? 0), 4), '0'), '.') }}%)
                                </td>
                                <td class="text-end fw-medium" id="oc_isr">${{ number_format($purchaseOrder->isr_amount, 2) }}</td>
                            </tr>
                            <tr id="oc_retention_iva_row" @if (is_null($purchaseOrder->retention_iva_rate)) style="display:none;" @endif>
                                <td class="text-muted fs-12" id="oc_retention_iva_label">
                                    Retenciones IVA ({{ rtrim(rtrim(number_format((float) ($purchaseOrder->retention_iva_rate ?? 0), 4), '0'), '.') }}%)
                                </td>
                                <td class="text-end fw-medium" id="oc_retention_iva">${{ number_format($purchaseOrder->retention_iva_amount, 2) }}</td>
                            </tr>
                            <tr id="oc_retention_isr_row" @if (is_null($purchaseOrder->retention_isr_rate)) style="display:none;" @endif>
                                <td class="text-muted fs-12" id="oc_retention_isr_label">
                                    Retenciones ISR ({{ rtrim(rtrim(number_format((float) ($purchaseOrder->retention_isr_rate ?? 0), 4), '0'), '.') }}%)
                                </td>
                                <td class="text-end fw-medium" id="oc_retention_isr">${{ number_format($purchaseOrder->retention_isr_amount, 2) }}</td>
                            </tr>
                                <tr id="oc_cedular_row" @if (is_null($purchaseOrder->cedular_rate)) style="display:none;" @endif>
                                    <td class="text-muted fs-12" id="oc_cedular_label">
                                        Impuesto cedular ({{ rtrim(rtrim(number_format((float) ($purchaseOrder->cedular_rate ?? 0), 4), '0'), '.') }}%)
                                    </td>
                                    <td class="text-end fw-medium" id="oc_cedular">${{ number_format($purchaseOrder->cedular_amount, 2) }}</td>
                                </tr>
                            <tr class="border-top">
                                <td class="fw-bold fs-14">Total</td>
                                <td class="text-end fw-bold fs-14 text-primary" id="oc_total">${{ number_format($purchaseOrder->total_with_iva, 2) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                {{-- Panel agregar concepto --}}
                @if ($canManageOrder)
                @if ($canModifyPurchaseOrder)
                <div id="oc_add_panel" class="border-top px-3 py-3" style="display:none;">
                    <p class="text-muted fs-12 fw-medium mb-2">
                        <i class="ri-add-circle-line me-1 text-primary"></i>Nuevo concepto
                    </p>

                    {{-- Estado búsqueda --}}
                    <div id="oc_state_search">
                        <div class="position-relative">
                            <div class="input-group">
                                <span class="input-group-text bg-light border-end-0">
                                    <i class="ri-search-line text-muted"></i>
                                </span>
                                <input type="text" id="oc_search_input"
                                       class="form-control border-start-0 ps-0"
                                       placeholder="Buscar concepto por código o descripción…"
                                       autocomplete="off">
                            </div>
                            <ul id="oc_search_dropdown"
                                class="list-group position-absolute w-100 shadow d-none"
                                style="top:100%;left:0;max-height:260px;overflow-y:auto;z-index:1050;"></ul>
                        </div>
                        <div class="mt-2 d-flex gap-2">
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="oc_btn_add_manual">
                                <i class="ri-pencil-line me-1"></i>Ingresar manualmente
                            </button>
                        </div>
                    </div>

                    {{-- Estado concepto seleccionado --}}
                    <div id="oc_state_selected" class="d-none">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <span class="text-success fs-13 fw-medium">
                                <i class="ri-checkbox-circle-line me-1"></i>Concepto seleccionado
                            </span>
                            <button type="button" id="oc_btn_change" class="btn btn-link btn-sm p-0 text-muted text-decoration-none">
                                <i class="ri-close-line me-1"></i>Cambiar
                            </button>
                        </div>
                        <div class="rounded-2 border bg-primary-subtle p-3 mb-3">
                            <p class="fw-bold mb-1" id="oc_preview_code"></p>
                            <p class="mb-1 text-body-secondary" id="oc_preview_desc"></p>
                            <span class="badge bg-white text-dark border" id="oc_preview_unit"></span>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-md-3">
                                <label class="form-label fs-12 fw-medium mb-1">Cantidad <span class="text-danger">*</span></label>
                                <input type="number" id="oc_inp_qty" class="form-control" step="0.0001" min="0.0001" placeholder="0">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label fs-12 fw-medium mb-1">P/U <span class="text-danger">*</span></label>
                                <input type="number" id="oc_inp_price" class="form-control" step="any" min="0" placeholder="0.00">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label fs-12 fw-medium mb-1">Fecha Entrega</label>
                                <input type="date" id="oc_inp_delivery" class="form-control">
                            </div>
                            <div class="col-md-3 d-flex align-items-end">
                                <div id="oc_add_error" class="text-danger fs-12 mb-2 d-none"></div>
                                <button type="button" id="oc_btn_save_item" class="btn btn-primary w-100">
                                    <i class="ri-add-line me-1"></i>Agregar
                                </button>
                            </div>
                        </div>
                    </div>

                    {{-- Estado manual (sin concepto del catálogo) --}}
                    <div id="oc_state_manual" class="d-none">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <span class="text-muted fs-13 fw-medium">
                                <i class="ri-pencil-line me-1"></i>Concepto libre (sin catálogo)
                            </span>
                            <button type="button" id="oc_btn_back_search" class="btn btn-link btn-sm p-0 text-muted text-decoration-none">
                                <i class="ri-arrow-left-line me-1"></i>Buscar catálogo
                            </button>
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-md-4">
                                <label class="form-label fs-12 fw-medium mb-1">Descripción <span class="text-danger">*</span></label>
                                <input type="text" id="oc_inp_manual_desc" class="form-control" maxlength="255" placeholder="Descripción del concepto">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label fs-12 fw-medium mb-1">Unidad <span class="text-danger">*</span></label>
                                <input type="text" id="oc_inp_manual_unit" class="form-control" maxlength="50" placeholder="PZA">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label fs-12 fw-medium mb-1">Cantidad <span class="text-danger">*</span></label>
                                <input type="number" id="oc_inp_manual_qty" class="form-control" step="0.0001" min="0.0001" placeholder="0">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label fs-12 fw-medium mb-1">P/U <span class="text-danger">*</span></label>
                                <input type="number" id="oc_inp_manual_price" class="form-control" step="any" min="0" placeholder="0.00">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label fs-12 fw-medium mb-1">Fecha Entrega</label>
                                <input type="date" id="oc_inp_manual_delivery" class="form-control">
                            </div>
                        </div>
                        <button type="button" id="oc_btn_save_manual" class="btn btn-primary">
                            <i class="ri-add-line me-1"></i>Agregar concepto
                        </button>
                    </div>
                </div>
                @endif
                @endif
            </div>
        </div>
    </div>
</div>

{{-- ── HITOS (CONDICIONES DE PAGO) ── --}}
<div class="row" id="hitos-container">
    @forelse ($orderedMilestones as $milestone)
        @php
            $milestonePosition = $loop->iteration;
            $percent     = $milestone->progress_percent;
            $isComplete  = $milestone->is_complete;
            $hasInvoice  = $milestone->invoices->isNotEmpty();
            $progressClass = $isComplete ? 'bg-success' : ($percent >= 50 ? 'bg-warning' : 'bg-danger');
            $tipoHitoMap = [
                'anticipo' => 'Anticipo',
                'regular'  => 'Pago Regular',
                'contado'  => 'Contado',
                'credito'  => 'Crédito',
            ];
            $tipoCondicionMap = ['contado' => 'Contado', 'credito' => 'Crédito'];
            $tipoValorMap = ['fijo' => 'Monto Fijo', 'porcentaje' => 'Porcentaje'];

            $today      = \Carbon\Carbon::today();
            $urgentDate = $today->copy()->addDays(7);
            $hasDueDate = !is_null($milestone->due_date);
            $isOverdue  = $hasDueDate && $milestone->due_date->lt($today);
            $isNearlyDue = $hasDueDate && !$isOverdue && $milestone->due_date->lte($urgentDate);

            // Semáforo: misma lógica que milestones/index (negro > rojo > amarillo > verde)
            if ($isComplete && !$hasInvoice) {
                $semBorder   = 'border-dark';
                $semHeader   = 'bg-dark text-white';
                $semDotColor = '#212529';
                $semLabel    = 'Sin factura';
                $semIcon     = 'ri-file-unknow-line';
                $semBadge    = 'bg-dark text-white';
            } elseif (!$isComplete && $isOverdue) {
                $semBorder   = 'border-danger';
                $semHeader   = 'bg-danger-subtle';
                $semDotColor = '#dc3545';
                $semLabel    = 'Vencido';
                $semIcon     = 'ri-alarm-warning-line';
                $semBadge    = 'bg-danger-subtle text-danger';
            } elseif (!$isComplete && $isNearlyDue) {
                $semBorder   = 'border-warning';
                $semHeader   = 'bg-warning-subtle';
                $semDotColor = '#ffc107';
                $semLabel    = 'Próximo a vencer';
                $semIcon     = 'ri-time-line';
                $semBadge    = 'bg-warning-subtle text-warning';
            } elseif ($isComplete) {
                $semBorder   = 'border-success';
                $semHeader   = 'bg-success-subtle';
                $semDotColor = '#28a745';
                $semLabel    = 'Completado';
                $semIcon     = 'ri-check-double-line';
                $semBadge    = 'bg-success-subtle text-success';
            } else {
                $semBorder   = 'border-success';
                $semHeader   = '';
                $semDotColor = '#28a745';
                $semLabel    = 'Al día';
                $semIcon     = 'ri-checkbox-circle-line';
                $semBadge    = 'bg-success-subtle text-success';
            }

            // Tiempo relativo al vencimiento (legible para humanos)
            $dueLabel = null;
            $dueLabelClass = 'text-muted';
            if ($hasDueDate) {
                $diffDays = $today->diffInDays($milestone->due_date, false); // negativo = pasado
                if ($diffDays === 0) {
                    $dueLabel = 'Vence hoy';
                    $dueLabelClass = 'text-danger fw-semibold';
                } elseif ($diffDays < 0) {
                    $abs = abs($diffDays);
                    $dueLabel = 'Hace ' . $abs . ' ' . ($abs === 1 ? 'día' : 'días');
                    $dueLabelClass = $isComplete ? 'text-muted' : 'text-danger fw-semibold';
                } elseif ($diffDays <= 7) {
                    $dueLabel = 'En ' . $diffDays . ' ' . ($diffDays === 1 ? 'día' : 'días');
                    $dueLabelClass = 'text-warning fw-semibold';
                } elseif ($diffDays <= 30) {
                    $weeks = (int) ceil($diffDays / 7);
                    $dueLabel = 'En ~' . $weeks . ' ' . ($weeks === 1 ? 'semana' : 'semanas');
                    $dueLabelClass = 'text-body';
                } else {
                    $months = (int) ceil($diffDays / 30);
                    $dueLabel = 'En ~' . $months . ' ' . ($months === 1 ? 'mes' : 'meses');
                    $dueLabelClass = 'text-muted';
                }
            }

            $activePayments = $milestone->payments->where('status', '!=', \App\Models\Payment::STATUS_SUSTITUIDO)->values();
            $paymentsCount = $activePayments->count();
            $initialPayment = $activePayments->first();
            $requiresInitialPaymentSplit = $paymentsCount === 1
                && $initialPayment?->status === 'por_autorizar';
            $committedPaymentAmount = (float) $milestone->payments
                ->whereIn('status', \App\Models\Payment::COMMITTED_STATUSES)
                ->sum('amount');
            $availablePaymentAmount = max(0, round($milestone->effective_amount - $committedPaymentAmount, 2));
            $canRegisterAdditionalPayment = $purchaseOrder->status === 'autorizada'
                && ($requiresInitialPaymentSplit || $availablePaymentAmount > 0);
            $canManageAdditionalPayments = auth()->user()->can('payment_authorizations.create');
            $canEditMilestone = $isAdmin;
            $canDeleteMilestone = !$milestone->payments->contains('status', 'pagado');
        @endphp

        <div class="col-md-6 col-xl-6 mb-3">
            <div class="card h-100 {{ $semBorder }} border-2 overflow-visible">
                <div class="card-header d-flex justify-content-between align-items-center py-2 {{ $semHeader }}">
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        {{-- Indicador semáforo --}}
                        <span style="display:inline-block;width:12px;height:12px;border-radius:50%;background:{{ $semDotColor }};flex-shrink:0;"></span>
                        <span class="fw-semibold fs-14">Hito #{{ $milestonePosition }}</span>
                        <i class="ri-information-line text-muted fs-14" data-bs-toggle="tooltip" data-bs-placement="top" title="ID en base de datos: {{ $milestone->id }}"></i>
                        <span class="badge bg-secondary-subtle text-secondary py-1 px-2 fs-11">
                            {{ $tipoCondicionMap[$milestone->payment_condition ?? 'credito'] ?? ($tipoHitoMap[$milestone->type] ?? $milestone->type) }}
                        </span>
                        @if ($milestone->is_advance)
                        <span class="badge bg-warning-subtle text-warning py-1 px-2 fs-11">
                            <i class="ri-bank-line me-1"></i>Anticipo
                        </span>
                        @endif
                        <span class="badge {{ $semBadge }} py-1 px-2 fs-11">
                            <i class="{{ $semIcon }} me-1"></i>{{ $semLabel }}
                        </span>
                    </div>
                    <div class="d-flex gap-1">
                        @if ($canManageOrder)
                        @if (!$purchaseOrder->is_closed && !$milestone->payments->whereIn('status', ['autorizado', 'pagado'])->count())
                            <button type="button" class="btn btn-xs btn-soft-primary btn-sm"
                                    title="Modificar monto" data-bs-toggle="modal"
                                    data-bs-target="#modalAdjustAmount{{ $milestone->id }}">
                                Modificar monto
                            </button>
                        @endif
                        @if ($canEditMilestone)
                            <button type="button" class="btn btn-xs btn-soft-primary btn-sm"
                                    title="Editar hito"
                                    data-bs-toggle="modal"
                                    data-bs-target="#modalEditMilestone{{ $milestone->id }}">
                                <i class="ri-edit-line fs-13"></i>
                            </button>
                        @endif
                        @endif
                        @if ($milestone->adjustments->isNotEmpty())
                            <button type="button" class="btn btn-xs btn-soft-secondary btn-sm"
                                    title="Bitácora de modificaciones de monto"
                                    data-bs-toggle="modal"
                                    data-bs-target="#modalMilestoneAdjustments{{ $milestone->id }}">
                                <i class="ri-history-line fs-13"></i>
                            </button>
                        @endif
                        @if ($canManageOrder)
                        @if ($canModifyPurchaseOrder)
                        @if ($canDeleteMilestone)
                            <form action="{{ route('milestones.destroy', $milestone) }}" method="POST"
                                  onsubmit="return confirm('¿Eliminar este hito y todos sus pagos?')">
                                @csrf @method('DELETE')
                                <button type="submit" class="btn btn-xs btn-soft-danger btn-sm" title="Eliminar hito">
                                    <i class="ri-delete-bin-line fs-13"></i>
                                </button>
                            </form>
                        @else
                            <button type="button" class="btn btn-xs btn-soft-secondary btn-sm"
                                    title="No se puede eliminar: el hito tiene pagos pagados registrados" disabled>
                                <i class="ri-lock-line fs-13"></i>
                            </button>
                        @endif
                        @elseif (!$canEditMilestone)
                            <button type="button" class="btn btn-xs btn-soft-secondary btn-sm"
                                    title="OC autorizada: solo admin puede editar" disabled>
                                <i class="ri-lock-line fs-13"></i>
                            </button>
                        @endif
                        @endif
                    </div>
                </div>

                <div class="card-body pb-2">
                    @if ($milestone->split_from_milestone_id)
                        <div class="text-info fs-12 mb-2">
                            Parcialidad del Hito #{{ $milestonePositionMap[$milestone->split_from_milestone_id] ?? $milestone->split_from_milestone_id }}
                        </div>
                    @endif
                    @if ($milestone->adjustments->isNotEmpty())
                        <div class="modal fade" id="modalMilestoneAdjustments{{ $milestone->id }}" tabindex="-1" aria-hidden="true">
                            <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <h5 class="modal-title"><i class="ri-history-line me-1"></i>Bitácora de modificaciones de monto — Hito #{{ $milestonePosition }}</h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                    </div>
                                    <div class="modal-body fs-13">
                                        @foreach ($milestone->adjustments as $adjustment)
                                            <div class="{{ $loop->last ? '' : 'border-bottom ' }}py-2">
                                                <strong>{{ $adjustment->user?->name ?? 'Usuario eliminado' }}</strong>
                                                · {{ $adjustment->created_at->format('d/m/Y H:i') }}<br>
                                                {{ $purchaseOrder->currency }} {{ number_format($adjustment->previous_amount, 2) }}
                                                → {{ number_format($adjustment->new_amount, 2) }}
                                                @if ($adjustment->previous_value_type === 'porcentaje')
                                                    (antes {{ $adjustment->previous_value }}%; ahora fijo)
                                                @endif
                                                <div>{{ $adjustment->reason }}</div>
                                                @if ($adjustment->partial_milestone_id)
                                                    <div>Parcialidad generada: Hito #{{ $milestonePositionMap[$adjustment->partial_milestone_id] ?? $adjustment->partial_milestone_id }}</div>
                                                @endif
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endif
                    {{-- Información del hito --}}
                    @php
                        $cash = $cashByMilestone[$milestone->id] ?? null;
                        $milestoneChecklist = $milestoneChecklists[$milestone->id];
                        $milestoneFulfillment = $milestone->fulfillments->first();
                        $showCash = $canSeePayments && $cash;
                    @endphp
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                        <div class="fw-semibold fs-14">{{ $milestone->concept ?: 'Sin concepto' }}</div>
                        <span class="badge bg-light text-body border py-1 px-2 fs-11 text-nowrap">{{ $tipoValorMap[$milestone->value_type] ?? $milestone->value_type }}</span>
                    </div>

                    {{-- Dinero: monto, cubierto y saldo con su avance --}}
                    <div class="border rounded p-2 mb-2">
                        <div class="row g-2 text-center">
                            @if ($showCash)
                                <div class="col-4">
                                    <div class="fs-11 text-muted">Monto del hito</div>
                                    <div class="fw-semibold fs-13">{{ $purchaseOrder->currency }} {{ number_format($cash['effective'], 2) }}</div>
                                </div>
                            @endif
                            <div class="{{ $showCash ? 'col-4' : 'col-12' }}">
                                <div class="fs-11 text-muted">Cubierto</div>
                                <div class="fw-semibold fs-13 text-success">{{ $purchaseOrder->currency }} {{ number_format($milestone->covered_amount, 2) }}</div>
                            </div>
                            @if ($showCash)
                                <div class="col-4">
                                    <div class="fs-11 text-muted">Saldo por pagar</div>
                                    <div class="fw-semibold fs-13 {{ $cash['balance'] > 0 ? 'text-danger' : 'text-success' }}">{{ $purchaseOrder->currency }} {{ number_format($cash['balance'], 2) }}</div>
                                </div>
                            @endif
                        </div>
                        <div class="d-flex justify-content-between align-items-center mt-2 mb-1">
                            <small class="text-muted">Progreso</small>
                            <small class="fw-semibold">{{ $percent }}%</small>
                        </div>
                        <div class="progress" style="height: 8px;" role="progressbar" aria-valuenow="{{ $percent }}" aria-valuemin="0" aria-valuemax="100" aria-label="Progreso del hito">
                            <div class="progress-bar {{ $progressClass }}" style="width: {{ $percent }}%"></div>
                        </div>
                        @if ($showCash)
                            <div class="d-flex flex-wrap gap-1 mt-2">
                                @foreach ([
                                    ['Pagado', $cash['paid'], 'bg-success-subtle text-success'],
                                    ['Abono recibido', $cash['credits'], 'bg-info-subtle text-info'],
                                    ['Tolerancia', $cash['tolerance'], 'bg-secondary-subtle text-secondary'],
                                    ['Autorizado sin pagar', $cash['authorized'], 'bg-primary-subtle text-primary'],
                                    ['Por autorizar', $cash['pending'], 'bg-warning-subtle text-warning'],
                                ] as [$chipLabel, $chipAmount, $chipClass])
                                    @if ($chipAmount > 0)
                                        <span class="badge {{ $chipClass }} fs-11 fw-normal">{{ $chipLabel }} {{ number_format($chipAmount, 2) }}</span>
                                    @endif
                                @endforeach
                            </div>
                        @endif
                    </div>

                    {{-- Fechas y plazos --}}
                    @if ($milestone->due_date || $milestone->invoice_date || $creditTermsService->hasTerms($milestone))
                        <div class="row g-2 mb-2">
                            @if ($milestone->due_date)
                                <div class="col-sm-6">
                                    <div class="fs-11 text-muted"><i class="ri-calendar-event-line me-1"></i>Vencimiento</div>
                                    <div class="fs-13 {{ $isOverdue && !$isComplete ? 'text-danger fw-semibold' : 'fw-medium' }}">{{ $milestone->due_date->format('d/m/Y') }}</div>
                                    @if ($dueLabel)
                                        <div class="fs-11 {{ $dueLabelClass }}">{{ $dueLabel }}</div>
                                    @endif
                                </div>
                            @endif
                            @if ($milestone->invoice_date)
                                <div class="col-sm-6">
                                    <div class="fs-11 text-muted"><i class="ri-file-text-line me-1"></i>Fecha factura</div>
                                    <div class="fs-13 fw-medium">{{ $milestone->invoice_date->format('d/m/Y') }}</div>
                                </div>
                            @endif
                            @if ($creditTermsService->hasTerms($milestone))
                                @php $creditBase = $creditTermsService->baseDate($milestone); @endphp
                                <div class="col-sm-6">
                                    <div class="fs-11 text-muted"><i class="ri-time-line me-1"></i>Plazo de crédito</div>
                                    <div class="fs-13 fw-medium">
                                        {{ $milestone->credit_days }} días desde
                                        {{ $creditTermsService->startsWith($milestone) === 'fulfillment_validated' ? 'cumplimiento validado' : 'validación de factura' }}
                                    </div>
                                    <div class="fs-11 {{ $creditBase ? 'text-success' : 'text-muted' }}">
                                        {{ $creditBase ? 'Inicio: ' . $creditBase->format('d/m/Y') . ' (vencimiento calculado)' : 'Inicio pendiente: vencimiento estimado' }}
                                    </div>
                                </div>
                            @endif
                        </div>
                    @endif

                    {{-- ¿Se puede autorizar un pago? --}}
                    @php
                        $checklistPending = collect($milestoneChecklist['requirements'])->where('required', true)->where('met', false);
                        $checklistTooltip = collect($milestoneChecklist['requirements'])
                            ->where('applicable', true)
                            ->map(fn ($requirement) => $requirement['label'].': '.$requirement['detail'])
                            ->implode(' · ');
                    @endphp
                    <div class="border rounded p-2 mt-2 {{ $milestoneChecklist['complete'] ? 'border-success-subtle' : 'border-danger-subtle' }}">
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <div>
                                <span class="fs-12 fw-semibold"><i class="ri-list-check-2 me-1"></i>Autorizar pagos</span>
                                <small class="d-block fs-11 text-muted">¿Se puede autorizar un pago?</small>
                            </div>
                            <span class="badge {{ $milestoneChecklist['complete'] ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' }} fs-11"
                                  title="{{ $checklistTooltip }}">
                                {{ $milestoneChecklist['complete'] ? 'Listo para autorizar' : 'No se debe autorizar' }}
                            </span>
                        </div>
                        @foreach ($checklistPending as $requirement)
                            <div class="fs-12 text-danger mt-1"><i class="ri-close-circle-line me-1"></i>Falta: {{ $requirement['label'] }} · {{ $requirement['detail'] }}</div>
                        @endforeach
                        @if ($milestone->delivery_confirmed_at)
                            <div class="fs-12 mt-1">
                                <i class="ri-checkbox-circle-line text-success me-1"></i>Entrega confirmada · <span class="fw-medium">{{ $milestone->fulfillment_type_label ?? 'Sin tipo' }}</span>
                                @if ($milestoneFulfillment?->comment)
                                    <span class="d-block fs-11 text-muted">{{ $milestoneFulfillment->comment }}</span>
                                @endif
                                @if ($milestoneFulfillment?->evidence)
                                    <a class="d-block fs-11" href="{{ route('evidences.download', ['evidence' => $milestoneFulfillment->evidence, 'disposition' => 'inline']) }}" target="_blank">
                                        <i class="ri-attachment-2"></i> Ver evidencia
                                    </a>
                                @endif
                                @if ($milestone->deliveryConfirmedBy)
                                    <span class="d-block fs-11 text-muted"><i class="ri-shield-check-line me-1"></i>Validado por {{ $milestone->deliveryConfirmedBy->name }} · {{ $milestone->delivery_confirmed_at->format('d/m/Y') }}</span>
                                @endif
                            </div>
                        @endif
                        @can('milestone_validations.authorize')
                            @if ($milestone->delivery_confirmed_at)
                                <form action="{{ route('purchase_orders.milestones.confirm_delivery', [$purchaseOrder, $milestone]) }}" method="POST" class="mt-1"
                                      onsubmit="return confirm('{{ $milestoneFulfillment ? '¿Revocar la confirmación de entrega de este hito? Se eliminará el registro de cumplimiento (' . $milestoneFulfillment->type_label . '); el archivo se conserva en las evidencias de la OC.' : '¿Revocar la confirmación de entrega de este hito?' }}')">
                                    @csrf
                                    <button type="submit" class="btn btn-xs btn-soft-secondary btn-sm">Revocar confirmación de entrega</button>
                                </form>
                            @elseif ($milestone->deliveries()->exists())
                                <form action="{{ route('purchase_orders.milestones.confirm_delivery', [$purchaseOrder, $milestone]) }}" method="POST" class="mt-1">
                                    @csrf
                                    <button type="submit" class="btn btn-xs btn-soft-success btn-sm">
                                        <i class="ri-check-double-line me-1"></i>Confirmar entrega completa del hito
                                    </button>
                                </form>
                            @endif
                        @endcan
                    </div>

                    {{-- ¿El hito está abierto o cerrado? --}}
                    <div class="border rounded p-2 mt-2">
                        @include('purchase_orders.partials._event_status', ['eventStatus' => $eventStatuses[$milestone->id]])
                    </div>
                </div>

                @if ($canSeePayments)
                {{-- Pagos del hito --}}
                <div class="card-body pt-0">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <small class="fw-semibold text-muted text-uppercase fs-11">Pagos ({{ $milestone->payments->count() }})</small>
                    </div>

                    @if ($milestone->payments->count() > 0)
                        <div class="row g-2">
                                    @foreach ($milestone->payments as $payment)
                                        @php
                                            $payStatusMap = [
                                                'por_autorizar' => ['label' => 'Por autorizar', 'class' => 'bg-warning-subtle text-warning',     'bg' => 'bg-warning-subtle', 'accent' => 'border-warning',   'icon' => 'ri-time-line'],
                                                'pospuesto'     => ['label' => 'Pospuesto',     'class' => 'bg-secondary-subtle text-secondary', 'bg' => 'bg-secondary-subtle', 'accent' => 'border-secondary', 'icon' => 'ri-pause-circle-line'],
                                                'autorizado'    => ['label' => 'Autorizado',    'class' => 'bg-info-subtle text-info',           'bg' => 'bg-info-subtle', 'accent' => 'border-info',      'icon' => 'ri-shield-check-line'],
                                                'pagado'        => ['label' => 'Pagado',        'class' => 'bg-success-subtle text-success',     'bg' => 'bg-success-subtle', 'accent' => 'border-success',   'icon' => 'ri-checkbox-circle-line'],
                                                'rechazado'     => ['label' => 'Rechazado',     'class' => 'bg-danger-subtle text-danger',       'bg' => 'bg-danger-subtle', 'accent' => 'border-danger',    'icon' => 'ri-close-circle-line'],
                                                'sustituido'    => ['label' => 'Sustituido',    'class' => 'bg-secondary-subtle text-secondary', 'bg' => 'bg-secondary-subtle', 'accent' => 'border-secondary', 'icon' => 'ri-repeat-line'],
                                            ];
                                            $ps = $payStatusMap[$payment->status] ?? ['label' => $payment->status, 'class' => 'bg-secondary-subtle text-secondary', 'bg' => 'bg-secondary-subtle', 'accent' => 'border-secondary', 'icon' => 'ri-question-line'];
                                            $isAdminUser = auth()->user()?->hasRole('admin');
                                            $originText = match ($payment->origin) {
                                                \App\Models\Payment::ORIGIN_REST => $payment->sourcePayment ? 'Resto de '.$payment->sourcePayment->folio : 'Resto de un PAY eliminado',
                                                \App\Models\Payment::ORIGIN_CREDIT => $payment->sourcePayment ? 'Abono del excedente de '.$payment->sourcePayment->folio : 'Abono de un PAY eliminado',
                                                \App\Models\Payment::ORIGIN_REPLACEMENT => 'Saldo del hito'.($payment->sourcePayment ? '; sustituye a '.$payment->sourcePayment->folio : ''),
                                                default => null,
                                            };
                                            $replacedText = $payment->status === 'sustituido'
                                                ? ($payment->replacedBy
                                                    ? 'Sustituido por '.$payment->replacedBy->folio
                                                    : (($cash['free'] ?? 0) <= 0.004 ? 'El hito ya quedó cubierto' : 'Diferencia cubierta por tolerancia'))
                                                : null;
                                            $paymentDaysDiff = $today->diffInDays($payment->payment_date, false);
                                            if ($paymentDaysDiff === 0) {
                                                $paymentDateLabel = 'Vence hoy';
                                                $paymentDateLabelClass = 'text-danger fw-semibold';
                                            } elseif ($paymentDaysDiff < 0) {
                                                $paymentDateLabel = 'Hace ' . abs($paymentDaysDiff) . ' ' . (abs($paymentDaysDiff) === 1 ? 'día' : 'días');
                                                $paymentDateLabelClass = $payment->status === 'pagado' ? 'text-muted' : 'text-danger fw-semibold';
                                            } elseif ($paymentDaysDiff <= 7) {
                                                $paymentDateLabel = 'En ' . $paymentDaysDiff . ' ' . ($paymentDaysDiff === 1 ? 'día' : 'días');
                                                $paymentDateLabelClass = 'text-warning fw-semibold';
                                            } else {
                                                $paymentDateLabel = 'En ~' . (int) ceil($paymentDaysDiff / 7) . ' ' . ((int) ceil($paymentDaysDiff / 7) === 1 ? 'semana' : 'semanas');
                                                $paymentDateLabelClass = 'text-muted';
                                            }

                                            // Transiciones permitidas por rol y estatus
                                            $transitions = $isAdminUser
                                                ? match ($payment->status) {
                                                    'por_autorizar', 'pospuesto' => [
                                                        'autorizado' => ['label' => 'Autorizar',  'icon' => 'ri-check-line',           'btn' => 'btn-soft-info',    'confirm' => '¿Autorizar este pago?'],
                                                        'rechazado'  => ['label' => 'Rechazar',   'icon' => 'ri-close-circle-line',    'btn' => 'btn-soft-danger',  'confirm' => '¿Rechazar este pago?'],
                                                    ],
                                                    'rechazado' => [
                                                        'por_autorizar' => ['label' => 'Reactivar', 'icon' => 'ri-arrow-go-back-line', 'btn' => 'btn-soft-warning', 'confirm' => '¿Reactivar este pago a «Por autorizar»?'],
                                                    ],
                                                    default => [],
                                                }
                                                : [];
                                        @endphp
                                        <div class="col-12 col-sm-6">
                                            <div class="border-start border-4 {{ $ps['accent'] }} rounded p-2 h-100 shadow-sm {{ $ps['bg'] }} {{ $payment->status === 'sustituido' ? 'opacity-75' : '' }}" data-bs-theme="light">
                                                <div class="d-flex justify-content-between align-items-start gap-1 mb-1">
                                                    <span class="badge bg-white border {{ $ps['accent'] }} {{ explode(' ', $ps['class'])[1] ?? '' }} py-1 px-2 fs-11"><i class="{{ $ps['icon'] }} me-1"></i>{{ $ps['label'] }}</span>
                                                    <div class="dropdown">
                                                    <button class="btn btn-light btn-sm" type="button"
                                                            data-bs-toggle="dropdown" aria-expanded="false"
                                                            title="Acciones">
                                                        <i class="ri-more-2-fill"></i>
                                                    </button>
                                                    <ul class="dropdown-menu dropdown-menu-end">
                                                        {{-- Transiciones de estatus --}}
                                                        @can('payments_payable.update')
                                                        @foreach ($transitions as $newStatus => $transition)
                                                            @php
                                                                $blockedByChecklist = $newStatus === 'autorizado' && !$milestoneChecklist['complete'] && !auth()->user()->hasRole('admin');
                                                                $adminChecklistOverride = $newStatus === 'autorizado' && !$milestoneChecklist['complete'] && auth()->user()->hasRole('admin');
                                                            @endphp
                                                            <li>
                                                                @if ($blockedByChecklist)
                                                                    <span class="dropdown-item-text text-muted d-flex align-items-start gap-1 border border-dashed rounded mx-2 py-1 fs-12"
                                                                          style="cursor:not-allowed; border-style:dashed !important;"
                                                                          title="Bloqueado: checklist pendiente ({{ implode(', ', $milestoneChecklist['pending']) }})">
                                                                        <i class="ri-lock-line mt-1"></i>
                                                                        <span>Autorizar bloqueado<small class="d-block fs-11 text-danger">Falta: {{ implode(', ', $milestoneChecklist['pending']) }}</small></span>
                                                                    </span>
                                                                @elseif ($newStatus === 'autorizado')
                                                                    <button type="button" class="dropdown-item"
                                                                            data-bs-toggle="modal" data-bs-target="#modalAuthorizePayment{{ $payment->id }}">
                                                                        <i class="{{ $transition['icon'] }} me-1"></i>{{ $transition['label'] }}
                                                                    </button>
                                                                @else
                                                                <form action="{{ route('payments.update', $payment) }}" method="POST">
                                                                    @csrf @method('PATCH')
                                                                    <input type="hidden" name="status" value="{{ $newStatus }}">
                                                                    <input type="hidden" name="origin" value="purchase_order_detail">
                                                                    <button type="submit" class="dropdown-item"
                                                                            onclick="return confirm('{{ $adminChecklistOverride ? 'ATENCION: el hito no cumple su checklist (' . implode(', ', $milestoneChecklist['pending']) . '). Se autorizara como excepcion de administrador. ' : '' }}{{ $transition['confirm'] }}')">
                                                                        <i class="{{ $transition['icon'] }} me-1"></i>{{ $transition['label'] }}
                                                                    </button>
                                                                </form>
                                                                @endif
                                                            </li>
                                                        @endforeach
                                                        @endcan

                                                        {{-- Revertir autorización: Dirección y admin, mientras el PAY no tenga SPEI --}}
                                                        @can('payment_authorizations.authorize')
                                                        @if (in_array($payment->status, ['por_autorizar', 'autorizado'], true) && ! $payment->spei_receipt_path)
                                                        <li>
                                                            <button type="button" class="dropdown-item"
                                                                    data-bs-toggle="modal" data-bs-target="#modalModifyPaymentAmount{{ $payment->id }}">
                                                                <i class="ri-edit-line me-1"></i>Modificar monto
                                                            </button>
                                                        </li>
                                                        @endif
                                                        @if ($payment->status === 'autorizado' && ! $payment->spei_receipt_path)
                                                        <li>
                                                            <form action="{{ route('payments.revert_authorization', $payment) }}" method="POST">
                                                                @csrf @method('PATCH')
                                                                <button type="submit" class="dropdown-item"
                                                                        onclick="return confirm('¿Revertir la autorización de este pago? Regresará a «Por autorizar».')">
                                                                    <i class="ri-arrow-go-back-line me-1"></i>Revertir autorización
                                                                </button>
                                                            </form>
                                                        </li>
                                                        @endif
                                                        @endcan

                                                        @if ($canRequestPaymentReactivation)
                                                        @if ($payment->status === 'rechazado')
                                                        <li>
                                                            <button type="button" class="dropdown-item text-warning"
                                                                    data-bs-toggle="modal"
                                                                    data-bs-target="#modalRequestPaymentReactivation{{ $payment->id }}">
                                                                <i class="ri-refresh-line me-1"></i>Solicitar reactivación
                                                            </button>
                                                        </li>
                                                        @endif
                                                        @endif

                                                        {{-- SPEI: subir/reemplazar --}}
                                                        @can('payments_paid.register')
                                                        @if ($payment->status === 'autorizado')
                                                        <li>
                                                            <button type="button" class="dropdown-item"
                                                                    data-bs-toggle="modal"
                                                                    data-bs-target="#modalPayPayment{{ $payment->id }}">
                                                                <i class="ri-file-upload-line me-1"></i>Registrar pagado
                                                            </button>
                                                        </li>
                                                        @endif
                                                        @endcan

                                                        {{-- Corrección de un pago pagado --}}
                                                        @if ($payment->status === 'pagado' && $canCorrectPaid)
                                                        <li>
                                                            <button type="button" class="dropdown-item"
                                                                    data-bs-toggle="modal"
                                                                    data-bs-target="#modalCorrectPayment{{ $payment->id }}">
                                                                <i class="ri-edit-box-line me-1"></i>Corregir pago
                                                            </button>
                                                        </li>
                                                        @endif

                                                        {{-- SPEI: ver --}}
                                                        @if ($payment->spei_receipt_path)
                                                        @if (auth()->user()->can('payments_paid.view'))
                                                        @php
                                                            $speiExt = strtolower(pathinfo($payment->spei_receipt_name ?: $payment->spei_receipt_path, PATHINFO_EXTENSION));
                                                            $speiIsImage = in_array($speiExt, ['jpg', 'jpeg', 'png', 'webp'], true);
                                                        @endphp
                                                        <li>
                                                            <button type="button"
                                                                    class="dropdown-item js-open-spei-modal"
                                                                    data-spei-preview-url="{{ route('payments.spei_receipt.download', ['payment' => $payment, 'disposition' => 'inline']) }}"
                                                                    data-spei-download-url="{{ route('payments.spei_receipt.download', $payment) }}"
                                                                    data-spei-name="{{ $payment->spei_receipt_name ?: ('SPEI-' . $payment->folio) }}"
                                                                    data-spei-is-image="{{ $speiIsImage ? '1' : '0' }}">
                                                                <i class="ri-eye-line me-1"></i>Ver SPEI
                                                            </button>
                                                        </li>
                                                        @endif
                                                        @endif

                                                        {{-- Eliminar (un pago pagado solo se elimina desde «Corregir pago») --}}
                                                        @if (in_array($payment->status, ['por_autorizar', 'autorizado'], true) && ! $payment->spei_receipt_path)
                                                        @cannot('payments_payable.update')
                                                        @can('payment_authorizations.authorize')
                                                        <li><hr class="dropdown-divider"></li>
                                                        <li>
                                                            <form action="{{ route('payments.destroy_unpaid', $payment) }}" method="POST"
                                                                  onsubmit="return confirm('¿Eliminar este pago?')">
                                                                @csrf @method('DELETE')
                                                                <button type="submit" class="dropdown-item text-danger">
                                                                    <i class="ri-delete-bin-line me-1"></i>Eliminar pago
                                                                </button>
                                                            </form>
                                                        </li>
                                                        @endcan
                                                        @endcannot
                                                        @endif
                                                        @if (! in_array($payment->status, ['pagado', 'sustituido'], true))
                                                        @can('payments_payable.update')
                                                        <li><hr class="dropdown-divider"></li>
                                                        <li>
                                                            <form action="{{ route('payments.destroy', $payment) }}" method="POST"
                                                                  onsubmit="return confirm('¿Eliminar este pago?')">
                                                                @csrf @method('DELETE')
                                                                <button type="submit" class="dropdown-item text-danger">
                                                                    <i class="ri-delete-bin-line me-1"></i>Eliminar pago
                                                                </button>
                                                            </form>
                                                        </li>
                                                        @endcan
                                                        @endif
                                                    </ul>
                                                    </div>
                                                </div>

                                                <div class="fw-semibold fs-13 {{ $payment->status === 'sustituido' ? 'text-decoration-line-through text-muted' : '' }}">{{ $payment->folio }}</div>
                                                @if ($originText)
                                                    <div class="fs-11 text-muted">
                                                        @if ($payment->origin === 'credit')<span class="badge bg-info-subtle text-info fs-10">Abono</span>@endif
                                                        {{ $originText }}
                                                    </div>
                                                @endif
                                                @if ($replacedText)
                                                    <div class="fs-11 text-muted">{{ $replacedText }}</div>
                                                @endif

                                                <div class="fs-16 fw-semibold mt-1 {{ $payment->status === 'sustituido' ? 'text-decoration-line-through text-muted' : '' }}">
                                                    {{ $purchaseOrder->currency }} ${{ number_format($payment->amount, 2) }}
                                                </div>
                                                @if ($payment->original_amount !== null && abs((float) $payment->original_amount - (float) $payment->amount) > 0.004)
                                                    <div class="fs-11 text-muted">de ${{ number_format($payment->original_amount, 2) }}</div>
                                                @endif
                                                @if ($payment->status === 'pagado' && $payment->paid_amount !== null && abs((float) $payment->paid_amount - (float) $payment->amount) > 0.004)
                                                    <div class="fs-11 text-muted">SPEI ${{ number_format($payment->paid_amount, 2) }} · aplicado ${{ number_format($payment->applied_amount_value, 2) }}</div>
                                                @endif

                                                <div class="border-top border-dashed mt-2 pt-2">
                                                    <div class="fs-11 text-muted"><i class="ri-calendar-check-line me-1"></i>Fecha de pago</div>
                                                    <div class="fs-12 fw-medium">{{ $payment->payment_date->format('d/m/Y') }}</div>
                                                    <div class="fs-11 {{ $paymentDateLabelClass }}">{{ $paymentDateLabel }}</div>
                                                    @if (($milestone->payment_condition ?? 'credito') === 'credito')
                                                        <div class="fs-11 text-muted mt-1"><i class="ri-file-text-line me-1"></i>Fecha factura: {{ $payment->invoice_date ? $payment->invoice_date->format('d/m/Y') : '—' }}</div>
                                                    @endif
                                                </div>
                                            </div>
                                        </div>
                                    @endforeach
                        </div>

                        @can('payments_paid.register')
                        @foreach ($milestone->payments->where('status', 'autorizado') as $payment)
                            @include('payments.utilities.pay_modal', ['payment' => $payment, 'currency' => $purchaseOrder->currency, 'fromDetail' => true])
                        @endforeach
                        @endcan
                        @if (auth()->user()->can('payment_authorizations.authorize') && auth()->user()->can('payments_payable.update'))
                        @foreach ($milestone->payments->whereIn('status', ['por_autorizar', 'pospuesto']) as $payment)
                            @include('payments.utilities.authorize_modal', [
                                'payment' => $payment,
                                'currency' => $purchaseOrder->currency,
                                'fromDetail' => true,
                                'checklistWarning' => $milestoneChecklist['complete']
                                    ? null
                                    : 'ATENCION: el hito no cumple su checklist ('.implode(', ', $milestoneChecklist['pending']).'). Se autorizara como excepcion de administrador.',
                            ])
                        @endforeach
                        @endif
                        @can('payment_authorizations.authorize')
                        @foreach ($milestone->payments->whereIn('status', ['por_autorizar', 'autorizado'])->whereNull('spei_receipt_path') as $payment)
                            @include('payments.utilities.modify_amount_modal', ['payment' => $payment, 'currency' => $purchaseOrder->currency])
                        @endforeach
                        @endcan
                        @if ($canCorrectPaid)
                        @foreach ($milestone->payments->where('status', 'pagado') as $payment)
                            @include('payments.utilities.correct_modal', ['payment' => $payment, 'currency' => $purchaseOrder->currency])
                        @endforeach
                        @endif
                        @include('payments.utilities.preview_script')
                    @else
                        <p class="text-muted fs-12 mb-0 text-center">Sin pagos registrados.</p>
                    @endif

                    @if ($canManageAdditionalPayments && $canRegisterAdditionalPayment)
                        <button type="button" class="btn btn-outline-primary btn-sm d-block w-100 mt-2"
                                data-bs-toggle="modal" data-bs-target="#modalAddPayment{{ $milestone->id }}">
                            <i class="ri-add-line me-1"></i>Agregar pago por autorizar
                        </button>
                    @endif
                </div>
                @endif

            </div>
        </div>
    @empty
        <div class="col-12">
            <div class="card">
                <div class="card-body text-center text-muted py-5">
                    <i class="ri-flag-line fs-36 d-block mb-2"></i>
                    No hay hitos configurados. Agrega el primero con el botón <strong>"Agregar hito"</strong>.
                </div>
            </div>
        </div>
    @endforelse
</div>

@can('invoices.view')
{{-- ── FACTURAS ── --}}
<div class="row mb-4">
    <div class="col-12">
        <div class="card">
            <div class="card-header border-bottom d-flex justify-content-between align-items-center py-2">
                <h5 class="card-title mb-0">
                    <i class="ri-file-pdf-line me-1 text-danger"></i> Facturas
                    <span class="badge bg-secondary-subtle text-secondary ms-1">{{ $purchaseOrder->invoices->count() }}</span>
                </h5>
                @if (auth()->user()->can('invoice_intake.create'))
                <button type="button" class="btn btn-sm btn-primary"
                        data-bs-toggle="modal" data-bs-target="#modalCreateInvoice">
                    <i class="ri-upload-2-line me-1"></i> Subir factura
                </button>
                @endif
            </div>

            @if ($purchaseOrder->invoices->count() > 0)
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Estatus</th>
                                <th>Folio</th>
                                <th>Archivo</th>
                                <th>Fecha</th>
                                <th>Moneda</th>
                                <th class="text-end">Importe</th>
                                <th class="text-end">Nota credito</th>
                                <th class="text-end">Alcance liquido</th>
                                <th>Vencimiento</th>
                                <th>Hitos vinculados</th>
                                <th class="text-center">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($purchaseOrder->invoices as $invoice)
                                @php
                                    $statusMap = [
                                        'en_proceso' => ['label' => 'En Proceso', 'class' => 'bg-warning-subtle text-warning'],
                                        'aceptada' => ['label' => 'Aceptada', 'class' => 'bg-success-subtle text-success'],
                                        'rechazada' => ['label' => 'Rechazada', 'class' => 'bg-danger-subtle text-danger'],
                                    ];
                                    $statusMeta = $statusMap[$invoice->status] ?? $statusMap['en_proceso'];
                                @endphp
                                <tr>
                                    <td>
                                        <span class="badge {{ $statusMeta['class'] }}">{{ $statusMeta['label'] }}</span>

                                        {{--  
                                        @if ($canManageOrder)
                                            <form action="{{ route('invoices.status.update', $invoice) }}" method="POST" class="mt-1">
                                                @csrf
                                                @method('PATCH')
                                                <select name="status" class="form-select form-select-sm">
                                                    <option value="en_proceso" {{ $invoice->status === 'en_proceso' ? 'selected' : '' }}>En Proceso</option>
                                                    <option value="aceptada" {{ $invoice->status === 'aceptada' ? 'selected' : '' }}>Aceptada</option>
                                                    <option value="rechazada" {{ $invoice->status === 'rechazada' ? 'selected' : '' }}>Rechazada</option>
                                                </select>
                                                <select name="purchase_order_milestone_id" class="form-select form-select-sm mt-1">
                                                    <option value="">Seleccionar hito...</option>
                                                    @foreach ($purchaseOrder->milestones as $milestoneOption)
                                                        <option value="{{ $milestoneOption->id }}" {{ optional($invoice->milestones->first())->id === $milestoneOption->id ? 'selected' : '' }}>
                                                            {{ $milestoneOption->concept ?: $milestoneOption->payment_condition ?: ('Hito #' . $milestoneOption->id) }}
                                                        </option>
                                                    @endforeach
                                                </select>
                                                <button type="submit" class="btn btn-xs btn-primary mt-1 w-100" style="padding: 2px 8px;">
                                                    Guardar
                                                </button>
                                            </form>
                                        @endif
                                        --}}
                                    </td>
                                    <td class="fw-medium fs-12">
                                        {{ $invoice->folio ?: '—' }}
                                    </td>
                                    <td>
                                        @if ($invoice->file_name)
                                            <i class="ri-file-pdf-2-line text-danger me-1"></i>
                                            <span class="fw-medium">{{ $invoice->file_name }}</span>
                                        @else
                                            <span class="text-muted fs-12">Sin archivo</span>
                                        @endif
                                    </td>
                                    <td class="text-nowrap fs-12">
                                        {{ $invoice->attached_at->format('d/m/Y H:i') }}
                                    </td>
                                    <td>
                                        <span class="badge bg-light text-dark border py-1 px-2 fs-12">
                                            {{ $invoice->currency }}
                                        </span>
                                    </td>
                                    <td class="text-end fw-semibold">
                                        {{ number_format($invoice->amount, 2) }}
                                    </td>
                                    <td class="text-end">
                                        {{ $invoice->credit_note_amount !== null ? number_format((float) $invoice->credit_note_amount, 2) : '—' }}
                                    </td>
                                    <td class="text-end fw-semibold text-primary">
                                        {{ number_format((float) ($invoice->net_scope ?? $invoice->amount), 2) }}
                                    </td>
                                    <td class="text-nowrap fs-12">
                                        {{ optional($invoice->due_date)->format('d/m/Y') ?: '—' }}
                                    </td>
                                    <td>
                                        @forelse ($invoice->milestones as $im)
                                            <span class="badge bg-info-subtle text-info py-1 px-2 fs-11 me-1">
                                                Hito #{{ $milestonePositionMap[$im->id] ?? $im->id }}
                                            </span>
                                        @empty
                                            <span class="text-muted fs-12">—</span>
                                        @endforelse
                                    </td>
                                    <td class="text-center">
                                        <div class="d-flex gap-1 justify-content-center">
                                            @if (auth()->user()->can('invoices.view'))
                                            <a href="{{ route('invoices.show', $invoice) }}"
                                               class="btn btn-xs btn-soft-info" style="padding: 2px 8px;"
                                               title="Ver detalle de la factura" aria-label="Ver detalle de la factura">
                                                <i class="ri-eye-line"></i>
                                            </a>
                                            @endif
                                            @if ($invoice->file_path)
                                            <a href="{{ route('invoices.download', $invoice) }}"
                                               download="{{ $invoice->file_name }}"
                                               class="btn btn-xs btn-soft-primary" style="padding: 2px 8px;"
                                               title="Descargar PDF" aria-label="Descargar PDF">
                                                <i class="ri-download-2-line"></i>
                                            </a>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot class="table-light">
                            <tr>
                                <td colspan="5" class="text-end fw-semibold fs-13">Total facturado (solo aceptadas):</td>
                                <td class="text-end fw-bold text-primary">
                                    {{ number_format((float) $purchaseOrder->invoices->where('status', 'aceptada')->sum(function ($invoice) { return (float) ($invoice->net_scope ?? $invoice->amount ?? 0); }), 2) }}
                                </td>
                                <td colspan="5"></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            @else
                <div class="card-body text-center text-muted py-4">
                    <i class="ri-file-pdf-line fs-36 d-block mb-2 text-danger opacity-50"></i>
                    No hay facturas registradas.@can('invoice_intake.create') Usa el botón <strong>"Subir factura"</strong> para agregar la primera.@endcan
                </div>
            @endif
        </div>
    </div>
</div>
@endcan

{{-- ── EVIDENCIAS ── --}}
@if (auth()->user()->can('purchase_order_evidences.view'))
<div class="row mb-4">
    <div class="col-12">
        <div class="card">
            <div class="card-header border-bottom d-flex justify-content-between align-items-center py-2">
                <h5 class="card-title mb-0">
                    <i class="ri-image-add-line me-1 text-info"></i> Evidencias
                    <span class="badge bg-info-subtle text-info ms-1">{{ $purchaseOrder->evidences->count() }}</span>
                </h5>
                @can('purchase_order_evidences.create')
                <button type="button" class="btn btn-sm btn-info"
                        data-bs-toggle="modal" data-bs-target="#modalCreateEvidence">
                    <i class="ri-upload-2-line me-1"></i> Subir evidencia
                </button>
                @endcan
            </div>

            @if ($purchaseOrder->evidences->count() > 0)
                @foreach ($groupedEvidences as $groupDate => $evidences)
                    <div class="card-body {{ !$loop->first ? 'border-top' : '' }}">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <h6 class="mb-0 fw-semibold text-muted">
                                <i class="ri-calendar-line me-1"></i>
                                {{ $groupDate === 'sin-fecha' ? 'Sin fecha' : \Carbon\Carbon::parse($groupDate)->format('d/m/Y') }}
                            </h6>
                            <span class="badge bg-light text-dark border">{{ $evidences->count() }} archivo(s)</span>
                        </div>

                        <div class="row g-3">
                            @foreach ($evidences as $evidence)
                                @php
                                    $isImage = \Illuminate\Support\Str::startsWith((string) $evidence->mime_type, 'image/');
                                    $previewUrl = route('evidences.download', ['evidence' => $evidence, 'disposition' => 'inline']);
                                @endphp
                                <div class="col-sm-6 col-lg-4 col-xl-3">
                                    <div class="card h-100 border oc-evidence-card">
                                        <button type="button"
                                                class="btn oc-evidence-preview p-0 text-start js-open-evidence-modal"
                                                data-evidence-preview-url="{{ $previewUrl }}"
                                                data-evidence-download-url="{{ route('evidences.download', $evidence) }}"
                                                data-evidence-name="{{ $evidence->file_name }}"
                                                data-evidence-is-image="{{ $isImage ? 1 : 0 }}"
                                                title="Previsualizar evidencia">
                                            @if ($isImage)
                                                <img src="{{ $previewUrl }}" alt="{{ $evidence->file_name }}" class="oc-evidence-thumb">
                                            @else
                                                <div class="oc-evidence-doc d-flex flex-column align-items-center justify-content-center">
                                                    <i class="ri-file-pdf-2-line text-danger fs-32"></i>
                                                    <span class="fs-11 text-muted mt-1">Documento</span>
                                                </div>
                                            @endif
                                        </button>
                                        <div class="card-body p-2">
                                            <p class="mb-1 fs-12 fw-semibold text-truncate" title="{{ $evidence->file_name }}">
                                                {{ $evidence->file_name }}
                                            </p>
                                            <div class="d-flex justify-content-between align-items-center mb-2">
                                                <span class="badge {{ $evidence->source === 'supplier_portal' ? 'bg-primary-subtle text-primary' : 'bg-success-subtle text-success' }} fs-10">
                                                    {{ $evidence->source === 'supplier_portal' ? 'Proveedor' : 'Interno' }}
                                                </span>
                                                <small class="text-muted fs-11">{{ $evidence->created_at?->format('H:i') }}</small>
                                            </div>
                                            <div class="text-muted fs-11 mb-2 text-truncate" title="{{ $evidence->uploader?->name ?? 'Sistema' }}">
                                                <i class="ri-user-line me-1"></i>{{ $evidence->uploader?->name ?? 'Sistema' }}
                                            </div>
                                            @if ($evidence->description)
                                                <div class="text-muted fs-11 mb-2 text-truncate" title="{{ $evidence->description }}">
                                                    {{ $evidence->description }}
                                                </div>
                                            @endif
                                            <div class="d-flex gap-1">
                                                <button type="button"
                                                        class="btn btn-xs btn-soft-info flex-fill js-open-evidence-modal"
                                                        data-evidence-preview-url="{{ $previewUrl }}"
                                                        data-evidence-download-url="{{ route('evidences.download', $evidence) }}"
                                                        data-evidence-name="{{ $evidence->file_name }}"
                                                        data-evidence-is-image="{{ $isImage ? 1 : 0 }}"
                                                        title="Previsualizar">
                                                    <i class="ri-eye-line"></i>
                                                </button>
                                                <a href="{{ route('evidences.download', $evidence) }}"
                                                   target="_blank"
                                                   class="btn btn-xs btn-soft-primary flex-fill"
                                                   title="Descargar">
                                                    <i class="ri-download-2-line"></i>
                                                </a>
                                                @can('purchase_order_evidences.create')
                                                <form action="{{ route('evidences.destroy', $evidence) }}" method="POST"
                                                      onsubmit="return confirm('¿Eliminar la evidencia {{ $evidence->file_name }}? Esta acción no se puede deshacer.');">
                                                    @csrf @method('DELETE')
                                                    <button type="submit" class="btn btn-xs btn-soft-danger" title="Eliminar">
                                                        <i class="ri-delete-bin-line"></i>
                                                    </button>
                                                </form>
                                                @endcan
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            @else
                <div class="card-body text-center text-muted py-4">
                    <i class="ri-image-line fs-36 d-block mb-2 text-info opacity-50"></i>
                    No hay evidencias registradas. Usa el botón <strong>"Subir evidencia"</strong> para agregar la primera.
                </div>
            @endif
        </div>
    </div>
</div>
@endif


{{-- ── OBSERVACIONES ── --}}
<div class="row mb-4">
    <div class="col-12">
        <div class="card">
            <div class="card-header border-bottom">
                <h5 class="card-title mb-0"><i class="ri-chat-3-line me-1 text-primary"></i> Observaciones</h5>
            </div>
            <div class="card-body" id="oc_obs_container">
                @forelse ($purchaseOrder->observations ?? [] as $noteIndex => $note)
                    <div class="d-flex gap-3 mb-3">
                        <div class="avatar-sm">
                            <span class="avatar-title bg-primary-subtle text-primary rounded-circle fs-14 fw-bold">
                                {{ strtoupper(substr($note['user_name'] ?? '?', 0, 1)) }}
                            </span>
                        </div>
                        <div class="">
                            <div class="d-flex justify-content-between align-items-center mb-1 gap-2">
                                <span class="fw-semibold fs-13">{{ $note['user_name'] ?? 'Usuario' }}</span>
                                <div class="d-flex align-items-center gap-2">
                                    <span class="text-muted fs-12">{{ \Carbon\Carbon::parse($note['created_at'])->format('d/m/Y H:i') }}</span>
                                    @if ($canManageOrder)
                                    @if ($canModifyPurchaseOrder)
                                    <button type="button"
                                            class="btn btn-link btn-sm p-0 text-decoration-none"
                                            data-bs-toggle="collapse"
                                            data-bs-target="#oc_note_edit_{{ $noteIndex }}"
                                            aria-expanded="false"
                                            aria-controls="oc_note_edit_{{ $noteIndex }}">
                                        Editar
                                    </button>
                                    <form action="{{ route('purchase_orders.notes.destroy', [$purchaseOrder, $noteIndex]) }}"
                                          method="POST"
                                          class="d-inline"
                                          onsubmit="return confirm('¿Eliminar esta observación?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-link btn-sm p-0 text-danger text-decoration-none">
                                            Eliminar
                                        </button>
                                    </form>
                                    @endif
                                    @endif
                                </div>
                            </div>
                            <p class="mb-0 text-body-secondary fs-13">{{ $note['text'] }}</p>

                            @if ($canManageOrder)
                            @if ($canModifyPurchaseOrder)
                            <div class="collapse mt-2" id="oc_note_edit_{{ $noteIndex }}">
                                <form action="{{ route('purchase_orders.notes.update', [$purchaseOrder, $noteIndex]) }}" method="POST">
                                    @csrf
                                    @method('PATCH')
                                    <div class="input-group input-group-sm">
                                        <textarea name="text" rows="2" class="form-control" required>{{ $note['text'] }}</textarea>
                                        <button type="submit" class="btn btn-primary">Guardar</button>
                                    </div>
                                </form>
                            </div>
                            @endif
                            @endif
                        </div>
                    </div>
                    <hr class="my-2">
                @empty
                    <p class="text-muted fs-13 mb-3" id="oc_obs_empty">Sin observaciones registradas.</p>
                @endforelse
            </div>
            @if ($canManageOrder)
            @if ($canModifyPurchaseOrder)
            <div class="card-footer bg-transparent">
                <form action="{{ route('purchase_orders.notes.store', $purchaseOrder) }}" method="POST">
                    @csrf
                    <div class="mb-2">
                        <textarea name="text" rows="3"
                                  class="form-control @error('text') is-invalid @enderror"
                                  placeholder="Escribe una observación…" required>{{ old('text') }}</textarea>
                        @error('text') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="text-end">
                        <button type="submit" class="btn btn-primary btn-sm">
                            <i class="ri-send-plane-line me-1"></i>Agregar observación
                        </button>
                    </div>
                </form>
            </div>
            @endif
            @endif
        </div>
    </div>
</div>

{{-- ── HISTÓRICO DE MOVIMIENTOS ── --}}
@if (auth()->user()->hasRole('admin'))
<div class="row mb-4">
    <div class="col-12">
        <div class="card">
            <div class="card-header border-bottom d-flex justify-content-between align-items-center">
                <h5 class="card-title mb-0"><i class="ri-history-line me-1 text-primary"></i> Histórico de movimientos de esta OC</h5>
                <span class="text-muted fs-13">{{ $movementHistory->count() }} registros</span>
            </div>
            <div class="card-body" style="max-height: 480px; overflow-y: auto;">
                @forelse ($movementHistory as $log)
                    @php
                        $logAction = \App\Models\Notification::ACTION_LABELS[$log->model_action]
                            ?? ['icon' => 'ri-information-line', 'color' => 'secondary', 'label' => $log->model_action];
                        $logModule = \App\Models\Notification::MODULE_LABELS[$log->type]['label'] ?? $log->type;
                    @endphp
                    <div class="d-flex gap-3">
                        <div class="d-flex flex-column align-items-center">
                            <span class="avatar-xs bg-{{ $logAction['color'] }}-subtle text-{{ $logAction['color'] }} rounded-circle d-flex align-items-center justify-content-center flex-shrink-0">
                                <i class="{{ $logAction['icon'] }}"></i>
                            </span>
                            @unless ($loop->last)
                                <span class="flex-grow-1 border-start my-1"></span>
                            @endunless
                        </div>
                        <div class="{{ $loop->last ? '' : 'pb-4' }}">
                            <div class="fs-13">
                                <span class="fw-semibold">{{ $log->user?->name ?? 'Sistema' }}</span>
                                <span class="text-body-secondary">{{ $log->data }}</span>
                            </div>
                            <div class="mt-1">
                                <span class="badge bg-{{ $logAction['color'] }}-subtle text-{{ $logAction['color'] }} fs-11">
                                    {{ $log->type === 'PurchaseOrder' ? '' : $logModule . ' · ' }}{{ $logAction['label'] }}
                                </span>
                            </div>
                            <div class="text-muted fs-12 mt-1">
                                <i class="ri-time-line me-1"></i>{{ $log->created_at->format('d/m/Y H:i') }}
                            </div>
                        </div>
                    </div>
                @empty
                    <p class="text-muted fs-13 mb-0">Sin movimientos registrados.</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endif

{{-- Modales de hitos y pagos: quien administra la OC o consulta Pagos (no Gerente ni Supervisor). --}}
@if ($canManageOrder || $canSeePayments)
{{-- ── MODALES DE HITOS (fuera del row para posicionamiento correcto) ── --}}
@foreach ($orderedMilestones as $milestone)
    @php
        $milestonePosition = $loop->iteration;
        $activePayments = $milestone->payments->where('status', '!=', \App\Models\Payment::STATUS_SUSTITUIDO)->values();
        $paymentsCount = $activePayments->count();
        $initialPayment = $activePayments->first();
        $requiresInitialPaymentSplit = $paymentsCount === 1
            && $initialPayment?->status === 'por_autorizar';
        $committedPaymentAmount = (float) $milestone->payments
            ->whereIn('status', \App\Models\Payment::COMMITTED_STATUSES)
            ->sum('amount');
        $availablePaymentAmount = max(0, round($milestone->effective_amount - $committedPaymentAmount, 2));
        $canRegisterAdditionalPayment = $purchaseOrder->status === 'autorizada'
            && ($requiresInitialPaymentSplit || $availablePaymentAmount > 0);
        $canManageAdditionalPayments = auth()->user()->can('payment_authorizations.create');
    @endphp

    {{-- MODAL Editar Hito --}}
    @if ($canManageOrder && !$purchaseOrder->is_closed)
        @include('purchase_orders.partials._adjust_milestone_amount')
    @endif
    <div class="modal fade" id="modalEditMilestone{{ $milestone->id }}" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form action="{{ route('milestones.update', $milestone) }}" method="POST">
                    @csrf @method('PUT')
                    <div class="modal-header">
                        <h5 class="modal-title"><i class="ri-edit-line me-1"></i> Editar Hito #{{ $milestonePosition }}</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="alert alert-info fs-13">
                            La edición de condiciones está reservada a Dirección (admin). Para cambiar el importe utiliza Modificar monto, con motivo obligatorio.
                        </div>
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label fw-medium">Concepto</label>
                                <input type="text" class="form-control"
                                       name="concept" value="{{ $milestone->concept }}"
                                       maxlength="255" placeholder="Ej. Anticipo de fabricación">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-medium">Condición de pago <span class="text-danger">*</span></label>
                                <select class="form-select" name="payment_condition" required>
                                    <option value="contado" {{ ($milestone->payment_condition ?? 'credito') === 'contado' ? 'selected' : '' }}>Contado</option>
                                    <option value="credito" {{ ($milestone->payment_condition ?? 'credito') === 'credito' ? 'selected' : '' }}>Crédito</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-medium">Tipo de valor <span class="text-danger">*</span></label>
                                <input type="hidden" name="value_type" value="{{ $milestone->value_type }}">
                                <select class="form-select" disabled>
                                    <option value="fijo"       {{ $milestone->value_type === 'fijo'       ? 'selected' : '' }}>Fijo</option>
                                    <option value="porcentaje" {{ $milestone->value_type === 'porcentaje' ? 'selected' : '' }}>Porcentaje</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-medium">Valor <span class="text-danger">*</span></label>
                                <input type="number" step="0.01" min="0.01" class="form-control"
                                       name="value" value="{{ $milestone->value }}" readonly required>
                                <div class="form-text">Para cambiar el importe utiliza Modificar monto; se requiere motivo.</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-medium">Fecha vencimiento <span class="text-danger">*</span></label>
                                <input type="date" class="form-control"
                                       name="due_date" value="{{ $milestone->due_date?->format('Y-m-d') }}" min="{{ $minDueDate }}" required>
                            </div>
                            @include('purchase_orders.partials._credit_terms_fields', ['idPrefix' => 'edit_' . $milestone->id, 'milestone' => $milestone])
                            <div class="col-12">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" name="is_advance" value="1"
                                           id="is_advance_edit_{{ $milestone->id }}"
                                           {{ $milestone->is_advance ? 'checked' : '' }}>
                                    <label class="form-check-label fw-medium" for="is_advance_edit_{{ $milestone->id }}">
                                        <i class="ri-bank-line me-1 text-warning"></i>Esto es un anticipo
                                    </label>
                                </div>
                                <div class="form-text">Marca si este hito corresponde a un pago anticipado (antes de la entrega).</div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary"><i class="ri-save-line me-1"></i> Guardar</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    @if ($canManageAdditionalPayments && $canRegisterAdditionalPayment)
    <div class="modal fade" id="modalAddPayment{{ $milestone->id }}" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form action="{{ route('payments.store') }}" method="POST">
                    @csrf
                    <input type="hidden" name="milestone_id" value="{{ $milestone->id }}">
                    <div class="modal-header">
                        <h5 class="modal-title"><i class="ri-add-circle-line me-1"></i>Agregar pago por autorizar - Hito #{{ $milestonePosition }}</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        @if ($requiresInitialPaymentSplit)
                            <div class="alert alert-info fs-13">
                                Define cuánto conservará el pago inicial y el importe de este segundo pago. La suma no puede exceder
                                <strong>{{ $purchaseOrder->currency }} {{ number_format($milestone->effective_amount, 2) }}</strong>;
                                podrás registrar pagos adicionales con el saldo restante.
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-medium">Importe que conservará el pago inicial <span class="text-danger">*</span></label>
                                <input type="number" name="existing_payment_amount" class="form-control"
                                       step="0.01" min="0.01" value="{{ old('existing_payment_amount', $initialPayment->amount) }}" required>
                            </div>
                        @else
                            <div class="alert alert-light border fs-13">
                                Saldo disponible del hito: <strong>{{ $purchaseOrder->currency }} {{ number_format($availablePaymentAmount, 2) }}</strong>.
                                Incluye pagos pendientes, autorizados, pagados y pospuestos; excluye rechazados.
                            </div>
                        @endif
                        <div class="mb-3">
                            <label class="form-label fw-medium">Importe del nuevo pago <span class="text-danger">*</span></label>
                            <input type="number" name="amount" class="form-control" step="0.01" min="0.01"
                                   max="{{ $requiresInitialPaymentSplit ? $milestone->effective_amount : $availablePaymentAmount }}"
                                   value="{{ old('amount') }}" required>
                        </div>
                        <div class="row g-3">
                            @if (($milestone->payment_condition ?? 'credito') === 'credito')
                            <div class="col-md-6">
                                <label class="form-label fw-medium">Fecha factura</label>
                                <input type="date" name="invoice_date" class="form-control" value="{{ old('invoice_date') }}">
                            </div>
                            @endif
                            <div class="{{ ($milestone->payment_condition ?? 'credito') === 'credito' ? 'col-md-6' : 'col-12' }}">
                                <label class="form-label fw-medium">Fecha de pago <span class="text-danger">*</span></label>
                                <input type="date" name="payment_date" class="form-control"
                                       value="{{ old('payment_date', $milestone->due_date?->format('Y-m-d')) }}" required>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary"><i class="ri-add-line me-1"></i>Registrar para autorización</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    @endif

    @if ($canRequestPaymentReactivation)
    @foreach ($milestone->payments->where('status', 'rechazado') as $payment)
    <div class="modal fade" id="modalRequestPaymentReactivation{{ $payment->id }}" tabindex="-1" aria-labelledby="modalRequestPaymentReactivationLabel{{ $payment->id }}" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form action="{{ route('payments.request_reactivation', $payment) }}" method="POST">
                    @csrf
                    @method('PATCH')
                    <div class="modal-header">
                        <h5 class="modal-title" id="modalRequestPaymentReactivationLabel{{ $payment->id }}">
                            <i class="ri-refresh-line me-1 text-warning"></i> Solicitar reactivación
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <p class="text-muted fs-13">El pago <strong>#{{ $payment->folio }}</strong> volverá a la bandeja de autorización para su revisión.</p>
                        <label for="reactivation_reason_{{ $payment->id }}" class="form-label fw-medium">Motivo de la solicitud <span class="text-danger">*</span></label>
                        <textarea id="reactivation_reason_{{ $payment->id }}" name="reason" rows="4" class="form-control" minlength="10" maxlength="1000" required placeholder="Explica por qué el pago debe revisarse nuevamente."></textarea>
                        <div class="form-text">El administrador recibirá el motivo junto con la solicitud.</div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-warning">
                            <i class="ri-send-plane-line me-1"></i> Enviar solicitud
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    @endforeach
    @endif
@endforeach
@endif

@can('invoice_intake.create')
{{-- MODAL Subir Factura --}}
<div class="modal fade" id="modalCreateInvoice" tabindex="-1" aria-labelledby="modalCreateInvoiceLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <form id="adminInvoiceForm" action="{{ route('invoices.store') }}" method="POST" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="purchase_order_id" value="{{ $purchaseOrder->id }}">
                <div class="modal-header">
                    <h5 class="modal-title" id="modalCreateInvoiceLabel">
                        <i class="ri-file-pdf-line me-1 text-danger"></i> Subir Factura — OC #{{ $purchaseOrder->id }}
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">

                        {{-- Archivo PDF --}}
                        <div class="col-12">
                            <label class="form-label fw-medium">
                                Archivo PDF <span class="text-danger">*</span>
                                <small class="text-muted fw-normal">(máx. 10 MB)</small>
                            </label>
                            <input id="adminInvoicePdfFile" type="file" class="form-control @error('pdf_file') is-invalid @enderror"
                                   name="pdf_file" accept=".pdf">
                            @error('pdf_file')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        {{-- Archivo XML --}}
                        <div class="col-12">
                            <label class="form-label fw-medium">
                                Archivo XML
                                <small class="text-muted fw-normal">(opcional, CFDI timbrado)</small>
                            </label>
                            <input id="adminInvoiceXmlFile" type="file" class="form-control @error('xml_file') is-invalid @enderror"
                                   name="xml_file" accept=".xml,text/xml" aria-describedby="adminInvoiceXmlHelp adminInvoiceXmlFeedback">
                            <div id="adminInvoiceXmlHelp" class="form-text">Al cargar el XML se autocompletarán el folio fiscal (UUID) y el importe. Si no cuentas con XML, captura el importe manualmente.</div>
                            <div id="adminInvoiceXmlFeedback" class="invalid-feedback {{ $errors->has('xml_file') ? 'd-block' : 'd-none' }}" role="alert">
                                @error('xml_file'){{ $message }}@enderror
                            </div>
                        </div>

                        {{-- Folio --}}
                        <div class="col-12">
                            <label class="form-label fw-medium">Folio fiscal (UUID)</label>
                            <input id="adminInvoiceFolio" type="text" class="form-control @error('folio') is-invalid @enderror"
                                   name="folio" maxlength="100"
                                   placeholder="Se autocompleta con el XML (puedes editarlo si aplica)">
                            <div class="form-text">Se toma del nodo TimbreFiscalDigital UUID del XML.</div>
                            @error('folio')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        {{-- Importe y Moneda --}}
                        <div class="col-md-6">
                            <label class="form-label fw-medium">Importe <span class="text-danger">*</span></label>
                            @php
                                $adminInvoicedAmount = (float) $purchaseOrder->invoices
                                    ->whereIn('status', ['en_proceso', 'aceptada'])
                                    ->sum(fn ($inv) => (float) ($inv->net_scope ?? $inv->amount ?? 0));
                                $adminPendingAmount = max(0, round((float) $importeTotal - $adminInvoicedAmount, 2));
                            @endphp
                            <input id="adminInvoiceAmount" type="number" step="0.01" min="0.01"
                                   class="form-control @error('amount') is-invalid @enderror"
                                   name="amount" placeholder="0.00" required>
                            <div class="form-text">Saldo pendiente: {{ $purchaseOrder->currency }} {{ number_format($adminPendingAmount, 2) }} (tolerancia de 0.50)</div>
                            <span id="adminInvoiceAmountStatus" class="badge bg-warning-subtle text-warning mt-1">Captura manual</span>
                            @error('amount')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-medium">Moneda</label>
                            <input type="text" class="form-control bg-light" value="{{ $purchaseOrder->currency }}" disabled>
                            <input type="hidden" name="currency" value="{{ $purchaseOrder->currency }}">
                            <div class="form-text">Dato heredado de la Orden de Compra.</div>
                        </div>

                        {{-- Hitos relacionados --}}
                        @if ($purchaseOrder->milestones->count() > 0)
                            <div class="col-12">
                                <label class="form-label fw-medium">Hitos relacionados</label>
                                <div class="border rounded p-3 bg-light">
                                    <div class="row g-2">
                                        @foreach ($orderedMilestones as $m)
                                            <div class="col-md-6">
                                                <div class="form-check">
                                                    <input class="form-check-input" type="checkbox"
                                                           name="milestone_ids[]" value="{{ $m->id }}"
                                                           data-amount="{{ number_format($m->effective_amount, 2, '.', '') }}"
                                                           @disabled($m->invoices->isNotEmpty())
                                                           id="inv_milestone_{{ $m->id }}">
                                                    <label class="form-check-label fs-13" for="inv_milestone_{{ $m->id }}">
                                                        <strong>Hito #{{ $loop->iteration }}</strong>
                                                        @if ($m->invoices->isNotEmpty()) (ya tiene factura) @endif
                                                        <span class="text-muted">
                                                            — {{ $m->concept ?: ($m->type === 'anticipo' ? 'Anticipo' : 'Regular') }}
                                                            · {{ $purchaseOrder->currency }} {{ number_format($m->effective_amount, 2) }}
                                                        </span>
                                                    </label>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                                <div class="form-text">Selecciona uno o varios hitos disponibles (obligatorio para subir la factura). Si eliges hitos, la suma de sus montos debe ser igual al importe de la factura. Un hito solo puede tener una factura.</div>
                                <div class="fs-12 mt-1 d-none" id="adminInvoiceMilestonesSummary"></div>
                                @error('milestone_ids')<div class="text-danger fs-12 mt-1">{{ $message }}</div>@enderror
                            </div>
                        @endif
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary" id="adminInvoiceSubmit" disabled>
                        <i class="ri-upload-2-line me-1"></i> Subir factura
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endcan

{{-- MODAL Crear Hito --}}
@if ($canManageOrder)
@if ($canCreateMilestone)
<div class="modal fade" id="modalCreateMilestone" tabindex="-1" aria-labelledby="modalCreateMilestoneLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form action="{{ route('milestones.store') }}" method="POST">
                @csrf
                <input type="hidden" name="purchase_order_id" value="{{ $purchaseOrder->id }}">
                <div class="modal-header">
                    <h5 class="modal-title" id="modalCreateMilestoneLabel">
                        <i class="ri-flag-line me-1"></i> Nuevo Hito
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label fw-medium">Concepto</label>
                            <input type="text" class="form-control"
                                   name="concept" maxlength="255"
                                   placeholder="Ej. Anticipo de fabricación">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-medium">Condición de pago <span class="text-danger">*</span></label>
                            <select class="form-select" name="payment_condition" required>
                                <option value="credito" selected>Crédito</option>
                                <option value="contado">Contado</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-medium">Tipo de valor <span class="text-danger">*</span></label>
                            <select class="form-select" name="value_type" id="milestoneValueType" required>
                                <option value="fijo" selected>Fijo</option>
                                <option value="porcentaje">Porcentaje</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-medium">Valor <span class="text-danger">*</span></label>
                            <input type="number" step="0.01" min="0.01"
                                max="{{ $importeTotal }}"
                                   class="form-control" id="milestoneValue"
                                   name="value" placeholder="Ej. 5000.00" required>
                            <div class="invalid-feedback" id="milestoneValueFeedback"></div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-medium">Fecha vencimiento <span class="text-danger">*</span></label>
                            <input type="date" class="form-control" name="due_date" min="{{ $minDueDate }}" required>
                        </div>
                        @include('purchase_orders.partials._credit_terms_fields', ['idPrefix' => 'create', 'milestone' => new \App\Models\PurchaseOrderMilestone()])
                        <div class="col-12">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="is_advance" value="1"
                                       id="is_advance_create">
                                <label class="form-check-label fw-medium" for="is_advance_create">
                                    <i class="ri-bank-line me-1 text-warning"></i>Esto es un anticipo
                                </label>
                            </div>
                            <div class="form-text">Marca si este hito corresponde a un pago anticipado (antes de la entrega).</div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="ri-save-line me-1"></i> Crear hito
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif
@endif

@if ($canSeePayments)
{{-- Modal único para visualizar comprobante SPEI --}}
<div class="modal fade" id="modalViewSpeiReceipt" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="viewSpeiTitle">
                    <i class="ri-image-2-line me-1"></i> Comprobante SPEI
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body bg-light-subtle">
                <div id="speiImageWrap" class="text-center d-none">
                    <img id="speiImagePreview" src="" alt="Comprobante SPEI" class="img-fluid rounded border" style="max-height: 72vh; object-fit: contain;">
                </div>
                <div id="speiDocWrap" class="d-none">
                    <iframe id="speiDocPreview" src="" title="Comprobante SPEI" style="width: 100%; height: 72vh; border: 1px solid var(--bs-border-color); border-radius: .5rem;"></iframe>
                </div>
            </div>
            <div class="modal-footer">
                <a id="speiDownloadAction" href="#" target="_blank" class="btn btn-primary">
                    <i class="ri-download-2-line me-1"></i> Descargar
                </a>
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>
@endif

{{-- Modal único para visualizar evidencias --}}
<div class="modal fade" id="modalViewEvidence" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="viewEvidenceTitle">
                    <i class="ri-image-2-line me-1"></i> Evidencia
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body bg-light-subtle">
                <div id="evidenceImageWrap" class="text-center d-none">
                    <img id="evidenceImagePreview" src="" alt="Evidencia" class="img-fluid rounded border" style="max-height: 72vh; object-fit: contain;">
                </div>
                <div id="evidenceDocWrap" class="d-none">
                    <iframe id="evidenceDocPreview" src="" title="Evidencia" style="width: 100%; height: 72vh; border: 1px solid var(--bs-border-color); border-radius: .5rem;"></iframe>
                </div>
            </div>
            <div class="modal-footer">
                <a id="evidenceDownloadAction" href="#" target="_blank" class="btn btn-primary">
                    <i class="ri-download-2-line me-1"></i> Descargar
                </a>
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

@php
    $annexRecord    = $purchaseOrder->annex;
    $annexUpdatedAt = $annexRecord?->updated_at;
    $annexAllowed   = '<p><strong><em><u><s><br><ul><ol><li><h1><h2><h3><h4><h5><h6><span><a><blockquote>';
    $contratoInitHtml = $annexRecord?->contrato_html
        ?: strip_tags(
            \Illuminate\Support\Str::markdown(file_get_contents(public_path('document_templates/CONTRATO.docx.md'))),
            $annexAllowed
        );
    $dossierInitHtml = $annexRecord?->dossier_html
        ?: strip_tags(
            \Illuminate\Support\Str::markdown(file_get_contents(public_path('document_templates/INDICE DE DOSSIER DE CALIDAD.md'))),
            $annexAllowed
        );
@endphp

@if (auth()->user()->hasFullAccessScope('purchase_orders', 'download') || (auth()->user()->can('purchase_orders.download') && (int) $purchaseOrder->buyer_id === (int) auth()->id()))
{{-- ── Modal: Generar PDF con Anexos ── --}}
<div class="modal fade" id="modalPdfAnnexes" tabindex="-1" aria-labelledby="modalPdfAnnexesLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title mb-0" id="modalPdfAnnexesLabel">
                        <i class="ri-file-pdf-2-line me-1"></i> Generar PDF &mdash; OC #{{ $purchaseOrder->folio ?? $purchaseOrder->id }}
                    </h5>
                    @if ($annexUpdatedAt)
                    <small class="text-muted">Configuración guardada el {{ $annexUpdatedAt->translatedFormat('d/m/Y \a \l\a\s H:i') ?? $annexUpdatedAt->format('d/m/Y H:i') }}</small>
                    @else
                    <small class="text-muted">Sin configuración guardada aún.</small>
                    @endif
                </div>
                <button type="button" class="btn-close ms-3" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <form id="formPdfAnnexes" method="POST">
                @csrf
                <div class="modal-body">
                    <ul class="nav nav-tabs mb-3" id="annexTabs" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tabCondiciones" type="button" role="tab">
                                <i class="ri-file-text-line me-1"></i> Condiciones Generales
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabContrato" type="button" role="tab">
                                <i class="ri-file-list-3-line me-1"></i> Contrato
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabDossier" type="button" role="tab">
                                <i class="ri-archive-line me-1"></i> Índice Dossier
                            </button>
                        </li>
                    </ul>
                    <div class="tab-content">

                        {{-- Tab 1: Condiciones Generales --}}
                        <div class="tab-pane fade show active" id="tabCondiciones" role="tabpanel">
                            <div class="mb-3">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" id="annex_condiciones" name="annex_condiciones" value="1"
                                        {{ $annexRecord?->annex_condiciones ? 'checked' : '' }}>
                                    <label class="form-check-label fw-semibold" for="annex_condiciones">
                                        Incluir Condiciones Generales de Compra en el PDF
                                    </label>
                                </div>
                            </div>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label" for="client_name">Nombre de la Contratante</label>
                                    <input type="text" class="form-control" id="client_name" name="client_name"
                                        value="{{ $annexRecord?->client_name ?? 'ELECTRO SERVICIOS HR, S.A. DE C.V.' }}"
                                        placeholder="Ej. ELECTRO SERVICIOS HR, S.A. DE C.V.">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="provider_name">Nombre de la Contratada (Proveedor)</label>
                                    <input type="text" class="form-control" id="provider_name" name="provider_name"
                                        value="{{ $annexRecord?->provider_name ?? ($purchaseOrder->supplier->rfc_name ?? $purchaseOrder->supplier->commercial_name ?? '') }}"
                                        placeholder="Nombre del proveedor">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label" for="penalidad_porcentaje">Penalidad (porcentaje, ej. &ldquo;10%&rdquo;)</label>
                                    <input type="text" class="form-control" id="penalidad_porcentaje" name="penalidad_porcentaje"
                                        value="{{ $annexRecord?->penalidad_porcentaje ?? '' }}"
                                        placeholder="Ej. 10%">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label" for="penalidad_numero">Penalidad (en letras/monto)</label>
                                    <input type="text" class="form-control" id="penalidad_numero" name="penalidad_numero"
                                        value="{{ $annexRecord?->penalidad_numero ?? '' }}"
                                        placeholder="Ej. DIEZ">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label" for="nombre_aceptacion">Nombre para aceptación / firma</label>
                                    <input type="text" class="form-control" id="nombre_aceptacion" name="nombre_aceptacion"
                                        value="{{ $annexRecord?->nombre_aceptacion ?? '' }}"
                                        placeholder="Nombre del firmante">
                                </div>
                            </div>
                        </div>

                        {{-- Tab 2: Contrato --}}
                        <div class="tab-pane fade" id="tabContrato" role="tabpanel">
                            <div class="mb-3">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" id="annex_contrato" name="annex_contrato" value="1"
                                        {{ $annexRecord?->annex_contrato ? 'checked' : '' }}>
                                    <label class="form-check-label fw-semibold" for="annex_contrato">
                                        Incluir Contrato / Cláusulas Particulares en el PDF
                                    </label>
                                </div>
                            </div>
                            <input type="hidden" id="contrato_html_input" name="contrato_html">
                            <div id="editorContrato" style="height: 420px;"></div>
                        </div>

                        {{-- Tab 3: Índice Dossier --}}
                        <div class="tab-pane fade" id="tabDossier" role="tabpanel">
                            <div class="mb-3">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" id="annex_dossier" name="annex_dossier" value="1"
                                        {{ $annexRecord?->annex_dossier ? 'checked' : '' }}>
                                    <label class="form-check-label fw-semibold" for="annex_dossier">
                                        Incluir Índice Dossier de Calidad en el PDF
                                    </label>
                                </div>
                            </div>
                            <input type="hidden" id="dossier_html_input" name="dossier_html">
                            <div id="editorDossier" style="height: 420px;"></div>
                        </div>

                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-outline-secondary" id="btnSaveAnnex">
                        <i class="ri-save-line me-1"></i> Guardar configuración
                    </button>
                    <button type="button" class="btn btn-danger" id="btnPdfAnnexes">
                        <i class="ri-file-pdf-2-line me-1"></i> Guardar y Generar PDF
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif

{{-- Contenido inicial para los editores Quill (sanitizado) --}}
<template id="contrato-init-html">{!! $contratoInitHtml !!}</template>
<template id="dossier-init-html">{!! $dossierInitHtml !!}</template>

@push('styles')
<link rel="stylesheet" href="/assets/vendor/quill/quill.snow.css">
<style>
.oc-qty-input,.oc-delivery-input {
    border-color: var(--bs-border-color);
    transition: border-color .15s, box-shadow .15s;
}
.oc-qty-input:focus,.oc-delivery-input:focus {
    border-color: var(--bs-primary);
    box-shadow: 0 0 0 .2rem rgba(var(--bs-primary-rgb),.15);
}
.oc-qty-input.is-saved,.oc-delivery-input.is-saved {
    border-color: var(--bs-success) !important;
    box-shadow: 0 0 0 .2rem rgba(var(--bs-success-rgb),.15);
}
.oc-qty-input.is-error { border-color: var(--bs-danger) !important; }
.oc-qty-input::-webkit-outer-spin-button,
.oc-qty-input::-webkit-inner-spin-button { -webkit-appearance:none; }
.oc-qty-input[type=number] { -moz-appearance:textfield; }
@keyframes oc-flash {
    0%   { background-color: rgba(var(--bs-primary-rgb), .12); }
    100% { background-color: transparent; }
}
.oc-item-new { animation: oc-flash .9s ease-out forwards; }
.oc-evidence-card {
    transition: transform .15s ease, box-shadow .15s ease;
}
.oc-evidence-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 .4rem .9rem rgba(0,0,0,.08);
}
.oc-evidence-preview {
    border: 0;
    background: transparent;
    width: 100%;
}
.oc-evidence-thumb {
    width: 100%;
    height: 150px;
    object-fit: cover;
    border-top-left-radius: .5rem;
    border-top-right-radius: .5rem;
}
.oc-evidence-doc {
    width: 100%;
    height: 150px;
    background: var(--bs-light);
    border-top-left-radius: .5rem;
    border-top-right-radius: .5rem;
    border-bottom: 1px solid var(--bs-border-color);
}
</style>
@endpush

@endsection

@push('scripts')
<script>
(function () {
    @if ($reopenFulfillmentModal)
    var deliveryModalEl = document.getElementById('modalDeliveryStatus');
    if (deliveryModalEl && window.bootstrap) bootstrap.Modal.getOrCreateInstance(deliveryModalEl).show();
    @endif

    var selectAll = document.getElementById('delivery_select_all');
    var boxes = Array.prototype.slice.call(document.querySelectorAll('.delivery-item-checkbox:not(:disabled)'));

    if (!selectAll || !boxes.length) return;

    function qtyInput(box) {
        return document.querySelector('.delivery-qty-input[data-item-id="' + box.value + '"]');
    }

    function syncRow(box) {
        var input = qtyInput(box);
        if (input) input.disabled = !box.checked;
    }

    function syncSelectAll() {
        selectAll.checked = boxes.every(function (b) { return b.checked; });
    }

    selectAll.addEventListener('change', function () {
        boxes.forEach(function (b) { b.checked = selectAll.checked; syncRow(b); });
    });
    boxes.forEach(function (b) {
        b.addEventListener('change', function () { syncRow(b); syncSelectAll(); });
        syncRow(b);
    });
    syncSelectAll();
})();

(function () {
    var form = document.getElementById('fulfillmentForm');
    if (!form) return;

    var picker = document.getElementById('fulfillmentTypePicker');
    var details = document.getElementById('fulfillmentDetails');
    var title = document.getElementById('fulfillmentTypeTitle');
    var typeInput = document.getElementById('fulfillment_type');
    var submit = document.getElementById('fulfillmentSubmit');
    var submitLabel = document.getElementById('fulfillmentSubmitLabel');
    var changeButton = document.getElementById('changeFulfillmentType');
    var commentField = document.getElementById('fulfillmentCommentField');
    var commentInput = document.getElementById('fulfillment_comment');
    var hint = document.getElementById('fulfillmentEvidenceHint');
    var milestoneSelect = document.getElementById('delivery_milestone_id');
    var deliveryEvidence = document.getElementById('delivery_evidence');
    var fulfillmentEvidence = document.getElementById('fulfillment_evidence');
    var choices = picker.querySelectorAll('.fulfillment-type-choice');
    var labels = @json($fulfillmentLabels);
    var hints = @json($fulfillmentEvidenceHints);
    var currentType = null;

    function updateSubmit() {
        if (!currentType) { submit.disabled = true; return; }
        if (currentType === 'physical') {
            submitLabel.textContent = 'Registrar entrega';
            submit.disabled = submit.dataset.pendingEmpty === '1';
            return;
        }
        submitLabel.textContent = 'Validar cumplimiento';
        submit.disabled = !(submit.dataset.hasMilestones === '1'
            && milestoneSelect && milestoneSelect.value
            && fulfillmentEvidence.files.length);
    }

    function chooseType(type) {
        var isPhysical = type === 'physical';
        var hasComment = type === 'estimation' || type === 'documentary';
        currentType = type;

        form.action = isPhysical ? form.dataset.deliveryAction : form.dataset.fulfillmentAction;
        typeInput.value = type;
        typeInput.disabled = isPhysical;
        picker.classList.add('d-none');
        details.classList.remove('d-none');
        submit.classList.remove('d-none');
        title.textContent = labels[type];

        form.querySelectorAll('[data-fulfillment-scope="physical"]').forEach(function (el) { el.classList.toggle('d-none', !isPhysical); });
        form.querySelectorAll('[data-fulfillment-scope="recorded"]').forEach(function (el) { el.classList.toggle('d-none', isPhysical); });

        // Los inputs de la otra acción se deshabilitan para no enviarlos ni validarlos.
        form.querySelectorAll('.delivery-item-checkbox:not([data-delivered])').forEach(function (box) { box.disabled = !isPhysical; });
        form.querySelectorAll('.delivery-qty-input').forEach(function (input) {
            var box = document.getElementById('delivery_item_' + input.dataset.itemId);
            input.disabled = !isPhysical || !(box && box.checked);
        });
        if (deliveryEvidence) deliveryEvidence.disabled = !isPhysical;
        fulfillmentEvidence.disabled = isPhysical;
        commentField.classList.toggle('d-none', !hasComment);
        commentInput.disabled = !hasComment;
        hint.textContent = hints[type] || '';
        updateSubmit();
    }

    function showPicker() {
        currentType = null;
        typeInput.disabled = true;
        details.classList.add('d-none');
        picker.classList.remove('d-none');
        submit.classList.add('d-none');
        updateSubmit();
        if (choices.length === 1) chooseType(choices[0].dataset.fulfillmentType);
    }

    choices.forEach(function (choice) {
        choice.addEventListener('click', function () { chooseType(choice.dataset.fulfillmentType); });
    });
    if (changeButton) changeButton.addEventListener('click', showPicker);
    if (milestoneSelect) milestoneSelect.addEventListener('change', updateSubmit);
    fulfillmentEvidence.addEventListener('change', updateSubmit);
    document.getElementById('modalDeliveryStatus').addEventListener('hidden.bs.modal', showPicker);

    var oldType = @json($fulfillmentOldType);
    var allowed = Array.prototype.map.call(choices, function (c) { return c.dataset.fulfillmentType; });
    if (oldType && allowed.indexOf(oldType) !== -1) {
        chooseType(oldType);
    } else {
        showPicker();
    }
})();
(function () {
    var csrf     = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    var tbody    = document.getElementById('oc_items_tbody');
    var badge    = document.getElementById('oc_items_badge');
    var addPanel = document.getElementById('oc_add_panel');
    var btnToggle = document.getElementById('btn_toggle_add_concept');

    // ── Helpers ──────────────────────────────────────────────────────────
    function fmtMoney(n) { return parseFloat(n).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ','); }

    function formatQuantity(n) {
        return parseFloat(n).toFixed(4).replace(/(?:\.0+|(\.\d*?)0+)$/, '$1');
    }

    function parsePrice(val) {
        var clean = String(val == null ? '' : val).replace(/,/g, '').trim();
        if (clean === '') return NaN;
        return parseFloat(clean);
    }

    function fmtPriceInput(n) {
        var raw = String(n == null ? '' : n).replace(/,/g, '').trim();
        if (raw === '') return '';
        var num = Number(raw);
        if (!isFinite(num)) return '';
        var decimalPart = raw.split('.')[1] || '';
        var decimals = decimalPart.length;
        return num.toLocaleString('en-US', {
            minimumFractionDigits: decimals,
            maximumFractionDigits: Math.max(decimals, 8)
        });
    }

    function formatPriceInput(input) {
        if (!input || input.dataset.field !== 'unit_price') return;
        var n = parsePrice(input.value);
        input.value = isNaN(n) ? '' : fmtPriceInput(n);
    }

    function unformatPriceInput(input) {
        if (!input || input.dataset.field !== 'unit_price') return;
        input.value = String(input.value || '').replace(/,/g, '');
    }

    function escHtml(str) {
        var d = document.createElement('div');
        d.appendChild(document.createTextNode(str != null ? String(str) : ''));
        return d.innerHTML;
    }

    function renumber() {
        tbody.querySelectorAll('tr.oc-item-row').forEach(function (row, i) {
            var td = row.querySelector('.oc-row-num');
            if (td) td.textContent = i + 1;
        });
    }

    function updateBadge() {
        var n = tbody.querySelectorAll('tr.oc-item-row').length;
        if (badge) badge.textContent = n;
    }

    function updateTotals(data) {
        var el = function (id) { return document.getElementById(id); };
        var fmtRate = function (rate) {
            var n = parseFloat(rate);
            if (!isFinite(n)) return '0';
            return String(rate).replace(/\.0+$/, '').replace(/(\.\d*[1-9])0+$/, '$1');
        };
        if (data.subtotal !== undefined && el('oc_subtotal')) el('oc_subtotal').textContent = '$' + fmtMoney(data.subtotal);
        if (data.iva      !== undefined && el('oc_iva'))      el('oc_iva').textContent      = '$' + fmtMoney(data.iva);
        // Actualizar label de impuesto si el servidor devuelve tax_rate
        if (data.tax_rate !== undefined && el('oc_iva_label')) {
            if (data.tax_rate === null) {
                el('oc_iva_label').textContent = 'Impuesto (Exento)';
            } else {
                el('oc_iva_label').textContent = 'IVA (' + fmtRate(data.tax_rate) + '%)';
            }
        }

        if (data.isr_amount !== undefined && el('oc_isr')) {
            el('oc_isr').textContent = '$' + fmtMoney(data.isr_amount);
        }
        if (data.isr_rate !== undefined) {
            var isrRow = el('oc_isr_row');
            if (isrRow) isrRow.style.display = data.isr_rate === null ? 'none' : '';
            if (data.isr_rate !== null && el('oc_isr_label')) {
                el('oc_isr_label').textContent = 'ISR (' + fmtRate(data.isr_rate) + '%)';
            }
        }

        if (data.retention_iva_amount !== undefined && el('oc_retention_iva')) {
            el('oc_retention_iva').textContent = '$' + fmtMoney(data.retention_iva_amount);
        }
        if (data.retention_iva_rate !== undefined) {
            var retIvaRow = el('oc_retention_iva_row');
            if (retIvaRow) retIvaRow.style.display = data.retention_iva_rate === null ? 'none' : '';
            if (data.retention_iva_rate !== null && el('oc_retention_iva_label')) {
                el('oc_retention_iva_label').textContent = 'Retenciones IVA (' + fmtRate(data.retention_iva_rate) + '%)';
            }
        }

        if (data.retention_isr_amount !== undefined && el('oc_retention_isr')) {
            el('oc_retention_isr').textContent = '$' + fmtMoney(data.retention_isr_amount);
        }
        if (data.retention_isr_rate !== undefined) {
            var retIsrRow = el('oc_retention_isr_row');
            if (retIsrRow) retIsrRow.style.display = data.retention_isr_rate === null ? 'none' : '';
            if (data.retention_isr_rate !== null && el('oc_retention_isr_label')) {
                el('oc_retention_isr_label').textContent = 'Retenciones ISR (' + fmtRate(data.retention_isr_rate) + '%)';
            }
        }

            if (data.cedular_amount !== undefined && el('oc_cedular')) {
                el('oc_cedular').textContent = '$' + fmtMoney(data.cedular_amount);
            }
            if (data.cedular_rate !== undefined) {
                var cedularRow = el('oc_cedular_row');
                if (cedularRow) cedularRow.style.display = data.cedular_rate === null ? 'none' : '';
                if (data.cedular_rate !== null && el('oc_cedular_label')) {
                    el('oc_cedular_label').textContent = 'Impuesto cedular (' + fmtRate(data.cedular_rate) + '%)';
                }
            }

        var tot = data.total_with_iva !== undefined ? data.total_with_iva : data.total;
        if (tot !== undefined && el('oc_total')) el('oc_total').textContent = '$' + fmtMoney(tot);
        if (tot !== undefined && el('oc_header_total')) {
            el('oc_header_total').textContent = '{{ $purchaseOrder->currency }} ' + fmtMoney(tot);
        }

        // Notificar a otros módulos (ej. modal de hitos) que el total cambió.
        var totalNumber = parseFloat(tot);
        if (isFinite(totalNumber)) {
            document.dispatchEvent(new CustomEvent('oc:totals-updated', {
                detail: { total: totalNumber }
            }));
        }
    }

    function refreshPercentageMilestonesIfNeeded(data) {
        if (!data.percentage_milestone_payments_synchronized) return;

        window.setTimeout(function () {
            window.location.reload();
        }, 500);
    }

    function removeEmptyRow() {
        var er = document.getElementById('oc_empty_row');
        if (er) er.remove();
    }

    function addEmptyRowIfNeeded() {
        if (tbody.querySelectorAll('tr.oc-item-row').length === 0) {
            var tr = document.createElement('tr');
            tr.id = 'oc_empty_row';
            tr.innerHTML = '<td colspan="9" class="text-center text-muted py-4">'
                + '<i class="ri-inbox-line fs-4 d-block mb-1 opacity-50"></i>'
                + 'Sin conceptos registrados.</td>';
            tbody.appendChild(tr);
        }
    }

    // ── Toggle panel agregar ──────────────────────────────────────────────
    if (btnToggle && addPanel) {
        btnToggle.addEventListener('click', function () {
            addPanel.style.display = addPanel.style.display === 'none' ? '' : 'none';
        });
    }

    // ── Guardar cantidad/precio inline ───────────────────────────────────
    function saveField(input) {
        var val = input.dataset.field === 'unit_price'
            ? parsePrice(input.value)
            : parseFloat(input.value);
        if (isNaN(val) || val < 0) {
            input.value = input.dataset.original;
            formatPriceInput(input);
            return;
        }
        var originalVal = input.dataset.field === 'unit_price'
            ? parsePrice(input.dataset.original)
            : parseFloat(input.dataset.original);
        var deltaTolerance = input.dataset.field === 'unit_price' ? 1e-9 : 1e-8;
        if (Math.abs(val - originalVal) < deltaTolerance) {
            formatPriceInput(input);
            return;
        }

        var itemId = input.dataset.itemId;
        var field  = input.dataset.field;
        var url    = '{{ route("purchase_orders.items.store", $purchaseOrder) }}/' + itemId;

        var body = {};
        body[field] = val;
        input.disabled = true;

        fetch(url, { method: 'PATCH', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify(body) })
        .then(function (r) { if (!r.ok) throw r; return r.json(); })
        .then(function (data) {
            if (field === 'unit_price' && data.unit_price !== undefined) {
                input.dataset.original = String(data.unit_price);
                input.value = String(data.unit_price);
            } else {
                input.dataset.original = formatQuantity(data.quantity);
                input.value = input.dataset.original;
            }
            input.disabled = false;
            formatPriceInput(input);
            input.classList.add('is-saved');
            setTimeout(function () { input.classList.remove('is-saved'); }, 1200);
            // actualizar importe de la fila
            var row = input.closest('tr.oc-item-row');
            if (row) {
                var qty   = parseFloat(row.querySelector('[data-field="quantity"]')?.value || 0);
                var price = parsePrice(row.querySelector('[data-field="unit_price"]')?.value || 0);
                var imp   = row.querySelector('.oc-importe');
                if (imp) imp.textContent = '$' + fmtMoney(qty * price);
            }
            updateTotals(data);
            Toastify({ text: 'Valor guardado', duration: 2000, gravity: 'bottom', position: 'right', className: 'bg-success', stopOnFocus: false }).showToast();
            refreshPercentageMilestonesIfNeeded(data);
        })
        .catch(function () {
            input.value = input.dataset.original;
            input.disabled = false;
            formatPriceInput(input);
            input.classList.add('is-error');
            setTimeout(function () { input.classList.remove('is-error'); }, 2000);
            Toastify({ text: 'Error al guardar. Intenta de nuevo.', duration: 3000, gravity: 'bottom', position: 'right', className: 'bg-danger', stopOnFocus: false }).showToast();
        });
    }

    // Guardar fecha entrega
    function saveDelivery(input) {
        var val  = input.value.trim();
        var orig = input.dataset.original || '';
        if (val === orig) return;

        var itemId = input.dataset.itemId;
        var url    = '{{ route("purchase_orders.items.store", $purchaseOrder) }}/' + itemId;

        input.disabled = true;

        fetch(url, { method: 'PATCH', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify({ delivery_due_date: val }) })
        .then(function (r) { if (!r.ok) throw r; return r.json(); })
        .then(function (data) {
            input.dataset.original = data.delivery_due_date || '';
            input.value = input.dataset.original;
            input.disabled = false;
            input.classList.add('is-saved');
            setTimeout(function () { input.classList.remove('is-saved'); }, 1200);
            Toastify({ text: 'Fecha de entrega guardada', duration: 2000, gravity: 'bottom', position: 'right', className: 'bg-success', stopOnFocus: false }).showToast();
        })
        .catch(function () {
            input.value = orig;
            input.disabled = false;
            Toastify({ text: 'Error al guardar fecha', duration: 3000, gravity: 'bottom', position: 'right', className: 'bg-danger', stopOnFocus: false }).showToast();
        });
    }

    if (tbody) {
        tbody.querySelectorAll('.oc-price-input').forEach(formatPriceInput);
        tbody.addEventListener('focusin', function (e) {
            var pi = e.target.closest('.oc-price-input');
            if (pi) unformatPriceInput(pi);
        });
        tbody.addEventListener('blur', function (e) {
            var qi = e.target.closest('.oc-qty-input');
            if (qi) saveField(qi);
            var di = e.target.closest('.oc-delivery-input');
            if (di) saveDelivery(di);
        }, true);
        tbody.addEventListener('keydown', function (e) {
            if (e.key !== 'Enter') return;
            var qi = e.target.closest('.oc-qty-input, .oc-delivery-input');
            if (qi) { e.preventDefault(); qi.blur(); }
        });
    }

    // ── Eliminar concepto ─────────────────────────────────────────────────
    if (tbody) {
        tbody.addEventListener('click', function (e) {
            var btn = e.target.closest('.oc-item-delete');
            if (!btn) return;
            if (!confirm('¿Eliminar este concepto?')) return;
            btn.disabled = true;
            var itemId = btn.dataset.itemId;
            var url    = '{{ route("purchase_orders.items.store", $purchaseOrder) }}/' + itemId;
            fetch(url, { method: 'DELETE', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf } })
            .then(function (r) { if (!r.ok) throw r; return r.json(); })
            .then(function (data) {
                var tr = btn.closest('tr.oc-item-row');
                tr.style.transition = 'opacity .25s';
                tr.style.opacity = '0';
                setTimeout(function () {
                    tr.remove();
                    renumber();
                    updateBadge();
                    addEmptyRowIfNeeded();
                    updateTotals(data);
                    refreshPercentageMilestonesIfNeeded(data);
                }, 280);
            })
            .catch(function () {
                btn.disabled = false;
                Toastify({ text: 'Error al eliminar concepto', duration: 3000, gravity: 'bottom', position: 'right', className: 'bg-danger', stopOnFocus: false }).showToast();
            });
        });
    }

    // ── Agregar concepto: búsqueda ────────────────────────────────────────
    var searchInput    = document.getElementById('oc_search_input');
    var searchDropdown = document.getElementById('oc_search_dropdown');
    var stateSearch    = document.getElementById('oc_state_search');
    var stateSelected  = document.getElementById('oc_state_selected');
    var stateManual    = document.getElementById('oc_state_manual');
    var selectedData   = {};

    if (searchInput) {
        var searchTimer;
        searchInput.addEventListener('input', function () {
            clearTimeout(searchTimer);
            var q = this.value.trim();
            if (q.length < 2) { searchDropdown.classList.add('d-none'); return; }
            searchTimer = setTimeout(function () {
                fetch('{{ route("concepts.search") }}' + '?type={{ $conceptSearchType }}&q=' + encodeURIComponent(q), {
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
                })
                .then(function (r) { return r.json(); })
                .then(function (list) {
                    searchDropdown.innerHTML = '';
                    if (!list.length) {
                        searchDropdown.innerHTML =
                            '<li class="list-group-item text-center text-muted py-3 fs-13">'
                            + '<i class="ri-search-line me-1"></i>Sin resultados para «' + escHtml(q) + '»</li>';
                        searchDropdown.classList.remove('d-none');
                        return;
                    }
                    list.forEach(function (c) {
                        var li = document.createElement('li');
                        li.className = 'list-group-item list-group-item-action py-3 px-3';
                        li.style.cursor = 'pointer';
                        li.innerHTML =
                            '<div class="d-flex justify-content-between align-items-start gap-2">'
                            + '<div class=" overflow-hidden">'
                            + '<span class="fw-bold d-block">' + escHtml(c.code) + '</span>'
                            + '<span class="text-muted fs-13 d-block text-truncate">' + escHtml(c.description) + '</span>'
                            + '</div>'
                            + '<span class="badge bg-light text-dark border align-self-center">'
                            + escHtml(c.unit) + '</span>'
                            + '</div>';
                        // pointerdown evita que el input pierda foco antes del click en móvil
                        li.addEventListener('pointerdown', function (e) {
                            e.preventDefault();
                            selectConcept(c);
                            searchDropdown.classList.add('d-none');
                        });
                        searchDropdown.appendChild(li);
                    });
                    searchDropdown.classList.remove('d-none');
                });

            }, 350);
        });

        document.addEventListener('click', function (e) {
            if (!searchDropdown.contains(e.target) && e.target !== searchInput) {
                searchDropdown.classList.add('d-none');
            }
        });
    }

    function selectConcept(c) {
        selectedData = c;
        document.getElementById('oc_preview_code').textContent = c.code || '';
        document.getElementById('oc_preview_desc').textContent = c.description || '';
        document.getElementById('oc_preview_unit').textContent = c.unit || '';
        document.getElementById('oc_inp_price').value = c.unit_price || '';
        stateSearch.classList.add('d-none');
        stateSelected.classList.remove('d-none');
        if (stateManual) stateManual.classList.add('d-none');
    }

    var btnChange = document.getElementById('oc_btn_change');
    if (btnChange) btnChange.addEventListener('click', function () {
        stateSelected.classList.add('d-none');
        stateSearch.classList.remove('d-none');
        if (searchInput) { searchInput.value = ''; searchInput.focus(); }
        selectedData = {};
    });

    var btnManual = document.getElementById('oc_btn_add_manual');
    if (btnManual) btnManual.addEventListener('click', function () {
        stateSearch.classList.add('d-none');
        if (stateManual) stateManual.classList.remove('d-none');
    });

    var btnBackSearch = document.getElementById('oc_btn_back_search');
    if (btnBackSearch) btnBackSearch.addEventListener('click', function () {
        if (stateManual) stateManual.classList.add('d-none');
        stateSearch.classList.remove('d-none');
    });

    // ── Guardar concepto seleccionado ─────────────────────────────────────
    function addItem(payload) {
        var url = '{{ route("purchase_orders.items.store", $purchaseOrder) }}';
        var fd  = new FormData();
        fd.append('_token', csrf);
        Object.keys(payload).forEach(function (k) { fd.append(k, payload[k]); });

        return fetch(url, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            body: fd
        })
        .then(function (r) { if (!r.ok) throw r; return r.json(); })
        .then(function (data) {
            removeEmptyRow();
            var tr = document.createElement('tr');
            tr.className      = 'oc-item-row oc-item-new';
            tr.dataset.itemId = data.id;
            tr.innerHTML =
                '<td class="oc-row-num text-muted fs-12">' + (tbody.querySelectorAll('tr.oc-item-row').length) + '</td>'
                + '<td>' + escHtml(data.description || '') + '</td>'
                + '<td class="fs-12">' + escHtml(data.unit || '') + '</td>'
                + '<td class="text-end"><input type="number" step="0.0001" min="0.0001" class="form-control form-control-sm text-end oc-qty-input" style="max-width:100px;display:inline-block;" value="' + escHtml(formatQuantity(data.quantity)) + '" data-item-id="' + escHtml(String(data.id)) + '" data-field="quantity" data-original="' + escHtml(formatQuantity(data.quantity)) + '"></td>'
                + '<td class="text-end" style="min-width:140px;"><div class="input-group input-group-sm" style="max-width:130px;display:inline-flex;"><span class="input-group-text py-0 px-2">$</span><input type="text" inputmode="decimal" autocomplete="off" class="form-control form-control-sm text-end oc-qty-input oc-price-input" value="' + escHtml(String(data.unit_price)) + '" data-item-id="' + escHtml(String(data.id)) + '" data-field="unit_price" data-original="' + escHtml(String(data.unit_price)) + '"></div></td>'
                + '<td class="text-end fw-semibold oc-importe">$' + fmtMoney(data.quantity * data.unit_price) + '</td>'
                + '<td><input type="date" class="form-control form-control-sm oc-delivery-input" value="' + escHtml(data.delivery_due_date || '') + '" data-item-id="' + escHtml(String(data.id)) + '" data-original="' + escHtml(data.delivery_due_date || '') + '"></td>'
                + '<td><button type="button" class="btn btn-soft-danger btn-sm oc-item-delete" data-item-id="' + escHtml(String(data.id)) + '" title="Eliminar"><i class="ri-delete-bin-line"></i></button></td>'
                + '<td class="text-center oc-delivery-cell"><span class="badge bg-warning-subtle text-warning" title="Entrega pendiente"><i class="ri-time-line me-1"></i>Pendiente</span></td>';
            tbody.appendChild(tr);
            formatPriceInput(tr.querySelector('.oc-price-input'));
            updateBadge();
            updateTotals(data);
            Toastify({ text: 'Concepto agregado', duration: 2000, gravity: 'bottom', position: 'right', className: 'bg-success', stopOnFocus: false }).showToast();
            refreshPercentageMilestonesIfNeeded(data);
        });
    }

    var btnSaveItem = document.getElementById('oc_btn_save_item');
    if (btnSaveItem) btnSaveItem.addEventListener('click', function () {
        var qty   = document.getElementById('oc_inp_qty').value;
        var price = document.getElementById('oc_inp_price').value;
        var del   = document.getElementById('oc_inp_delivery').value;
        var errEl = document.getElementById('oc_add_error');
        if (!qty || !price) { errEl.textContent = 'Cantidad y P/U son requeridos.'; errEl.classList.remove('d-none'); return; }
        errEl.classList.add('d-none');
        addItem({
            concept_id:    selectedData.id || '',
            description:   selectedData.description || '',
            unit:          selectedData.unit || '',
            quantity:      qty,
            unit_price:    price,
            delivery_due_date: del,
        })
        .then(function () {
            stateSelected.classList.add('d-none');
            stateSearch.classList.remove('d-none');
            document.getElementById('oc_inp_qty').value = '';
            document.getElementById('oc_inp_price').value = '';
            document.getElementById('oc_inp_delivery').value = '';
            if (searchInput) searchInput.value = '';
            selectedData = {};
        })
        .catch(function () {
            Toastify({ text: 'Error al agregar concepto', duration: 3000, gravity: 'bottom', position: 'right', className: 'bg-danger', stopOnFocus: false }).showToast();
        });
    });

    var btnSaveManual = document.getElementById('oc_btn_save_manual');
    if (btnSaveManual) btnSaveManual.addEventListener('click', function () {
        var desc  = document.getElementById('oc_inp_manual_desc').value.trim();
        var unit  = document.getElementById('oc_inp_manual_unit').value.trim();
        var qty   = document.getElementById('oc_inp_manual_qty').value;
        var price = document.getElementById('oc_inp_manual_price').value;
        var del   = document.getElementById('oc_inp_manual_delivery').value;
        if (!desc || !unit || !qty || !price) { alert('Descripción, Unidad, Cantidad y P/U son requeridos.'); return; }
        addItem({ description: desc, unit: unit, quantity: qty, unit_price: price, delivery_due_date: del })
        .then(function () {
            stateManual.classList.add('d-none');
            stateSearch.classList.remove('d-none');
            ['oc_inp_manual_desc','oc_inp_manual_unit','oc_inp_manual_qty','oc_inp_manual_price','oc_inp_manual_delivery']
                .forEach(function (id) { document.getElementById(id).value = ''; });
        })
        .catch(function () {
            Toastify({ text: 'Error al agregar concepto', duration: 3000, gravity: 'bottom', position: 'right', className: 'bg-danger', stopOnFocus: false }).showToast();
        });
    });
})();

$(function () {
    // ── Validación dinámica del campo Valor en Nuevo Hito ──
    var ocAmount = {{ $importeTotal }};

    function syncMilestoneAmountFromDom() {
        var totalText = ($('#oc_total').text() || '').replace(/[^\d.,-]/g, '').replace(/,/g, '');
        var parsed = parseFloat(totalText);
        if (isFinite(parsed)) {
            ocAmount = parsed;
        }
    }

    document.addEventListener('oc:totals-updated', function (e) {
        var nextTotal = parseFloat(e?.detail?.total);
        if (isFinite(nextTotal)) {
            ocAmount = nextTotal;
            updateMilestoneValueConstraints();
        }
    });

    function updateMilestoneValueConstraints() {
        syncMilestoneAmountFromDom();
        var type  = $('#milestoneValueType').val();
        var $input = $('#milestoneValue');

        if (type === 'porcentaje') {
            $input.attr('max', 100).attr('placeholder', 'Ej. 30 (máx. 100%)');
        } else {
            $input.attr('max', ocAmount).attr('placeholder', 'Ej. 5000.00');
        }

        // Re-validar si ya hay un valor capturado
        if ($input.val() !== '') {
            validateMilestoneValue();
        }
    }

    function validateMilestoneValue() {
        syncMilestoneAmountFromDom();
        var type   = $('#milestoneValueType').val();
        var val    = parseFloat($('#milestoneValue').val());
        var $input = $('#milestoneValue');
        var $fb    = $('#milestoneValueFeedback');
        var valid  = true;
        var msg    = '';

        if (type === 'porcentaje' && val > 100) {
            valid = false;
            msg   = 'El porcentaje no puede ser mayor a 100%.';
        } else if (type === 'fijo' && val > ocAmount) {
            valid = false;
            msg   = 'El valor fijo no puede superar el importe total de la OC (' + ocAmount.toLocaleString('es-MX', {minimumFractionDigits:2}) + ').';
        }

        if (!valid) {
            $input.addClass('is-invalid').removeClass('is-valid');
            $fb.text(msg);
        } else {
            $input.removeClass('is-invalid').addClass('is-valid');
            $fb.text('');
        }

        return valid;
    }

    $('#milestoneValueType').on('change', updateMilestoneValueConstraints);
    $('#milestoneValue').on('input blur', validateMilestoneValue);

    // Bloquear submit si hay error
    $('#modalCreateMilestone form').on('submit', function (e) {
        if ($('#milestoneValue').val() !== '' && !validateMilestoneValue()) {
            e.preventDefault();
        }
    });

    // Limpiar estado al cerrar el modal
    $('#modalCreateMilestone').on('hidden.bs.modal', function () {
        $('#milestoneValue').val('').removeClass('is-invalid is-valid');
        $('#milestoneValueFeedback').text('');
        $('#milestoneValueType').val('fijo').trigger('change');
    });

    // Inicializar
    updateMilestoneValueConstraints();

    // ── Visualización de comprobante SPEI ──
    var speiModalEl = document.getElementById('modalViewSpeiReceipt');
    var speiImageWrap = document.getElementById('speiImageWrap');
    var speiDocWrap = document.getElementById('speiDocWrap');
    var speiImagePreview = document.getElementById('speiImagePreview');
    var speiDocPreview = document.getElementById('speiDocPreview');
    var speiDownloadAction = document.getElementById('speiDownloadAction');
    var speiTitle = document.getElementById('viewSpeiTitle');

    $(document).on('click', '.js-open-spei-modal', function () {
        var $btn = $(this);
        var previewUrl = $btn.data('speiPreviewUrl');
        var downloadUrl = $btn.data('speiDownloadUrl');
        var fileName = $btn.data('speiName') || 'Comprobante SPEI';
        var isImage = String($btn.data('speiIsImage')) === '1';

        if (speiTitle) {
            speiTitle.innerHTML = '<i class="ri-image-2-line me-1"></i> Comprobante SPEI - ' + fileName;
        }

        if (speiDownloadAction) {
            speiDownloadAction.setAttribute('href', downloadUrl || '#');
        }

        if (isImage) {
            speiDocWrap.classList.add('d-none');
            speiImageWrap.classList.remove('d-none');
            speiImagePreview.setAttribute('src', previewUrl || '');
            speiDocPreview.setAttribute('src', '');
        } else {
            speiImageWrap.classList.add('d-none');
            speiDocWrap.classList.remove('d-none');
            speiDocPreview.setAttribute('src', previewUrl || '');
            speiImagePreview.setAttribute('src', '');
        }

        if (speiModalEl) {
            bootstrap.Modal.getOrCreateInstance(speiModalEl).show();
        }
    });

    if (speiModalEl) {
        speiModalEl.addEventListener('hidden.bs.modal', function () {
            if (speiImagePreview) speiImagePreview.setAttribute('src', '');
            if (speiDocPreview) speiDocPreview.setAttribute('src', '');
            if (speiImageWrap) speiImageWrap.classList.add('d-none');
            if (speiDocWrap) speiDocWrap.classList.add('d-none');
            if (speiTitle) speiTitle.innerHTML = '<i class="ri-image-2-line me-1"></i> Comprobante SPEI';
            if (speiDownloadAction) speiDownloadAction.setAttribute('href', '#');
        });
    }

    // ── Visualización de evidencias ──
    var evidenceModalEl = document.getElementById('modalViewEvidence');
    var evidenceImageWrap = document.getElementById('evidenceImageWrap');
    var evidenceDocWrap = document.getElementById('evidenceDocWrap');
    var evidenceImagePreview = document.getElementById('evidenceImagePreview');
    var evidenceDocPreview = document.getElementById('evidenceDocPreview');
    var evidenceDownloadAction = document.getElementById('evidenceDownloadAction');
    var evidenceTitle = document.getElementById('viewEvidenceTitle');

    $(document).on('click', '.js-open-evidence-modal', function () {
        var $btn = $(this);
        var previewUrl = $btn.data('evidencePreviewUrl');
        var downloadUrl = $btn.data('evidenceDownloadUrl');
        var fileName = $btn.data('evidenceName') || 'Evidencia';
        var isImage = String($btn.data('evidenceIsImage')) === '1';

        if (evidenceTitle) {
            evidenceTitle.innerHTML = '<i class="ri-image-2-line me-1"></i> Evidencia - ' + fileName;
        }

        if (evidenceDownloadAction) {
            evidenceDownloadAction.setAttribute('href', downloadUrl || '#');
        }

        if (isImage) {
            evidenceDocWrap.classList.add('d-none');
            evidenceImageWrap.classList.remove('d-none');
            evidenceImagePreview.setAttribute('src', previewUrl || '');
            evidenceDocPreview.setAttribute('src', '');
        } else {
            evidenceImageWrap.classList.add('d-none');
            evidenceDocWrap.classList.remove('d-none');
            evidenceDocPreview.setAttribute('src', previewUrl || '');
            evidenceImagePreview.setAttribute('src', '');
        }

        if (evidenceModalEl) {
            bootstrap.Modal.getOrCreateInstance(evidenceModalEl).show();
        }
    });

    if (evidenceModalEl) {
        evidenceModalEl.addEventListener('hidden.bs.modal', function () {
            if (evidenceImagePreview) evidenceImagePreview.setAttribute('src', '');
            if (evidenceDocPreview) evidenceDocPreview.setAttribute('src', '');
            if (evidenceImageWrap) evidenceImageWrap.classList.add('d-none');
            if (evidenceDocWrap) evidenceDocWrap.classList.add('d-none');
            if (evidenceTitle) evidenceTitle.innerHTML = '<i class="ri-image-2-line me-1"></i> Evidencia';
            if (evidenceDownloadAction) evidenceDownloadAction.setAttribute('href', '#');
        });
    }
});
</script>
@endpush

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var form = document.getElementById('adminInvoiceForm');
    var summary = document.getElementById('adminInvoiceMilestonesSummary');
    var amountField = document.getElementById('adminInvoiceAmount');
    var submitButton = document.getElementById('adminInvoiceSubmit');
    var pdfField = document.getElementById('adminInvoicePdfFile');
    if (!form) return;

    // Habilita el botón solo con PDF (el XML es opcional) y, si la OC tiene hitos disponibles, al menos uno seleccionado
    function syncSubmitButton() {
        if (!submitButton) return;
        var hasFiles = !!(pdfField && pdfField.files.length);
        var hasAvailableMilestones = form.querySelectorAll('input[name="milestone_ids[]"]:not(:disabled)').length > 0;
        var hasMilestone = form.querySelectorAll('input[name="milestone_ids[]"]:checked').length > 0;
        submitButton.disabled = !hasFiles || (hasAvailableMilestones && !hasMilestone);
    }

    form.addEventListener('change', syncSubmitButton);
    var invoiceModal = document.getElementById('modalCreateInvoice');
    if (invoiceModal) invoiceModal.addEventListener('show.bs.modal', syncSubmitButton);
    syncSubmitButton();

    if (!summary || !amountField) return;

    var currency = @json($purchaseOrder->currency);

    function fmt(n) {
        return currency + ' ' + n.toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function milestonesState() {
        var checked = form.querySelectorAll('input[name="milestone_ids[]"]:checked');
        if (!checked.length) return { empty: true, matches: true };
        var total = 0;
        checked.forEach(function (c) { total += Number(c.dataset.amount) || 0; });
        var difference = Math.round(((parseFloat(amountField.value) || 0) - total) * 100) / 100;
        return { empty: false, matches: Math.abs(difference) <= 0.5, total: total, difference: difference };
    }

    function updateSummary() {
        var state = milestonesState();
        summary.classList.toggle('d-none', state.empty);
        if (state.empty) return;
        summary.textContent = state.matches
            ? 'Suma de hitos: ' + fmt(state.total) + '. Coincide con el importe de la factura.'
            : 'Suma de hitos: ' + fmt(state.total) + '. ' + (state.difference > 0
                ? 'La factura excede los hitos seleccionados en ' + fmt(state.difference) + '.'
                : 'Los hitos exceden la factura en ' + fmt(Math.abs(state.difference)) + '.');
        summary.className = 'fs-12 mt-1 ' + (state.matches ? 'text-success' : 'text-danger');
    }

    form.addEventListener('change', function (e) {
        if (e.target.matches('input[name="milestone_ids[]"]')) updateSummary();
    });
    amountField.addEventListener('input', updateSummary);
    amountField.addEventListener('change', updateSummary);
    form.addEventListener('submit', function (e) {
        if (!milestonesState().matches) {
            e.preventDefault();
            updateSummary();
            alert('La suma de los hitos seleccionados debe ser igual al importe de la factura.');
        }
    });
});
</script>
@endpush

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var form = document.getElementById('adminInvoiceForm');
    if (!form) return;

    var xmlInput = document.getElementById('adminInvoiceXmlFile');
    var folioInput = document.getElementById('adminInvoiceFolio');
    var amountInput = document.getElementById('adminInvoiceAmount');
    var amountStatus = document.getElementById('adminInvoiceAmountStatus');
    var xmlFeedback = document.getElementById('adminInvoiceXmlFeedback');
    var activeReader = null;
    if (!xmlInput || !folioInput || !amountInput || !xmlFeedback) return;

    function showXmlFeedback(message, invalid) {
        xmlInput.classList.toggle('is-invalid', invalid);
        xmlInput.setAttribute('aria-invalid', String(invalid));
        xmlFeedback.textContent = message;
        xmlFeedback.className = !message
            ? 'invalid-feedback d-none'
            : (invalid ? 'invalid-feedback d-block' : 'form-text text-warning d-block');
    }

    function setAmountFromXml(amount) {
        var fromXml = amount !== null;
        if (fromXml) {
            amount = Math.round(amount * 100) / 100;
            amountInput.value = amount.toFixed(2);
        } else {
            amountInput.value = '';
        }
        amountInput.readOnly = fromXml;
        amountInput.dispatchEvent(new Event('input'));
        amountInput.classList.toggle('bg-light', fromXml);
        if (amountStatus) {
            amountStatus.textContent = fromXml ? 'Detectado desde XML' : 'Captura manual';
            amountStatus.className = 'badge mt-1 ' + (fromXml ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning');
        }
    }

    function describeXmlParserError(detail) {
        var translations = [
            [/opening and ending tag mismatch|mismatched tag/i, 'Una etiqueta de apertura no coincide con su etiqueta de cierre.'],
            [/namespace prefix .* (?:not defined|is not defined)|unbound prefix/i, 'Se usa un prefijo de espacio de nombres que no está declarado con xmlns.'],
            [/entity .* not defined|undefined entity/i, 'Se usa una entidad XML que no está definida.'],
            [/entityref: expecting ';'|unterminated entity/i, 'Una referencia de entidad XML no termina con punto y coma (;).'],
            [/xmlparseentityref: no name|invalid token|not well-formed/i, 'Hay un carácter o una referencia XML inválida. Verifica especialmente los signos & y < dentro de los valores.'],
            [/attvalue:.*(?:expected|not started)|unclosed token/i, 'Un atributo o una etiqueta está incompleto. Revisa las comillas y los signos de cierre.'],
            [/attribute .* redefined|duplicate attribute/i, 'Una etiqueta contiene un atributo repetido.'],
            [/premature end|no element found/i, 'El XML terminó antes de completar todas sus etiquetas.'],
            [/extra content at the end|junk after document element/i, 'Hay contenido adicional después de la etiqueta principal del XML.'],
            [/start tag expected/i, 'Se esperaba una etiqueta XML de apertura. Verifica que el archivo contenga XML.'],
            [/xml declaration allowed only|xml or text declaration not at start/i, 'La declaración XML debe estar al inicio del archivo, sin texto ni espacios antes.'],
        ];
        var translation = translations.find(function (entry) { return entry[0].test(detail); });
        var location = detail.match(/line(?:\s*number)?\s*(?:[:=]\s*)?(\d+)(?:\s*(?:,|at)?\s*column(?:\s*number)?\s*(?:[:=]\s*)?(\d+))?/i);
        var position = location
            ? ' Ubicación: línea ' + location[1] + (location[2] ? ', columna ' + location[2] : '') + '.'
            : '';

        return translation
            ? translation[1] + position
            : 'El lector XML detectó un error de sintaxis.' + position + (detail ? ' Detalle técnico original: ' + detail : '');
    }

    function describeFileReadError(error) {
        var translations = {
            NotReadableError: 'El archivo no se puede leer; puede estar bloqueado o haber cambiado desde su selección.',
            NotFoundError: 'El archivo ya no se encuentra en la ubicación seleccionada.',
            SecurityError: 'El navegador bloqueó el acceso al archivo por motivos de seguridad.',
            AbortError: 'La lectura del archivo fue interrumpida.',
            EncodingError: 'No se pudo interpretar la codificación del archivo.',
        };

        return error
            ? (translations[error.name] || 'Detalle técnico original: ' + error.name + ': ' + error.message)
            : 'El navegador no proporcionó más detalles del error.';
    }

    function readInvoiceFromXmlText(xmlText) {
        if (!xmlText.trim()) {
            throw new Error('El archivo XML está vacío.');
        }

        var xmlDoc = new DOMParser().parseFromString(xmlText, 'application/xml');
        var parserError = xmlDoc.querySelector('parsererror');
        if (parserError) {
            var detail = String(parserError.textContent || '').replace(/\s+/g, ' ').trim().slice(0, 600);
            throw new Error('El XML está mal formado. ' + describeXmlParserError(detail));
        }

        var nodes = xmlDoc.getElementsByTagName('*');
        var stamp = null;
        var receipt = null;
        for (var i = 0; i < nodes.length; i++) {
            if (!stamp && nodes[i].localName === 'TimbreFiscalDigital') stamp = nodes[i];
            if (!receipt && nodes[i].localName === 'Comprobante') receipt = nodes[i];
        }
        if (!stamp) {
            throw new Error('El XML no contiene el nodo TimbreFiscalDigital. Verifica que sea un CFDI timbrado.');
        }

        var uuid = (stamp.getAttribute('UUID') || stamp.getAttribute('Uuid') || stamp.getAttribute('uuid') || '').trim().toUpperCase();
        if (!uuid) {
            throw new Error('El nodo TimbreFiscalDigital no contiene el folio fiscal (atributo UUID).');
        }
        if (!/^[0-9A-F]{8}-[0-9A-F]{4}-[0-9A-F]{4}-[0-9A-F]{4}-[0-9A-F]{12}$/.test(uuid)) {
            throw new Error('El folio fiscal (UUID) del XML tiene un formato inválido. Debe contener 32 caracteres hexadecimales en grupos 8-4-4-4-12.');
        }

        var total = receipt ? parseFloat(String(receipt.getAttribute('Total') || '').replace(/,/g, '')) : NaN;
        return {
            uuid: uuid,
            total: isFinite(total) ? total : null,
            warning: !receipt
                ? 'No se encontró el nodo Comprobante para leer el importe. Captura el importe manualmente.'
                : (!isFinite(total) ? 'El atributo Total del nodo Comprobante está ausente o no es numérico. Captura el importe manualmente.' : ''),
        };
    }

    xmlInput.addEventListener('change', function () {
        if (activeReader) {
            activeReader.abort();
            activeReader = null;
        }
        folioInput.value = '';
        setAmountFromXml(null);
        showXmlFeedback('', false);

        var file = this.files && this.files.length ? this.files[0] : null;
        if (!file) return;

        var fileName = String(file.name || '').toLowerCase();
        if (!fileName.endsWith('.xml')) {
            showXmlFeedback('Selecciona un archivo con extensión .xml.', true);
            return;
        }

        var reader = new FileReader();
        activeReader = reader;
        reader.onload = function (e) {
            if (reader !== activeReader) return;
            activeReader = null;
            var xmlText = String((e.target && e.target.result) || '');
            var invoice;
            try {
                invoice = readInvoiceFromXmlText(xmlText);
            } catch (err) {
                showXmlFeedback('No se pudo leer la factura: ' + err.message, true);
                return;
            }

            folioInput.value = invoice.uuid;
            setAmountFromXml(invoice.total);
            showXmlFeedback(invoice.warning, false);
        };
        reader.onerror = function () {
            if (reader !== activeReader) return;
            activeReader = null;
            showXmlFeedback('No se pudo leer el archivo XML desde tu equipo. ' + describeFileReadError(reader.error) + ' Vuelve a seleccionarlo.', true);
        };
        try {
            reader.readAsText(file);
        } catch (err) {
            activeReader = null;
            showXmlFeedback('No se pudo abrir el archivo XML. ' + describeFileReadError(err), true);
        }
    });
});
</script>
@endpush

@push('scripts')
<script src="/assets/vendor/quill/quill.min.js"></script>
<script>
(function () {
    var modal = document.getElementById('modalPdfAnnexes');
    if (!modal) return;

    var form          = document.getElementById('formPdfAnnexes');
    var quillContrato = null;
    var quillDossier  = null;
    var toolbarOpts   = [
        ['bold', 'italic', 'underline', 'strike'],
        [{ header: [1, 2, 3, false] }],
        [{ list: 'ordered' }, { list: 'bullet' }],
        ['clean']
    ];

    function initQuillContrato() {
        if (quillContrato) return;
        quillContrato = new Quill('#editorContrato', { theme: 'snow', modules: { toolbar: toolbarOpts } });
        var tpl = document.getElementById('contrato-init-html');
        if (tpl && tpl.innerHTML.trim()) quillContrato.clipboard.dangerouslyPasteHTML(tpl.innerHTML);
    }

    function initQuillDossier() {
        if (quillDossier) return;
        quillDossier = new Quill('#editorDossier', { theme: 'snow', modules: { toolbar: toolbarOpts } });
        var tpl = document.getElementById('dossier-init-html');
        if (tpl && tpl.innerHTML.trim()) quillDossier.clipboard.dangerouslyPasteHTML(tpl.innerHTML);
    }

    // Initialize editor for the active tab when modal is first shown
    modal.addEventListener('shown.bs.modal', function () {
        var active = modal.querySelector('.tab-pane.active');
        if (!active) return;
        if (active.id === 'tabContrato') initQuillContrato();
        if (active.id === 'tabDossier')  initQuillDossier();
    });

    // Initialize editor when switching tabs
    modal.querySelectorAll('[data-bs-toggle="tab"]').forEach(function (btn) {
        btn.addEventListener('shown.bs.tab', function (e) {
            var target = e.target.getAttribute('data-bs-target');
            if (target === '#tabContrato') initQuillContrato();
            if (target === '#tabDossier')  initQuillDossier();
        });
    });

    function collectHtml() {
        if (quillContrato) document.getElementById('contrato_html_input').value = quillContrato.root.innerHTML;
        if (quillDossier)  document.getElementById('dossier_html_input').value  = quillDossier.root.innerHTML;
    }

    document.getElementById('btnSaveAnnex').addEventListener('click', function () {
        collectHtml();
        form.action = '{{ route('purchase_orders.annex.save', $purchaseOrder) }}';
        form.target = '_self';
        form.submit();
    });

    document.getElementById('btnPdfAnnexes').addEventListener('click', function () {
        collectHtml();
        form.action = '{{ route('purchase_orders.pdfWithAnnexes', $purchaseOrder) }}';
        form.target = '_blank';
        form.submit();
        setTimeout(function () { form.target = '_self'; }, 500);
    });
})();
</script>
@endpush
