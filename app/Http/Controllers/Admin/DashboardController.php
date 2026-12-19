<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SystemLog;
use App\Services\DashboardService;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Admin/Dashboard', [
            'overview' => DashboardService::adminOverview($this->pdo()),
            'recentLogs' => SystemLog::orderByDesc('id')->limit(5)->get()->toArray(),
        ]);
    }
}
