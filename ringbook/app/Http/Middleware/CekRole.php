<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware CekRole: membatasi akses halaman berdasarkan role user.
 * Jika role tidak sesuai → HTTP 403 Forbidden (NFR-02).
 *
 * Pemakaian di route: ->middleware('cek.role:admin') atau ->middleware('cek.role:member,pelatih')
 */
class CekRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        // Pastikan user sudah login
        if (!$request->user()) {
            return redirect()->route('login');
        }

        // Cek apakah role user termasuk dalam daftar role yang diizinkan
        if (!in_array($request->user()->role, $roles)) {
            abort(403, 'Anda tidak memiliki akses ke halaman ini.');
        }

        return $next($request);
    }
}
