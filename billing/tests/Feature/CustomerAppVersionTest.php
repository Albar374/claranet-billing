<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * Aplikasi pelanggan BARU (native):
 * - /api/pelanggan/app-version?app=pelanggan memakai setting `customer_app_*` (terpisah dari APK lama),
 *   tanpa parameter tetap setting lama `app_*` (aplikasi MyPandawa).
 * - /aplikasi/unduh mengutamakan APK aplikasi baru, fallback ke APK lama.
 * - switch-account lintas perusahaan (mysql → mysql_b) dengan token Bearer asli.
 */
class CustomerAppVersionTest extends IntegrasiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['customer_app_version', 'customer_app_version_code', 'customer_app_min_version_code',
                     'customer_app_apk_url', 'customer_app_notes'] as $k) {
            Setting::set($k, '');
        }
        Setting::set('app_latest_version', '1.4.0');
        Setting::set('app_latest_version_code', '14');
        Setting::set('app_min_version_code', '10');
        Setting::set('app_apk_url', 'apk/mypandawa.apk');
        Setting::set('app_release_notes', 'catatan lama');
    }

    // ── app-version ──────────────────────────────────────────────────────────

    public function test_app_version_tanpa_parameter_tetap_aplikasi_lama(): void
    {
        $this->getJson('/api/pelanggan/app-version')->assertOk()
            ->assertJsonPath('latest_version', '1.4.0')
            ->assertJsonPath('latest_version_code', 14)
            ->assertJsonPath('min_version_code', 10)
            ->assertJsonPath('apk_url', url('storage/apk/mypandawa.apk'))
            ->assertJsonPath('release_notes', 'catatan lama')
            ->assertJsonPath('force_update', true);
    }

    public function test_app_version_pelanggan_belum_diatur_tidak_menawarkan_apk_lama(): void
    {
        $res = $this->getJson('/api/pelanggan/app-version?app=pelanggan')->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('latest_version_code', 0)
            ->assertJsonPath('min_version_code', 0)
            ->assertJsonPath('apk_url', '')
            ->assertJsonPath('force_update', false);
        $this->assertStringNotContainsString('mypandawa', $res->getContent());
    }

    public function test_app_version_pelanggan_memakai_setting_baru(): void
    {
        Setting::set('customer_app_version', '1.0.3');
        Setting::set('customer_app_version_code', '3');
        Setting::set('customer_app_min_version_code', '2');
        Setting::set('customer_app_apk_url', 'apk/pelanggan.apk');
        Setting::set('customer_app_notes', 'aplikasi baru');

        $this->getJson('/api/pelanggan/app-version?app=pelanggan')->assertOk()
            ->assertJsonPath('latest_version', '1.0.3')
            ->assertJsonPath('latest_version_code', 3)
            ->assertJsonPath('min_version_code', 2)
            ->assertJsonPath('apk_url', url('storage/apk/pelanggan.apk'))
            ->assertJsonPath('release_notes', 'aplikasi baru')
            ->assertJsonPath('force_update', true);

        // Aplikasi lama tetap mendapat APK lama.
        $this->getJson('/api/pelanggan/app-version')->assertOk()
            ->assertJsonPath('latest_version_code', 14)
            ->assertJsonPath('apk_url', url('storage/apk/mypandawa.apk'));
    }

    public function test_app_version_pelanggan_url_absolut_dipertahankan(): void
    {
        Setting::set('customer_app_version_code', '5');
        Setting::set('customer_app_apk_url', 'https://cdn.contoh.test/MySkynet-Pelanggan.apk');

        $this->getJson('/api/pelanggan/app-version?app=pelanggan')->assertOk()
            ->assertJsonPath('apk_url', 'https://cdn.contoh.test/MySkynet-Pelanggan.apk')
            ->assertJsonPath('force_update', false);
    }

    // ── /aplikasi/unduh ──────────────────────────────────────────────────────

    public function test_unduh_utamakan_apk_baru_lalu_fallback_apk_lama(): void
    {
        $this->get('/aplikasi/unduh')->assertRedirect(url('storage/apk/mypandawa.apk'));

        Setting::set('customer_app_apk_url', 'apk/pelanggan.apk');
        $this->get('/aplikasi/unduh')->assertRedirect(url('storage/apk/pelanggan.apk'));
    }

    // ── switch-account lintas perusahaan ─────────────────────────────────────

    private function bearer(string $token): array
    {
        $this->app['auth']->forgetGuards();
        return ['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json'];
    }

    /** Akun A (mysql) + akun B (mysql_b) bernomor WA sama; id B dibuat beda dari id A. */
    private function linkedPair(): array
    {
        $wa = '62899' . random_int(1000000, 9999999);
        $aId = $this->insertCustomer('mysql', ['name' => 'Akun A', 'whatsapp' => $wa]);
        $bId = $this->insertCustomer('mysql_b', ['id' => $aId + 500000, 'name' => 'Akun B', 'whatsapp' => $wa]);
        return [Customer::on('mysql')->findOrFail($aId), $bId, $wa];
    }

    public function test_switch_account_ke_perusahaan_lain(): void
    {
        [$a, $bId] = $this->linkedPair();
        $bCode = DB::connection('mysql_b')->table('customers')->where('id', $bId)->value('customer_id');
        $oldToken = $a->createToken('mobile-a')->plainTextToken;

        $res = $this->postJson('/api/pelanggan/switch-account', ['customer_id' => $bId, 'company' => 2], $this->bearer($oldToken))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('company', 'b')
            ->assertJsonPath('customer.id', $bId)
            ->assertJsonPath('customer.customer_id', $bCode);

        $linked = collect($res->json('linked_accounts'));
        $this->assertTrue($linked->contains(fn ($l) => $l['id'] === $a->id && $l['company'] === 1));
        $this->assertTrue($linked->contains(fn ($l) => $l['id'] === $bId && $l['company'] === 2));

        // Token baru tersimpan di DB B dan berlaku untuk akun B.
        $newToken = $res->json('token');
        [$tokenId] = explode('|', $newToken, 2);
        $this->assertTrue(DB::connection('mysql_b')->table('personal_access_tokens')->where('id', $tokenId)->exists());

        $this->getJson('/api/pelanggan/profile', $this->bearer($newToken))->assertOk()
            ->assertJsonPath('data.id', $bId)
            ->assertJsonPath('data.customer_id', $bCode);

        // Token lama dicabut.
        $this->getJson('/api/pelanggan/profile', $this->bearer($oldToken))->assertUnauthorized();
    }

    public function test_switch_account_tanpa_company_tetap_ditemukan_lintas_db(): void
    {
        [$a, $bId] = $this->linkedPair();
        $token = $a->createToken('mobile-a')->plainTextToken;

        $this->postJson('/api/pelanggan/switch-account', ['customer_id' => $bId], $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('company', 'b')
            ->assertJsonPath('customer.id', $bId);
    }

    public function test_switch_account_dalam_perusahaan_sama_tetap_jalan(): void
    {
        [$a, , $wa] = $this->linkedPair();
        $a2 = $this->insertCustomer('mysql', ['name' => 'Akun A2', 'whatsapp' => $wa]);
        $token = $a->createToken('mobile-a')->plainTextToken;

        $res = $this->postJson('/api/pelanggan/switch-account', ['customer_id' => $a2], $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('company', 'a')
            ->assertJsonPath('customer.id', $a2);

        $this->getJson('/api/pelanggan/profile', $this->bearer($res->json('token')))->assertOk()
            ->assertJsonPath('data.id', $a2);
    }

    public function test_switch_account_nomor_berbeda_ditolak(): void
    {
        [$a] = $this->linkedPair();
        $other = $this->insertCustomer('mysql_b', ['id' => $a->id + 600000, 'name' => 'Orang Lain', 'whatsapp' => '62877' . random_int(1000000, 9999999)]);
        $token = $a->createToken('mobile-a')->plainTextToken;

        $this->postJson('/api/pelanggan/switch-account', ['customer_id' => $other, 'company' => 'b'], $this->bearer($token))
            ->assertForbidden();
        // Token tetap berlaku setelah ditolak.
        $this->getJson('/api/pelanggan/profile', $this->bearer($token))->assertOk()->assertJsonPath('data.id', $a->id);
    }
}
