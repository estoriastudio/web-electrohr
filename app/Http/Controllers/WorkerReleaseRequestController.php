<?php

namespace App\Http\Controllers;

use App\Models\Worker;
use App\Models\WorkerReleaseRequest;
use App\Services\WorkerReleaseRequestService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class WorkerReleaseRequestController extends Controller
{
    public function index(): View|RedirectResponse
    {
        $user = Auth::user();
        if ($user->hasFullAccessScope('hr_release_requests')) {
            return redirect()->route('human_resources.worker-assignments.index', ['tab' => 'releases']);
        }

        $own = WorkerReleaseRequest::query()->where('requested_by_user_id', $user->id);
        $releases = (clone $own)->with(['worker.currentAssignment', 'projectWork.project'])
            ->latest('id')->paginate(25);
        $recent = $own->where('resolved_at', '>=', now()->subDays(2))
            ->with('worker')->latest('resolved_at')->get();
        $result_summary = $recent->isNotEmpty() ? WorkerReleaseRequestService::resultSummary($recent) : null;
        $has_rejections = $recent->contains('status', 'rejected');

        return view('human_resources.release-requests.index', compact('releases', 'result_summary', 'has_rejections'));
    }

    public function create(): RedirectResponse
    {
        return redirect()->route('human_resources.release-requests.index');
    }

    public function store(Request $request, WorkerReleaseRequestService $service): RedirectResponse
    {
        $data = $request->validateWithBag('releaseRequest', [
            'worker_ids' => 'required|array|min:1',
            'worker_ids.*' => 'required|integer|min:1|distinct',
            'last_day' => 'required|date_format:Y-m-d|before_or_equal:today',
            'reason' => 'required|in:moved,quit,other',
            'note' => 'nullable|string|max:500',
        ], [
            'worker_ids.required' => 'Selecciona al menos una persona.',
            'last_day.required' => 'Indica el último día en la Obra.',
            'last_day.before_or_equal' => 'El último día no puede ser futuro.',
        ]);
        $user = Auth::user();
        $workers = Worker::query()->visibleTo($user, 'hr_workers')->whereKey($data['worker_ids'])->get()->keyBy('id');
        $failures = [];
        $count = 0;
        foreach ($data['worker_ids'] as $worker_id) {
            try {
                $service->report((int) $worker_id, $data, $user);
                $count++;
            } catch (DomainException $exception) {
                $worker = $workers->get($worker_id);
                $name = $worker ? "{$worker->first_name} {$worker->last_name}" : "Persona #{$worker_id}";
                $failures[] = "{$name}: {$exception->getMessage()}";
            }
        }

        if ($count === 0) {
            return back()->withInput()->withErrors(['worker_ids' => implode(' ', $failures)], 'releaseRequest');
        }

        $response = back()->with('success', "Se enviaron {$count} aviso(s) de salida a RH.");

        return $failures === [] ? $response : $response->with('info', implode(' ', $failures));
    }

    public function resolve(Request $request, WorkerReleaseRequestService $service): RedirectResponse
    {
        $data = $request->validateWithBag('releaseResolution', [
            'release_ids' => 'required|array|min:1',
            'release_ids.*' => 'required|integer|min:1|distinct',
            'action' => 'required|in:reassigned,terminated,unassigned,rejected',
            'project_work_id' => 'exclude_unless:action,reassigned|required|exists:project_works,id',
            'start_date' => 'exclude_unless:action,reassigned|required|date_format:Y-m-d',
            'termination_type' => 'exclude_unless:action,terminated|required|in:resignation,dismissal,rest',
            'termination_reason' => 'exclude_unless:action,terminated|nullable|string|max:248',
            'resolution' => 'exclude_unless:action,rejected|required|string|max:500',
        ]);
        if (count($data['release_ids']) > 1 && in_array($data['action'], ['reassigned', 'terminated'], true)) {
            return back()->withInput()->with('error', 'Esta acción solo se puede aplicar a un aviso a la vez.');
        }
        if ($data['action'] === 'reassigned') {
            $this->visibleProjectWorks('hr_assignments', 'update')->findOrFail($data['project_work_id']);
        }

        $user = Auth::user();
        $releases = WorkerReleaseRequest::query()->visibleTo($user, 'hr_release_requests', 'authorize')
            ->whereKey($data['release_ids'])->get();
        abort_unless($releases->count() === count($data['release_ids']), 404);

        try {
            $service->resolve($releases, $data['action'], $data, $user);
        } catch (DomainException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return back()->with('success', "Se resolvieron {$releases->count()} aviso(s) de salida.");
    }
}
