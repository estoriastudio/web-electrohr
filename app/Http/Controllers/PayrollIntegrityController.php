<?php

namespace App\Http\Controllers;

use App\Services\PayrollIntegrityService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PayrollIntegrityController extends Controller
{
    public function index(Request $request, PayrollIntegrityService $integrity): View
    {
        $request->validate(['verify' => ['nullable', 'boolean']]);
        $checks = $request->boolean('verify') ? $integrity->verify() : null;

        return view('human_resources.payroll.integrity', compact('checks'));
    }
}
