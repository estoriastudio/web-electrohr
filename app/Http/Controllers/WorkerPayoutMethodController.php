<?php

namespace App\Http\Controllers;

use App\Models\Payee;
use App\Models\Worker;
use App\Models\WorkerPayoutMethod;
use App\Services\NotificationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class WorkerPayoutMethodController extends Controller
{
    public function __construct(private readonly NotificationService $notification) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'method' => ['nullable', Rule::in(['own', 'worker', 'payee', 'cash', 'undefined'])],
        ]);

        $workers = Worker::query()
            ->where('status', 'active')
            ->with(['latestPayoutMethod.payeeWorker', 'latestPayoutMethod.payee'])
            ->when($filters['search'] ?? null, function (Builder $query, string $search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('nickname', 'like', "%{$search}%");
                });
            })
            ->when(($filters['method'] ?? null) === 'undefined', function (Builder $query): void {
                $query->whereDoesntHave('latestPayoutMethod')
                    ->where(fn (Builder $query) => $query->whereNull('employee_code')->orWhere('employee_code', ''));
            })
            ->when(($filters['method'] ?? null) === 'own', function (Builder $query): void {
                $query->where(function (Builder $query): void {
                    $query->whereHas('latestPayoutMethod', fn (Builder $methodQuery) => $methodQuery->where('method', 'own'))
                        ->orWhere(fn (Builder $fallbackQuery) => $fallbackQuery
                            ->whereDoesntHave('latestPayoutMethod')
                            ->whereNotNull('employee_code')
                            ->where('employee_code', '<>', ''));
                });
            })
            ->when(in_array($filters['method'] ?? null, ['worker', 'payee', 'cash'], true), function (Builder $query) use ($filters): void {
                $query->whereHas('latestPayoutMethod', fn (Builder $methodQuery) => $methodQuery->where('method', $filters['method']));
            })
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->paginate(25)
            ->withQueryString();

        $payees = Payee::query()->orderByDesc('is_active')->orderBy('name')->get();
        $activePayees = $payees->where('is_active', true)->values();
        $workersWithAccounts = Worker::query()
            ->where('status', 'active')
            ->whereNotNull('employee_code')
            ->where('employee_code', '<>', '')
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get(['id', 'first_name', 'last_name', 'nickname', 'employee_code']);

        return view('human_resources.payout-methods.index', compact(
            'workers',
            'activePayees',
            'payees',
            'workersWithAccounts',
            'filters',
        ));
    }

    public function create(): RedirectResponse
    {
        return redirect()->route('human_resources.payout-methods.index');
    }

    public function store(Request $request): RedirectResponse
    {
        if ($request->input('action') === 'register_payee') {
            $data = $request->validate([
                'payee.name' => ['required', 'string', 'max:255'],
                'payee.bank_account' => ['required', 'string', 'max:18'],
                'payee.bank' => ['nullable', 'string', 'max:255'],
                'payee.relation' => ['nullable', 'string', 'max:255'],
            ]);

            DB::transaction(function () use ($data): void {
                $this->createPayee($data['payee']);
            });

            return back()->with('success', 'Cuenta registrada.');
        }

        $data = $request->validate([
            'worker_id' => ['required', 'integer', 'exists:workers,id'],
            'method' => ['required', Rule::in(['own', 'worker', 'payee', 'cash'])],
            'reason' => ['required', 'string', 'max:1000'],
            'payee_worker_id' => ['nullable', 'required_if:method,worker', 'integer', 'different:worker_id', 'exists:workers,id'],
            'payee_source' => [
                'nullable',
                Rule::requiredIf(fn () => $request->input('method') === 'payee'),
                Rule::in(['registered', 'new']),
            ],
            'payee_id' => [
                'nullable',
                Rule::requiredIf(fn () => $request->input('method') === 'payee' && $request->input('payee_source') === 'registered'),
                Rule::exists('payees', 'id')->where(fn ($query) => $query->where('is_active', true)),
            ],
            'payee.name' => [
                'nullable',
                Rule::requiredIf(fn () => $request->input('method') === 'payee' && $request->input('payee_source') === 'new'),
                'string',
                'max:255',
            ],
            'payee.bank_account' => [
                'nullable',
                Rule::requiredIf(fn () => $request->input('method') === 'payee' && $request->input('payee_source') === 'new'),
                'string',
                'max:18',
            ],
            'payee.bank' => ['nullable', 'string', 'max:255'],
            'payee.relation' => ['nullable', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($data): void {
            $worker = Worker::query()->lockForUpdate()->findOrFail($data['worker_id']);
            $method = $data['method'];
            $payeeId = null;
            $payeeWorkerId = null;

            if ($method === 'own' && blank($worker->employee_code)) {
                throw ValidationException::withMessages([
                    'method' => 'No tiene cuenta registrada: elige otra persona o efectivo.',
                ]);
            }

            if ($method === 'worker') {
                $payeeWorker = Worker::query()
                    ->where('status', 'active')
                    ->lockForUpdate()
                    ->find($data['payee_worker_id']);

                if (! $payeeWorker) {
                    throw ValidationException::withMessages([
                        'payee_worker_id' => 'Elige a un trabajador activo que reciba el pago.',
                    ]);
                }

                if (blank($payeeWorker->employee_code)) {
                    throw ValidationException::withMessages([
                        'payee_worker_id' => 'Esa persona no tiene cuenta registrada.',
                    ]);
                }

                $payeeWorkerId = $payeeWorker->id;
            }

            if ($method === 'payee' && $data['payee_source'] === 'registered') {
                $payee = Payee::query()
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->find($data['payee_id']);

                if (! $payee) {
                    throw ValidationException::withMessages([
                        'payee_id' => 'Elige una cuenta activa o registra una cuenta nueva.',
                    ]);
                }

                $payeeId = $payee->id;
            } elseif ($method === 'payee' && $data['payee_source'] === 'new') {
                $payee = $this->createPayee($data['payee']);
                $payeeId = $payee->id;
            }

            $payoutMethod = WorkerPayoutMethod::create([
                'worker_id' => $worker->id,
                'method' => $method,
                'payee_worker_id' => $payeeWorkerId,
                'payee_id' => $payeeId,
                'reason' => $data['reason'],
                'set_by_user_id' => Auth::id(),
            ]);

            $workerName = trim("{$worker->first_name} {$worker->last_name}");
            $methodLabels = [
                'own' => 'su cuenta',
                'worker' => 'la cuenta de otro trabajador',
                'payee' => 'la cuenta de otra persona',
                'cash' => 'efectivo',
            ];
            $this->notify(
                $payoutMethod,
                'create',
                "cambió la forma de pago de {$workerName} a {$methodLabels[$method]}. Motivo: {$data['reason']}",
            );
        });

        return back()->with('success', 'Forma de pago actualizada.');
    }

    public function deactivatePayee(Payee $payee): RedirectResponse
    {
        $deactivated = DB::transaction(function () use ($payee): bool {
            $lockedPayee = Payee::query()->lockForUpdate()->findOrFail($payee->id);

            if (! $lockedPayee->is_active) {
                return false;
            }

            $lockedPayee->update(['is_active' => false]);
            $this->notify($lockedPayee, 'update', "desactivó la cuenta de {$lockedPayee->name}.");

            return true;
        });

        if (! $deactivated) {
            return back()->with('info', 'La cuenta ya estaba desactivada.');
        }

        return back()->with('success', 'Cuenta desactivada; el historial se conservó.');
    }

    private function createPayee(array $data): Payee
    {
        $payee = Payee::create([
            'name' => $data['name'],
            'bank_account' => $data['bank_account'],
            'bank' => $data['bank'] ?? null,
            'relation' => $data['relation'] ?? null,
            'is_active' => true,
            'created_by_user_id' => Auth::id(),
        ]);
        $this->notify($payee, 'create', "registró la cuenta de {$payee->name}.");

        return $payee;
    }

    private function notify(Model $model, string $action, string $data): void
    {
        $this->notification->send([
            'type' => class_basename($model),
            'action_by' => Auth::id(),
            'model_action' => $action,
            'model_id' => $model->id,
            'data' => $data,
        ]);
    }
}
