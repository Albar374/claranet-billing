<?php
/**
 * Return a public URL for a stored file.
 * Uses asset('storage/...') when the symlink exists,
 * falls back to /storage-file/... route when it does not.
 */
if (!function_exists('storage_url')) {
    function storage_url(?string $path): ?string {
        if (!$path) return null;
        // Aset bawaan aplikasi (mis. logo default Skynet di public/img) dilayani langsung.
        if (str_starts_with($path, 'img/') && is_file(public_path($path))) {
            return asset($path);
        }
        // On Windows, is_link() may return false even for valid symlinks.
        // Check directly whether the file is accessible via public/storage.
        if (file_exists(public_path('storage/' . ltrim($path, '/')))) {
            return asset('storage/' . $path);
        }
        return url('storage-file/' . ltrim($path, '/'));
    }
}

/**
 * Path logo untuk tampilan web: logo yang diunggah di Pengaturan, atau logo Skynet bawaan
 * (public/img/skynet-mark.png). Dipakai bersama storage_url().
 */
if (!function_exists('brand_logo_path')) {
    function brand_logo_path(): string {
        return setting('company_logo') ?: 'img/skynet-mark.png';
    }
}

/** Path favicon: favicon/logo dari Pengaturan, atau logo Skynet bawaan. */
if (!function_exists('brand_favicon_path')) {
    function brand_favicon_path(): string {
        return setting('company_favicon') ?: (setting('company_logo') ?: 'img/skynet-mark.png');
    }
}

/**
 * URL untuk file sensitif yang dilayani via SecureFileController.
 * Memerlukan auth (admin/staff atau customer pemilik). Tidak ada akses publik.
 */
if (!function_exists('secure_file_url')) {
    function secure_file_url(?string $path): ?string {
        if (!$path) return null;
        return url('secure-file/' . ltrim($path, '/'));
    }
}

if (!function_exists('setting')) {
    function setting(string $key, $default = null) {
        return \App\Models\Setting::get($key, $default);
    }
}
/** Nama aplikasi Android staf per brand server (setting staff_app_name, default MySkynet). */
if (!function_exists('staff_app_name')) {
    function staff_app_name(): string {
        try {
            $name = trim((string) setting('staff_app_name', ''));
        } catch (\Throwable $e) {
            $name = '';
        }
        return $name !== '' ? $name : 'MySkynet';
    }
}
/** Slug file APK staf (setting staff_app_slug, default myskynet) — hanya [a-z0-9-]. */
if (!function_exists('staff_app_slug')) {
    function staff_app_slug(): string {
        try {
            $slug = (string) setting('staff_app_slug', '');
        } catch (\Throwable $e) {
            $slug = '';
        }
        $slug = trim(preg_replace('/[^a-z0-9-]+/', '', strtolower($slug)), '-');
        return $slug !== '' ? $slug : 'myskynet';
    }
}
/** Nama aplikasi Android pelanggan per brand (setting customer_app_name, default "MySkynet Pelanggan"). */
if (!function_exists('customer_app_name')) {
    function customer_app_name(): string {
        try {
            $name = trim((string) setting('customer_app_name', ''));
        } catch (\Throwable $e) {
            $name = '';
        }
        return $name !== '' ? $name : 'MySkynet Pelanggan';
    }
}
/** Slug file APK pelanggan (setting customer_app_slug, default myskynet-pelanggan) — hanya [a-z0-9-]. */
if (!function_exists('customer_app_slug')) {
    function customer_app_slug(): string {
        try {
            $slug = (string) setting('customer_app_slug', '');
        } catch (\Throwable $e) {
            $slug = '';
        }
        $slug = trim(preg_replace('/[^a-z0-9-]+/', '', strtolower($slug)), '-');
        return $slug !== '' ? $slug : 'myskynet-pelanggan';
    }
}
if (!function_exists('format_currency')) {
    function format_currency(float $amount): string {
        return 'Rp ' . number_format($amount, 0, ',', '.');
    }
}
if (!function_exists('format_speed')) {
    function format_speed(int $kbps): string {
        return $kbps >= 1024 ? round($kbps/1024, 1).' Mbps' : $kbps.' Kbps';
    }
}
if (!function_exists('formatBytes')) {
    function formatBytes(int $bytes): string {
        if ($bytes <= 0) return '0 B';
        $units = ['B','KB','MB','GB','TB'];
        $i = (int) floor(log($bytes, 1024));
        $i = min($i, count($units) - 1);
        return round($bytes / pow(1024, $i), 2) . ' ' . $units[$i];
    }
}

if (!function_exists('safe_mode_active')) {
    function safe_mode_active(): bool { return false; }
}
if (!function_exists('safe_zone_ids')) {
    function safe_zone_ids(): ?array { return null; }
}
if (!function_exists('safe_reseller_ids')) {
    function safe_reseller_ids(): ?array { return null; }
}

if (!function_exists('can_see_mitra_revenue')) {
    /**
     * Boleh melihat total pemasukan/pendapatan mitra (reseller)? Hanya Developer.
     * Tanpa user login (CLI/scheduler) dianggap boleh karena tidak ada tampilan.
     */
    function can_see_mitra_revenue(): bool
    {
        $u = auth()->user();
        if (!$u) return app()->runningInConsole();
        return method_exists($u, 'canSeeMitraRevenue') && $u->canSeeMitraRevenue();
    }
}
