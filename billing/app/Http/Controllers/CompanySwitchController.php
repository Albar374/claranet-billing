<?php

namespace App\Http\Controllers;

use App\Services\CompanyContext;
use Illuminate\Http\Request;

/**
 * Perpindahan konteks perusahaan A/B untuk admin dashboard yang DITUNJUK
 * (users.can_switch_company). Pilihan disimpan di session dan dibaca oleh
 * SetCompanyContext pada request berikutnya.
 *
 * Keamanan: gate WAJIB di server (canSwitchCompany), bukan sekadar sembunyikan
 * tombol — kalau tidak, user tak berhak bisa POST utk mengakses data perusahaan lain.
 */
class CompanySwitchController extends Controller
{
    public function switch(Request $request)
    {
        $user = $request->user();
        abort_unless($user && $user->canSwitchCompany(), 403, 'Anda tidak berhak berpindah perusahaan.');

        $data = $request->validate([
            'company'     => 'required|integer|in:' . CompanyContext::COMPANY_A . ',' . CompanyContext::COMPANY_B,
            'redirect_to' => 'nullable|string|max:2048',
        ]);

        $request->session()->put('active_company', (int) $data['company']);

        $name = CompanyContext::nameFor((int) $data['company']);

        return redirect($this->safeTarget((string) ($data['redirect_to'] ?? '')))
            ->with('success', "Berpindah ke perusahaan: {$name}.");
    }

    /**
     * Tentukan tujuan redirect setelah switch:
     *  - Halaman DAFTAR/index (route tanpa parameter, termasuk filter query) → tetap di halaman itu.
     *  - Halaman DETAIL (route ber-parameter/ID) → alihkan ke halaman DAFTAR-nya, karena id
     *    auto-increment berbeda antar-DB → record bisa 404/salah setelah pindah perusahaan.
     *  - Tidak aman / tak dikenal → dashboard.
     * Wajib same-host (cegah open-redirect).
     */
    private function safeTarget(string $to): string
    {
        $fallback = route('dashboard');
        if ($to === '' || !str_starts_with($to, url('/'))) return $fallback;

        $path  = parse_url($to, PHP_URL_PATH) ?: '/';
        $query = parse_url($to, PHP_URL_QUERY);

        // 1) Path penuh cocok route TANPA parameter → halaman daftar/dashboard → pertahankan (+query).
        $route = $this->matchGetRoute($path);
        if ($route && count($route->parameterNames()) === 0) {
            return url($path) . ($query ? '?' . $query : '');
        }

        // 2) Halaman detail/ber-parameter → kupas segmen terakhir sampai ketemu route daftar tanpa param.
        $segments = array_values(array_filter(explode('/', trim($path, '/')), fn($s) => $s !== ''));
        array_pop($segments);
        while (count($segments) > 0) {
            $candidate = '/' . implode('/', $segments);
            $route = $this->matchGetRoute($candidate);
            if ($route && count($route->parameterNames()) === 0) {
                return url($candidate);
            }
            array_pop($segments);
        }

        return $fallback;
    }

    /** Cocokkan path ke route GET terdaftar (null bila tak ada). */
    private function matchGetRoute(string $path): ?\Illuminate\Routing\Route
    {
        try {
            return app('router')->getRoutes()->match(\Illuminate\Http\Request::create($path, 'GET'));
        } catch (\Throwable) {
            return null;
        }
    }
}
