<?php

namespace App\Http\Controllers;

use App\Exports\PayrollDispersionExport;
use App\Models\Incentive;
use App\Models\PayrollPeriod;
use App\Models\PayrollProject;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\PayrollDispersionService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PayrollPeriodController extends Controller
{
    public function __construct(private NotificationService $notification, private PayrollDispersionService $dispersion) {}

    public function authorization(Request $request): View
    {
        $filters = $request->validate(['period' => ['nullable', 'integer', 'exists:payroll_periods,id']]);
        $periods = PayrollPeriod::query()->orderByDesc('start_date')->get([
            'id', 'start_date', 'end_date', 'status', 'authorized_amount', 'dispersion_checksum',
        ]);
        // Por defecto, el periodo terminado más reciente que falta autorizar; si no hay, el último terminado.
        $ended = $periods->filter(fn (PayrollPeriod $item) => $item->end_date->lt(today()));
        $selected = isset($filters['period']) ? $periods->find($filters['period'])
            : ($ended->first(fn (PayrollPeriod $item) => in_array($item->status, ['open', 'closed'], true))
                ?? $ended->first() ?? $periods->first());
        $period = $selected === null ? null : PayrollPeriod::query()->with('authorizedBy')->findOrFail($selected->id);
        $projects = $period ? $this->dispersion->projects($period) : collect();
        $blocked = $period ? $this->dispersion->blocked($period, $projects) : null;
        $preview = $period?->dispersion;
        $preview_error = null;
        if ($period && $preview === null && ! in_array($period->status, ['authorized', 'paid'], true)) {
            try {
                $preview = $this->dispersion->snapshot($period, $projects)['dispersion'];
            } catch (DomainException $exception) {
                $preview_error = $exception->getMessage();
            }
        }
        $history = $period === null ? collect() : collect(range(1, 4))->mapWithKeys(function ($offset) use ($periods, $period) {
            $date = $period->start_date->copy()->subWeeks($offset)->toDateString();

            return [$date => $periods->first(fn ($item) => $item->start_date->toDateString() === $date
                && in_array($item->status, ['authorized', 'paid'], true) && $item->dispersion_checksum !== null)?->authorized_amount];
        });
        $historical_cents = $history->filter(fn ($amount) => $amount !== null)->map(PayrollDispersionService::cents(...));
        $historical_total = $historical_cents->sum();
        $total_cents = $period?->authorized_amount === null ? $projects->sum('total') : PayrollDispersionService::cents($period->authorized_amount);
        $baseline = $historical_cents->isEmpty() ? null : $historical_total / $historical_cents->count() / 100;
        $total = $total_cents / 100;
        $variation = $historical_total === 0 ? null
            : 100 * ($total_cents * $historical_cents->count() - $historical_total) / abs($historical_total);
        $managers = $projects->groupBy(fn ($item) => $item['project']->project->manager_user_id ?? 0);

        return view('human_resources.payroll-periods.authorization', compact(
            'periods', 'period', 'projects', 'blocked', 'preview', 'preview_error', 'history', 'baseline', 'total', 'variation', 'managers',
        ));
    }

    public function authorizePayroll(PayrollPeriod $payrollPeriod): RedirectResponse
    {
        try {
            $period = DB::transaction(function () use ($payrollPeriod): PayrollPeriod {
                PayrollProject::query()->where('payroll_period_id', $payrollPeriod->id)->orderBy('id')->lockForUpdate()->get(['id']);
                $period = PayrollPeriod::query()->lockForUpdate()->findOrFail($payrollPeriod->id);
                $projects = $this->dispersion->projects($period);
                if ($blocked = $this->dispersion->blocked($period, $projects)) {
                    throw new DomainException($blocked);
                }
                $period->update($this->dispersion->snapshot($period, $projects) + [
                    'status' => 'authorized', 'authorized_by' => Auth::id(), 'authorized_at' => now(),
                ]);
                $this->notify($period, 'update', "autorizó la dispersión de la nómina {$period->week_number}/{$period->year}.");

                return $period;
            }, 3);
        } catch (DomainException $exception) {
            return redirect()->route('human_resources.payroll-periods.authorization', ['period' => $payrollPeriod->id])
                ->with('error', $exception->getMessage());
        }

        return redirect()->route('human_resources.payroll-periods.authorization', ['period' => $period->id])
            ->with('success', 'Dispersión autorizada.')->with('download_dispersion', $period->id);
    }

    public function downloadDispersion(PayrollPeriod $payrollPeriod): BinaryFileResponse
    {
        abort_unless(in_array($payrollPeriod->status, ['authorized', 'paid'], true) && $payrollPeriod->dispersion !== null, 404);
        abort_unless(hash_equals($payrollPeriod->dispersion_checksum ?? '', PayrollDispersionService::checksum($payrollPeriod->dispersion)), 409,
            'La dispersión congelada no coincide con su suma de verificación.');

        return Excel::download(new PayrollDispersionExport($payrollPeriod->dispersion), "dispersion-{$payrollPeriod->start_date->toDateString()}.xlsx");
    }

    public function exportSummary(PayrollPeriod $payrollPeriod): StreamedResponse
    {
        $period = $payrollPeriod;
        $date = $period->start_date->toDateString();
        $projects = $this->dispersion->projects($period);
        $authorized_by = $period->authorizedBy?->name ?? '';
        $rows = $projects->map(fn ($item) => [
            $date, $item['project']->project->name, $item['project']->project->manager?->name ?? '',
            $item['status'], $item['workers'], "{$item['reviewed']}/{$item['sites']}",
            $item['proposed'] / 100, $item['difference'] / 100, $item['total'] / 100, $authorized_by,
        ]);
        $rows->push([$date, 'Total', '', PayrollPeriod::STATUS_LABELS[$period->status],
            $projects->flatMap(fn ($item) => $item['rows']->pluck('worker_id'))->unique()->count(),
            $projects->sum('reviewed').'/'.$projects->sum('sites'), $projects->sum('proposed') / 100,
            $projects->sum('difference') / 100, $period->authorized_amount === null ? $projects->sum('total') / 100 : (float) $period->authorized_amount,
            $authorized_by,
        ]);

        return $this->csv("resumen-autorizacion-{$date}.csv",
            ['Periodo', 'Proyecto', 'Gerente', 'Estatus', 'Trabajadores', 'Obras revisadas', 'Salario propuesto', 'Diferencia', 'Total', 'Autorizó'],
            $rows);
    }

    public function exportFiscal(PayrollPeriod $payrollPeriod): StreamedResponse
    {
        abort_unless(in_array($payrollPeriod->status, ['closed', 'authorized', 'paid'], true), 409, 'La prenómina requiere un periodo cerrado.');
        $date = $payrollPeriod->start_date->toDateString();
        $rows = $this->dispersion->fiscalRows($payrollPeriod)->map(function ($entries) use ($date): array {
            $first = $entries->first();
            $worker = $first->worker;
            $items = $entries->pluck('frozen_row');
            $principal = $items->firstWhere('principal', true) ?? $first->frozen_row;
            $sum = fn (string $key) => $items->sum(fn ($row) => PayrollDispersionService::cents($row[$key] ?? 0)) / 100;
            $concepts = fn (string $key) => $items->pluck('deduction_overrides.'.$key)->filter()->unique()->implode('; ');

            return [
                $date, $worker?->nss ?? '', $worker?->curp ?? '', $first->frozen_row['name'],
                $first->frozen_row['position'] ?? $worker?->positionCategory?->name ?? '', (float) ($principal['weekly_salary'] ?? 0),
                $items->sum(fn ($row) => PayrollDispersionService::cents(array_sum($row['day_amounts'] ?? []))) / 100,
                $sum('overtime_amount'), $sum('incentive_amount'), $sum('reimbursement'), $concepts('reimbursement_concept'),
                $sum('savings_payout'), $sum('adjustments'), $items->pluck('adjustment_details')->filter()->flatten(1)->pluck('concept')->unique()->implode('; '),
                $sum('loan'), $sum('material'), $sum('alimony'), $sum('infonavit'), $sum('savings'), $sum('other'), $concepts('other_concept'),
                $sum('proposed_amount'), $sum('difference'), $sum('final_amount'), $entries->pluck('payrollProject.project.name')->unique()->implode('; '),
            ];
        });

        return $this->csv("prenomina-fiscal-{$date}.csv", [
            'Periodo', 'NSS', 'CURP', 'Nombre', 'Cargo', 'Sueldo base', 'Percepción días', 'HE', 'Incentivo', 'Reembolsos',
            'Concepto reembolso', 'Devolución de caja', 'Ajustes', 'Concepto ajustes', 'Préstamo', 'Material', 'Pensión',
            'Infonavit', 'Caja de ahorro', 'Otras deducciones', 'Concepto otras deducciones', 'Propuesto', 'Diferencia', 'Final', 'Proyectos',
        ], $rows);
    }

    private function csv(string $filename, array $headings, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($headings, $rows): void {
            $stream = fopen('php://output', 'wb');
            fputcsv($stream, $headings, escape: '');
            foreach ($rows as $row) {
                fputcsv($stream, array_map(fn ($value) => is_string($value) && preg_match('/^[\s\p{C}]*[=+@-]/u', $value)
                    ? "'".$value : $value, $row), escape: '');
            }
            fclose($stream);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function markPaid(PayrollPeriod $payrollPeriod): RedirectResponse
    {
        if ($payrollPeriod->status !== 'authorized') {
            return redirect()->route('human_resources.payroll-projects.hr', ['period' => $payrollPeriod->start_date->toDateString()])
                ->with('error', 'Solo la nómina autorizada por Dirección se puede marcar como pagada.');
        }

        $payrollPeriod->update(['status' => 'paid']);
        $this->notify($payrollPeriod, 'update', "marcó como pagado el periodo de nómina {$payrollPeriod->week_number}/{$payrollPeriod->year}.");

        return redirect()->route('human_resources.payroll-projects.hr', ['period' => $payrollPeriod->start_date->toDateString()])
            ->with('success', 'Periodo de nómina marcado como pagado.');
    }

    public function setEarlyCutoff(Request $request, PayrollPeriod $payrollPeriod): RedirectResponse
    {
        $this->authorizeEarlyCutoff($request);

        $validated = $request->validate([
            'early_cutoff_date' => [
                'nullable',
                'date',
                'date_format:Y-m-d',
                'after_or_equal:'.$payrollPeriod->start_date->toDateString(),
                'before_or_equal:'.$payrollPeriod->end_date->toDateString(),
            ],
            'early_cutoff_reason' => ['nullable', 'required_with:early_cutoff_date', 'string', 'max:500'],
        ]);

        try {
            $result = DB::transaction(function () use ($request, $payrollPeriod, $validated): array {
                $projects = PayrollProject::query()
                    ->where('payroll_period_id', $payrollPeriod->id)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get(['id', 'status']);
                $period = PayrollPeriod::query()->lockForUpdate()->findOrFail($payrollPeriod->id);

                if (in_array($period->status, ['authorized', 'paid'], true)) {
                    throw new DomainException('El periodo ya está autorizado.');
                }
                if ($projects->contains(fn (PayrollProject $project) => $project->status !== 'open')) {
                    throw new DomainException('Algún Proyecto ya se revisó; regrésalo al Revisor antes de cambiar la fecha de pago.');
                }

                $date = $validated['early_cutoff_date'] ?? null;
                $reason = $date === null ? null : $validated['early_cutoff_reason'];
                if ($date === $period->end_date->toDateString()) {
                    $date = null;
                    $reason = null;
                }

                if ($period->early_cutoff_date?->toDateString() === $date
                    && $period->early_cutoff_reason === $reason) {
                    return ['changed' => false, 'message' => 'No hubo cambios en el corte de pago.'];
                }

                $current_cutoff = $period->early_cutoff_date?->toDateString() ?? $period->end_date->toDateString();
                $new_cutoff = $date ?? $period->end_date->toDateString();
                if ($current_cutoff !== $new_cutoff && Incentive::query()
                    ->where('category', 'incentive')
                    ->where('status', 'active')
                    ->whereBetween('incentive_date', [$period->start_date->toDateString(), $period->end_date->toDateString()])
                    ->whereDate('incentive_date', '!=', $new_cutoff)
                    ->exists()) {
                    throw new DomainException('Hay incentivos activos en una fecha distinta al nuevo último día pagado; revísalos en Asistencia antes de cambiar el corte.');
                }

                $period->update([
                    'early_cutoff_date' => $date,
                    'early_cutoff_reason' => $reason,
                    'early_cutoff_set_by_user_id' => $date === null ? null : $request->user()->id,
                    'early_cutoff_set_at' => $date === null ? null : now(),
                ]);

                $description = $date === null
                    ? 'quitó el pago anticipado y regresó el periodo al pago completo'
                    : "configuró pago anticipado hasta el {$period->early_cutoff_date->format('d/m/Y')} ({$reason})";
                $this->notify($period, 'update', $description.'.');

                return [
                    'changed' => true,
                    'message' => $date === null
                        ? 'El periodo volverá a pagarse completo.'
                        : 'Se guardó el corte de pago anticipado.',
                ];
            }, 3);
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with($result['changed'] ? 'success' : 'info', $result['message']);
    }

    private function authorizeEarlyCutoff(Request $request): void
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->can('hr_payroll.update') && ! $user->hasRole('admin'), 403);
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
