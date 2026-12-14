<?php

namespace App\Http\Controllers;

use App\Services\PayrollPeopleReportService;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PayrollPeopleController extends Controller
{
    public function index(Request $request, PayrollPeopleReportService $report): View
    {
        $filters = $request->validate([
            'period' => ['nullable', 'integer', 'min:1', 'exists:payroll_periods,id'],
        ]);
        $periods = $report->periods();
        $period_id = isset($filters['period']) ? (int) $filters['period'] : (int) ($periods->first()?->id ?? 0);
        abort_unless($period_id === 0 || $periods->contains('id', $period_id), 404);

        return view('human_resources.payroll.people', compact('period_id'));
    }

    public function export(Request $request, PayrollPeopleReportService $report): StreamedResponse
    {
        $filters = $request->validate([
            'period' => ['required', 'integer', 'min:1', 'exists:payroll_periods,id'],
            'project' => ['nullable', 'integer', 'min:1', 'exists:projects,id'],
            'site' => ['nullable', 'integer', 'min:1', 'exists:project_works,id'],
            'worker_group' => ['nullable', 'integer', 'min:1', 'exists:worker_groups,id'],
            'q' => ['nullable', 'string', 'max:255'],
        ]);
        $data = $report->data((int) $filters['period'], $filters);
        $date = $data['period']->start_date->toDateString();
        $rows = $data['workers']->map(fn (array $person): array => [
            $date,
            $person['name'],
            $person['nickname'] ?? '',
            $person['nss'] ?? '',
            $person['position'] ?? '',
            $person['groups']->implode('; '),
            $person['sites']->implode('; '),
            $person['totals']['days_paid'],
            $person['totals']['days_amount_cents'] / 100,
            $person['totals']['overtime_hours'],
            $person['totals']['overtime_cents'] / 100,
            $person['totals']['incentive_cents'] / 100,
            $person['totals']['adjustments_cents'] / 100,
            $person['totals']['reimbursement_cents'] / 100,
            $person['totals']['savings_payout_cents'] / 100,
            $person['totals']['loan_cents'] / 100,
            $person['totals']['material_cents'] / 100,
            $person['totals']['alimony_cents'] / 100,
            $person['totals']['infonavit_cents'] / 100,
            $person['totals']['savings_cents'] / 100,
            $person['totals']['other_cents'] / 100,
            $person['totals']['proposed_cents'] / 100,
            $person['totals']['final_cents'] / 100,
            $person['totals']['difference_cents'] / 100,
        ]);

        return response()->streamDownload(function () use ($rows): void {
            $stream = fopen('php://output', 'wb');
            fputcsv($stream, [
                'Periodo', 'Persona', 'Apodo', 'NSS', 'Cargo', 'Cuadrillas', 'Obras', 'Días pagados',
                'Importe días', 'HE horas', 'HE importe', 'Incentivo', 'Ajustes', 'Reembolsos',
                'Devolución de caja', 'Préstamo', 'Material', 'Pensión', 'Infonavit',
                'Caja de ahorro', 'Otros', 'Propuesto', 'Final', 'Diferencia',
            ], escape: '');
            foreach ($rows as $row) {
                fputcsv($stream, array_map(fn ($value) => is_string($value)
                    && preg_match('/^[\s\p{C}]*[=+@-]/u', $value) ? "'".$value : $value, $row), escape: '');
            }
            fclose($stream);
        }, "nomina-por-persona-{$date}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
