<?php

namespace App\Http\Controllers;

use App\Models\ProjectWork;
use App\Services\WorkerOvertimeService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class WorkerOvertimeController extends Controller
{
    public function release(Request $request, ProjectWork $projectWork, WorkerOvertimeService $overtime): RedirectResponse
    {
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today']], [], ['date' => 'fecha']);
        $destination = to_route('human_resources.daily-attendance.index', ['obra' => $projectWork->id, 'fecha' => $data['date']]);

        try {
            $overtime->release($projectWork, $data['date'], $request->user());
        } catch (DomainException $exception) {
            return $destination->with('error', $exception->getMessage());
        }

        return $destination->with('success', 'Se liberaron las horas extra.');
    }
}
