<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureSuperAdmin
{
    /**
     * Memastikan pengguna terautentikasi adalah Super Admin (role = 'admin' & is_super_admin = true).
     */
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if (!$user || $user->role !== 'admin' || !$user->is_super_admin) {
            if ($request->expectsJson()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Hanya Super Admin yang berhak melakukan aksi ini.',
                ], 403);
            }
            abort(403, 'Hanya Super Admin yang berhak melakukan aksi ini.');
        }

        return $next($request);
    }
}
