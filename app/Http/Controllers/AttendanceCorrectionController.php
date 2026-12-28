<?php

namespace App\Http\Controllers;

use App\Models\AttendanceCorrection;
use App\Models\Worker;
use App\Models\WorkerAttendance;
use App\Services\AttendanceCorrectionService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AttendanceCorrectionController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        if ($user->can('hr_corrections.authorize') || ! $user->can('hr_corrections.create')) {
            return redirect()->route('human_resources.worker-assignments.index', ['tab' => 'corrections']);
        }

        $corrections = AttendanceCorrection::query()
            ->where('requested_by_user_id', $user->id)
            ->with(['worker', 'projectWork.project', 'resolvedBy'])
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('human_resources.attendance-corrections.index', compact('corrections'));
    }

    public function create(): RedirectResponse
    {
        return redirect()->route('human_resources.attendance-corrections.index');
    }

    public function store(Request $request, AttendanceCorrectionService $corrections): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', 'in:change,retro'],
            'worker_id' => ['required', 'integer', 'exists:workers,id'],
            'project_work_id' => ['required', 'integer', 'exists:project_works,id'],
            'dates' => ['required', 'array', 'min:1'],
            'dates.*' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'distinct'],
            'new_incident' => ['required', 'string', 'in:'.implode(',', array_keys(WorkerAttendance::INCIDENTS))],
            'reason' => ['required', 'string', 'max:500'],
        ], [], [
            'worker_id' => 'trabajador',
            'project_work_id' => 'Obra',
            'dates' => 'fechas',
            'new_incident' => 'incidencia solicitada',
            'reason' => 'motivo',
        ]);
        if ($data['type'] === 'change' && count($data['dates']) !== 1) {
            return back()->withInput()->withErrors(['dates' => 'Una corrección de captura debe corresponder a un solo día.']);
        }

        try {
            $corrections->request(
                Worker::query()->findOrFail($data['worker_id']),
                $this->visibleProjectWorks('hr_corrections', 'create')->findOrFail($data['project_work_id']),
                $data['type'],
                $data['dates'],
                $data['new_incident'],
                $data['reason'],
                $request->user(),
            );
        } catch (DomainException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Se envió la corrección a RH para su resolución.');
    }

    public function resolve(Request $request, AttendanceCorrectionService $corrections): RedirectResponse
    {
        $data = $request->validate([
            'correction_ids' => ['required', 'array', 'min:1'],
            'correction_ids.*' => ['required', 'integer', 'distinct', 'exists:attendance_corrections,id'],
            'action' => ['required', 'in:approved,rejected'],
            'resolution' => ['required', 'string', 'max:500'],
        ], [], [
            'correction_ids' => 'selección de correcciones',
            'resolution' => 'resolución de RH',
        ]);
        $visible = AttendanceCorrection::query()->visibleTo($request->user(), 'hr_corrections', 'authorize');
        $applied = [];
        $errors = [];

        foreach ($data['correction_ids'] as $id) {
            $correction = (clone $visible)->with(['worker', 'projectWork', 'requestedBy'])->find($id);
            if (! $correction) {
                $errors[] = "Corrección {$id}: no está disponible.";

                continue;
            }
            try {
                $applied[] = $corrections->resolve($correction, $data['action'], $data['resolution'], $request->user());
            } catch (DomainException $exception) {
                $errors[] = "{$correction->worker->first_name} {$correction->worker->last_name}: {$exception->getMessage()}";
            }
        }

        if ($applied === []) {
            return back()->withInput()->with('error', 'No se resolvió ninguna corrección. '.implode(' ', $errors));
        }

        $corrections->notifyRequesters($applied, $request->user());
        $redirect = ($request->input('return_to') === 'controls' ? back() : redirect()->to($this->inboxUrl('corrections')))
            ->with('success', 'Se resolvieron '.count($applied).' corrección(es).');
        if ($errors !== []) {
            $redirect->with('info', 'No se aplicó a: '.implode(' ', $errors));
        }

        return $redirect;
    }
}
