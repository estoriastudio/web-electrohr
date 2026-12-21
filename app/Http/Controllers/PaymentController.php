<?php

namespace App\Http\Controllers;

use App\Exports\AuthorizationPaymentExport;
use App\Exports\PaidPaymentExport;
use App\Exports\PayablePaymentExport;
use App\Models\Payment;
/* Modelos */
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderMilestone;
use App\Services\MilestonePaymentService;
use App\Services\NotificationService;
use App\Services\PaymentFolioGenerator;
use App\Services\PurchaseOrderMilestoneChecklist;
use App\Services\PurchaseOrderPaymentSequenceValidator;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
/* Notificaciones */
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;

class PaymentController extends Controller
{
    private const AUTHORIZATION_SELECTION_SESSION_KEY = 'payments.authorization.selection';

    private const PAYABLE_SELECTION_SESSION_KEY = 'payments.payable.selection';

    private const SUPPORTED_CURRENCIES = ['MXN', 'USD', 'EUR'];

    private const PAID_LOCKED_MESSAGE = 'Este pago ya se registró con SPEI y no se puede modificar ni eliminar.';

    public function __construct(
        private NotificationService $notification,
        private PaymentFolioGenerator $paymentFolioGenerator,
        private PurchaseOrderPaymentSequenceValidator $paymentSequenceValidator,
        private PurchaseOrderMilestoneChecklist $milestoneChecklist,
        private MilestonePaymentService $milestonePayments,
    ) {}

    public function index(Request $request): View
    {
        // Selección para autorizar en lote: quien autoriza pagos (Dirección, admin).
        $selectionState = Auth::user()->can('payment_authorizations.authorize')
            ? $this->getAuthorizationSelectionState($request)
            : ['selected_ids' => [], 'selected_count' => 0];

        [
            'payments' => $payments,
            'urgentDate' => $urgentDate,
            'search' => $search,
            'dueDateFilter' => $dueDateFilter,
            'currency' => $currency,
            'paymentCondition' => $paymentCondition,
            'checklists' => $checklists,
            'checklistFilter' => $checklistFilter,
            'pendingChecklistCount' => $pendingChecklistCount,
        ] = $this->authorizationPayments($request);

        $today = Carbon::today();
        $payment_totals_by_currency = $payments
            ->filter(fn (Payment $payment) => $checklists[$payment->milestone_id]['complete'])
            ->groupBy(fn (Payment $payment) => $payment->milestone->purchaseOrder->currency)
            ->map(fn ($currency_payments) => [
                'total' => round((float) $currency_payments->sum('amount'), 2),
                'overdue' => round((float) $currency_payments
                    ->filter(fn (Payment $payment) => $payment->milestone->due_date?->lt($today))
                    ->sum('amount'), 2),
            ])
            ->sortKeys();

        return view('payments.index', compact('payments', 'urgentDate', 'search', 'dueDateFilter', 'currency', 'paymentCondition', 'selectionState', 'checklists', 'checklistFilter', 'pendingChecklistCount', 'payment_totals_by_currency'));
    }

    public function exportAuthorization(Request $request)
    {
        abort_if(Auth::user()->hasRole('supplier_portal_access'), 403);

        $data = $this->authorizationPayments($request);

        return Excel::download(
            new AuthorizationPaymentExport($data['payments'], $data['checklists'], $data['urgentDate']),
            'pagos-pendientes-de-autorizacion.xlsx'
        );
    }

