<?php

namespace App\Exports;

use App\Models\Worker;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class WorkerExport implements FromCollection, WithHeadings, WithMapping, ShouldAutoSize
{
    public function __construct(private readonly bool $canSeeAmounts) {}

    public function collection()
    {
        return Worker::with(['projectWork', 'positionCategory'])->orderBy('last_name')->orderBy('first_name')->get();
    }

    public function headings(): array
    {
        $headings = [
            'No. de empleado (NSS)',
        ];

        if ($this->canSeeAmounts) {
            $headings[] = 'No. de cuenta bancaria';
        }

        array_push($headings,
            'Nombre(s)',
            'Apellidos',
            'Puesto',
        );

        if ($this->canSeeAmounts) {
            $headings[] = 'Sueldo semanal';
        }

        return [
            ...$headings,
            'Obra base',
            'Fecha de alta',
            'Estatus',
        ];
    }

    public function map($worker): array
    {
        $data = [
            $worker->nss,
            $worker->first_name,
            $worker->last_name,
            $worker->positionCategory?->name,
        ];

        if ($this->canSeeAmounts) {
            array_splice($data, 1, 0, [$worker->employee_code]);
            $data[] = $worker->weekly_salary;
        }

        return [
            ...$data,
            $worker->projectWork?->name,
            $worker->hire_date?->format('d/m/Y'),
            $worker->status,
        ];
    }
}