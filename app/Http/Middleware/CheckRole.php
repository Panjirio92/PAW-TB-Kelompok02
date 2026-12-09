<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Membatasi akses rute berdasarkan kolom users.role.
 *
 * Contoh pemakaian di routes/web.php:
 *   ->middleware('role:pemilik')        → hanya pemilik
 *   ->middleware('role:pemilik,staf')   → pemilik atau staf
 *   ->middleware('role:pelanggan,tamu') → pelanggan ATAU pengunjung tanpa login
 *                                          (staf & pemilik tetap ditolak)
 */
class CheckRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        // Belum login: boleh lanjut hanya jika rute mengizinkan "tamu"
        if (! $user) {
            return in_array('tamu', $roles, true)
                ? $next($request)
                : redirect()->route('login');
        }

        // Role tidak termasuk yang diizinkan → 403 Forbidden
        if (! in_array($user->role, $roles, true)) {
            abort(403, 'Anda tidak memiliki hak akses ke halaman ini.');
        }

        return $next($request);
    }
}