    private function authorizationPayments(Request $request): array
    {
        $urgentDate = Carbon::now()->addDays(7);
        $search = trim($request->input('search', ''));
        $dueDateFilter = $request->input('due_date_filter', '');
        $dueDateFilter = in_array($dueDateFilter, ['overdue', 'today', 'next_7_days', 'later', 'without_date'], true)
            ? $dueDateFilter
            : '';
        $currency = $this->selectedCurrency($request);
        $paymentCondition = $this->selectedPaymentCondition($request);
        // Por defecto solo se listan los pagos cuyo hito ya cumplió su checklist.
        $checklistFilter = in_array($request->input('checklist_filter'), ['complete', 'pending', 'all'], true)
            ? $request->input('checklist_filter')
            : 'complete';
        $payments = Payment::with([
            'sourcePayment:id,folio',
            'milestone.purchaseOrder.supplier',
            'milestone.purchaseOrder.projectRelation',
            'milestone.purchaseOrder.workRelation',
            'milestone.purchaseOrder.milestones:id,purchase_order_id,payment_condition',
        ])
            ->has('milestone.purchaseOrder')
            ->join('purchase_order_milestones', 'payments.milestone_id', '=', 'purchase_order_milestones.id')
            ->join('purchase_orders', 'purchase_order_milestones.purchase_order_id', '=', 'purchase_orders.id')
            ->leftJoin('projects', 'purchase_orders.project_id', '=', 'projects.id')
            ->leftJoin('suppliers', 'purchase_orders.supplier_id', '=', 'suppliers.id')
            ->select('payments.*')
            ->whereIn('payments.status', ['por_autorizar', 'pospuesto'])
            ->where('purchase_orders.status', 'autorizada')
            ->when($currency, fn ($q) => $q->where('purchase_orders.currency', $currency))
            ->when($paymentCondition, fn ($q) => $q->where('purchase_order_milestones.payment_condition', $paymentCondition))
            ->when($search, function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('payments.folio', 'like', '%'.$search.'%')
                        ->orWhere('payments.reference_number', 'like', '%'.$search.'%')
                        ->orWhere('purchase_orders.project', 'like', '%'.$search.'%')
                        ->orWhere('projects.name', 'like', '%'.$search.'%')
                        ->orWhere('suppliers.rfc_name', 'like', '%'.$search.'%')
                        ->orWhere('suppliers.commercial_name', 'like', '%'.$search.'%');
                });
            })
            ->when($dueDateFilter === 'overdue', fn ($q) => $q->whereDate('purchase_order_milestones.due_date', '<', Carbon::today()))
            ->when($dueDateFilter === 'today', fn ($q) => $q->whereDate('purchase_order_milestones.due_date', Carbon::today()))
            ->when($dueDateFilter === 'next_7_days', fn ($q) => $q->whereBetween('purchase_order_milestones.due_date', [Carbon::tomorrow()->startOfDay(), $urgentDate->endOfDay()]))
            ->when($dueDateFilter === 'later', fn ($q) => $q->whereDate('purchase_order_milestones.due_date', '>', $urgentDate))
            ->when($dueDateFilter === 'without_date', fn ($q) => $q->whereNull('purchase_order_milestones.due_date'))
            ->orderByRaw('
                CASE
                    WHEN payments.folio = ? THEN 0
                    WHEN payments.reference_number = ? THEN 0
                    WHEN payments.folio LIKE ? THEN 1
                    WHEN payments.reference_number LIKE ? THEN 1
                    WHEN suppliers.rfc_name = ? THEN 1
                    WHEN suppliers.commercial_name = ? THEN 1
                    WHEN suppliers.rfc_name LIKE ? THEN 2
                    WHEN suppliers.commercial_name LIKE ? THEN 2
                    ELSE 2
                END ASC,
                CASE
                    WHEN purchase_order_milestones.due_date <= ? THEN 0
                    ELSE 1
                END ASC,
                purchase_order_milestones.due_date ASC
            ', [
                $search,
                $search,
                $search.'%',
                $search.'%',
                $search,
                $search,
                $search.'%',
                $search.'%',
                $urgentDate->toDateString(),
            ])
            ->get();

        $checklists = $this->milestoneChecklist->forMilestones($payments->pluck('milestone')->unique('id'));
        $pendingChecklistCount = $payments->reject(fn ($payment) => $checklists[$payment->milestone_id]['complete'])->count();
        $payments = $payments
            ->when($checklistFilter === 'complete', fn ($items) => $items->filter(fn ($payment) => $checklists[$payment->milestone_id]['complete']))
            ->when($checklistFilter === 'pending', fn ($items) => $items->reject(fn ($payment) => $checklists[$payment->milestone_id]['complete']))
            ->values();

        return compact('payments', 'urgentDate', 'search', 'dueDateFilter', 'currency', 'paymentCondition', 'checklists', 'checklistFilter', 'pendingChecklistCount');
    }

    public function syncAuthorizationSelection(Request $request): JsonResponse
    {
        $data = $request->validate([
            'selected_ids' => 'present|array|max:500',
            'selected_ids.*' => 'integer|distinct',
        ]);

        $selectionState = $this->sanitizeAuthorizationSelection($data['selected_ids']);
        $this->persistAuthorizationSelectionState($request, $selectionState);

        return response()->json($selectionState);
    }

    public function clearAuthorizationSelection(Request $request): JsonResponse
    {
        $this->persistAuthorizationSelectionState($request, [
            'selected_ids' => [],
            'selected_count' => 0,
        ]);

        return response()->json([
            'selected_ids' => [],
            'selected_count' => 0,
        ]);
    }

    public function payable(Request $request): View
    {
        $urgentDate = Carbon::now()->addDays(7);
        $search = trim($request->input('search', ''));
        $currency = $this->selectedCurrency($request);
        $paymentCondition = $this->selectedPaymentCondition($request);
        $sort = $request->input('sort', 'urgent_first');
        $sort = in_array($sort, ['urgent_first', 'urgent_last', 'supplier_asc', 'supplier_desc', 'payment_date_asc', 'payment_date_desc'], true)
            ? $sort
            : 'urgent_first';
        $urgency = $request->input('urgency', '');
        $urgency = in_array($urgency, ['urgent', 'not_urgent'], true) ? $urgency : '';
        $paymentDateFrom = $request->input('payment_date_from');
        $paymentDateTo = $request->input('payment_date_to');
        $request->validate([
            'payment_date_from' => ['nullable', 'date', 'before_or_equal:payment_date_to'],
            'payment_date_to' => ['nullable', 'date', 'after_or_equal:payment_date_from'],
        ]);
        $selectionState = $this->getPayableSelectionState($request);

        $paymentsQuery = Payment::with([
            'sourcePayment:id,folio',
            'milestone.invoices:id',
            'milestone.purchaseOrder.supplier',
            'milestone.purchaseOrder.projectRelation',
            'milestone.purchaseOrder.workRelation',
        ])
            ->has('milestone.purchaseOrder')
            ->join('purchase_order_milestones', 'payments.milestone_id', '=', 'purchase_order_milestones.id')
            ->join('purchase_orders', 'purchase_order_milestones.purchase_order_id', '=', 'purchase_orders.id')
            ->leftJoin('suppliers', 'purchase_orders.supplier_id', '=', 'suppliers.id')
            ->select('payments.*')
            ->where('payments.status', 'autorizado')
            ->when($currency, fn ($q) => $q->where('purchase_orders.currency', $currency))
            ->when($paymentCondition, fn ($q) => $q->where('purchase_order_milestones.payment_condition', $paymentCondition))
            ->when($search, function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('payments.folio', 'like', '%'.$search.'%')
                        ->orWhere('payments.reference_number', 'like', '%'.$search.'%')
                        ->orWhere('purchase_orders.folio', 'like', '%'.$search.'%')
                        ->orWhere('suppliers.rfc_name', 'like', '%'.$search.'%')
                        ->orWhere('suppliers.commercial_name', 'like', '%'.$search.'%');
                });
            })
            ->when($paymentDateFrom, fn ($q) => $q->whereDate('payments.payment_date', '>=', $paymentDateFrom))
            ->when($paymentDateTo, fn ($q) => $q->whereDate('payments.payment_date', '<=', $paymentDateTo))
            ->when($urgency === 'urgent', fn ($q) => $q
                ->whereNotNull('purchase_order_milestones.due_date')
                ->whereDate('purchase_order_milestones.due_date', '<=', $urgentDate))
            ->when($urgency === 'not_urgent', fn ($q) => $q->where(function ($urgencyQuery) use ($urgentDate) {
                $urgencyQuery->whereNull('purchase_order_milestones.due_date')
                    ->orWhereDate('purchase_order_milestones.due_date', '>', $urgentDate);
            }));

        match ($sort) {
            'supplier_asc' => $paymentsQuery
                ->orderByRaw('COALESCE(suppliers.rfc_name, suppliers.commercial_name) ASC')
                ->orderBy('payments.id'),
            'supplier_desc' => $paymentsQuery
                ->orderByRaw('COALESCE(suppliers.rfc_name, suppliers.commercial_name) DESC')
                ->orderBy('payments.id'),
            'payment_date_asc' => $paymentsQuery
                ->orderBy('payments.payment_date')
                ->orderBy('payments.id'),
            'payment_date_desc' => $paymentsQuery
                ->orderByDesc('payments.payment_date')
                ->orderByDesc('payments.id'),
            'urgent_last' => $paymentsQuery
                ->orderByRaw('CASE WHEN purchase_order_milestones.due_date <= ? THEN 1 ELSE 0 END ASC', [$urgentDate->toDateString()])
                ->orderBy('purchase_order_milestones.due_date')
                ->orderBy('payments.id'),
            default => $paymentsQuery
                ->orderByRaw('CASE WHEN purchase_order_milestones.due_date <= ? THEN 0 ELSE 1 END ASC', [$urgentDate->toDateString()])
                ->orderBy('purchase_order_milestones.due_date')
                ->orderBy('payments.id'),
        };

        $grandTotalsByCurrency = (clone $paymentsQuery)
            ->toBase()
            ->reorder()
            ->select('purchase_orders.currency')
            ->selectRaw('SUM(payments.amount) as total')
            ->groupBy('purchase_orders.currency')
            ->orderBy('purchase_orders.currency')
            ->pluck('total', 'currency')
            ->map(fn ($total) => (float) $total);

        $payments = $paymentsQuery->paginate(25)->withQueryString();

        $pageTotalsByCurrency = $payments->getCollection()
            ->groupBy(fn (Payment $payment) => $payment->milestone->purchaseOrder->currency)
            ->map(fn ($currencyPayments) => (float) $currencyPayments->sum('amount'))
            ->sortKeys();

        return view('payments.por_pagar', compact(
            'payments',
            'urgentDate',
            'search',
            'currency',
            'paymentCondition',
            'sort',
            'urgency',
            'paymentDateFrom',
            'paymentDateTo',
            'selectionState',
            'pageTotalsByCurrency',
            'grandTotalsByCurrency',
        ));
    }

    public function exportPayable(Request $request)
    {
        $validated = $request->validate([
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
        ]);

        return Excel::download(
            new PayablePaymentExport($validated['start_date'], $validated['end_date']),
            'pagos-por-pagar-'.$validated['start_date'].'-a-'.$validated['end_date'].'.xlsx'
        );
    }

    public function paid(Request $request): View
    {
        $search = trim($request->input('search', ''));
        $currency = $this->selectedCurrency($request);
        $paymentCondition = $this->selectedPaymentCondition($request);

        $payments = Payment::with(['milestone.purchaseOrder.supplier', 'milestone.purchaseOrder.projectRelation', 'milestone.purchaseOrder.workRelation'])
            ->visibleTo(Auth::user(), 'payments_paid')
            ->has('milestone.purchaseOrder')
            ->join('purchase_order_milestones', 'payments.milestone_id', '=', 'purchase_order_milestones.id')
            ->join('purchase_orders', 'purchase_order_milestones.purchase_order_id', '=', 'purchase_orders.id')
            ->leftJoin('suppliers', 'purchase_orders.supplier_id', '=', 'suppliers.id')
            ->select('payments.*')
            ->where('payments.status', 'pagado')
            ->when($currency, fn ($q) => $q->where('purchase_orders.currency', $currency))
            ->when($paymentCondition, fn ($q) => $q->where('purchase_order_milestones.payment_condition', $paymentCondition))
            ->when($search, function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('payments.folio', 'like', '%'.$search.'%')
                        ->orWhere('payments.reference_number', 'like', '%'.$search.'%')
                        ->orWhere('purchase_orders.folio', 'like', '%'.$search.'%')
                        ->orWhere('suppliers.rfc_name', 'like', '%'.$search.'%')
                        ->orWhere('suppliers.commercial_name', 'like', '%'.$search.'%');
                });
            })
            ->orderByDesc('payments.payment_date')
            ->orderByDesc('payments.id')
            ->paginate(25)
            ->withQueryString();

        return view('payments.paid', compact('payments', 'search', 'currency', 'paymentCondition'));
    }

    public function exportPaid(Request $request)
    {
        abort_if($request->user()->hasRole('supplier_portal_access'), 403);

        $validated = $request->validate([
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
        ]);

        return Excel::download(
            new PaidPaymentExport($validated['start_date'], $validated['end_date'], $request->user()),
            'pagos-pagados-'.$validated['start_date'].'-a-'.$validated['end_date'].'.xlsx'
        );
    }

    public function syncPayableSelection(Request $request): JsonResponse
    {
        $data = $request->validate([
            'selected_ids' => 'present|array|max:500',
            'selected_ids.*' => 'integer|distinct',
        ]);

        $selectionState = $this->sanitizePayableSelection($data['selected_ids']);
        $this->persistPayableSelectionState($request, $selectionState);

        return response()->json($selectionState);
    }

    public function clearPayableSelection(Request $request): JsonResponse
    {
        $this->persistPayableSelectionState($request, [
            'selected_ids' => [],
            'selected_count' => 0,
        ]);

        return response()->json([
            'selected_ids' => [],
            'selected_count' => 0,
        ]);
    }

    public function create()
    {
        return redirect()->route('payments.index');
    }

    public function interactive(): View
    {
        $urgentDate = Carbon::now()->addDays(7);

        $payments = Payment::with(['milestone.purchaseOrder.supplier', 'milestone.purchaseOrder.projectRelation', 'milestone.purchaseOrder.workRelation'])
            ->has('milestone.purchaseOrder')
            ->join('purchase_order_milestones', 'payments.milestone_id', '=', 'purchase_order_milestones.id')
            ->join('purchase_orders', 'purchase_order_milestones.purchase_order_id', '=', 'purchase_orders.id')
            ->select('payments.*')
            ->whereIn('payments.status', ['por_autorizar', 'pospuesto'])
            ->where('purchase_orders.status', 'autorizada')
            ->orderByRaw("
                CASE
                    WHEN payments.status = 'pospuesto' THEN 1
                    ELSE 0
                END ASC,
                CASE
                    WHEN purchase_order_milestones.due_date <= ? THEN 0
                    ELSE 1
                END ASC,
                purchase_order_milestones.due_date ASC
            ", [$urgentDate->toDateString()])
            ->get();

        // El modo interactivo solo presenta pagos cuyo hito ya cumplió su checklist.
        $checklists = $this->milestoneChecklist->forMilestones($payments->pluck('milestone')->unique('id'));
        $totalPending = $payments->count();
        $payments = $payments->filter(fn ($payment) => $checklists[$payment->milestone_id]['complete'])->values();
        $skippedByChecklist = $totalPending - $payments->count();

        return view('payments.interactive', compact('payments', 'urgentDate', 'skippedByChecklist'));
    }

    public function swipe(Request $request, Payment $payment): JsonResponse
    {
        return DB::transaction(function () use ($request, $payment) {
            PurchaseOrder::query()->lockForUpdate()->findOrFail($payment->milestone->purchase_order_id)->ensureOpen();
            PurchaseOrderMilestone::query()->lockForUpdate()->findOrFail($payment->milestone_id);

            return $this->swipeLockedPayment($request, Payment::query()->lockForUpdate()->findOrFail($payment->id));
        });
    }

    private function swipeLockedPayment(Request $request, Payment $payment): JsonResponse
    {
        $validated = $request->validate([
            'status' => 'required|in:autorizado,rechazado,pospuesto,por_autorizar',
        ]);

        $milestone = $payment->milestone()->with('purchaseOrder')->firstOrFail();
        $milestone->purchaseOrder->ensureOpen();
        $this->ensureEditablePayment($payment);
        if ($payment->status === 'autorizado' && $validated['status'] !== 'autorizado') {
            $this->milestonePayments->ensureNotGenerated($payment);
        }
        if ($validated['status'] !== 'rechazado') {
            $milestone->ensureReactivationFits($payment);
        }
        if ($validated['status'] === 'autorizado') {
            $this->paymentSequenceValidator->ensureAuthorizationOrder($milestone->purchaseOrder, [$payment->id]);
        }
        $this->paymentSequenceValidator->ensureStatusSequence(
            $milestone->purchaseOrder,
            [$payment->id => $validated['status']],
        );
        if ($validated['status'] === 'autorizado') {
            $this->milestoneChecklist->ensureComplete([$payment], 'status');
        }
        $payment->update([
            'status' => $validated['status'],
            'checklist_verified_at' => $validated['status'] === 'autorizado' ? now() : null,
        ] + ($validated['status'] === 'autorizado' ? [] : $this->originalAmountAttributes($payment)));
        if ($validated['status'] !== 'autorizado') {
            $this->milestonePayments->recalculateAfterPendingChange($payment->milestone_id);
        }

        // Solo notificar si no es un undo (revertir a por_autorizar)
        if (! in_array($validated['status'], ['por_autorizar', 'pospuesto'])) {
            $this->notification->send([
                'type' => 'Payment',
                'action_by' => Auth::id(),
                'model_action' => 'update',
                'model_id' => $payment->id,
                'data' => $validated['status'] === 'autorizado'
                    ? 'autorizó el pago #'.$payment->folio.' del hito #'.$milestone->id.' de la orden de compra #'.$milestone->purchase_order_id
                    : 'rechazó el pago #'.$payment->folio.' del hito #'.$milestone->id.' de la orden de compra #'.$milestone->purchase_order_id,
            ]);
        }

        return response()->json([
            'success' => true,
            'status' => $validated['status'],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'milestone_id' => 'required|exists:purchase_order_milestones,id',
            'amount' => 'required|numeric|min:0.01',
            'payment_date' => 'required|date',
            'invoice_date' => 'nullable|date',
            'existing_payment_amount' => 'nullable|numeric|min:0.01',
        ]);

        $milestone = PurchaseOrderMilestone::findOrFail($validated['milestone_id']);
        $orderId = $milestone->purchase_order_id;

        try {
            $payment = DB::transaction(function () use ($validated, $milestone) {
                PurchaseOrder::query()->lockForUpdate()->findOrFail($milestone->purchase_order_id)->ensureOpen();
                $milestone = PurchaseOrderMilestone::query()
                    ->with('purchaseOrder')
                    ->lockForUpdate()
                    ->findOrFail($milestone->id);

                $milestone->purchaseOrder->ensureOpen();

                if ($milestone->purchaseOrder->status !== 'autorizada') {
                    throw ValidationException::withMessages([
                        'milestone_id' => 'Solo se pueden registrar pagos en una OC autorizada.',
                    ]);
                }

                $payments = $milestone->payments()
                    ->where('status', '!=', Payment::STATUS_SUSTITUIDO)
                    ->lockForUpdate()
                    ->orderBy('id')
                    ->get();
                $firstPayment = $payments->first();
                $newAmount = round((float) $validated['amount'], 2);

                if ($firstPayment === null) {
                    $this->paymentSequenceValidator->ensureExistingMilestoneFirstPaymentDate(
                        $milestone->purchaseOrder,
                        $milestone->id,
                        $validated['payment_date'],
                    );
                }

                $canSplitInitialPayment = $payments->count() === 1
                    && $firstPayment?->status === 'por_autorizar';

                if ($canSplitInitialPayment) {
                    if (! array_key_exists('existing_payment_amount', $validated) || is_null($validated['existing_payment_amount'])) {
                        throw ValidationException::withMessages([
                            'existing_payment_amount' => 'Indica el importe corregido del pago inicial para dividir el hito.',
                        ]);
                    }

                    $existingAmount = round((float) $validated['existing_payment_amount'], 2);
                    $milestone->ensurePaymentTotalWithinAmount($existingAmount + $newAmount);

                    $firstPayment->update(['amount' => $existingAmount]);
                } else {
                    $milestone->ensurePaymentTotalWithinAmount($milestone->committedPaymentsAmount() + $newAmount);
                }

                return Payment::create([
                    'milestone_id' => $milestone->id,
                    'folio' => $this->paymentFolioGenerator->generate(),
                    'amount' => $newAmount,
                    'payment_date' => $validated['payment_date'],
                    'invoice_date' => $validated['invoice_date'] ?? null,
                    'status' => 'por_autorizar',
                    'reference_number' => null,
                    'origin' => $firstPayment === null ? Payment::ORIGIN_INITIAL : Payment::ORIGIN_REST,
                    'source_payment_id' => $firstPayment?->id,
                ]);
            });
        } catch (ValidationException $exception) {
            throw $exception;
        }

        $this->notification->send([
            'type' => 'Payment',
            'action_by' => Auth::id(),
            'model_action' => 'create',
            'model_id' => $payment->id,
            'data' => 'registró el pago #'.$payment->folio.' en el hito #'.$payment->milestone_id.' de la orden de compra #'.$orderId,
        ]);

        return redirect()->route('purchase_orders.show', $orderId)
            ->with('success', 'Pago registrado para autorización.');
    }

    public function show(Payment $payment)
    {
        return redirect()->route('purchase_orders.show', $payment->milestone->purchase_order_id);
    }

    public function edit(Payment $payment)
    {
        return redirect()->route('purchase_orders.show', $payment->milestone->purchase_order_id);
    }

    public function requestReactivation(Request $request, Payment $payment): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => 'required|string|min:10|max:1000',
        ]);

        $result = DB::transaction(function () use ($payment) {
            $milestoneId = $payment->milestone_id;
            $purchaseOrder = PurchaseOrder::query()
                ->lockForUpdate()
                ->findOrFail($payment->milestone->purchase_order_id);
            $milestone = PurchaseOrderMilestone::query()->lockForUpdate()->findOrFail($milestoneId);
            $lockedPayment = Payment::query()->lockForUpdate()->findOrFail($payment->id);

            $purchaseOrder->ensureOpen();

            if ($lockedPayment->status !== 'rechazado') {
                return ['error' => 'Solo se puede solicitar la reactivación de pagos rechazados.'];
            }

            if ($purchaseOrder->status !== 'autorizada') {
                return ['error' => 'La OC debe estar autorizada para solicitar la reactivación de un pago.'];
            }

            $milestone->ensureReactivationFits($lockedPayment);
            $this->paymentSequenceValidator->ensureStatusSequence(
                $purchaseOrder,
                [$lockedPayment->id => 'por_autorizar'],
            );
            $lockedPayment->update(['status' => 'por_autorizar']);
            $this->milestonePayments->recalculateAfterPendingChange($milestoneId);

            return [
                'payment' => $lockedPayment,
                'milestone' => $milestone,
                'purchase_order' => $purchaseOrder,
            ];
        });

        if (isset($result['error'])) {
            return redirect()->route('purchase_orders.show', $payment->milestone->purchase_order_id)
                ->with('error', $result['error']);
        }

        $this->notification->send([
            'type' => 'Payment',
            'action_by' => Auth::id(),
            'model_action' => 'request_reactivation',
            'model_id' => $result['payment']->id,
            'data' => 'solicitó reactivar el pago #'.$result['payment']->folio
                .' del hito #'.$result['milestone']->id
                .' de la orden de compra #'.$result['purchase_order']->folio
                .'. Motivo: '.$validated['reason'],
        ]);

        return redirect()->route('purchase_orders.show', $result['purchase_order'])
            ->with('success', 'Solicitud enviada. El pago quedó pendiente de autorización nuevamente.');
    }

    /** Regresa un PAY autorizado a «Por autorizar» mientras no tenga SPEI asociado (Dirección y admin). */
    public function revertAuthorization(Payment $payment): RedirectResponse
    {
        $result = DB::transaction(function () use ($payment) {
            $purchaseOrder = PurchaseOrder::query()
                ->lockForUpdate()
                ->findOrFail($payment->milestone->purchase_order_id);
            $milestone = PurchaseOrderMilestone::query()->lockForUpdate()->findOrFail($payment->milestone_id);
            $lockedPayment = Payment::query()->lockForUpdate()->findOrFail($payment->id);

            $purchaseOrder->ensureOpen();

            if ($lockedPayment->status !== 'autorizado') {
                return ['error' => 'Solo se puede revertir la autorización de pagos en estatus «Autorizado».'];
            }

            if ($lockedPayment->spei_receipt_path) {
                return ['error' => 'Este PAY ya tiene un comprobante SPEI asociado y no se puede revertir su autorización.'];
            }

            $this->milestonePayments->ensureNotGenerated($lockedPayment);
            $this->paymentSequenceValidator->ensureStatusSequence(
                $purchaseOrder,
                [$lockedPayment->id => 'por_autorizar'],
            );

            $lockedPayment->fill($this->originalAmountAttributes($lockedPayment));
            $lockedPayment->status = 'por_autorizar';
            $lockedPayment->checklist_verified_at = null;
            $lockedPayment->save();
            $this->milestonePayments->recalculateAfterPendingChange($milestone->id);

            return [
                'payment' => $lockedPayment,
                'milestone' => $milestone,
                'purchase_order' => $purchaseOrder,
            ];
        });

        if (isset($result['error'])) {
            return redirect()->route('purchase_orders.show', $payment->milestone->purchase_order_id)
                ->with('error', $result['error']);
        }

        $this->notification->send([
            'type' => 'Payment',
            'action_by' => Auth::id(),
            'model_action' => 'update',
            'model_id' => $result['payment']->id,
            'data' => 'revirtió la autorización del pago #'.$result['payment']->folio
                .' del hito #'.$result['milestone']->id
                .' de la orden de compra #'.$result['purchase_order']->folio
                .'; regresó a «por_autorizar»',
        ]);

        return redirect()->route('purchase_orders.show', $result['purchase_order'])
            ->with('success', 'Autorización revertida. El pago regresó a «Por autorizar».');
    }

    /** Modifica el monto de un PAY por autorizar o autorizado, sin SPEI (Dirección y admin). */
    public function modifyAmount(Request $request, Payment $payment): RedirectResponse
    {
        $validated = $request->validate([
            'amount' => 'required|numeric|min:0.01|decimal:0,2',
        ]);

        $result = $this->milestonePayments->modifyAmount($payment, (float) $validated['amount']);

        return $this->withMovements(
            redirect()->route('purchase_orders.show', $payment->milestone->purchase_order_id)
                ->with('success', 'Monto del pago actualizado.'),
            $result['movements'],
        );
    }

    /** Elimina un PAY por autorizar o autorizado, sin SPEI (Dirección y admin). */
    public function destroyUnpaid(Request $request, Payment $payment): RedirectResponse
    {
        if (! in_array($payment->status, ['por_autorizar', 'autorizado'], true) || $payment->spei_receipt_path) {
            return redirect()->route('purchase_orders.show', $payment->milestone->purchase_order_id)
                ->with('error', 'Solo se pueden eliminar PAY por autorizar o autorizados que no tengan comprobante SPEI.');
        }

        return $this->destroy($request, $payment);
    }

    public function update(Request $request, Payment $payment): RedirectResponse
    {
        return DB::transaction(function () use ($request, $payment) {
            PurchaseOrder::query()->lockForUpdate()->findOrFail($payment->milestone->purchase_order_id);
            PurchaseOrderMilestone::query()->lockForUpdate()->findOrFail($payment->milestone_id);

            return $this->updateLockedPayment($request, Payment::query()->lockForUpdate()->findOrFail($payment->id));
        });
    }

    private function updateLockedPayment(Request $request, Payment $payment): RedirectResponse
    {
        $validated = $request->validate([
            'status' => 'nullable|in:por_autorizar,autorizado,pagado,rechazado,pospuesto',
            'spei_receipt_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png,webp|max:10240',
            'authorized_amount' => 'nullable|numeric|min:0.01|decimal:0,2',
            'paid_amount' => 'nullable|numeric|min:0.01|decimal:0,2',
            'confirm_correction' => 'nullable|boolean',
            'return_to' => 'nullable|in:purchase_order,payable',
            'origin' => 'nullable|in:purchase_order_detail',
        ]);

        $milestone = $payment->milestone()->firstOrFail();
        $orderId = $milestone->purchase_order_id;
        $milestone->purchaseOrder->ensureOpen();
        $returnTo = $validated['return_to'] ?? 'purchase_order';
        // Autorizar, posponer, rechazar y reactivar es de quien autoriza pagos.
        $isAdmin = Auth::user()->can('payment_authorizations.authorize');

        $hasStatusChange = array_key_exists('status', $validated) && ! is_null($validated['status']);
        $hasSpeiFile = $request->hasFile('spei_receipt_file');

        if ($payment->status === Payment::STATUS_SUSTITUIDO) {
            return $this->paymentUpdateRedirect($returnTo, $orderId)
                ->with('error', 'Este PAY fue sustituido y ya no se puede autorizar ni pagar.');
        }

        if ($payment->status === 'pagado') {
            return $this->correctPaidPayment($request, $payment, $validated, $isAdmin || $request->user()->hasRole('Pagos'), $returnTo);
        }

        if (! $hasStatusChange && ! $hasSpeiFile) {
            return $this->paymentUpdateRedirect($returnTo, $orderId)
                ->with('error', 'No se enviaron cambios para actualizar el pago.');
        }

        if ($hasStatusChange && $validated['status'] === 'pagado' && ! $hasSpeiFile) {
            return $this->paymentUpdateRedirect($returnTo, $orderId)
                ->with('error', 'Para marcar el pago como pagado es obligatorio adjuntar el comprobante SPEI.');
        }

        if ($hasSpeiFile && $hasStatusChange && $validated['status'] !== 'pagado') {
            return $this->paymentUpdateRedirect($returnTo, $orderId)
                ->with('error', 'El comprobante SPEI solo se puede adjuntar para marcar el pago como pagado.');
        }

        if ($hasSpeiFile && $payment->status !== 'autorizado') {
            return $this->paymentUpdateRedirect($returnTo, $orderId)
                ->with('error', 'Solo se puede subir el comprobante SPEI cuando el pago está autorizado.');
        }

        // Excepción de emergencia: admin puede autorizar desde el listado de hitos de la OC sin cumplir el checklist.
        $skipChecklist = $isAdmin && ($validated['origin'] ?? null) === 'purchase_order_detail';

        if ($hasSpeiFile) {
            return $this->registerPaidWithSpei($request, $payment, $validated, $skipChecklist, $returnTo);
        }

        $previousStatus = $payment->status;
        $newStatus = $validated['status'];

        // Reglas de transición de estatus (no se puede ir "hacia atrás")
        $allowed = match ($previousStatus) {
            'por_autorizar' => $isAdmin ? ['autorizado', 'rechazado', 'pospuesto'] : [],
            'pospuesto' => $isAdmin ? ['por_autorizar', 'autorizado', 'rechazado'] : [],
            'autorizado' => $isAdmin ? ['por_autorizar'] : [],
            'rechazado' => $isAdmin ? ['por_autorizar'] : [],       // solo admin puede reactivar
            default => [],
        };

        if (! in_array($newStatus, $allowed)) {
            return $this->paymentUpdateRedirect($returnTo, $orderId)
                ->with('error', 'Transición de estatus no permitida.');
        }

        if ($newStatus === 'autorizado') {
            $result = $this->milestonePayments->authorizeWithAmount(
                $payment,
                (float) ($validated['authorized_amount'] ?? $payment->amount),
                $skipChecklist,
            );

            return $this->withMovements(
                $this->paymentUpdateRedirect($returnTo, $orderId)->with('success', 'Pago autorizado.'),
                count($result['movements']) > 1 ? $result['movements'] : [],
            );
        }

        if ($previousStatus === 'autorizado') {
            if ($payment->spei_receipt_path) {
                return $this->paymentUpdateRedirect($returnTo, $orderId)
                    ->with('error', 'Este PAY ya tiene un comprobante SPEI asociado y no se puede revertir su autorización.');
            }
            $this->milestonePayments->ensureNotGenerated($payment);
        }
        if ($previousStatus === 'rechazado') {
            $milestone->ensureReactivationFits($payment);
        }
        $this->paymentSequenceValidator->ensureStatusSequence(
            $milestone->purchaseOrder,
            [$payment->id => $newStatus],
        );

        $payment->fill($this->originalAmountAttributes($payment));
        $payment->status = $newStatus;
        $payment->checklist_verified_at = null;
        $payment->save();
        $this->milestonePayments->recalculateAfterPendingChange($payment->milestone_id);

        if ($newStatus !== 'pospuesto') {
            $this->notification->send([
                'type' => 'Payment',
                'action_by' => Auth::id(),
                'model_action' => 'update',
                'model_id' => $payment->id,
                'data' => 'actualizó el estatus del pago #'.$payment->folio.' a «'.$newStatus.'» en el hito #'.$milestone->id.' de la orden de compra #'.$orderId,
            ]);
        }

        return $this->paymentUpdateRedirect($returnTo, $orderId)
            ->with('success', 'Estatus del pago actualizado.');
    }

    /** Registra pagado un PAY autorizado: sube el comprobante SPEI y aplica el importe con la caja del hito. */
    private function registerPaidWithSpei(Request $request, Payment $payment, array $validated, bool $skipChecklist, string $returnTo): RedirectResponse
    {
        $orderId = $payment->milestone->purchase_order_id;

        if (! array_key_exists('paid_amount', $validated) || $validated['paid_amount'] === null) {
            throw ValidationException::withMessages(['paid_amount' => 'Indica el importe del SPEI.']);
        }

        $receipt = $this->storeSpeiReceipt($request->file('spei_receipt_file'), $payment);

        if ($receipt === null) {
            return $this->paymentUpdateRedirect($returnTo, $orderId)
                ->with('error', 'No se pudo guardar el comprobante SPEI en S3. Intenta nuevamente.');
        }

        try {
            $result = $this->milestonePayments->registerPaid($payment, (float) $validated['paid_amount'], $receipt, $skipChecklist);
        } catch (\Throwable $exception) {
            Storage::disk('s3')->delete($receipt['path']);

            throw $exception;
        }

        return $this->withMovements(
            $this->paymentUpdateRedirect($returnTo, $orderId)
                ->with('success', 'Comprobante SPEI registrado y pago marcado como pagado.'),
            count($result['movements']) > 1 ? $result['movements'] : [],
        );
    }

    private function correctPaidPayment(Request $request, Payment $payment, array $validated, bool $canCorrect, string $returnTo): RedirectResponse
    {
        abort_unless($canCorrect, 403, self::PAID_LOCKED_MESSAGE);

        $orderId = $payment->milestone->purchase_order_id;
        $confirmed = (bool) ($validated['confirm_correction'] ?? false);
        $newStatus = $validated['status'] ?? null;
        $hasSpeiFile = $request->hasFile('spei_receipt_file');

        if ($newStatus !== null && ! in_array($newStatus, ['pagado', 'autorizado'], true)) {
            return $this->paymentUpdateRedirect($returnTo, $orderId)
                ->with('error', 'Transición de estatus no permitida.');
        }

        if ($newStatus === 'autorizado') {
            $previousPath = $payment->spei_receipt_path;
            $result = $this->milestonePayments->revertPaidToAuthorized($payment, $confirmed);
            $this->deleteSpeiReceiptIfUnused($previousPath);

            return $this->paymentUpdateRedirect($returnTo, $orderId)
                ->with('success', 'Pago regresado a autorizado.')
                ->with('info', implode(' ', $result['movements']));
        }

        $newPaid = $validated['paid_amount'] ?? null;
        $amountChanged = $newPaid !== null && abs((float) $newPaid - $payment->paid_amount_value) > 0.004;

        if (! $amountChanged && ! $hasSpeiFile) {
            return $this->paymentUpdateRedirect($returnTo, $orderId)
                ->with('error', 'No se enviaron cambios para actualizar el pago.');
        }

        $movements = [];
        if ($amountChanged) {
            $movements = $this->milestonePayments->correctPaidAmount($payment, (float) $newPaid, $confirmed)['movements'];
        }

        if ($hasSpeiFile) {
            $payment->refresh();
            $receipt = $this->storeSpeiReceipt($request->file('spei_receipt_file'), $payment);

            if ($receipt === null) {
                return $this->paymentUpdateRedirect($returnTo, $orderId)
                    ->with('error', 'No se pudo guardar el comprobante SPEI en S3. Intenta nuevamente.');
            }

            $previousPath = $payment->spei_receipt_path;
            $payment->update(['spei_receipt_path' => $receipt['path'], 'spei_receipt_name' => $receipt['name']]);
            if ($previousPath !== $receipt['path']) {
                $this->deleteSpeiReceiptIfUnused($previousPath, $payment->id);
            }

            $this->notification->send([
                'type' => 'Payment',
                'action_by' => Auth::id(),
                'model_action' => 'update',
                'model_id' => $payment->id,
                'data' => 'reemplazó el comprobante SPEI del pago #'.$payment->folio.' en el hito #'.$payment->milestone_id.' de la orden de compra #'.$orderId,
            ]);
        }

        return $this->withMovements(
            $this->paymentUpdateRedirect($returnTo, $orderId)
                ->with('success', $amountChanged ? 'Pago corregido.' : 'Comprobante SPEI reemplazado.'),
            $movements,
        );
    }

    /** Agrega el aviso `info` con lo que hizo el sistema solo cuando hubo movimientos. */
    private function withMovements(RedirectResponse $response, array $movements): RedirectResponse
    {
        return $movements === [] ? $response : $response->with('info', implode(' ', $movements));
    }

    /** @return array{path: string, name: string}|null */
    private function storeSpeiReceipt(\Illuminate\Http\UploadedFile $file, Payment $payment): ?array
    {
        $safeFolio = Str::upper(preg_replace('/[^A-Za-z0-9\-_]/', '-', (string) $payment->folio));
        $fileName = 'SPEI-'.$safeFolio.'-'.time().'.'.strtolower($file->getClientOriginalExtension());
        $storedPath = Storage::disk('s3')->putFileAs('payments/spei/'.$payment->milestone_id, $file, $fileName);

        return $storedPath ? ['path' => $storedPath, 'name' => $fileName] : null;
    }

    private function deleteSpeiReceiptIfUnused(?string $path, ?int $exceptPaymentId = null): void
    {
        if (! $path) {
            return;
        }

        $isShared = Payment::query()
            ->where('spei_receipt_path', $path)
            ->when($exceptPaymentId, fn ($query) => $query->whereKeyNot($exceptPaymentId))
            ->exists();

        if (! $isShared && Storage::disk('s3')->exists($path)) {
            Storage::disk('s3')->delete($path);
        }
    }

    /** Un PAY pagado o sustituido no se mueve desde las rutas de pagos pendientes. */
    private function ensureEditablePayment(Payment $payment): void
    {
        if ($payment->status === Payment::STATUS_SUSTITUIDO) {
            throw ValidationException::withMessages(['status' => 'Este PAY fue sustituido y ya no se puede autorizar ni pagar.']);
        }

        if ($payment->status === 'pagado') {
            throw ValidationException::withMessages(['status' => self::PAID_LOCKED_MESSAGE]);
        }
    }

    /** Al dejar de estar autorizado, el PAY recupera el monto que tenía antes de autorizarlo parcialmente. */
    private function originalAmountAttributes(Payment $payment): array
    {
        return $payment->original_amount === null
            ? []
            : ['amount' => $payment->original_amount, 'original_amount' => null];
    }

    private function paymentUpdateRedirect(string $returnTo, int $orderId): RedirectResponse
    {
        return $returnTo === 'payable'
            ? redirect()->route('payments.payable')
            : redirect()->route('purchase_orders.show', $orderId);
    }

    public function markMultiplePaidWithSpei(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'payment_ids' => 'required|array|min:1|max:500',
            'payment_ids.*' => 'integer|distinct|exists:payments,id',
            'spei_receipt_file' => 'required|file|mimes:pdf,jpg,jpeg,png,webp|max:10240',
        ]);

        $paymentIds = collect($validated['payment_ids'])
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $payments = Payment::query()
            ->whereIn('id', $paymentIds)
            ->where('status', 'autorizado')
            ->orderBy('id')
            ->get();

        if ($payments->count() !== $paymentIds->count()) {
            throw ValidationException::withMessages([
                'payment_ids' => 'Todos los pagos seleccionados deben seguir en estatus autorizado.',
            ]);
        }

        $file = $request->file('spei_receipt_file');
        $safeFolio = Str::upper(preg_replace('/[^A-Za-z0-9\-_]/', '-', (string) $payments->first()->folio));
        $fileName = 'SPEI-MULTIPLE-'.$safeFolio.'-'.time().'.'.strtolower($file->getClientOriginalExtension());
        $storedPath = Storage::disk('s3')->putFileAs('payments/spei/multiple', $file, $fileName);

        if (! $storedPath) {
            return redirect()->route('payments.payable')
                ->with('error', 'No se pudo guardar el comprobante SPEI en S3. Intenta nuevamente.');
        }

        try {
            $updatedPayments = DB::transaction(function () use ($paymentIds, $storedPath, $fileName) {
                PurchaseOrder::query()
                    ->whereHas('milestones.payments', fn ($query) => $query->whereIn('payments.id', $paymentIds))
                    ->orderBy('id')->lockForUpdate()->get();
                $payments = Payment::query()
                    ->whereIn('id', $paymentIds)
                    ->lockForUpdate()
                    ->orderBy('id')
                    ->get();

                if ($payments->count() !== $paymentIds->count() || $payments->contains(fn (Payment $payment) => $payment->status !== 'autorizado')) {
                    throw ValidationException::withMessages([
                        'payment_ids' => 'Todos los pagos seleccionados deben seguir en estatus autorizado.',
                    ]);
                }

                $milestones = PurchaseOrderMilestone::query()
                    ->whereIn('id', $payments->pluck('milestone_id')->unique())
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');
                $purchaseOrders = PurchaseOrder::query()
                    ->whereIn('id', $milestones->pluck('purchase_order_id')->unique())
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');
                $statusUpdatesByPurchaseOrder = $payments
                    ->groupBy(fn (Payment $payment) => $milestones->get($payment->milestone_id)->purchase_order_id)
                    ->map(fn ($orderPayments) => $orderPayments->mapWithKeys(fn (Payment $payment) => [$payment->id => 'pagado'])->all());

                foreach ($statusUpdatesByPurchaseOrder as $purchaseOrderId => $statusUpdates) {
                    $this->paymentSequenceValidator->ensurePaymentOrder(
                        $purchaseOrders->get($purchaseOrderId),
                        array_keys($statusUpdates),
                        'payment_ids',
                    );
                    $this->paymentSequenceValidator->ensureStatusSequence(
                        $purchaseOrders->get($purchaseOrderId),
                        $statusUpdates,
                    );
                }

                // Los PAY de abono validan su checklist al registrarse pagados.
                $this->milestoneChecklist->ensureComplete($payments->where('origin', Payment::ORIGIN_CREDIT), 'payment_ids');

                // El SPEI múltiple registra cada pago por lo autorizado.
                foreach ($payments as $payment) {
                    $payment->update([
                        'status' => 'pagado',
                        'paid_amount' => $payment->amount,
                        'applied_amount' => $payment->amount,
                        'spei_receipt_path' => $storedPath,
                        'spei_receipt_name' => $fileName,
                    ]);
                }

                $payments->groupBy('milestone_id')->each(function ($milestonePayments, $milestoneId) use ($milestones) {
                    $milestones->get($milestoneId)->increment('covered_amount', $milestonePayments->sum('amount'));
                });

                return $payments->load('milestone');
            });
        } catch (\Throwable $exception) {
            Storage::disk('s3')->delete($storedPath);

            throw $exception;
        }

        foreach ($updatedPayments as $payment) {
            $milestone = $payment->milestone;
            $this->notification->send([
                'type' => 'Payment',
                'action_by' => Auth::id(),
                'model_action' => 'update',
                'model_id' => $payment->id,
                'data' => 'registró el comprobante SPEI y marcó como pagado el pago #'.$payment->folio.' en el hito #'.$milestone->id.' de la orden de compra #'.$milestone->purchase_order_id,
            ]);
        }

        $this->persistPayableSelectionState($request, [
            'selected_ids' => [],
            'selected_count' => 0,
        ]);

        return redirect()->route('payments.payable')
            ->with('success', 'Comprobante SPEI asociado y '.$updatedPayments->count().' pago(s) marcado(s) como pagado(s).');
    }

    public function authorizeMultiple(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'payment_ids' => 'required|array|min:1|max:500',
            'payment_ids.*' => 'integer|distinct|exists:payments,id',
        ]);

        $paymentIds = collect($validated['payment_ids'])
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $authorizedPayments = DB::transaction(function () use ($paymentIds) {
            PurchaseOrder::query()
                ->whereHas('milestones.payments', fn ($query) => $query->whereIn('payments.id', $paymentIds))
                ->orderBy('id')->lockForUpdate()->get();
            $payments = Payment::query()
                ->whereIn('id', $paymentIds)
                ->lockForUpdate()
                ->orderBy('id')
                ->get();

            $milestones = PurchaseOrderMilestone::query()
                ->whereIn('id', $payments->pluck('milestone_id')->unique())
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $purchaseOrders = PurchaseOrder::query()
                ->whereIn('id', $milestones->pluck('purchase_order_id')->unique())
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $hasInvalidPayment = $payments->count() !== $paymentIds->count()
                || $payments->contains(function (Payment $payment) use ($milestones, $purchaseOrders) {
                    $milestone = $milestones->get($payment->milestone_id);
                    $purchaseOrder = $milestone ? $purchaseOrders->get($milestone->purchase_order_id) : null;

                    return ! in_array($payment->status, ['por_autorizar', 'pospuesto'], true)
                        || ! $purchaseOrder
                        || $purchaseOrder->status !== 'autorizada';
                });

            if ($hasInvalidPayment) {
                throw ValidationException::withMessages([
                    'payment_ids' => 'Todos los pagos seleccionados deben seguir pendientes y pertenecer a una OC autorizada.',
                ]);
            }

            $statusUpdatesByPurchaseOrder = $payments
                ->groupBy(fn (Payment $payment) => $milestones->get($payment->milestone_id)->purchase_order_id)
                ->map(fn ($orderPayments) => $orderPayments->mapWithKeys(fn (Payment $payment) => [$payment->id => 'autorizado'])->all());

            foreach ($statusUpdatesByPurchaseOrder as $purchaseOrderId => $statusUpdates) {
                $this->paymentSequenceValidator->ensureAuthorizationOrder(
                    $purchaseOrders->get($purchaseOrderId),
                    array_keys($statusUpdates),
                    'payment_ids',
                );
                $this->paymentSequenceValidator->ensureStatusSequence(
                    $purchaseOrders->get($purchaseOrderId),
                    $statusUpdates,
                );
            }

            $this->milestoneChecklist->ensureComplete($payments);

            foreach ($payments as $payment) {
                $payment->update(['status' => 'autorizado', 'checklist_verified_at' => now()]);
            }

            return $payments->map(function (Payment $payment) use ($milestones) {
                return [
                    'id' => $payment->id,
                    'folio' => $payment->folio,
                    'milestone_id' => $payment->milestone_id,
                    'purchase_order_id' => $milestones->get($payment->milestone_id)->purchase_order_id,
                ];
            });
        });

        foreach ($authorizedPayments as $payment) {
            $this->notification->send([
                'type' => 'Payment',
                'action_by' => Auth::id(),
                'model_action' => 'update',
                'model_id' => $payment['id'],
                'data' => 'autorizó el pago #'.$payment['folio'].' del hito #'.$payment['milestone_id'].' de la orden de compra #'.$payment['purchase_order_id'],
            ]);
        }

        $this->persistAuthorizationSelectionState($request, [
            'selected_ids' => [],
            'selected_count' => 0,
        ]);

        return redirect()->route('payments.index')
            ->with('success', $authorizedPayments->count().' pago(s) autorizado(s).');
    }

    public function destroy(Request $request, Payment $payment): RedirectResponse
    {
        $orderId = $payment->milestone->purchase_order_id;
        $isAdmin = Auth::user()->can('payment_authorizations.authorize');

        abort_if($payment->status === 'pagado' && ! $isAdmin, 403, self::PAID_LOCKED_MESSAGE);

        $request->validate(['confirm_correction' => 'nullable|boolean']);

        $receiptPath = $payment->spei_receipt_path;
        $folio = $payment->folio;
        $milestoneId = $payment->milestone_id;

        DB::transaction(function () use ($request, $payment, $orderId, $isAdmin) {
            $order = PurchaseOrder::query()->lockForUpdate()->findOrFail($orderId);
            $order->ensureOpen();
            PurchaseOrderMilestone::query()->where('purchase_order_id', $orderId)->orderBy('id')->lockForUpdate()->get(['id']);
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($payment->status === 'pagado') {
                abort_unless($isAdmin, 403, self::PAID_LOCKED_MESSAGE);
                $this->milestonePayments->deletePaid($payment, (bool) $request->boolean('confirm_correction'));

                return;
            }

            if ($payment->status === 'autorizado') {
                $this->milestonePayments->ensureNotGenerated($payment);
            }

            $payment->delete();
            $this->milestonePayments->recalculateAfterPendingChange($payment->milestone_id);
        });

        $this->deleteSpeiReceiptIfUnused($receiptPath, $payment->id);

        // Notificación
        $this->notification->send([
            'type' => 'Payment',
            'action_by' => Auth::id(),
            'model_action' => 'destroy',
            'model_id' => $payment->id,
            'data' => 'eliminó el pago #'.$folio.' en el hito #'.$milestoneId.' de la orden de compra #'.$orderId,
        ]);

        return redirect()->route('purchase_orders.show', $orderId)
            ->with('success', 'Pago eliminado.');
    }

    /**
     * Vista previa de lo que hará el sistema al autorizar o pagar con un monto. No guarda nada.
     */
    public function preview(Request $request, Payment $payment): JsonResponse
    {
        $validated = $request->validate([
            'accion' => 'required|in:autorizar,pagar',
            'monto' => 'required|numeric|min:0.01|decimal:0,2',
            'correccion' => 'nullable|in:importe,autorizado,eliminar',
            'origin' => 'nullable|in:purchase_order_detail',
        ]);

        $isAdmin = Auth::user()->can('payment_authorizations.authorize');
        abort_if($validated['accion'] === 'autorizar' && ! $isAdmin, 403);
        if ($payment->status === 'pagado') {
            $canCorrect = $isAdmin || $request->user()->hasRole('Pagos');
            abort_unless($canCorrect, 403, self::PAID_LOCKED_MESSAGE);
            abort_if(($validated['correccion'] ?? null) === 'eliminar' && ! $isAdmin, 403, self::PAID_LOCKED_MESSAGE);
        }

        $amount = (float) $validated['monto'];
        $skipChecklist = $isAdmin && ($validated['origin'] ?? null) === 'purchase_order_detail';

        try {
            $result = match (true) {
                $validated['accion'] === 'autorizar' => $this->milestonePayments->authorizeWithAmount($payment, $amount, $skipChecklist, true),
                $payment->status === 'pagado' => match ($validated['correccion'] ?? 'importe') {
                    'autorizado' => $this->milestonePayments->revertPaidToAuthorized($payment, true, true),
                    'eliminar' => $this->milestonePayments->deletePaid($payment, true, true),
                    default => $this->milestonePayments->correctPaidAmount($payment, $amount, true, true),
                },
                default => $this->milestonePayments->registerPaid($payment, $amount, null, $skipChecklist, true),
            };
        } catch (ValidationException $exception) {
            return response()->json([
                'ok' => false,
                'error' => collect($exception->errors())->flatten()->first(),
            ]);
        }

        return response()->json(['ok' => true] + $result);
    }

    private function selectedCurrency(Request $request): string
    {
        $currency = strtoupper(trim((string) $request->input('currency', '')));

        return in_array($currency, self::SUPPORTED_CURRENCIES, true) ? $currency : '';
    }

    private function selectedPaymentCondition(Request $request): string
    {
        $paymentCondition = trim((string) $request->input('payment_condition', ''));

        return in_array($paymentCondition, ['credito', 'contado'], true) ? $paymentCondition : '';
    }

    private function getAuthorizationSelectionState(Request $request): array
    {
        $selectionState = $this->sanitizeAuthorizationSelection(
            $request->session()->get(self::AUTHORIZATION_SELECTION_SESSION_KEY.'.selected_ids', [])
        );

        $this->persistAuthorizationSelectionState($request, $selectionState);

        return $selectionState;
    }

    private function sanitizeAuthorizationSelection(array $ids): array
    {
        $normalizedIds = collect($ids)
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        if ($normalizedIds->isEmpty()) {
            return ['selected_ids' => [], 'selected_count' => 0];
        }

        $candidatePayments = Payment::query()
            ->join('purchase_order_milestones', 'payments.milestone_id', '=', 'purchase_order_milestones.id')
            ->join('purchase_orders', 'purchase_order_milestones.purchase_order_id', '=', 'purchase_orders.id')
            ->whereIn('payments.id', $normalizedIds)
            ->whereIn('payments.status', ['por_autorizar', 'pospuesto'])
            ->where('purchase_orders.status', 'autorizada')
            ->select('payments.id', 'payments.milestone_id')
            ->get();

        $checklists = $this->milestoneChecklist->forMilestones(
            PurchaseOrderMilestone::query()->whereIn('id', $candidatePayments->pluck('milestone_id')->unique())->get()
        );

        $allowedPaymentIds = $candidatePayments
            ->filter(fn ($payment) => $checklists[$payment->milestone_id]['complete'] ?? false)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->flip();

        $selectedIds = $normalizedIds
            ->filter(fn ($id) => $allowedPaymentIds->has($id))
            ->values()
            ->all();

        return [
            'selected_ids' => $selectedIds,
            'selected_count' => count($selectedIds),
        ];
    }

    private function persistAuthorizationSelectionState(Request $request, array $selectionState): void
    {
        if (empty($selectionState['selected_ids'])) {
            $request->session()->forget(self::AUTHORIZATION_SELECTION_SESSION_KEY);

            return;
        }

        $request->session()->put(self::AUTHORIZATION_SELECTION_SESSION_KEY, [
            'selected_ids' => array_values(array_map('intval', $selectionState['selected_ids'])),
            'updated_at' => now()->toIso8601String(),
        ]);
    }

    private function getPayableSelectionState(Request $request): array
    {
        $selectionState = $this->sanitizePayableSelection(
            $request->session()->get(self::PAYABLE_SELECTION_SESSION_KEY.'.selected_ids', [])
        );

        $this->persistPayableSelectionState($request, $selectionState);

        return $selectionState;
    }

    private function sanitizePayableSelection(array $ids): array
    {
        $normalizedIds = collect($ids)
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        if ($normalizedIds->isEmpty()) {
            return [
                'selected_ids' => [],
                'selected_count' => 0,
            ];
        }

        $allowedPayments = Payment::query()
            ->whereIn('id', $normalizedIds)
            ->where('status', 'autorizado')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->flip();

        $selectedIds = $normalizedIds
            ->filter(fn ($id) => $allowedPayments->has($id))
            ->values()
            ->all();

        return [
            'selected_ids' => $selectedIds,
            'selected_count' => count($selectedIds),
        ];
    }

    private function persistPayableSelectionState(Request $request, array $selectionState): void
    {
        if (empty($selectionState['selected_ids'])) {
            $request->session()->forget(self::PAYABLE_SELECTION_SESSION_KEY);

            return;
        }

        $request->session()->put(self::PAYABLE_SELECTION_SESSION_KEY, [
            'selected_ids' => array_values(array_map('intval', $selectionState['selected_ids'])),
            'updated_at' => now()->toIso8601String(),
        ]);
    }

    /**
     * Descargar o visualizar comprobante SPEI asociado al pago.
     */
    public function downloadSpeiReceipt(Request $request, Payment $payment)
    {
        abort_unless($payment->isVisibleTo($request->user(), 'payments_paid'), 403);

        $disk = Storage::disk('s3');

        if (! $payment->spei_receipt_path || ! $disk->exists($payment->spei_receipt_path)) {
            abort(404, 'Comprobante SPEI no encontrado.');
        }

        $downloadName = $payment->spei_receipt_name ?: basename($payment->spei_receipt_path);
        $downloadName = str_replace('"', '', $downloadName);
        $disposition = $request->query('disposition') === 'inline' ? 'inline' : 'attachment';

        $url = method_exists($disk, 'temporaryUrl')
            ? $disk->temporaryUrl(
                $payment->spei_receipt_path,
                now()->addMinutes(10),
                ['ResponseContentDisposition' => $disposition.'; filename="'.$downloadName.'"']
            )
            : $disk->url($payment->spei_receipt_path);

        return redirect()->away($url);
    }

    /**
     * Genera y descarga el PDF de contrarecibo de un pago (solo hitos crédito).
     */
    public function contrarecibo(Payment $payment)
    {
        abort_unless($payment->isVisibleTo(Auth::user(), 'payments_paid'), 403);

        $payment->load([
            'milestone.purchaseOrder.supplier',
            'milestone.purchaseOrder.projectRelation',
        ]);

        $milestone = $payment->milestone;
        $purchaseOrder = $milestone->purchaseOrder;

        $pdf = Pdf::loadView('payments.contrarecibo_pdf', compact('payment', 'milestone', 'purchaseOrder'));
        $pdf->setPaper('letter', 'portrait');

        $fileName = 'contrarecibo-'.$payment->folio.'.pdf';

        return $pdf->download($fileName);
    }

    /**
     * Vista de Alta de Facturas (acceso rápido para perfil payments).
     */
    /**
     * Pagos ya pagados cuyo hito aún no tiene una factura aceptada (regularización documental pendiente).
     */
    public function regularization(Request $request): View
    {
        abort_if($request->user()->hasRole('supplier_portal_access'), 403);

        $search = trim($request->input('search', ''));
        $currency = $this->selectedCurrency($request);
        $buyerId = Auth::user()->purchaseOrderBuyerFilter();

        $query = Payment::query()
            ->visibleTo(Auth::user(), 'payments_paid')
            ->has('milestone.purchaseOrder')
            ->join('purchase_order_milestones', 'payments.milestone_id', '=', 'purchase_order_milestones.id')
            ->join('purchase_orders', 'purchase_order_milestones.purchase_order_id', '=', 'purchase_orders.id')
            ->leftJoin('suppliers', 'purchase_orders.supplier_id', '=', 'suppliers.id')
            ->where('payments.status', 'pagado')
            ->whereNotExists(function ($sub) {
                $sub->select(DB::raw(1))
                    ->from('invoice_milestone')
                    ->join('purchase_order_invoices', 'purchase_order_invoices.id', '=', 'invoice_milestone.purchase_order_invoice_id')
                    ->whereColumn('invoice_milestone.purchase_order_milestone_id', 'payments.milestone_id')
                    ->where('purchase_order_invoices.status', 'aceptada');
            })
            ->when($buyerId !== null, fn ($q) => $q->where('purchase_orders.buyer_id', $buyerId))
            ->when($currency, fn ($q) => $q->where('purchase_orders.currency', $currency))
            ->when($search, function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('payments.folio', 'like', '%'.$search.'%')
                        ->orWhere('purchase_orders.folio', 'like', '%'.$search.'%')
                        ->orWhere('suppliers.rfc_name', 'like', '%'.$search.'%')
                        ->orWhere('suppliers.commercial_name', 'like', '%'.$search.'%');
                });
            });

        $totalsByCurrency = (clone $query)
            ->selectRaw('purchase_orders.currency as currency, COUNT(*) as payments_count, SUM(payments.amount) as total')
            ->groupBy('purchase_orders.currency')
            ->get()
            ->keyBy('currency');

        $payments = $query
            ->with(['milestone.purchaseOrder.supplier'])
            ->select('payments.*')
            ->orderBy('payments.payment_date')
            ->orderBy('payments.id')
            ->paginate(25)
            ->withQueryString();

        return view('payments.regularization', compact('payments', 'search', 'currency', 'totalsByCurrency'));
    }

    public function altaFacturas(Request $request): View
    {
        $search = trim($request->input('search', ''));
        $poType = $request->input('po_type', '');
        $buyerId = Auth::user()->purchaseOrderBuyerFilter();

        $orders = PurchaseOrder::with(['supplier', 'milestones', 'invoices'])
            ->when($buyerId !== null, fn ($query) => $query->ownedBy($buyerId))
            ->when($search, function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->whereHas('supplier', function ($s) use ($search) {
                        $s->where('rfc_name', 'like', '%'.$search.'%')
                            ->orWhere('commercial_name', 'like', '%'.$search.'%');
                    })->orWhere('folio', 'like', '%'.$search.'%');
                });
            })
            ->when(in_array($poType, ['materiales_servicios', 'mantenimiento']), function ($q) use ($poType) {
                $q->where('type', $poType);
            })
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('payments.alta_facturas', compact('orders', 'search', 'poType'));
    }
}
