<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AdminRoleService;
use App\Services\DashboardService;
use App\Services\SystemLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class UserAuditController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Admin/Users', [
            'users' => DashboardService::adminUsers($this->pdo()),
        ]);
    }

    public function summary(Request $request, User $user): JsonResponse
    {
        $pdo = $this->pdo();
        $summary = DashboardService::adminUserSummary($pdo, (int) $user->id);
        $actorName = (string) ($request->user()->name ?: $request->user()->email ?: 'Admin');
        SystemLogger::write($pdo, $actorName, "Membuka ringkasan finansial user \"{$summary['name']}\".");

        return response()->json([
            'status' => 'success',
            'data' => $summary,
        ]);
    }

    public function promote(Request $request, User $user): RedirectResponse
    {
        $actorId = (int) $request->user()->id;
        $targetId = (int) $user->id;

        return $this->runMutation(function () use ($actorId, $targetId) {
            $promoted = AdminRoleService::promote($this->pdo(), $actorId, $targetId);
            return back()->with('success', $promoted['name'] . ' berhasil diangkat menjadi admin.');
        }, 'Pengguna berhasil diangkat menjadi admin.');
    }
}
