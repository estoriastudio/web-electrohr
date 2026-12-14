<?php

namespace App\Http\Controllers;

use App\Models\LateOvertimeRequest;
use App\Models\ProjectWork;
use App\Services\LateOvertimeRequestService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class LateOvertimeRequestController extends Controller
{
    public function index(LateOvertimeRequestService $service): View|RedirectResponse
    {
        $user = Auth::user();
        if ($user->hasFullAccessScope('hr_overtime')) {
            return redirect()->route('human_resources.worker-assignments.index', ['tab' => 'late_overtime']);
        }

        $requests = LateOvertimeRequest::query()->where('requested_by_user_id', $user->id)
            ->with(['worker', 'projectWork.project'])->latest('id')->paginate(25);
        $recent = $service->recentlyResolved($user);
        $result_summary = $recent->isNotEmpty() ? LateOvertimeRequestService::resultSummary($recent) : null;
        $has_rejections = $recent->contains('status', 'rejected');

        return view('human_resources.late-overtime-requests.index', compact('requests', 'result_summary', 'has_rejections'));
    }

    public function create(): RedirectResponse
    {
        return redirect()->route('human_resources.late-overtime-requests.index');
    }

    public function store(Request $request, LateOvertimeRequestService $service): RedirectResponse
    {
        $data = $request->validateWithBag('lateOvertime', [
            'worker_id' => 'required|integer|min:1',
            'project_work_id' => 'required|integer|min:1',
            'date' => 'required|date_format:Y-m-d|before:today',
            'hours' => 'required|numeric|min:1|max:16',
            'reason' => 'required|string|max:500',
        ], [
            'hours.*' => 'Captura las horas (de 1 a 16).',
            'date.before' => 'Solo se pueden solicitar HE de días anteriores a hoy.',
            'reason.required' => 'Indica el motivo de la solicitud.',
        ], ['date' => 'fecha', 'reason' => 'motivo']);
        $work = ProjectWork::query()->findOrFail($data['project_work_id']);

        try {
            $late = $service->request($work, (int) $data['worker_id'], $data['date'], (float) $data['hours'], $data['reason'], Auth::user());
        } catch (DomainException $exception) {
            return back()->withInput()->withErrors(['worker_id' => $exception->getMessage()], 'lateOvertime');
        }

        return back()->with('success', "Se envió a RH la solicitud de HE fuera de plazo de {$late->worker->first_name} {$late->worker->last_name}.");
    }

    public function resolve(Request $request, LateOvertimeRequestService $service): RedirectResponse
    {
        $data = $request->validateWithBag('lateOvertimeResolution', [
            'request_ids' => 'required|array|min:1',
            'request_ids.*' => 'required|integer|min:1|distinct',
            'action' => 'required|in:approved,rejected',
            'resolution' => 'nullable|required_if:action,rejected|string|max:500',
        ], [
            'request_ids.required' => 'Selecciona al menos una solicitud.',
            'resolution.required_if' => 'Indica el motivo del rechazo.',
        ], ['resolution' => 'nota de RH']);
        $user = Auth::user();
        $requests = LateOvertimeRequest::query()->visibleTo($user, 'hr_overtime', 'authorize')
            ->whereKey($data['request_ids'])->with('worker')->get()->keyBy('id');
        abort_unless($requests->count() === count($data['request_ids']), 404);

        $resolved = collect();
        $failures = [];
        foreach ($data['request_ids'] as $id) {
            try {
                $resolved->push($service->resolve((int) $id, $data['action'], $data['resolution'] ?? null, $user));
            } catch (DomainException $exception) {
                $late = $requests->get($id);
                $failures[] = "{$late->worker->first_name} {$late->worker->last_name} {$late->date->format('d/m')}: {$exception->getMessage()}";
            }
        }
        $service->notifyRequesters($resolved, $user);

        $total = count($data['request_ids']);
        if ($resolved->isEmpty()) {
            return back()->with('error', $total === 1 ? $failures[0] : 'No se aplicó ninguna solicitud. '.implode(' ', $failures));
        }

        $verb = $data['action'] === 'approved' ? 'aprobaron' : 'rechazaron';
        $response = back()->with('success', "Se {$verb} {$resolved->count()} de {$total} solicitud(es) de HE fuera de plazo.");

        return $failures === [] ? $response : $response->with('info', 'No se aplicaron: '.implode('; ', $failures));
    }
}
