<?php

namespace App\Http\Controllers;

use App\Services\PayrollLaborCostReport;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PayrollLaborCostController extends Controller
{
    public function index(): View
    {
        return view('human_resources.payroll.costs');
    }

    public function export(Request $request, PayrollLaborCostReport $report): StreamedResponse
    {
        $filters = $request->validate(PayrollLaborCostReport::rules());
        $data = $report->data($filters);

        return response()->streamDownload(function () use ($data): void {
            $stream = fopen('php://output', 'wb');
            fputcsv($stream, ['Desde', 'Hasta', $data['group_label'], 'Indirecto', ...array_values(PayrollLaborCostReport::COLUMNS)], escape: '');
            foreach ($data['rows'] as $row) {
                $label = preg_match('/^[\s\p{C}]*[=+@-]/u', $row['name']) ? "'".$row['name'] : $row['name'];
                fputcsv($stream, [
                    $data['from']?->start_date->toDateString(), $data['to']?->start_date->toDateString(),
                    $label, $row['indirect'] ? 'Sí' : 'No',
                    ...array_map(fn ($key) => in_array($key, ['workers', 'days'], true)
                        ? $row[$key] : number_format($row[$key] / 100, 2, '.', ''), array_keys(PayrollLaborCostReport::COLUMNS)),
                ], escape: '');
            }
            fclose($stream);
        }, 'costos-de-mano-de-obra.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
