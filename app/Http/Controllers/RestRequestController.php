<?php

namespace App\Http\Controllers;

use App\Models\RestRequest;
use App\Services\RestRequestService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class RestRequestController extends Controller
{
    public function index(Request $request, RestRequestService $rests): View|RedirectResponse
    {
        $user = Auth::user();
        if ($user->can('hr_rest_requests.authorize') || ! $user->can('hr_rest_requests.create')) {
            return redirect()->route('human_resources.worker-assignments.index', ['tab' => 'rests']);
        }

        $requests = RestRequest::query()
            ->where('proposed_by_user_id', $user->id)
            ->with(['worker', 'projectWork.project', 'resolvedBy'])
            ->latest('id')
            ->paginate(25)
            ->withQueryString();
        $last_rest = $requests->getCollection()->mapWithKeys(fn (RestRequest $rest): array => [
            $rest->id => $rests->lastRest($rest->worker),
        ]);

        return view('human_resources.rest-requests.index', compact('requests', 'last_rest', 'rests'));
    }

    public function create(): RedirectResponse
    {
        return redirect()->route('human_resources.rest-requests.index');
    }

    public function store(Request $request, RestRequestService $rests): RedirectResponse
    {
        $data = $request->validate([
            'project_work_id' => ['required', 'integer', 'exists:project_works,id'],
            'worker_ids' => ['required', 'array', 'min:1'],
            'worker_ids.*' => ['required', 'integer', 'distinct', 'exists:workers,id'],
            'dates' => ['required', 'array', 'min:1'],
            'dates.*' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'distinct'],
            'reason' => ['nullable', 'string', 'max:255'],
            'return_to_worker' => ['nullable', 'boolean'],
            'return_to_workers' => ['nullable', 'boolean'],
        ]);
        $work = $this->visibleProjectWorks('hr_rest_requests', 'create')->findOrFail($data['project_work_id']);
        $results = $rests->propose($work, $data['worker_ids'], $data['dates'], $data['reason'] ?? null, $request->user());
        $redirect = ! empty($data['return_to_worker']) && count($data['worker_ids']) === 1
            ? redirect()->route('human_resources.workers.show', $data['worker_ids'][0])
            : (! empty($data['return_to_workers'])
                ? back()
                : redirect()->route('human_resources.rest-requests.index'));

        if ($results['created'] === 0) {
            return $redirect->withInput()->with('error', 'No se creó ninguna propuesta. '.$results['errors']->implode(' '));
        }

        $redirect->with('success', "Se propuso descanso para {$results['created']} trabajador(es).");
        if ($results['errors']->isNotEmpty()) {
            $redirect->with('info', 'No se aplicó a: '.$results['errors']->implode(' '));
        }

        return $redirect;
    }

    public function resolve(Request $request, RestRequestService $rests): RedirectResponse
    {
        $data = $request->validate([
            'request_ids' => ['required', 'array', 'min:1'],
            'request_ids.*' => ['required', 'integer', 'distinct', 'exists:rest_requests,id'],
            'action' => ['required', 'in:approved,rejected'],
            'resolution' => ['required_if:action,rejected', 'nullable', 'string', 'max:500'],
        ]);
        $visible = RestRequest::query()->visibleTo($request->user(), 'hr_rest_requests', 'authorize');
        $applied = [];
        $errors = [];

        foreach ($data['request_ids'] as $id) {
            $rest = (clone $visible)->with('worker')->find($id);
            if (! $rest) {
                $errors[] = "Solicitud {$id}: no está disponible.";

                continue;
            }
            try {
                $applied[] = $rests->resolve($rest, $data['action'], $data['resolution'] ?? null, $request->user());
            } catch (DomainException $exception) {
                $errors[] = "{$rest->worker->first_name} {$rest->worker->last_name}: {$exception->getMessage()}";
            }
        }

        if ($applied === []) {
            return back()->withInput()->with('error', 'No se resolvió ninguna propuesta. '.implode(' ', $errors));
        }

        $rests->notifyRequesters($applied, $request->user());
        $redirect = redirect()->route('human_resources.worker-assignments.index', ['tab' => 'rests'])
            ->with('success', 'Se resolvieron '.count($applied).' propuesta(s) de descanso.');
        if ($errors !== []) {
            $redirect->with('info', 'No se aplicó a: '.implode(' ', $errors));
        }

        return $redirect;
    }
}
