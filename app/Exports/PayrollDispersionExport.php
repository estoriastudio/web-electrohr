<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

class PayrollDispersionExport implements WithMultipleSheets
{
    public function __construct(private readonly array $dispersion) {}

    public function sheets(): array
    {
        $sheets = [$this->sheet('Dispersión', 'Cuenta', $this->dispersion['bank'], 'account')];
        if ($this->dispersion['cash'] !== []) {
            $sheets[] = $this->sheet('Efectivo', 'Concepto', $this->dispersion['cash'], 'concept');
        }

        return $sheets;
    }

    private function sheet(string $title, string $heading, array $lines, string $key): FromArray
    {
        return new class($title, $heading, $lines, $key) extends DefaultValueBinder implements FromArray, WithCustomValueBinder, WithHeadings, WithTitle
        {
            public function __construct(private string $title, private string $heading, private array $lines, private string $key) {}

            public function title(): string
            {
                return $this->title;
            }

            public function headings(): array
            {
                return ['Nombre', 'Importe', $this->heading];
            }

            public function array(): array
            {
                return array_map(fn ($line) => [$line['name'], (float) $line['amount'], $line[$this->key]], $this->lines);
            }

            public function bindValue(Cell $cell, mixed $value): bool
            {
                if (is_string($value)) {
                    $cell->setValueExplicit($value, DataType::TYPE_STRING);

                    return true;
                }

                return parent::bindValue($cell, $value);
            }
        };
    }
}
