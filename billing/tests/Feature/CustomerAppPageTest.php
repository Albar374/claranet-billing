<?php

namespace Tests\Feature;

use App\Models\Setting;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * Halaman publik Aplikasi Pelanggan (/aplikasi & /aplikasi/unduh) + link dari login portal.
 * Semua tulisan settings di dalam transaksi (IntegrasiTestCase → di-rollback).
 */
class CustomerAppPageTest extends IntegrasiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Setting::set('company_name', 'ISP Uji Aplikasi');
        // APK aplikasi baru diutamakan /aplikasi/unduh — kosongkan agar tes APK lama tetap berlaku.
        Setting::set('customer_app_apk_url', '');
    }

    public function test_halaman_publik_tanpa_apk_tetap_ada_tombol_portal(): void
    {
        Setting::set('app_apk_url', '');

        $this->get('/aplikasi')->assertOk()
            ->assertSee('Aplikasi Pelanggan')
            ->assertSee('ISP Uji Aplikasi')
            ->assertSee('Cek &amp; bayar tagihan', false)
            ->assertSee('QRIS')
            ->assertSee('Lapor gangguan')
            ->assertSee('reboot modem')
            ->assertSee('Masuk Portal Pelanggan')
            ->assertSee('href="' . route('pelanggan.login') . '"', false)
            ->assertDontSee('Unduh APK Android');

        $this->assertSame(url('/aplikasi'), route('customer-app.download'));
    }

    public function test_apk_url_absolut_tampil_dengan_versi_dan_unduh_redirect(): void
    {
        Setting::set('app_apk_url', 'https://cdn.contoh.test/pelanggan-1.4.2.apk');
        Setting::set('app_latest_version', '1.4.2');

        $this->get('/aplikasi')->assertOk()
            ->assertSee('Unduh APK Android')
            ->assertSee('href="https://cdn.contoh.test/pelanggan-1.4.2.apk"', false)
            ->assertSee('Versi 1.4.2');

        $this->get('/aplikasi/unduh')->assertRedirect('https://cdn.contoh.test/pelanggan-1.4.2.apk');
    }

    public function test_apk_path_storage_dijadikan_url_absolut(): void
    {
        Setting::set('app_apk_url', 'apk/pelanggan.apk');

        $this->get('/aplikasi')->assertOk()->assertSee(url('storage/apk/pelanggan.apk'), false);
        $this->get('/aplikasi/unduh')->assertRedirect(url('storage/apk/pelanggan.apk'));
    }

    public function test_unduh_tanpa_apk_kembali_ke_halaman_info(): void
    {
        Setting::set('app_apk_url', '');

        $this->get('/aplikasi/unduh')->assertRedirect(route('customer-app.download'));
    }

    public function test_speed_boost_hanya_tampil_bila_fitur_aktif(): void
    {
        Setting::set('app_apk_url', '');
        Setting::set('boost_enabled', '0');
        $this->get('/aplikasi')->assertOk()->assertDontSee('Speed Boost');

        if (!class_exists(\App\Support\Features\Boost::class)) {
            $this->markTestSkipped('Fitur Speed Boost belum ada.');
        }
        Setting::set('boost_enabled', '1');
        if (!\App\Support\Features\Boost::enabled()) {
            $this->markTestSkipped('Boost::enabled() butuh syarat lain (mis. tabel) di DB tes.');
        }
        $this->get('/aplikasi')->assertOk()->assertSee('Speed Boost');
    }

    public function test_login_portal_menautkan_halaman_aplikasi(): void
    {
        $this->get(route('pelanggan.login'))->assertOk()
            ->assertSee('href="' . route('customer-app.download') . '"', false)
            ->assertSee('Unduh Aplikasi Pelanggan');
    }
}
