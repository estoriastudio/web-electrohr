<?php

namespace App\Http\Controllers;

use App\Models\AttendanceUnlock;
use App\Models\ProjectWork;
use App\Services\DailyAttendanceService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AttendanceDayReleaseController extends Controller
{
    public function index(): View
    {
        return view('human_resources.daily-attendance.index');
    }

    public function unlock(Request $request, ProjectWork $projectWork, DailyAttendanceService $attendance): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($attendance->works($actor, 'update')->whereKey($projectWork->id)->exists(), 403);
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $attendance->grant($projectWork, $data['date'], $data['reason'], $actor);
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Se habilitó la captura por 24 horas.');
    }

    public function revoke(Request $request, AttendanceUnlock $attendanceUnlock, DailyAttendanceService $attendance): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($attendance->works($actor, 'update')->whereKey($attendanceUnlock->project_work_id)->exists(), 403);

        try {
            $attendance->revoke($attendanceUnlock, $actor);
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Se retiró la habilitación de captura.');
    }
}
