<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Support\BrandLogo;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * brand:apply: default helper tetap MySkynet bila setting kosong, opsi menulis setting
 * (slug disanitasi, warna dinormalisasi), validasi gagal = tidak ada yang berubah,
 * --logo-text membuat logo + favicon di disk public, halaman /aplikasi memakai nama aplikasi
 * pelanggan hanya bila diatur.
 */
class BrandApplyTest extends IntegrasiTestCase
{
    private const KEYS = ['staff_app_name', 'staff_app_slug', 'customer_app_name', 'customer_app_slug'];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::KEYS as $k) {
            Setting::set($k, '');
        }
        Setting::set('customer_app_apk_url', '');
        Setting::set('app_apk_url', '');
        Storage::fake('public');
    }

    public function test_default_tetap_skynet_bila_setting_kosong(): void
    {
        $this->assertSame('MySkynet', staff_app_name());
        $this->assertSame('myskynet', staff_app_slug());
        $this->assertSame('MySkynet Pelanggan', customer_app_name());
        $this->assertSame('myskynet-pelanggan', customer_app_slug());
    }

    public function test_tanpa_opsi_hanya_menampilkan_brand(): void
    {
        Setting::set('company_name', 'Skynet Asli');
        $code = Artisan::call('brand:apply');
        $this->assertSame(0, $code);
        $this->assertStringContainsString('MySkynet', Artisan::output());
        $this->assertSame('Skynet Asli', setting('company_name'));
    }

    public function test_menulis_setting_brand(): void
    {
        $code = Artisan::call('brand:apply', [
            '--name'              => 'PT Pandawa Global Teknologi',
            '--app-name'          => 'PGT Staf',
            '--slug'              => 'PGT Staf!',
            '--customer-app-name' => 'PGT Pelanggan',
            '--customer-app-slug' => 'pgt_pelanggan',
            '--color'             => '#1e3a8a',
        ]);
        $this->assertSame(0, $code, Artisan::output());

        $this->assertSame('PT Pandawa Global Teknologi', setting('company_name'));
        $this->assertSame('PGT Staf', staff_app_name());
        $this->assertSame('pgt-staf', staff_app_slug());
        $this->assertSame('PGT Pelanggan', customer_app_name());
        $this->assertSame('pgt-pelanggan', customer_app_slug());
        $this->assertSame('#1E3A8A', setting('invoice_theme_color'));
    }

    public function test_baris_lama_hanya_nilainya_yang_berubah(): void
    {
        Setting::set('company_name', 'Lama', 'Label Asli', 'text', 'general');
        Artisan::call('brand:apply', ['--name' => 'Baru']);

        $row = Setting::where('key', 'company_name')->first();
        $this->assertSame('Baru', $row->value);
        $this->assertSame('Label Asli', $row->label);
        $this->assertSame('general', $row->group);
    }

    public function test_validasi_gagal_tidak_mengubah_apa_pun(): void
    {
        Setting::set('company_name', 'Tetap');
        $code = Artisan::call('brand:apply', ['--name' => 'Baru', '--color' => 'biru']);

        $this->assertSame(1, $code);
        $this->assertSame('Tetap', setting('company_name'));

        $this->assertSame(1, Artisan::call('brand:apply', ['--slug' => '!!!']));
        $this->assertSame('myskynet', staff_app_slug());
    }

    public function test_logo_text_membuat_logo_dan_favicon(): void
    {
        Setting::set('company_logo', '');
        Setting::set('company_favicon', '');

        $code = Artisan::call('brand:apply', ['--logo-text' => 'pgt', '--color' => '#1E3A8A', '--slug' => 'pgt-staf']);
        $this->assertSame(0, $code, Artisan::output());

        $logo = setting('company_logo');
        $fav  = setting('company_favicon');
        $this->assertStringStartsWith('logos/brand-pgt-staf-', $logo);
        $this->assertStringStartsWith('favicons/brand-pgt-staf-', $fav);
        Storage::disk('public')->assertExists([$logo, $fav]);
        $this->assertSame($logo, brand_logo_path());
        $this->assertSame($fav, brand_favicon_path());

        if (BrandLogo::gdAvailable()) {
            $info = getimagesizefromstring(Storage::disk('public')->get($logo));
            $this->assertSame([512, 512], [$info[0], $info[1]]);
            $info = getimagesizefromstring(Storage::disk('public')->get($fav));
            $this->assertSame([64, 64], [$info[0], $info[1]]);
        } else {
            $this->assertStringContainsString('<svg', Storage::disk('public')->get($logo));
        }
    }

    public function test_svg_fallback(): void
    {
        $files = BrandLogo::generate('PGT', '#1E3A8A', 'pgt', false);
        $this->assertSame('svg', $files['format']);
        $svg = Storage::disk('public')->get($files['logo']);
        $this->assertStringContainsString('fill="#1e3a8a"', $svg);
        $this->assertStringContainsString('>PGT</text>', $svg);
    }

    public function test_halaman_aplikasi_pelanggan_default_dan_brand(): void
    {
        $this->withoutVite();
        Setting::set('customer_app_apk_url', 'apk/pelanggan.apk');

        $this->get('/aplikasi')->assertOk()
            ->assertSee('Aplikasi Pelanggan')
            ->assertDontSee('download="', false);

        Setting::set('customer_app_name', 'PGT Pelanggan');
        Setting::set('customer_app_slug', 'pgt-pelanggan');
        $this->get('/aplikasi')->assertOk()
            ->assertSee('PGT Pelanggan')
            ->assertSee('download="pgt-pelanggan.apk"', false);
    }
}
