<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Support\Features\Branch\BranchAccess;
use Illuminate\Http\Request;

/**
 * Pemilih cabang aktif di header admin (Multi Cabang). Menyimpan session `branch_active_id`
 * (dibaca BranchAccess::activeId()). Kosong = "Semua cabang" (semua yang diizinkan).
 * Validasi server-side: id wajib termasuk BranchAccess::options() (cabang aktif yang boleh
 * dilihat user — sudah memperhitungkan allowedIds).
 */
class BranchSwitchController extends Controller
{
    public function switch(Request $request)
    {
        $data = $request->validate(['branch_id' => 'nullable|integer']);
        $back = redirect($this->safeTarget((string) url()->previous()));

        if (!class_exists(BranchAccess::class) || !BranchAccess::enabled()) {
            $request->session()->forget('branch_active_id');
            return $back;
        }

        $id = (int) ($data['branch_id'] ?? 0);
        if ($id <= 0) {
            $request->session()->forget('branch_active_id');
            return $back->with('success', 'Menampilkan semua cabang.');
        }

        $branch = BranchAccess::options()->firstWhere('id', $id);
        if (!$branch) {
            return $back->with('error', 'Cabang tidak tersedia untuk akun Anda.');
        }

        $request->session()->put('branch_active_id', $id);
        return $back->with('success', 'Menampilkan cabang: ' . $branch->name . '.');
    }

    /**
     * Kembali ke halaman asal bila halaman daftar (path tanpa segmen angka); halaman detail
     * (mis. /customers/123) dikupas ke daftarnya karena datanya bisa di luar cabang baru.
     * Wajib same-host (cegah open-redirect); selain itu → dashboard.
     */
    private function safeTarget(string $to): string
    {
        $fallback = route('dashboard');
        if ($to === '' || !str_starts_with($to, url('/'))) return $fallback;
        $path = parse_url($to, PHP_URL_PATH) ?: '/';
        $query = parse_url($to, PHP_URL_QUERY);
        $segments = array_values(array_filter(explode('/', trim($path, '/')), fn ($s) => $s !== ''));
        $cut = null;
        foreach ($segments as $i => $s) {
            if (ctype_digit($s)) { $cut = $i; break; }
        }
        if ($cut === null) return url($path) . ($query ? '?' . $query : '');
        $base = array_slice($segments, 0, $cut);
        return $base ? url('/' . implode('/', $base)) : $fallback;
    }
}
