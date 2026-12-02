<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

class StaffMovementsReportController extends Controller
{
    public function index(): View
    {
        return view('human_resources.reports.staff-movements');
    }
}
