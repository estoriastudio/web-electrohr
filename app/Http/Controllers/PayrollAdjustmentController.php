<?php

namespace App\Http\Controllers;

use App\Models\PayrollPeriod;
use App\Services\PayrollAdjustmentService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PayrollAdjustmentController extends Controller
{
    public function store(Request $request, PayrollPeriod $payrollPeriod, PayrollAdjustmentService $adjustments): RedirectResponse
    {
        abort_if($request->user()->hasRole('admin'), 403);
        $data = $request->validateWithBag('payrollAdjustment', [
            'worker_id' => ['required', 'integer', 'exists:workers,id,deleted_at,NULL'],
            'origin_payroll_period_id' => ['required', 'integer', 'exists:payroll_periods,id'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'between:-99999999.99,99999999.99', 'not_in:0'],
            'concept' => ['required', 'string', 'max:255'],
            'reason' => ['required', 'string', 'max:500'],
        ], [], [
            'worker_id' => 'trabajador', 'origin_payroll_period_id' => 'periodo de origen',
            'amount' => 'importe', 'concept' => 'concepto', 'reason' => 'motivo',
        ]);
        if ((float) $data['amount'] === 0.0) {
            return back()->withErrors(['amount' => 'El importe debe ser distinto de cero.'], 'payrollAdjustment')->withInput();
        }

        try {
            $adjustments->manual($payrollPeriod, $data, $request->user());
        } catch (DomainException $exception) {
            return back()->withErrors(['adjustment' => $exception->getMessage()], 'payrollAdjustment')->withInput();
        }

        return back()->with('success', 'Se registró el ajuste de nómina.');
    }
}
