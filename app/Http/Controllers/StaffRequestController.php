<?php

namespace App\Http\Controllers;

use App\Models\ProjectWork;
use App\Models\StaffRequest;
use App\Models\StaffRequestLine;
use App\Services\StaffRequestService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StaffRequestController extends Controller
{
    public function index(): View|RedirectResponse
    {
        if (! Auth::user()->can('hr_staff_requests.create')) {
            return redirect()->route('human_resources.worker-assignments.index', ['tab' => 'pending']);
        }

        return view('human_resources.staff-requests.index');
    }

    public function create(): RedirectResponse
    {
        return redirect()->route('human_resources.staff-requests.index');
    }

    public function store(Request $request, StaffRequestService $staffRequestService): RedirectResponse
    {
        abort_unless(Auth::user()->can('hr_staff_requests.create'), 403);
        $data = $request->validate([
            'project_work_id' => 'required|exists:project_works,id',
            'start_date' => 'required|date',
            'worker_ids' => 'required|array|min:1',
            'worker_ids.*' => [
                'required',
                'integer',
                Rule::exists('workers', 'id')->where(fn ($query) => $query->whereIn('status', ['active', 'pre_registered'])),
            ],
        ]);
        $projectWork = $this->visibleProjectWorks('hr_staff_requests', 'create')
            ->findOrFail($data['project_work_id']);

        try {
            $staffRequest = $staffRequestService->ensureDraft(Auth::user(), $projectWork, $data['start_date']);
            $staffRequestService->addWorkers($staffRequest, $data['worker_ids'], Auth::user());
        } catch (DomainException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()->route('human_resources.staff-requests.index', ['project_work_id' => $projectWork->id])
            ->with('success', 'Se agregó personal al borrador.');
    }

    public function show(StaffRequest $staffRequest): View
    {
        $this->authorizeAccess($staffRequest, 'hr_staff_requests');
        $staffRequest->load([
            'projectWork.project',
            'requestedBy',
            'lines.worker.positionCategory',
            'lines.workerGroup',
            'lines.workerAssignment',
            'lines.resolvedBy',
        ]);

        return view('human_resources.staff-requests.show', compact('staffRequest'));
    }

    public function update(Request $request, StaffRequest $staffRequest, StaffRequestService $staffRequestService): RedirectResponse
    {
        $this->authorizeAccess($staffRequest, 'hr_staff_requests', 'create');
        $data = $request->validate(['start_date' => 'required|date']);

        try {
            $staffRequestService->updateDraft($staffRequest, $data['start_date'], Auth::user());
        } catch (DomainException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()->route('human_resources.staff-requests.index', ['project_work_id' => $staffRequest->project_work_id])
            ->with('success', 'Se actualizó el borrador.');
    }

    public function destroy(StaffRequest $staffRequest, StaffRequestService $staffRequestService): RedirectResponse
    {
        $this->authorizeAccess($staffRequest, 'hr_staff_requests', 'create');

        try {
            $staffRequestService->deleteDraft($staffRequest, Auth::user());
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()->route('human_resources.staff-requests.index')
            ->with('success', 'Se descartó el borrador.');
    }

    public function send(StaffRequest $staffRequest, StaffRequestService $staffRequestService): RedirectResponse
    {
        $this->authorizeAccess($staffRequest, 'hr_staff_requests', 'create');

        try {
            $staffRequestService->send($staffRequest, Auth::user());
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()->route('human_resources.staff-requests.index', ['project_work_id' => $staffRequest->project_work_id])
            ->with('success', 'La solicitud se envió a RH.');
    }

    public function withdraw(StaffRequestLine $staffRequestLine, StaffRequestService $staffRequestService): RedirectResponse
    {
        $this->authorizeAccess($staffRequestLine->staffRequest, 'hr_staff_requests', 'create');

        try {
            $staffRequestService->withdraw($staffRequestLine, Auth::user());
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Se retiró a la persona de la solicitud.');
    }

    public function approve(StaffRequest $staffRequest, StaffRequestService $staffRequestService): RedirectResponse
    {
        $this->authorizeAccess($staffRequest, 'hr_staff_requests', 'authorize');

        try {
            $result = $staffRequestService->approveRequest($staffRequest, Auth::user());
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        $message = "Visto bueno: {$result['approved']} aprobado(s), {$result['conflicts']} a Conflictos.";

        return back()->with($result['approved'] > 0 ? 'success' : 'info', $message);
    }

    public function rejectLine(Request $request, StaffRequestLine $staffRequestLine, StaffRequestService $staffRequestService): RedirectResponse
    {
        $this->authorizeAccess($staffRequestLine->staffRequest, 'hr_staff_requests', 'authorize');
        $data = $request->validate(['resolution' => 'required|string|max:500']);

        try {
            $staffRequestService->rejectLine($staffRequestLine, $data['resolution'], Auth::user());
        } catch (DomainException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Se rechazó a la persona.');
    }

    public function rejectRequest(Request $request, StaffRequest $staffRequest, StaffRequestService $staffRequestService): RedirectResponse
    {
        $this->authorizeAccess($staffRequest, 'hr_staff_requests', 'authorize');
        $data = $request->validate(['resolution' => 'required|string|max:500']);

        try {
            $count = $staffRequestService->rejectRequest($staffRequest, $data['resolution'], Auth::user());
        } catch (DomainException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return back()->with($count > 0 ? 'success' : 'info', $count > 0 ? 'Se rechazó la solicitud.' : 'La solicitud ya no tiene personas pendientes.');
    }

    public function resolveConflict(Request $request, StaffRequestLine $staffRequestLine, StaffRequestService $staffRequestService): RedirectResponse
    {
        $this->authorizeAccess($staffRequestLine->staffRequest, 'hr_staff_requests', 'authorize');
        $data = $request->validate([
            'resolution' => 'required|in:assign_here,leave,other_work',
            'project_work_id' => 'nullable|required_if:resolution,other_work|exists:project_works,id',
            'start_date' => 'nullable|required_if:resolution,other_work|date',
        ]);

        if ($data['resolution'] === 'other_work') {
            $this->visibleProjectWorks('hr_assignments', 'update')->findOrFail($data['project_work_id']);
        }

        try {
            $staffRequestService->resolveConflict(
                $staffRequestLine,
                $data['resolution'],
                isset($data['project_work_id']) ? (int) $data['project_work_id'] : null,
                $data['start_date'] ?? null,
                Auth::user(),
            );
        } catch (DomainException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Se resolvió el conflicto de personal.');
    }
}
