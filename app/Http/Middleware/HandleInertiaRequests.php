<?php

namespace App\Http\Middleware;

use App\Services\ChatService;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Defines the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return array_merge(parent::share($request), [
            'auth' => [
                'user' => $user ? [
                    'id' => (int) $user->id,
                    'name' => (string) $user->name,
                    'email' => (string) $user->email,
                    'role' => (string) $user->role,
                    'is_super_admin' => (bool) $user->is_super_admin,
                ] : null,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'info' => fn () => $request->session()->get('info'),
                'warning' => fn () => $request->session()->get('warning'),
                'new_notifications' => fn () => $request->session()->get('new_notifications', []),
            ],
            'badges' => function () use ($user) {
                if (!$user) {
                    return null;
                }
                $pdo = DB::connection()->getPdo();
                return [
                    'unread_notifications' => NotificationService::unreadCount($pdo, (int) $user->id),
                    'unread_chat_user' => $user->role === 'user'
                        ? ChatService::unreadForUser($pdo, (int) $user->id)
                        : 0,
                    'unread_chat_admin' => $user->role === 'admin'
                        ? (int) collect(ChatService::conversations($pdo))->sum('unread_count')
                        : 0,
                ];
            },
        ]);
    }
}
