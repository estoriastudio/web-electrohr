<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

class HumanResourcesAuditLogController extends Controller
{
    public function index(): View
    {
        return view('human_resources.audit-log');
    }
}
