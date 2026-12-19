<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SystemLog;
use Inertia\Inertia;
use Inertia\Response;

class LogController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Admin/Logs', [
            'logs' => SystemLog::orderByDesc('id')->paginate(10)->withQueryString(),
        ]);
    }
}
