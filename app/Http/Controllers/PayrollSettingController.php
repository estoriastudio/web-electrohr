<?php

namespace App\Http\Controllers;

use App\Models\Notification;
use App\Models\PayrollSetting;
use App\Services\NotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PayrollSettingController extends Controller
{
    private const array SETTING_FIELDS = [
        'overtime_deadline_hour',
        'sunday_divisor',
        'sunday_bonus',
        'day_off_a_pct',
        'day_off_b_pct',
        'day_off_c_pct',
        'savings_payout_day',
    ];

    public function __construct(private NotificationService $notification) {}

    public function index(): View
    {
        $setting = PayrollSetting::current();
        $changeHistory = Notification::query()
            ->with('user')
            ->where('type', class_basename(PayrollSetting::class))
            ->where('model_id', (string) $setting->id)
            ->latest()
            ->get();

        $incentiveRates = collect(config('payroll.incentive_rates.incentive', []))
            ->map(fn ($rate) => (float) $rate * 100)
            ->all();
        $incentiveRates['N/A'] = 0;

        return view('human_resources.payroll-settings.index', compact('setting', 'changeHistory', 'incentiveRates'));
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'overtime_deadline_hour' => ['required', 'integer', 'between:0,23'],
            'sunday_divisor' => ['required', 'numeric', 'min:1'],
            'sunday_bonus' => ['required', 'numeric', 'min:0'],
            'day_off_a_pct' => ['nullable', 'numeric', 'between:0,100'],
            'day_off_b_pct' => ['nullable', 'numeric', 'between:0,100'],
            'day_off_c_pct' => ['nullable', 'numeric', 'between:0,100'],
            'savings_payout_day' => ['required', 'date_format:m-d'],
            'change_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $setting = PayrollSetting::current();
        $changes = [];

        foreach (self::SETTING_FIELDS as $field) {
            if (! array_key_exists($field, $validated)) {
                continue;
            }

            $current_value = $this->normalizedValue($field, $setting->getAttribute($field));
            $new_value = $this->normalizedValue($field, $validated[$field]);
            if ($current_value !== $new_value) {
                $changes[$field] = $validated[$field];
            }
        }

        if ($changes === []) {
            return redirect()->route('human_resources.payroll-settings.index')
                ->with('info', 'No hubo cambios en la configuración de nómina.');
        }

        if (! filled($validated['change_reason'] ?? null)) {
            throw ValidationException::withMessages([
                'change_reason' => 'Indica el motivo de los cambios.',
            ]);
        }

        $before = $this->settingSummary($setting);
        $setting->fill($changes);
        $setting->updated_by_user_id = Auth::id();
        $setting->change_reason = $validated['change_reason'];
        $setting->save();

        $after = $this->settingSummary($setting);
        $this->notification->send([
            'type' => class_basename(PayrollSetting::class),
            'action_by' => Auth::id(),
            'model_action' => 'update',
            'model_id' => $setting->id,
            'data' => 'actualizó la configuración de nómina. Antes: '.$before.' · Después: '.$after.' · Motivo: '.$setting->change_reason,
        ]);

        return redirect()->route('human_resources.payroll-settings.index')
            ->with('success', 'Configuración de nómina actualizada correctamente.');
    }

    private function normalizedValue(string $field, mixed $value): mixed
    {
        if ($value === null) {
            return null;
        }

        return match ($field) {
            'overtime_deadline_hour' => (int) $value,
            'sunday_divisor', 'sunday_bonus', 'day_off_a_pct', 'day_off_b_pct', 'day_off_c_pct' => number_format((float) $value, 2, '.', ''),
            default => (string) $value,
        };
    }

    private function settingSummary(PayrollSetting $setting): string
    {
        $percentage = fn (?string $value): string => $value === null ? 'por definir' : $this->formattedNumber((float) $value);
        $hour = str_pad((string) $setting->overtime_deadline_hour, 2, '0', STR_PAD_LEFT).':00';

        return 'Libranza A '.$percentage($setting->day_off_a_pct).' %, B '.$percentage($setting->day_off_b_pct)
            .' %, C '.$percentage($setting->day_off_c_pct).' % · domingo sueldo ÷ '.$this->formattedNumber((float) $setting->sunday_divisor)
            .' + $'.$this->formattedNumber((float) $setting->sunday_bonus).' · caja de ahorro '.$setting->savings_payout_day
            .' · HE hasta las '.$hour;
    }

    private function formattedNumber(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ','), '0'), '.');
    }
}
