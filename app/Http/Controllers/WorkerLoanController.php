<?php

namespace App\Http\Controllers;

use App\Models\Payee;
use App\Models\PayrollPeriod;
use App\Models\Worker;
use App\Models\WorkerLoan;
use App\Models\WorkerLoanMovement;
use App\Services\NotificationService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class WorkerLoanController extends Controller
{
    public function __construct(private readonly NotificationService $notification) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'concept' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', Rule::in(['active', 'settled', 'cancelled'])],
        ]);

        $loans = WorkerLoan::query()->withBalance()
            ->with(['worker.latestPayoutMethod.payeeWorker', 'worker.latestPayoutMethod.payee', 'payeeWorker.latestPayoutMethod.payeeWorker', 'payeeWorker.latestPayoutMethod.payee', 'payee']);

        foreach (preg_split('/\s+/', $filters['name'] ?? '', -1, PREG_SPLIT_NO_EMPTY) as $part) {
            $loans->whereHas('worker', fn (Builder $query) => $query->where(
                fn (Builder $query) => $query->where('first_name', 'like', "%{$part}%")->orWhere('last_name', 'like', "%{$part}%")
            ));
        }

        if (filled($filters['concept'] ?? null)) {
            $loans->where('concept', 'like', '%' . $filters['concept'] . '%');
        }

        $status = $filters['status'] ?? null;
        if ($status === 'cancelled') {
            $loans->where('status', 'cancelled');
        } elseif ($status !== null) {
            $applied = WorkerLoanMovement::query()->applied()->whereColumn('worker_loan_id', 'worker_loans.id')
                ->selectRaw('round(coalesce(sum(amount), 0), 2)');
            $loans->where('status', 'active')->where('amount', $status === 'settled' ? '<=' : '>', $applied);
        }

        $loans = $loans->latest('id')->paginate(25)->withQueryString();
        $loan_workers = collect();
        $loan_payees = collect();
        if ($request->user()->can('hr_loans.create')) {
            $loan_workers = Worker::query()->where('status', 'active')->orderBy('last_name')->orderBy('first_name')
                ->get(['id', 'first_name', 'last_name']);
            $loan_payees = Payee::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        }

        return view('human_resources.worker-loans.index', compact('loans', 'filters', 'loan_workers', 'loan_payees'));
    }

    public function create(): RedirectResponse
    {
        return redirect()->route('human_resources.worker-loans.index');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'source' => ['required', Rule::in(['module', 'legacy'])],
            'worker_id' => ['required', 'integer', 'exists:workers,id'],
            'concept' => ['nullable', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:99999999.99'],
            'installment' => ['nullable', 'required_without:periods', 'prohibits:periods', 'numeric', 'decimal:0,2', 'min:0.01'],
            'periods' => ['nullable', 'required_without:installment', 'integer', 'min:1', 'max:4294967295'],
            'payee_type' => ['exclude_if:source,legacy', 'required', Rule::in(['self', 'worker', 'payee'])],
            'payee_worker_id' => ['exclude_unless:payee_type,worker', 'exclude_if:source,legacy', 'required', 'integer', 'different:worker_id', 'exists:workers,id'],
            'payee_id' => ['exclude_unless:payee_type,payee', 'exclude_if:source,legacy', 'required', 'integer', 'exists:payees,id'],
            'first_installment_period_start' => ['exclude_if:source,legacy', 'required', 'date_format:Y-m-d'],
        ]);

        $period = today()->startOfWeek(Carbon::FRIDAY);
        $legacy = $data['source'] === 'legacy';
        $first = $legacy ? $period->copy() : Carbon::parse($data['first_installment_period_start']);

        if (! $legacy && (! $first->isFriday() || $first->lt($period->copy()->addWeek()))) {
            throw ValidationException::withMessages([
                'first_installment_period_start' => 'Los abonos empiezan en un viernes, a partir del periodo siguiente al que se entrega el dinero.',
            ]);
        }

        $amount = (int) round($data['amount'] * 100);
        $installment = isset($data['installment'])
            ? min($amount, (int) round(min($data['amount'], $data['installment']) * 100))
            : min($amount, (int) ceil($amount / ($data['periods'] * 100)) * 100);
        $periods = $data['periods'] ?? intdiv($amount + $installment - 1, $installment);
        if ($periods > 4294967295) {
            throw ValidationException::withMessages(['installment' => 'El abono es demasiado pequeño para el número de periodos admitido.']);
        }

        $loan = DB::transaction(function () use ($request, $data, $legacy, $period, $first, $amount, $installment, $periods): WorkerLoan {
            if (! $legacy && $this->dispersionAuthorized($period->toDateString(), lock: true)) {
                throw ValidationException::withMessages(['amount' => 'La nómina de esta semana ya se autorizó; registra el préstamo la próxima semana.']);
            }

            $worker = Worker::query()->where('status', 'active')->lockForUpdate()->find($data['worker_id']);
            if (! $worker) {
                throw ValidationException::withMessages(['worker_id' => 'Selecciona un trabajador activo.']);
            }

            $payee_type = $data['payee_type'] ?? 'self';
            if ($payee_type === 'worker' && ! Worker::query()->where('status', 'active')->find($data['payee_worker_id'])) {
                throw ValidationException::withMessages(['payee_worker_id' => 'Selecciona otro trabajador activo.']);
            }
            if ($payee_type === 'payee' && ! Payee::query()->where('is_active', true)->lockForUpdate()->find($data['payee_id'])) {
                throw ValidationException::withMessages(['payee_id' => 'Selecciona una cuenta registrada activa.']);
            }

            $loan = $worker->loans()->create([
                'concept' => $data['concept'] ?? 'Préstamo personal', 'amount' => $amount / 100,
                'installment' => $installment / 100, 'periods' => $periods, 'payee_type' => $payee_type,
                'payee_worker_id' => $data['payee_worker_id'] ?? null, 'payee_id' => $data['payee_id'] ?? null,
                'source' => $data['source'], 'granted_period_start' => $legacy ? null : $period->toDateString(),
                'first_installment_period_start' => $first->toDateString(), 'status' => 'active',
                'created_by_user_id' => $request->user()->id,
            ]);
            if (! $legacy) {
                $loan->movements()->create([
                    'type' => 'disbursement', 'period_start' => $period->toDateString(),
                    'amount' => $loan->amount, 'user_id' => $request->user()->id,
                ]);
            }
            $money = fn (int $cents): string => '$'.number_format($cents / 100, 2);
            $this->audit($loan, $request->user()->id, 'create', "registró el préstamo #{$loan->id} de {$worker->fullName()}: "
                ."{$money($amount)} en {$periods} abono(s) de {$money($installment)}, primer abono el "
                .Carbon::parse($first)->format('d/m/Y').($legacy ? ' (préstamo anterior al módulo)' : '').'.');

            return $loan;
        }, 3);

        return redirect()->route('human_resources.worker-loans.show', $loan)->with('success', 'Préstamo registrado.');
    }

    public function show(WorkerLoan $workerLoan): View
    {
        $workerLoan->load(['worker', 'movements.project', 'movements.user']);
        $can_cancel = $workerLoan->status === 'active' && ! $workerLoan->appliedInstallments()->exists()
            && ! $this->dispersionAuthorized($workerLoan->granted_period_start?->toDateString());

        return view('human_resources.worker-loans.show', compact('workerLoan', 'can_cancel'));
    }

    public function update(Request $request, WorkerLoan $workerLoan): RedirectResponse
    {
        $data = $request->validate(['cancel_reason' => ['required', 'string', 'max:500']]);
        $error = DB::transaction(function () use ($request, $workerLoan, $data): ?string {
            $authorized = $this->dispersionAuthorized($workerLoan->granted_period_start?->toDateString(), lock: true);
            $loan = WorkerLoan::query()->lockForUpdate()->findOrFail($workerLoan->id);
            if ($loan->status !== 'active') {
                return 'Solo se puede cancelar un préstamo activo.';
            }
            if ($loan->appliedInstallments()->exists()) {
                return 'Ya tiene abonos aplicados: se liquida con abonos o con un ajuste.';
            }
            if ($authorized) {
                return 'Su dispersión ya se autorizó: se liquida con abonos o con un ajuste.';
            }

            $loan->update([
                'status' => 'cancelled', 'cancel_reason' => $data['cancel_reason'],
                'cancelled_by_user_id' => $request->user()->id, 'cancelled_at' => now(),
            ]);
            $this->audit($loan, $request->user()->id, 'update', "canceló el préstamo #{$loan->id}. Motivo: {$loan->cancel_reason}");

            return null;
        }, 3);

        return redirect()->route('human_resources.worker-loans.show', $workerLoan)
            ->with($error ? 'error' : 'success', $error ?? 'Préstamo cancelado.');
    }

    private function dispersionAuthorized(?string $date, bool $lock = false): bool
    {
        if ($date === null) {
            return false;
        }

        $period = PayrollPeriod::query()->whereDate('start_date', $date)->when($lock, fn (Builder $query) => $query->lockForUpdate())->first();

        return $period && ($period->authorized_at !== null || in_array($period->status, ['authorized', 'paid'], true));
    }

    private function audit(WorkerLoan $loan, int $user_id, string $action, string $data): void
    {
        $this->notification->send([
            'type' => 'WorkerLoan', 'action_by' => $user_id, 'model_action' => $action, 'model_id' => $loan->id, 'data' => $data,
        ]);
    }
}
