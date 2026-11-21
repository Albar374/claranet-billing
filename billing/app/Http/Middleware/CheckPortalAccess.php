<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;

class CheckPortalAccess
{
    /**
     * Route portal teknisi yang khusus alur ISP (gudang ISP / lead sales ISP). Teknisi mitra
     * (reseller_teknisi) memakai stok dari gudang mitranya — barang diserahkan/ditarik oleh
     * mitra di Gudang Mitra — sehingga tidak boleh meminta barang ke gudang ISP atau
     * mengirim lead pelanggan ke ISP.
     */
    private const TEKNISI_ISP_ONLY_ROUTES = [
        'teknisi.requests.create',
        'teknisi.requests.store',
        'teknisi.sales.requests.create',
        'teknisi.sales.requests.store',
    ];

    public function handle(Request $request, Closure $next, string $portal): mixed
    {
        $user = auth()->user();

        if (!$user) {
            return redirect()->route('login');
        }

        // Developer/admin selalu boleh masuk portal mana pun
        if ($user->isDeveloper()) {
            return $next($request);
        }

        // Cek apakah salah satu role user punya portal yang cocok. Role lama tanpa kolom
        // `portal` memakai nama role (case-insensitive) — sama dengan User::isPortalOnly()/
        // portalRedirectPath(), agar user yang dilempar ke portal tsb tidak malah kena 403.
        $hasAccess = $user->roles->contains(function ($role) use ($portal) {
            if (!empty($role->portal)) {
                return $role->portal === $portal;
            }
            if (in_array($role->name, User::ADMIN_ROLES, true)) {
                return false;
            }
            return User::isLegacyPortalRoleName($role->name)
                && mb_strtolower($role->name) === $portal;
        }) || ($portal === 'teknisi' && ($user->isTeknisiRole() || $user->isTeknisiMitra()));

        if (!$hasAccess) {
            abort(403, 'Akses ditolak. Role Anda tidak memiliki akses ke portal ini.');
        }

        if ($portal === 'teknisi'
            && in_array($request->route()?->getName(), self::TEKNISI_ISP_ONLY_ROUTES, true)
            && $user->isTeknisiMitra()) {
            $msg = 'Fitur ini khusus teknisi ISP. Stok teknisi mitra diserahkan oleh mitra Anda dari Gudang Mitra.';
            if ($request->expectsJson()) {
                return response()->json(['message' => $msg], 403);
            }
            return redirect()->route('teknisi.dashboard')->with('error', $msg);
        }

        return $next($request);
    }
}
