<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    /**
     * Tolak pengguna yang sudah login apabila status akunnya nonaktif (is_active = false).
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user() || ! $request->user()->isActiveAccount()) {
            abort(403, 'Akun Anda sedang dinonaktifkan.');
        }

        return $next($request);
    }
}
