<?php

namespace App\Http\Controllers;

use App\Models\PayrollPeriod;
use App\Services\NotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class PayrollPeriodController extends Controller
{
    public function __construct(private NotificationService $notification) {}

    public function index(): View
    {
        $payrollPeriods = PayrollPeriod::query()
            ->orderByDesc('year')
            ->orderByDesc('week_number')
            ->paginate(25);

        return view('human_resources.payroll-periods.index', compact('payrollPeriods'));
    }

    /** Fase 4 (V-02): Dirección autoriza la nómina cerrada; solo entonces RRHH la marca como pagada. */
    public function authorizePayroll(PayrollPeriod $payrollPeriod): RedirectResponse
    {
        if ($payrollPeriod->status !== 'closed') {
            return redirect()->back()
                ->with('error', 'Solo se autorizan periodos cerrados.');
        }

        $payrollPeriod->update(['status' => 'authorized', 'authorized_by' => Auth::id(), 'authorized_at' => now()]);
        $this->notify($payrollPeriod, 'update', "autorizó la nómina {$payrollPeriod->week_number}/{$payrollPeriod->year}.");

        return redirect()->back()
            ->with('success', 'Nómina autorizada.');
    }

    public function markPaid(PayrollPeriod $payrollPeriod): RedirectResponse
    {
        if ($payrollPeriod->status !== 'authorized') {
            return redirect()->route('human_resources.payroll-periods.index')
                ->with('error', 'Solo la nómina autorizada por Dirección se puede marcar como pagada.');
        }

        $payrollPeriod->update(['status' => 'paid']);
        $this->notify($payrollPeriod, 'update', "marcó como pagado el periodo de nómina {$payrollPeriod->week_number}/{$payrollPeriod->year}.");

        return redirect()->route('human_resources.payroll-periods.index')
            ->with('success', 'Periodo de nómina marcado como pagado.');
    }

    private function notify(PayrollPeriod $payrollPeriod, string $action, string $data): void
    {
        $this->notification->send([
            'type' => 'PayrollPeriod',
            'action_by' => Auth::id(),
            'model_action' => $action,
            'model_id' => $payrollPeriod->id,
            'data' => $data,
        ]);
    }
}
