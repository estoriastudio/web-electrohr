<?php

namespace App\Services;

use App\Models\Worker;
use App\Models\WorkerAssignment;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class WorkerMergeService
{
    private const TABLES = [
        'worker_attendances',
        'worker_overtimes',
        'incentives',
        'worker_supports',
        'attendance_corrections',
        'rest_requests',
        'worker_release_requests',
        'late_overtime_requests',
        'worker_vacations',
        'payroll_lines',
        'worker_loans',
        'loans',
        'payroll_adjustments',
        'worker_adjustments',
        'adjustments',
        'worker_fixed_discounts',
        'fixed_discounts',
        'worker_savings_funds',
        'worker_savings_fund',
        'savings_funds',
        'payroll_deductions',
        'worker_deductions',
        'worker_discounts',
        'worker_payment_methods',
        'payment_methods',
    ];

    public function __construct(private readonly NotificationService $notification) {}

    public function merge(Worker $duplicate, Worker $existing, User $actor): Worker
    {
        return DB::transaction(function () use ($duplicate, $existing, $actor): Worker {
            $duplicate = Worker::withoutGlobalScope('exclude_merged')->lockForUpdate()->findOrFail($duplicate->id);
            $existing = Worker::withoutGlobalScope('exclude_merged')->lockForUpdate()->findOrFail($existing->id);
            $this->assertMergeable($duplicate, $existing);

            $tables = $this->tablesToMove($existing);
            $conflicts = $this->preflight($duplicate, $existing, $tables);
            if ($conflicts !== []) {
                throw new DomainException('No se realizó la fusión porque hay incompatibilidades: '.implode('; ', $conflicts).'.');
            }

            $duplicateNss = $duplicate->nss;
            $copyNss = blank($existing->nss) && filled($duplicateNss);
            if ($copyNss) {
                DB::table('workers')->where('id', $duplicate->id)->update(['nss' => null]);
                $existing->nss = $duplicateNss;
            }

            foreach (['curp', 'employee_code', 'payment_type'] as $field) {
                if (blank($existing->{$field}) && filled($duplicate->{$field})) {
                    if ($field === 'employee_code') {
                        DB::table('workers')->where('id', $duplicate->id)->update(['employee_code' => null]);
                    }
                    $existing->{$field} = $duplicate->{$field};
                }
            }
            $existing->save();
            if (blank($existing->bank_account) && filled($duplicate->bank_account)) {
                DB::table('workers')->where('id', $existing->id)->update(['bank_account' => $duplicate->bank_account]);
            }

            foreach ($tables as $table) {
                DB::table($table)->where('worker_id', $duplicate->id)->update(['worker_id' => $existing->id]);
            }

            WorkerAssignment::query()->where('worker_id', $duplicate->id)
                ->whereIn('status', ['active', 'closed'])
                ->update([
                    'status' => 'voided',
                    'voided_by_user_id' => $actor->id,
                    'voided_at' => now(),
                    'void_reason' => "Fusión de duplicado hacia {$existing->first_name} {$existing->last_name}",
                ]);

            $duplicate->update([
                'status' => 'merged',
                'merged_into_worker_id' => $existing->id,
                'project_work_id' => null,
            ]);

            $this->notification->send([
                'type' => 'Worker',
                'action_by' => $actor->id,
                'model_action' => 'update',
                'model_id' => $duplicate->id,
                'data' => "Fusión de duplicado: {$duplicate->first_name} {$duplicate->last_name} con {$existing->first_name} {$existing->last_name}.",
            ]);

            return $existing->fresh();
        }, 3);
    }

    private function assertMergeable(Worker $duplicate, Worker $existing): void
    {
        if ($duplicate->id === $existing->id || $duplicate->status === 'merged' || $existing->status === 'merged') {
            throw new DomainException('Selecciona dos registros distintos y no fusionados.');
        }

        $sameNss = filled($duplicate->nss) && filled($existing->nss)
            && $this->normalizeNss($duplicate->nss) === $this->normalizeNss($existing->nss);
        $sameCurp = filled($duplicate->curp) && filled($existing->curp)
            && strtoupper($duplicate->curp) === strtoupper($existing->curp);
        if (! $sameNss && ! $sameCurp) {
            throw new DomainException('Solo se pueden fusionar registros que compartan NSS o CURP.');
        }
    }

    /**
     * @param  list<string>  $tables
     * @return list<string>
     */
    private function preflight(Worker $duplicate, Worker $existing, array $tables): array
    {
        $conflicts = [];
        foreach ($tables as $table) {
            foreach (Schema::getIndexes($table) as $index) {
                $columns = $index['columns'] ?? [];
                if (! ($index['unique'] ?? false) || ! in_array('worker_id', $columns, true)) {
                    continue;
                }

                $keyColumns = array_values(array_filter($columns, fn (string $column): bool => $column !== 'worker_id'));
                if ($keyColumns === []) {
                    if (DB::table($table)->where('worker_id', $duplicate->id)->exists()
                        && DB::table($table)->where('worker_id', $existing->id)->exists()) {
                        $conflicts[] = "{$table}: ambos registros ya tienen una relación única";
                    }

                    continue;
                }

                $duplicateRows = DB::table($table)->where('worker_id', $duplicate->id)->get($keyColumns);
                $existingRows = DB::table($table)->where('worker_id', $existing->id)->get($keyColumns);
                $existingKeys = $existingRows->map(fn (object $row): ?string => $this->uniqueKey($row, $keyColumns))
                    ->filter()->flip();
                foreach ($duplicateRows as $row) {
                    $key = $this->uniqueKey($row, $keyColumns);
                    if ($key !== null && $existingKeys->has($key)) {
                        $conflicts[] = "{$table} (".implode(', ', $keyColumns).')';
                        break;
                    }
                }
            }
        }

        foreach (['nss', 'curp', 'employee_code'] as $field) {
            if (filled($existing->{$field}) || blank($duplicate->{$field})) {
                continue;
            }
            $value = $field === 'nss' ? $this->normalizeNss($duplicate->{$field}) : $duplicate->{$field};
            $query = Worker::withoutGlobalScope('exclude_merged')->withTrashed()->where('status', '!=', 'merged')
                ->whereNotIn('id', [$duplicate->id, $existing->id]);
            if ($field === 'nss') {
                $query->whereRaw("REPLACE(REPLACE(nss, '-', ''), ' ', '') = ?", [$value]);
            } elseif ($field === 'curp') {
                $query->whereRaw('UPPER(curp) = ?', [strtoupper($value)]);
            } else {
                $query->where($field, $value);
            }
            if ($query->exists()) {
                $conflicts[] = "workers.{$field}: ya pertenece a otro trabajador";
            }
        }

        return array_values(array_unique($conflicts));
    }

    /**
     * @return list<string>
     */
    private function tablesToMove(Worker $existing): array
    {
        return collect(self::TABLES)
            ->filter(fn (string $table): bool => Schema::hasTable($table) && Schema::hasColumn($table, 'worker_id'))
            ->reject(function (string $table) use ($existing): bool {
                return in_array($table, ['worker_payment_methods', 'payment_methods'], true)
                    && DB::table($table)->where('worker_id', $existing->id)->exists();
            })
            ->values()
            ->all();
    }

    /**
     * @param  list<string>  $columns
     */
    private function uniqueKey(object $row, array $columns): ?string
    {
        $values = [];
        foreach ($columns as $column) {
            $value = $row->{$column};
            if ($value === null) {
                return null;
            }
            $values[$column] = $value;
        }

        return json_encode($values, JSON_THROW_ON_ERROR);
    }

    private function normalizeNss(string $nss): string
    {
        return preg_replace('/[\s-]+/', '', $nss) ?? '';
    }
}
