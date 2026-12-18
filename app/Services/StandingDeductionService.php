<?php

namespace App\Services;

use App\Models\StandingDeduction;
use App\Models\User;
use App\Models\Worker;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Descuentos fijos semanales (pensión alimenticia, Infonavit, caja de ahorro).
 * Un cambio cierra el descuento vigente y abre otro desde el periodo actual,
 * con motivo y aviso en la bitácora. La nómina los toma por periodo.
 */
class StandingDeductionService
{
    public function __construct(private readonly NotificationService $notification) {}

    /** @return array<string, float> Monto semanal vigente por tipo (0 si no tiene). */
    public function currentAmounts(Worker $worker): array
    {
        $current = $worker->standingDeductions()->forPeriod($this->period())->get()->keyBy('type');

        return collect(StandingDeduction::LABELS)
            ->map(fn (string $label, string $type) => (float) ($current->get($type)?->weekly_amount ?? 0))
            ->all();
    }

    /**
     * Aplica los montos indicados (solo los tipos presentes en $amounts). Devuelve si hubo cambios.
     *
     * @param  array<string, float|int|string>  $amounts
     */
    public function apply(Worker $worker, array $amounts, ?string $reason, User $actor, string $reasonField = 'reason'): bool
    {
        $period = $this->period();

        return DB::transaction(function () use ($worker, $amounts, $reason, $actor, $reasonField, $period): bool {
            $worker = Worker::query()->lockForUpdate()->findOrFail($worker->id);
            $current = $worker->standingDeductions()->forPeriod($period)->get()->keyBy('type');
            $changed = false;

            foreach (StandingDeduction::LABELS as $type => $label) {
                if (! array_key_exists($type, $amounts)) {
                    continue;
                }
                $previous = $current->get($type);
                $before = (int) round(($previous?->weekly_amount ?? 0) * 100);
                $after = (int) round((float) $amounts[$type] * 100);
                if ($before === $after) {
                    continue;
                }
                if (blank($reason)) {
                    throw ValidationException::withMessages([$reasonField => 'Escribe el motivo del cambio.']);
                }

                $previous?->update(['until_period_start' => $period->toDateString()]);
                $next = $after > 0 ? $worker->standingDeductions()->create([
                    'type' => $type, 'weekly_amount' => $after / 100, 'from_period_start' => $period->toDateString(),
                    'reason' => $reason, 'created_by_user_id' => $actor->id,
                ]) : null;

                $old = number_format($before / 100, 2);
                $new = number_format($after / 100, 2);
                $this->notification->send([
                    'type' => 'StandingDeduction', 'action_by' => $actor->id,
                    'model_action' => $previous ? 'update' : 'create', 'model_id' => ($next ?? $previous)->id,
                    'data' => "cambió los descuentos fijos de {$worker->fullName()}. {$label}: \${$old} por semana → \${$new} por semana desde {$period->toDateString()}. Motivo: {$reason}",
                ]);
                $changed = true;
            }

            return $changed;
        }, 3);
    }

    private function period(): Carbon
    {
        return today()->startOfWeek(Carbon::FRIDAY);
    }
}
