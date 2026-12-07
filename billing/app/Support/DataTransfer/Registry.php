<?php

namespace App\Support\DataTransfer;

/**
 * Registry jenis data Import/Export (Pengaturan → Import Data, web + native ImportDataPage).
 *
 * Tiap provider (Types\*) mengembalikan `types()`:
 *   key-kebab => [group, label, title, desc, icon, color, cols, import?, template?, export?, count?, link?, link_import?]
 * - import   : FQCN importer (ctor tanpa argumen; public $errors/$imported/$skipped)
 * - template : closure → objek export Excel (template berpetunjuk)
 * - export   : closure → objek export Excel data saat ini (kolom sama dengan template)
 * - count    : closure → int jumlah data
 * - link / link_import : nama route halaman lain (kartu tautan, tanpa 'import')
 * Provider yang kelasnya belum ada dilewati; key duplikat → yang pertama menang.
 */
class Registry
{
    public const PROVIDERS = [
        Types\Jaringan::class,
        Types\Sdm::class,
        Types\SdmKaryawan::class,
        Types\Keuangan::class,
        Types\Lainnya::class,
        // Fitur baru 1.0.62 (provider yang kelasnya belum ada dilewati)
        Types\FiturPembayaran::class,
        Types\FiturLayanan::class,
        Types\FiturJaringan::class,
        Types\FiturOperasional::class,
        Types\FiturManajemen::class,
        Types\FiturPelanggan::class,
        Types\FiturSales::class,        // 1.0.64 Target Sales
        Types\FiturAsetTetap::class,    // 1.0.64 Aset Tetap & Penyusutan
        Types\FiturCabang::class,       // 1.0.65 Multi Cabang
        Types\FiturIotEnergi::class,    // 1.0.66 IoT — tarif listrik per lokasi
        Types\FiturIotAturan::class,    // 1.0.66 IoT — aturan peringatan
    ];

    public const GROUPS = [
        'jaringan' => 'Master Jaringan & Tiket',
        'sdm'      => 'SDM / Absensi & Payroll',
        'keuangan' => 'Keuangan & Akuntansi',
        'lainnya'  => 'Voucher & Promo',
        'billing'  => 'Billing & Pelanggan (fitur baru)',
        'operasional' => 'Operasional Lapangan & Infrastruktur',
    ];

    private static ?array $cache = null;

    public static function all(): array
    {
        if (self::$cache !== null) return self::$cache;

        $all = [];
        foreach (self::PROVIDERS as $provider) {
            if (!class_exists($provider) || !method_exists($provider, 'types')) continue;
            foreach ((array) $provider::types() as $key => $def) {
                if (!is_string($key) || isset($all[$key]) || !is_array($def)) continue;
                $def['key']   = $key;
                $def['group'] = isset(self::GROUPS[$def['group'] ?? '']) ? $def['group'] : 'lainnya';
                $def['label'] = $def['label'] ?? $key;
                $def['title'] = $def['title'] ?? ('Import ' . $def['label']);
                $all[$key] = $def;
            }
        }
        return self::$cache = $all;
    }

    public static function get(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }

    /** Jenis dikelompokkan per GROUPS (urut GROUPS), grup kosong tidak disertakan. */
    public static function grouped(): array
    {
        $out = [];
        foreach (self::GROUPS as $g => $label) {
            $items = array_filter(self::all(), fn ($t) => $t['group'] === $g);
            if ($items) $out[$g] = ['label' => $label, 'types' => $items];
        }
        return $out;
    }

    /** Jumlah data jenis (null bila tak tersedia / query gagal, mis. tabel belum dimigrasi). */
    public static function count(array $type): ?int
    {
        if (!isset($type['count']) || !is_callable($type['count'])) return null;
        try {
            return (int) ($type['count'])();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Metode HTTP route tujuan kartu tautan ('link' / 'link_import' / 'link_export') bila route ada,
     * tanpa parameter wajib, dan bisa diakses $user. Route ber-middleware `portal:X` dinilai seperti
     * CheckPortalAccess (Developer selalu boleh; selain itu role dengan portal X / nama role lama X).
     * [] = sembunyikan.
     */
    public static function routeMethods(?string $name, ?\App\Models\User $user = null): array
    {
        if (!is_string($name) || $name === '' || !\Illuminate\Support\Facades\Route::has($name)) return [];
        $route = \Illuminate\Support\Facades\Route::getRoutes()->getByName($name);
        if (!$route) return [];
        try {
            if (preg_match('/\{[^}?]+\}/', $route->uri())) return []; // butuh parameter → tak bisa ditautkan langsung
            foreach ($route->gatherMiddleware() as $mw) {
                if (!is_string($mw) || !str_starts_with($mw, 'portal:')) continue;
                if (!$user || !self::hasPortal($user, substr($mw, 7))) return [];
            }
        } catch (\Throwable) {
            return [];
        }
        return $route->methods();
    }

    /** Sama dengan penilaian CheckPortalAccess::handle(). */
    private static function hasPortal(\App\Models\User $user, string $portal): bool
    {
        if ($user->isDeveloper()) return true;
        return $user->roles->contains(function ($role) use ($portal) {
            if (!empty($role->portal)) return $role->portal === $portal;
            if (in_array($role->name, \App\Models\User::ADMIN_ROLES, true)) return false;
            return \App\Models\User::isLegacyPortalRoleName($role->name) && mb_strtolower($role->name) === $portal;
        }) || ($portal === 'teknisi' && ($user->isTeknisiRole() || $user->isTeknisiMitra()));
    }

    /** Jenis yang bisa diimport langsung lewat settings.import.do (bukan kartu tautan). */
    public static function importable(): array
    {
        return array_filter(self::all(), fn ($t) => !empty($t['import']));
    }
}
