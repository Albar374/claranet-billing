<?php

namespace Tests\Feature\Integrasi;

use App\Models\User;
use App\Services\IntegrasiGateway;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class IntegrasiSettingPageTest extends IntegrasiTestCase
{
    private function admin(string $role = 'Administrator'): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $r = Role::on('mysql')->firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        $id = DB::connection('mysql')->table('users')->insertGetId([
            'name' => 'Admin Integrasi', 'email' => 'intg_' . uniqid() . '@tes.local',
            'password' => bcrypt('x'), 'company_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on('mysql')->findOrFail($id);
        $u->assignRole($r);
        return $u;
    }

    public function test_halaman_tampil_dan_kunci_baru_hanya_sekali(): void
    {
        $this->actingAs($this->admin());

        $this->get(route('integrasi-myasistant.index'))->assertOk()
            ->assertSee('MyAsistant')->assertSee('Buat Kunci')->assertSee('get_customer');

        // Submenu muncul di sidebar (Pengaturan › Integrasi), kartu lama hilang dari Pengaturan Umum.
        $this->get(route('dashboard'))->assertOk()
            ->assertSee('href="' . route('integrasi-myasistant.index') . '"', false);
        $this->get(route('settings.index'))->assertOk()->assertDontSee('id="integrasi-myasistant"', false);

        $resp = $this->post(route('integrasi-myasistant.rotate'))->assertRedirect(route('integrasi-myasistant.index'));
        $key  = session('integrasi_new_key');
        $this->assertStringStartsWith('msk_', $key);
        $this->get(route('integrasi-myasistant.index'))->assertSee($key);
        $this->get(route('integrasi-myasistant.index'))->assertDontSee($key)->assertSee('Rotasi Kunci');
    }

    /**
     * Saklar pembuat tiket harus benar-benar bisa dijangkau dari dashboard.
     *
     * Nilai bawaannya ada di SETTING_DEFAULTS sejak alatnya dibuat, tapi
     * selama kotak centangnya tidak ada di formulir dan namanya tidak ada di
     * validasi, satu-satunya cara menyalakannya adalah menyunting tabel
     * settings langsung — dan fiturnya praktis tidak ada.
     */
    public function test_saklar_tiket_supervisor_bisa_dinyalakan_dan_dimatikan(): void
    {
        $this->actingAs($this->admin());

        $this->get(route('integrasi-myasistant.index'))->assertOk()
            ->assertSee('name="tiket_supervisor"', false);

        $this->assertSame('0', IntegrasiGateway::setting('tiket_supervisor'));
        $this->assertFalse(IntegrasiGateway::ticketCreateEnabled());

        $dasar = ['rate_limit' => 500, 'verifikasi_jam' => 2, 'verif_mode' => 'salah_satu',
                  'verif_max_wa' => 3, 'verif_max_id' => 7];

        $this->put(route('integrasi-myasistant.update'), $dasar + ['tiket_supervisor' => '1'])
            ->assertRedirect(route('integrasi-myasistant.index'))->assertSessionHasNoErrors();
        $this->assertSame('1', IntegrasiGateway::setting('tiket_supervisor'));
        $this->assertTrue(IntegrasiGateway::ticketCreateEnabled());

        // Kotak centang yang dilepas tidak dikirim browser sama sekali, jadi
        // mematikannya hanya tersimpan kalau controller menuliskannya sendiri.
        $this->put(route('integrasi-myasistant.update'), $dasar)
            ->assertRedirect(route('integrasi-myasistant.index'))->assertSessionHasNoErrors();
        $this->assertSame('0', IntegrasiGateway::setting('tiket_supervisor'));
        $this->assertFalse(IntegrasiGateway::ticketCreateEnabled());
    }

    public function test_simpan_konfigurasi_berlaku_di_api(): void
    {
        $this->actingAs($this->admin());
        $key = $this->setServiceKey();
        $this->insertCustomer('mysql', ['customer_id' => 'ZZSET01', 'whatsapp' => '081299994321']);

        $this->put(route('integrasi-myasistant.update'), [
            'rate_limit' => 500, 'verifikasi_jam' => 2, 'verif_mode' => 'salah_satu', 'verif_max_wa' => 3, 'verif_max_id' => 7,
        ])->assertRedirect(route('integrasi-myasistant.index'))->assertSessionHasNoErrors();

        $this->assertSame('0', IntegrasiGateway::setting('enabled'));
        $this->assertSame(500, IntegrasiGateway::rateLimit());
        $this->assertSame(3, IntegrasiGateway::maxPerSender());

        // Nonaktif → API menolak 503.
        $this->getJson('/api/integrasi/ping', $this->headers($key))->assertStatus(503)
            ->assertJson(['message' => 'Integrasi MyAsistant sedang dinonaktifkan oleh admin.']);

        // Aktifkan lagi; verifikasi cukup ID pelanggan.
        $this->put(route('integrasi-myasistant.update'), [
            'enabled' => '1', 'rate_limit' => 500, 'verifikasi_jam' => 2, 'verif_mode' => 'salah_satu', 'verif_max_wa' => 3, 'verif_max_id' => 7,
        ])->assertSessionHasNoErrors();
        $this->postJson('/api/integrasi/pelanggan/verifikasi', ['whatsapp' => '081255550000', 'customer_id' => 'ZZSET01'], $this->headers($key))
            ->assertOk();

        // Muncul di daftar terverifikasi lalu bisa dicabut dari halaman.
        $this->get(route('integrasi-myasistant.index'))->assertSee('6281255550000')->assertSee('ZZSET01');
        $this->delete(route('integrasi-myasistant.verifikasi.destroy'), ['whatsapp' => '6281255550000'])
            ->assertRedirect(route('integrasi-myasistant.index'));
        $this->postJson('/api/integrasi/tools/execute', ['name' => 'list_packages'], $this->headers($key, null, '081255550000'))
            ->assertStatus(403);

        // Validasi.
        $this->put(route('integrasi-myasistant.update'), ['rate_limit' => 0, 'verifikasi_jam' => 1, 'verif_mode' => 'x', 'verif_max_wa' => 1, 'verif_max_id' => 1])
            ->assertSessionHasErrors(['rate_limit', 'verif_mode']);
    }

    /**
     * Default 24 jam → 1 jam juga untuk instalasi yang nilainya SUDAH tersimpan,
     * tanpa menimpa angka yang memang dipilih admin.
     */
    public function test_migrasi_menurunkan_24_jam_tersimpan_tetapi_menghormati_pilihan_admin(): void
    {
        $migration = require database_path('migrations/2026_10_23_110000_lower_integrasi_verifikasi_jam_default.php');
        $nilai = fn () => DB::connection('mysql')->table('settings')->where('key', 'integrasi_verifikasi_jam')->value('value');
        $setel = function (string $v) {
            IntegrasiGateway::saveSettings(['verifikasi_jam' => $v]);
            \Illuminate\Support\Facades\Cache::forget('setting.integrasi_verifikasi_jam');
        };

        // 24 tersimpan sekadar ikut default lama → diturunkan.
        $setel('24');
        $migration->up();
        $this->assertSame('1', $nilai());
        $this->assertSame(1, IntegrasiGateway::verifyHours());

        // Idempoten & tidak menyentuh angka lain.
        $migration->up();
        $this->assertSame('1', $nilai());
        $setel('48');
        $migration->up();
        $this->assertSame('48', $nilai());

        // 24 yang DIPILIH admin (tercatat di system_logs) dipertahankan.
        $setel('24');
        DB::connection('mysql')->table('system_logs')->insert([
            'type' => IntegrasiGateway::LOG_TYPE, 'action' => 'integrasi.settings.updated',
            'description' => 'Pengaturan integrasi MyAsistant diubah: verifikasi_jam', 'level' => 'notice',
            'metadata' => json_encode(['before' => ['verifikasi_jam' => '48'], 'after' => ['verifikasi_jam' => 24]]),
            'created_at' => now(),
        ]);
        $migration->up();
        $this->assertSame('24', $nilai());
    }

    public function test_role_tanpa_izin_tidak_bisa_membuka_atau_mengubah(): void
    {
        $this->actingAs($this->admin('Operator Tes'));

        // CheckMenuAccess menolak dengan redirect + pesan (pola aplikasi), bukan 403.
        $this->get(route('integrasi-myasistant.index'))->assertRedirect();
        $this->put(route('integrasi-myasistant.update'), [
            'enabled' => '0', 'rate_limit' => 100, 'verifikasi_jam' => 1, 'verif_mode' => 'salah_satu', 'verif_max_wa' => 1, 'verif_max_id' => 1,
        ])->assertRedirect();
        $this->post(route('integrasi-myasistant.rotate'))->assertRedirect();

        $this->assertSame('1', IntegrasiGateway::setting('enabled'));
        $this->assertSame('salah_satu', IntegrasiGateway::setting('verif_mode'));
        $this->assertNull(IntegrasiGateway::currentKey());
    }

    public function test_role_hanya_lihat_tidak_bisa_menyimpan(): void
    {
        $user = $this->admin('Viewer Tes');
        $perm = \Spatie\Permission\Models\Permission::on('mysql')->firstOrCreate(['name' => 'integrasi-myasistant.index', 'guard_name' => 'web']);
        \Spatie\Permission\Models\Permission::on('mysql')->firstOrCreate(['name' => 'integrasi-myasistant.index.edit', 'guard_name' => 'web']);
        $user->roles->first()->givePermissionTo($perm);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($user->fresh());

        $this->get(route('integrasi-myasistant.index'))->assertOk()
            ->assertSee('Hanya lihat')->assertDontSee('Rotasi Kunci')->assertDontSee('Buat Kunci');
        $this->put(route('integrasi-myasistant.update'), [
            'enabled' => '0', 'rate_limit' => 100, 'verifikasi_jam' => 1, 'verif_mode' => 'salah_satu', 'verif_max_wa' => 1, 'verif_max_id' => 1,
        ]);
        $this->post(route('integrasi-myasistant.rotate'));
        $this->assertSame('1', IntegrasiGateway::setting('enabled'));
        $this->assertNull(IntegrasiGateway::currentKey());
    }
}
