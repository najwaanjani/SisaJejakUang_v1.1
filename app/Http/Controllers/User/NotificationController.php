<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Services\NotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class NotificationController extends Controller
{
    public function index(Request $request): Response
    {
        $uid = (int) $request->user()->id;
        $pdo = $this->pdo();

        return Inertia::render('User/Notifications', [
            'notifications' => NotificationService::list($pdo, $uid),
        ]);
    }

    public function markRead(Request $request, int $id): RedirectResponse
    {
        $uid = (int) $request->user()->id;
        if (!NotificationService::markRead($this->pdo(), $uid, $id)) {
            return back()->with('error', 'Notifikasi tidak ditemukan.');
        }

        return back()->with('success', 'Notifikasi ditandai sudah dibaca.');
    }

    public function markAllRead(Request $request): RedirectResponse
    {
        NotificationService::markAllRead($this->pdo(), (int) $request->user()->id);

        return back()->with('success', 'Semua notifikasi ditandai sudah dibaca.');
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $uid = (int) $request->user()->id;
        if (!NotificationService::delete($this->pdo(), $uid, $id)) {
            return back()->with('error', 'Notifikasi tidak ditemukan.');
        }

        return back()->with('info', 'Notifikasi berhasil dihapus.');
    }
}
