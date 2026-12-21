<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Services\BudgetPeriodService;
use App\Services\DashboardService;
use App\Services\FinancialHealthService;
use App\Services\PemasukanService;
use App\Services\TingkatService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request): Response
    {
        $uid = (int) $request->user()->id;
        $pdo = $this->pdo();

        TingkatService::ensureDefaults($pdo, $uid);
        PemasukanService::ensureScheduledIncomes($pdo, $uid);
        BudgetPeriodService::ensureForUser($pdo, $uid);

        return Inertia::render('User/Dashboard', [
            'overview' => DashboardService::userOverview($pdo, $uid),
            'health' => FinancialHealthService::forUser($pdo, $uid),
        ]);
    }
}
