<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureAdmin
{
    /**
     * Memastikan pengguna terautentikasi berstatus role = 'admin' di database.
     */
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if (!$user || $user->role !== 'admin') {
            if ($request->expectsJson() || $request->is('chat/*', 'admin/users/*/summary')) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Akses khusus administrator.',
                ], 403);
            }
            abort(403, 'Akses khusus administrator.');
        }

        return $next($request);
    }
}
