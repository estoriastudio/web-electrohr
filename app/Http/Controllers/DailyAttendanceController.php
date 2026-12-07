<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

class DailyAttendanceController extends Controller
{
    public function general(Request $request): View
    {
        $actor = $request->user();
        abort_unless($actor?->can('hr_attendances.update')
            && $actor->hasFullAccessScope('hr_attendances', 'update'), 403);

        $filters = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'project_id' => ['nullable', 'integer', 'exists:projects,id'],
            'project_work_id' => ['nullable', 'integer', 'exists:project_works,id'],
            'worker_group_id' => ['nullable', 'integer', 'exists:worker_groups,id'],
            'position_category_id' => ['nullable', 'integer', 'exists:position_categories,id'],
            'state' => ['nullable', 'in:pending,captured,blocked'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        return view('human_resources.daily-attendance.general', compact('filters'));
    }
}
