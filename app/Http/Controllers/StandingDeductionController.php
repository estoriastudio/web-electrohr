<?php

namespace App\Http\Controllers;

use App\Models\StandingDeduction;
use App\Models\Worker;
use App\Services\NotificationService;
use App\Services\SavingsMovementService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class StandingDeductionController extends Controller
{
    public function __construct(private readonly NotificationService $notification) {}

    public function index(Request $request, SavingsMovementService $savings): View
    {
        $filters = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'type' => ['nullable', Rule::in(array_keys(StandingDeduction::LABELS))],
            'history' => ['nullable', 'integer', 'min:1'],
        ]);
        $period = today()->startOfWeek(Carbon::FRIDAY);
        $workers = Worker::query()
            ->with(['standingDeductions' => fn ($query) => $query->forPeriod($period)])
            ->withExists(['savingsMovements as has_opening' => fn ($query) => $query->where('type', 'opening')])
            ->withSum(['savingsMovements as savings_in' => fn ($query) => $query->effective()->whereIn('type', ['opening', 'contribution'])], 'amount')
            ->withSum(['savingsMovements as savings_out' => fn ($query) => $query->effective()->where('type', 'payout')], 'amount');

        foreach (preg_split('/\s+/', $filters['name'] ?? '', -1, PREG_SPLIT_NO_EMPTY) as $part) {
            $workers->where(fn (Builder $query) => $query->where('first_name', 'like', "%{$part}%")->orWhere('last_name', 'like', "%{$part}%"));
        }
        if (isset($filters['type'])) {
            $workers->whereHas('standingDeductions', fn (Builder $query) => $query->forPeriod($period)->where('type', $filters['type']));
        }

        $workers = $workers->orderBy('last_name')->orderBy('first_name')->orderBy('id')->paginate(25)->withQueryString();
        $history_worker = $workers->getCollection()->firstWhere('id', $filters['history'] ?? null);
        $movements = $history_worker?->savingsMovements()->with(['user', 'project'])
            ->latest('id')->paginate(25, ['*'], 'movements_page')->withQueryString();
        $next_payout = $savings->nextAnnualPayout(today());

        return view('human_resources.standing-deductions.index', compact('workers', 'filters', 'history_worker', 'movements', 'next_payout'));
    }

    public function create(): RedirectResponse
    {
        return redirect()->route('human_resources.standing-deductions.index');
    }

    public function store(Request $request): RedirectResponse
    {
        $rules = ['worker_id' => ['required', 'integer', 'exists:workers,id'], 'reason' => ['nullable', 'string', 'max:500']];
        foreach (array_keys(StandingDeduction::LABELS) as $type) {
            $rules["amounts.{$type}"] = ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'];
        }
        $data = $request->validate($rules);
        $period = today()->startOfWeek(Carbon::FRIDAY);

        $changed = DB::transaction(function () use ($request, $data, $period): bool {
            $worker = Worker::query()->lockForUpdate()->findOrFail($data['worker_id']);
            $current = $worker->standingDeductions()->forPeriod($period)->get()->keyBy('type');
            $changed = false;

            foreach (StandingDeduction::LABELS as $type => $label) {
                $previous = $current->get($type);
                $before = (int) round(($previous?->weekly_amount ?? 0) * 100);
                $after = (int) round($data['amounts'][$type] * 100);
                if ($before === $after) {
                    continue;
                }
                if (blank($data['reason'] ?? null)) {
                    throw ValidationException::withMessages(['reason' => 'Escribe el motivo del cambio.']);
                }

                $previous?->update(['until_period_start' => $period->toDateString()]);
                $next = $after > 0 ? $worker->standingDeductions()->create([
                    'type' => $type, 'weekly_amount' => $after / 100, 'from_period_start' => $period->toDateString(),
                    'reason' => $data['reason'], 'created_by_user_id' => $request->user()->id,
                ]) : null;

                $old = number_format($before / 100, 2);
                $new = number_format($after / 100, 2);
                $this->notification->send([
                    'type' => 'StandingDeduction', 'action_by' => $request->user()->id,
                    'model_action' => $previous ? 'update' : 'create', 'model_id' => ($next ?? $previous)->id,
                    'data' => "cambió los descuentos fijos de {$worker->fullName()}. {$label}: \${$old} por semana → \${$new} por semana desde {$period->toDateString()}. Motivo: {$data['reason']}",
                ]);
                $changed = true;
            }

            return $changed;
        }, 3);

        return $changed ? back()->with('success', 'Descuentos fijos actualizados.') : back()->with('info', 'No hubo cambios en los descuentos fijos.');
    }

    public function storeOpening(Request $request, Worker $worker): RedirectResponse
    {
        $data = $request->validate([
            'opening_amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:99999999.99'],
            'opening_reason' => ['required', 'string', 'max:500'],
        ]);

        DB::transaction(function () use ($request, $worker, $data): void {
            $worker = Worker::query()->lockForUpdate()->findOrFail($worker->id);
            if ($worker->savingsMovements()->where('type', 'opening')->exists()) {
                throw ValidationException::withMessages(['opening_amount' => 'Esta persona ya tiene un saldo inicial registrado.']);
            }
            $movement = $worker->savingsMovements()->create([
                'type' => 'opening', 'period_start' => today()->startOfWeek(Carbon::FRIDAY)->toDateString(),
                'amount' => $data['opening_amount'], 'reason' => $data['opening_reason'], 'user_id' => $request->user()->id,
            ]);
            $this->notification->send([
                'type' => 'SavingsMovement', 'action_by' => $request->user()->id, 'model_action' => 'create', 'model_id' => $movement->id,
                'data' => "registró el saldo inicial de caja de ahorro de {$worker->first_name} {$worker->last_name}: $"
                    .number_format((float) $data['opening_amount'], 2).". Motivo: {$data['opening_reason']}",
            ]);
        }, 3);

        return back()->with('success', 'Saldo inicial registrado.');
    }
}
