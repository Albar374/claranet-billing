<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;

/**
 * API staf (/api/staff, /api/teknisi): token Sanctum harus milik user billing yang aktif.
 * Pelanggan juga memakai Sanctum (/api/pelanggan) — tanpa cek ini token pelanggan
 * bisa memanggil endpoint staf dengan id yang kebetulan sama.
 */
class EnsureStaffUser
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if (!$user instanceof User) {
            return response()->json(['message' => 'Token bukan milik akun staf.'], 403);
        }
        if (!$user->is_active) {
            $user->currentAccessToken()?->delete();
            return response()->json(['message' => 'Akun Anda dinonaktifkan.'], 401);
        }

        return $next($request);
    }
}
