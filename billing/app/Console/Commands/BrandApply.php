<?php

namespace App\Console\Commands;

use App\Models\Setting;
use App\Support\BrandLogo;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Terapkan identitas brand server (mis. PGT) lewat setting — tanpa mengubah .env maupun
 * data pelanggan/tagihan perusahaan A/B. Tanpa opsi apa pun: tampilkan brand saat ini.
 *
 *   php artisan brand:apply --name="PT Pandawa Global Teknologi" --app-name="PGT Staf" --slug=pgt-staf \
 *       --customer-app-name="PGT Pelanggan" --customer-app-slug=pgt-pelanggan --logo-text=PGT --color=#1E3A8A
 *
 * Setting: company_name (+ app_name bila barisnya sudah ada), staff_app_name, staff_app_slug,
 * customer_app_name, customer_app_slug, invoice_theme_color, company_logo + company_favicon (--logo-text).
 * APP_NAME di .env tidak disentuh (ubah lewat Pengaturan → Umum bila perlu).
 */
class BrandApply extends Command
{
    protected $signature = 'brand:apply
        {--name= : Nama perusahaan (setting company_name)}
        {--app-name= : Nama aplikasi Android staf (setting staff_app_name)}
        {--slug= : Slug file APK staf, [a-z0-9-] (setting staff_app_slug)}
        {--customer-app-name= : Nama aplikasi Android pelanggan (setting customer_app_name)}
        {--customer-app-slug= : Slug file APK pelanggan, [a-z0-9-] (setting customer_app_slug)}
        {--logo-text= : Buat logo + favicon sederhana dari teks ini (maks. 4 huruf/angka)}
        {--color= : Warna brand #RRGGBB (setting invoice_theme_color + warna logo)}';

    protected $description = 'Terapkan nama, aplikasi, warna & logo brand server ke setting (tanpa ubah .env / data perusahaan)';

    public function handle(): int
    {
        $opt = fn (string $k) => ($v = $this->option($k)) === null ? null : trim((string) $v);

        $name    = $opt('name');
        $appName = $opt('app-name');
        $slug    = $opt('slug');
        $cName   = $opt('customer-app-name');
        $cSlug   = $opt('customer-app-slug');
        $logo    = $opt('logo-text');
        $color   = $opt('color');

        if ($name === null && $appName === null && $slug === null && $cName === null
            && $cSlug === null && $logo === null && $color === null) {
            $this->showCurrent();
            return self::SUCCESS;
        }

        // ── Validasi semua dulu, baru tulis (gagal = tidak ada yang berubah) ──
        $errors = [];
        foreach (['name' => $name, 'app-name' => $appName, 'customer-app-name' => $cName] as $k => $v) {
            if ($v !== null && ($v === '' || mb_strlen($v) > 100)) {
                $errors[] = "--{$k} wajib 1–100 karakter.";
            }
        }
        if ($slug !== null && ($slug = self::slugify($slug)) === '') {
            $errors[] = '--slug hanya boleh huruf kecil, angka, dan tanda minus.';
        }
        if ($cSlug !== null && ($cSlug = self::slugify($cSlug)) === '') {
            $errors[] = '--customer-app-slug hanya boleh huruf kecil, angka, dan tanda minus.';
        }
        if ($color !== null) {
            $rgb = BrandLogo::parseColor($color);
            if ($rgb === null) {
                $errors[] = '--color harus berformat #RRGGBB (mis. #1E3A8A).';
            } else {
                $color = sprintf('#%02X%02X%02X', $rgb[0], $rgb[1], $rgb[2]);
            }
        }
        if ($logo !== null && BrandLogo::normalizeText($logo) === '') {
            $errors[] = '--logo-text wajib berisi huruf/angka.';
        }
        if ($errors) {
            foreach ($errors as $e) {
                $this->error($e);
            }
            return self::FAILURE;
        }

        $changed = [];
        if ($name !== null) {
            $changed['company_name'] = self::put('company_name', $name, 'Nama Perusahaan', 'general');
            if (Setting::where('key', 'app_name')->exists()) {
                $changed['app_name'] = self::put('app_name', $name, 'Nama Aplikasi', 'general');
            }
        }
        if ($appName !== null) {
            $changed['staff_app_name'] = self::put('staff_app_name', $appName, 'Nama Aplikasi Staf (Android)', 'general');
        }
        if ($slug !== null) {
            $changed['staff_app_slug'] = self::put('staff_app_slug', $slug, 'Slug File APK Staf', 'general');
        }
        if ($cName !== null) {
            $changed['customer_app_name'] = self::put('customer_app_name', $cName, 'Nama Aplikasi Pelanggan (Android)', 'general');
        }
        if ($cSlug !== null) {
            $changed['customer_app_slug'] = self::put('customer_app_slug', $cSlug, 'Slug File APK Pelanggan', 'general');
        }
        if ($color !== null) {
            $changed['invoice_theme_color'] = self::put('invoice_theme_color', $color, 'Warna Tema Invoice', 'invoice_template');
        }

        if ($logo !== null) {
            $logoColor = $color ?? (string) setting('invoice_theme_color', '#1e40af');
            if (BrandLogo::parseColor($logoColor) === null) {
                $logoColor = '#1e40af';
            }
            try {
                $files = BrandLogo::generate($logo, $logoColor, $slug ?? staff_app_slug());
            } catch (\Throwable $e) {
                $this->error('Gagal membuat logo: ' . $e->getMessage());
                return self::FAILURE;
            }
            $changed['company_logo']    = self::put('company_logo', $files['logo'], 'Logo Perusahaan', 'general');
            $changed['company_favicon'] = self::put('company_favicon', $files['favicon'], 'Favicon', 'general');
            if ($files['format'] !== 'png') {
                $this->warn('PHP GD tidak tersedia — logo dibuat sebagai SVG.');
            }
        }

        foreach ($changed as $key => $value) {
            $this->line(sprintf('  %-20s = %s', $key, $value));
        }
        $this->info('Brand diterapkan (' . count($changed) . ' setting). APP_NAME di .env tidak diubah.');
        return self::SUCCESS;
    }

    /** Huruf kecil, spasi/underscore → "-", buang karakter lain. */
    public static function slugify(string $v): string
    {
        $s = Str::slug($v);
        return trim(preg_replace('/[^a-z0-9-]+/', '', $s), '-');
    }

    /**
     * Simpan nilai. Baris yang sudah ada hanya diubah nilainya (label/grup bawaan dipertahankan);
     * baris baru dibuat dengan label & grup. Cache setting.<key> selalu dibersihkan.
     */
    private static function put(string $key, string $value, string $label, string $group): string
    {
        $updated = Setting::where('key', $key)->exists();
        if ($updated) {
            Setting::where('key', $key)->update(['value' => $value]);
        } else {
            Setting::set($key, $value, $label, 'text', $group);
        }
        Cache::forget("setting.{$key}");
        return $value;
    }

    private function showCurrent(): void
    {
        $this->table(['Setting', 'Nilai'], [
            ['company_name', (string) setting('company_name', config('app.name'))],
            ['staff_app_name', staff_app_name()],
            ['staff_app_slug', staff_app_slug()],
            ['customer_app_name', customer_app_name()],
            ['customer_app_slug', customer_app_slug()],
            ['invoice_theme_color', (string) setting('invoice_theme_color', '#1e40af')],
            ['company_logo', brand_logo_path()],
            ['company_favicon', brand_favicon_path()],
        ]);
        $this->line('Contoh: php artisan brand:apply --name="PT Contoh" --app-name="Contoh Staf" --slug=contoh-staf --logo-text=CTH --color=#1E3A8A');
    }
}
