<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Support\Features\Security\LoginAudit;
use App\Support\Features\Security\LoginEvent;
use App\Support\Features\Security\Security;
use App\Support\Features\Security\Sessions;
use App\Support\Features\Security\TrustedDevice;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * KEAMANAN LOGIN bagian B: riwayat login dari event auth (sukses/gagal/logout) & hook aplikasi staf,
 * saklar mati = tidak mencatat, peringatan perangkat/jaringan baru (lonceng staf), halaman Riwayat Login
 * + ekspor Excel + izin, paksa logout (sesi DB, remember_token, token aplikasi staf), keluar dari
 * perangkat lain (wajib password), prune, label perangkat.
 */
class LoginAuditTest extends IntegrasiTestCase
{
    private const CONN = 'mysql';
    private const PASS = 'Rahasia-123';
    private const UA_CHROME = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36';
    private const UA_FIREFOX = 'Mozilla/5.0 (X11; Linux x86_64; rv:125.0) Gecko/20100101 Firefox/125.0';
    private static bool $tablesReady = false;

    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$tablesReady) {
            $f = $app->databasePath('migrations/2026_12_05_100000_create_login_security_tables.php');
            $original = DB::getDefaultConnection();
            foreach (['mysql', 'mysql_b'] as $conn) {
                DB::setDefaultConnection($conn);
                try { if (is_file($f)) (require $f)->up(); } catch (\Throwable) { /* di-skip di setUp */ }
                DB::setDefaultConnection($original);
            }
            self::$tablesReady = true;
        }
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        Security::flushCache();
        if (!Security::ready()) $this->markTestSkipped('Migration Keamanan Login belum dijalankan.');
        Http::fake(['*' => Http::response(['status' => true], 200)]);
        foreach (Security::DEFAULTS as $k => $v) Setting::set($k, $v);
        Setting::set('whatsapp_enabled', '0');
        Setting::set('turnstile_site_key', '');
    }

    private function user(string $roleName = 'Administrator', array $perms = []): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $r = Role::on(self::CONN)->firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        foreach ($perms as $p) {
            $r->givePermissionTo(Permission::on(self::CONN)->firstOrCreate(['name' => $p, 'guard_name' => 'web']));
        }
        $u = str_replace('.', '', substr(uniqid('', true), -8));
        $id = DB::connection(self::CONN)->table('users')->insertGetId([
            'name' => 'Staf Audit Login ' . $u, 'username' => 'la_' . $u, 'email' => 'la_' . $u . '@tes.local',
            'password' => bcrypt(self::PASS), 'is_active' => 1, 'company_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $user = User::on(self::CONN)->findOrFail($id);
        $user->assignRole($r);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        return $user;
    }

    private function postLogin(User $user, string $password = self::PASS, string $ua = self::UA_CHROME)
    {
        return $this->withSession(['captcha_answer' => 7])->withHeader('User-Agent', $ua)
            ->post('/login', ['login' => $user->username, 'password' => $password, 'captcha' => 7]);
    }

    private function events(User $user): array
    {
        return LoginEvent::where('user_id', $user->id)->orderBy('id')->pluck('event')->all();
    }

    public function test_riwayat_mati_tidak_mencatat_apa_pun(): void
    {
        $user = $this->user();
        $this->postLogin($user, 'salah');
        $this->postLogin($user);
        $this->assertAuthenticatedAs($user);
        $this->assertSame([], $this->events($user));
    }

    public function test_login_gagal_sukses_logout_tercatat(): void
    {
        Setting::set('security_login_history_enabled', '1');
        $user = $this->user();

        $this->postLogin($user, 'salah')->assertSessionHasErrors('login');
        $this->postLogin($user)->assertRedirect(route('dashboard'));
        $this->post('/logout');

        $this->assertSame(['failed', 'success', 'logout'], $this->events($user));
        $ok = LoginEvent::where('user_id', $user->id)->where('event', 'success')->first();
        $this->assertSame('web', $ok->channel);
        $this->assertSame('Chrome · Windows', $ok->device);
        $this->assertContains($ok->login, [$user->username, $user->email]);
        // Password tidak pernah tersimpan.
        $this->assertSame(0, LoginEvent::where('login', 'like', '%' . self::PASS . '%')->count());

        // Login yang tidak dikenal tetap tercatat tanpa user_id.
        $this->withSession(['captcha_answer' => 7])->post('/login', ['login' => 'tidak_ada_' . uniqid(), 'password' => 'x', 'captcha' => 7]);
        $this->assertTrue(LoginEvent::whereNull('user_id')->where('event', 'failed')->where('login', 'like', 'tidak_ada_%')->exists());
    }

    public function test_hook_aplikasi_staf_mencatat_gagal(): void
    {
        Setting::set('security_login_history_enabled', '1');
        $user = $this->user();
        $this->postJson('/api/staff/login', ['login' => $user->username, 'password' => 'salah', 'device' => 'Pixel 7'])->assertStatus(422);
        $ev = LoginEvent::where('user_id', $user->id)->latest('id')->first();
        $this->assertSame('failed', $ev->event);
        $this->assertSame('staff-app', $ev->channel);
        $this->assertSame('Aplikasi Staf · Pixel 7', $ev->device);

        $resp = $this->postJson('/api/staff/login', ['login' => $user->username, 'password' => self::PASS, 'device' => 'Pixel 7']);
        if ($resp->status() === 200) {
            $this->assertSame('success', LoginEvent::where('user_id', $user->id)->latest('id')->value('event'));
        }
    }

    public function test_peringatan_perangkat_baru(): void
    {
        Setting::set('security_login_history_enabled', '1');
        Setting::set('security_login_alert', '1');
        $user = $this->user();

        // Login pertama = baseline (tanpa peringatan), login kedua perangkat sama → tanpa peringatan.
        $this->postLogin($user);
        $this->post('/logout');
        $this->app['auth']->forgetGuards();
        $this->postLogin($user);
        $this->assertSame(0, DB::connection(self::CONN)->table('staff_notifications')->where('user_id', $user->id)->where('type', 'security_login')->count());

        // Perangkat baru → lonceng staf.
        $this->post('/logout');
        $this->app['auth']->forgetGuards();
        $this->postLogin($user, self::PASS, self::UA_FIREFOX);
        $this->assertAuthenticatedAs($user);
        $n = DB::connection(self::CONN)->table('staff_notifications')->where('user_id', $user->id)->where('type', 'security_login')->first();
        $this->assertNotNull($n);
        $this->assertStringContainsString('Firefox · Linux', $n->body);
    }

    public function test_peringatan_mati_tidak_membuat_notifikasi(): void
    {
        Setting::set('security_login_history_enabled', '1');
        $user = $this->user();
        LoginEvent::create(['user_id' => $user->id, 'event' => 'success', 'channel' => 'web', 'ip' => '10.9.8.7', 'device' => 'Safari · iPhone', 'created_at' => now()->subDay()]);
        $this->postLogin($user, self::PASS, self::UA_FIREFOX);
        $this->assertSame(0, DB::connection(self::CONN)->table('staff_notifications')->where('user_id', $user->id)->where('type', 'security_login')->count());
    }

    public function test_halaman_riwayat_ekspor_dan_izin(): void
    {
        Setting::set('security_login_history_enabled', '1');
        $target = $this->user('Staf Uji Target Riwayat');
        LoginEvent::create(['user_id' => $target->id, 'login' => $target->username, 'event' => 'failed', 'channel' => 'web',
            'ip' => '203.0.113.9', 'device' => 'Chrome · Windows', 'note' => 'Password salah', 'created_at' => now()]);

        $this->actingAs($this->user());
        $this->get(route('security.logins', ['q' => $target->username]))->assertOk()->assertSee('203.0.113.9');
        $this->get(route('security.logins', ['event' => 'failed', 'user_id' => $target->id]))->assertOk()->assertSee($target->name);
        $x = $this->get(route('security.logins.export', ['user_id' => $target->id]));
        $x->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $x->headers->get('Content-Type'));

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->user('Staf Uji Tanpa Izin Riwayat'));
        $this->get(route('security.logins'))->assertRedirect(route('dashboard'));
        $this->get(route('security.index'))->assertRedirect(route('dashboard'));

        // Izin lihat Keamanan Login tanpa Edit → aksi user ditolak.
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->user('Staf Uji Lihat Keamanan', ['security.index', 'security.logins']));
        $this->get(route('security.logins'))->assertOk();
        $this->post(route('security.users.force-logout', $target->id))->assertSessionHas('error');
    }

    public function test_paksa_logout_mencabut_sesi_remember_dan_token_aplikasi(): void
    {
        Setting::set('security_login_history_enabled', '1');
        if (!\Illuminate\Support\Facades\Schema::connection(self::CONN)->hasTable('sessions')) $this->markTestSkipped('Tabel sessions tidak ada.');
        config(['session.driver' => 'database']);
        $target = $this->user('Staf Uji Paksa Logout');
        DB::connection(self::CONN)->table('users')->where('id', $target->id)->update(['remember_token' => 'token-lama-uji']);
        $sid = 'uji' . bin2hex(random_bytes(18));
        DB::connection(self::CONN)->table('sessions')->insert(['id' => $sid, 'user_id' => $target->id, 'ip_address' => '10.0.0.1',
            'user_agent' => self::UA_CHROME, 'payload' => base64_encode('a:0:{}'), 'last_activity' => time()]);
        $target->createToken('staff-app');
        TrustedDevice::create(['user_id' => $target->id, 'token_hash' => hash('sha256', 'x' . uniqid()), 'expires_at' => now()->addDays(5)]);

        $admin = $this->user();
        $this->actingAs($admin);
        $this->post(route('security.users.force-logout', $target->id))->assertSessionHas('success');

        $this->assertFalse(DB::connection(self::CONN)->table('sessions')->where('id', $sid)->exists());
        $this->assertNotSame('token-lama-uji', DB::connection(self::CONN)->table('users')->where('id', $target->id)->value('remember_token'));
        $this->assertSame(0, $target->tokens()->count());
        $this->assertSame(0, TrustedDevice::where('user_id', $target->id)->count());
        $this->assertTrue(LoginEvent::where('user_id', $target->id)->where('event', 'logout')->where('note', 'like', 'Paksa logout%')->exists());

        // Tidak boleh paksa logout diri sendiri dari halaman admin.
        $this->post(route('security.users.force-logout', $admin->id))->assertSessionHas('error');
    }

    public function test_keluar_dari_perangkat_lain_wajib_password(): void
    {
        Setting::set('security_login_history_enabled', '1');
        if (!\Illuminate\Support\Facades\Schema::connection(self::CONN)->hasTable('sessions')) $this->markTestSkipped('Tabel sessions tidak ada.');
        config(['session.driver' => 'database']);
        $user = $this->user('Staf Uji Sesi Saya');
        $other = 'uji' . bin2hex(random_bytes(18));
        DB::connection(self::CONN)->table('sessions')->insert(['id' => $other, 'user_id' => $user->id, 'ip_address' => '10.0.0.2',
            'user_agent' => self::UA_FIREFOX, 'payload' => base64_encode('a:0:{}'), 'last_activity' => time()]);
        $this->actingAs($user);

        $list = Sessions::listFor($user, null);
        $this->assertNotEmpty($list);
        $this->assertSame('Firefox · Linux', $list[0]['device']);
        $this->assertSame(64, strlen($list[0]['ref']));

        $this->post(route('profile.security.logout-others'), ['sec_password' => 'salah'])->assertSessionHasErrors('security', null, 'security');
        $this->assertTrue(DB::connection(self::CONN)->table('sessions')->where('id', $other)->exists());

        $this->post(route('profile.security.logout-others'), ['sec_password' => self::PASS])->assertSessionHas('success');
        $this->assertFalse(DB::connection(self::CONN)->table('sessions')->where('id', $other)->exists());
        $this->assertAuthenticatedAs($user);
    }

    public function test_prune_dan_label_perangkat(): void
    {
        $user = $this->user();
        LoginEvent::create(['user_id' => $user->id, 'event' => 'success', 'channel' => 'web', 'created_at' => now()->subDays(200)]);
        LoginEvent::create(['user_id' => $user->id, 'event' => 'success', 'channel' => 'web', 'created_at' => now()->subDays(10)]);
        Setting::set('security_login_retention_days', '180');
        $this->assertSame(0, Artisan::call('security:prune-logins'));
        $this->assertSame(1, LoginEvent::where('user_id', $user->id)->count());

        $this->assertSame('Safari · iPhone', LoginAudit::deviceLabel('Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1'));
        $this->assertSame('Edge · Windows', LoginAudit::deviceLabel('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36 Edg/124.0'));
        $this->assertSame('Aplikasi Android', LoginAudit::deviceLabel('okhttp/4.12.0'));
        $this->assertSame('Tidak diketahui', LoginAudit::deviceLabel(''));
        $this->assertSame('192.168.10.', LoginAudit::networkPrefix('192.168.10.77'));
    }
}
