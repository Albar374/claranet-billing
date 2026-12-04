<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Models\WhatsappGateway;
use App\Services\WhatsappService;
use App\Support\Features\Security\Security;
use App\Support\Features\Security\Totp;
use App\Support\Features\Security\TwoFactor;
use App\Support\Features\Security\UserSecurity;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * KEAMANAN LOGIN bagian A: TOTP RFC 6238, login web dengan tantangan 2FA (sesi belum login sebelum
 * kode benar), kode pemulihan sekali pakai, batas 5 kode salah, wajib enrol setelah masa tenggang,
 * OTP WhatsApp (fake), kunci akun + buka kunci admin, enrol/nonaktif dari Profil, artisan darurat,
 * dan saklar fitur mati = login persis seperti sebelumnya.
 */
class TwoFactorTest extends IntegrasiTestCase
{
    private const CONN = 'mysql';
    private const PASS = 'Rahasia-123';
    private static bool $tablesReady = false;

    /** Tabel fitur dibuat SEBELUM transaksi tes dimulai (DDL MySQL = implicit commit). */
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

    // ── Fixture ──────────────────────────────────────────────────────────────

    private function user(string $roleName = 'Administrator', array $attrs = []): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $r = Role::on(self::CONN)->firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        $u = substr(uniqid('', true), -8);
        $id = DB::connection(self::CONN)->table('users')->insertGetId($attrs + [
            'name' => 'Admin Uji ' . $u, 'username' => 'tfa_' . str_replace('.', '', $u), 'email' => 'tfa_' . str_replace('.', '', $u) . '@tes.local',
            'password' => bcrypt(self::PASS), 'phone' => '081234567890',
            'is_active' => 1, 'company_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $user = User::on(self::CONN)->findOrFail($id);
        $user->assignRole($r);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        return $user;
    }

    private function enrolTotp(User $user): string
    {
        $secret = Totp::generateSecret();
        [, $hashes] = TwoFactor::generateRecoveryCodes();
        UserSecurity::create([
            'user_id' => $user->id, 'two_factor_method' => 'totp', 'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => now(), 'two_factor_recovery_codes' => $hashes,
        ]);
        return $secret;
    }

    private function postLogin(User $user, string $password = self::PASS)
    {
        return $this->withSession(['captcha_answer' => 7])
            ->post('/login', ['login' => $user->username, 'password' => $password, 'captcha' => 7]);
    }

    // ── TOTP murni ───────────────────────────────────────────────────────────

    public function test_totp_sesuai_vektor_rfc6238(): void
    {
        $secret = Totp::base32Encode('12345678901234567890');
        $this->assertSame('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', $secret);
        $this->assertSame('12345678901234567890', Totp::base32Decode($secret));
        // RFC 6238 (SHA1): T=59 → 94287082, T=1111111109 → 07081804 (6 digit terakhir)
        $this->assertSame('287082', Totp::code($secret, Totp::step(59)));
        $this->assertSame('081804', Totp::code($secret, Totp::step(1111111109)));

        $now = 1111111109;
        $step = Totp::step($now);
        $this->assertSame($step, Totp::verify($secret, '081804', null, 1, $now));
        $this->assertSame($step - 1, Totp::verify($secret, Totp::code($secret, $step - 1), null, 1, $now)); // jendela -1
        $this->assertNull(Totp::verify($secret, Totp::code($secret, $step - 2), null, 1, $now));              // di luar jendela
        $this->assertNull(Totp::verify($secret, '081804', $step, 1, $now));                                  // pemakaian ulang ditolak
        $this->assertNull(Totp::verify($secret, '12345', null, 1, $now));
        $this->assertStringStartsWith('otpauth://totp/', Totp::otpauthUrl($secret, 'a@b.c', 'ISP Uji'));
    }

    // ── Saklar mati ──────────────────────────────────────────────────────────

    public function test_fitur_mati_login_seperti_biasa_walau_user_punya_2fa(): void
    {
        $user = $this->user();
        $this->enrolTotp($user);

        $this->postLogin($user)->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
        $this->assertNull(session(\App\Support\Features\Security\LoginFlow::PENDING));
        $this->assertSame(0, DB::connection(self::CONN)->table('login_events')->where('user_id', $user->id)->count());
    }

    // ── Tantangan login ──────────────────────────────────────────────────────

    public function test_login_dengan_2fa_wajib_kode_sebelum_sesi_dibuat(): void
    {
        Setting::set('security_2fa_enabled', '1');
        Setting::set('security_login_history_enabled', '1');
        $user = $this->user();
        $secret = $this->enrolTotp($user);

        $this->postLogin($user)->assertRedirect(route('login.2fa'));
        $this->assertGuest();
        $this->get(route('login.2fa'))->assertOk()->assertSee('Verifikasi 2 Langkah');

        $this->post(route('login.2fa.verify'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertGuest();

        $this->post(route('login.2fa.verify'), ['code' => Totp::code($secret, Totp::step())])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);

        $events = DB::connection(self::CONN)->table('login_events')->where('user_id', $user->id)->pluck('event')->all();
        $this->assertContains('2fa_failed', $events);
        $this->assertContains('2fa_success', $events);
        $this->assertContains('success', $events);

        // Kode TOTP yang sama tidak bisa dipakai ulang.
        $this->assertNotNull(UserSecurity::where('user_id', $user->id)->value('totp_last_step'));
    }

    public function test_kode_pemulihan_sekali_pakai_dan_tersimpan_hash(): void
    {
        Setting::set('security_2fa_enabled', '1');
        $user = $this->user();
        $this->enrolTotp($user);
        [$plain, $hashes] = TwoFactor::generateRecoveryCodes();
        UserSecurity::where('user_id', $user->id)->first()->forceFill(['two_factor_recovery_codes' => $hashes])->save();

        $raw = (string) DB::connection(self::CONN)->table('user_security')->where('user_id', $user->id)->value('two_factor_recovery_codes');
        $this->assertStringNotContainsString($plain[0], $raw);

        $this->postLogin($user)->assertRedirect(route('login.2fa'));
        $this->post(route('login.2fa.verify'), ['code' => strtoupper($plain[0])])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
        $this->assertSame(7, UserSecurity::where('user_id', $user->id)->first()->recoveryCodesLeft());

        // Kode yang sama ditolak pada login berikutnya.
        $this->post('/logout');
        $this->app['auth']->forgetGuards();
        $this->postLogin($user)->assertRedirect(route('login.2fa'));
        $this->post(route('login.2fa.verify'), ['code' => $plain[0]])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_lima_kode_salah_membatalkan_login_tertunda(): void
    {
        Setting::set('security_2fa_enabled', '1');
        $user = $this->user();
        $this->enrolTotp($user);

        $this->postLogin($user)->assertRedirect(route('login.2fa'));
        for ($i = 0; $i < 4; $i++) {
            $this->post(route('login.2fa.verify'), ['code' => '111111'])->assertSessionHasErrors('code');
        }
        $this->post(route('login.2fa.verify'), ['code' => '111111'])->assertRedirect(route('login'));
        $this->get(route('login.2fa'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_perangkat_tepercaya_melewati_tantangan(): void
    {
        Setting::set('security_2fa_enabled', '1');
        Setting::set('security_2fa_remember_days', '30');
        $user = $this->user();
        $secret = $this->enrolTotp($user);

        $this->postLogin($user)->assertRedirect(route('login.2fa'));
        $resp = $this->post(route('login.2fa.verify'), ['code' => Totp::code($secret, Totp::step()), 'remember_device' => '1']);
        $resp->assertRedirect(route('dashboard'));
        $cookie = collect($resp->headers->getCookies())->first(fn ($c) => $c->getName() === TwoFactor::COOKIE);
        $this->assertNotNull($cookie);
        $row = DB::connection(self::CONN)->table('security_trusted_devices')->where('user_id', $user->id)->first();
        $this->assertNotNull($row);
        // Nilai cookie (terenkripsi Laravel) → "uid|token"; DB hanya menyimpan sha256(token).
        $plain = \Illuminate\Cookie\CookieValuePrefix::remove(Crypt::decrypt($cookie->getValue(), false));
        [$uid, $token] = explode('|', $plain, 2);
        $this->assertSame((string) $user->id, $uid);
        $this->assertSame(hash('sha256', $token), $row->token_hash);

        $this->post('/logout');
        $this->app['auth']->forgetGuards();
        $this->withCookie(TwoFactor::COOKIE, $plain);
        $this->postLogin($user)->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_role_wajib_2fa_setelah_masa_tenggang_harus_enrol_saat_login(): void
    {
        Setting::set('security_2fa_enabled', '1');
        Setting::set('security_2fa_required_roles', 'Administrator');
        Setting::set('security_2fa_grace_days', '7');
        Setting::set('security_2fa_required_since', now()->subDays(10)->toDateTimeString());
        $user = $this->user();

        $this->postLogin($user)->assertRedirect(route('login.2fa.setup'));
        $this->assertGuest();
        $this->get(route('login.2fa.setup'))->assertOk()->assertSee('Aktifkan Verifikasi 2 Langkah');

        $secret = Crypt::decryptString((string) session('security.login_enroll_secret'));
        $this->post(route('login.2fa.setup.confirm'), ['method' => 'totp', 'code' => Totp::code($secret, Totp::step())])
            ->assertRedirect(route('profile') . '#keamanan-akun')
            ->assertSessionHas('security_recovery_codes', fn ($c) => is_array($c) && count($c) === 8);
        $this->assertAuthenticatedAs($user);
        $this->assertTrue(TwoFactor::hasTwoFactor($user));
        // Secret tersimpan terenkripsi, bukan teks biasa.
        $raw = (string) DB::connection(self::CONN)->table('user_security')->where('user_id', $user->id)->value('two_factor_secret');
        $this->assertStringNotContainsString($secret, $raw);
    }

    public function test_masa_tenggang_belum_habis_login_lolos_dengan_peringatan(): void
    {
        Setting::set('security_2fa_enabled', '1');
        Setting::set('security_2fa_required_roles', 'Administrator');
        Setting::set('security_2fa_grace_days', '7');
        Setting::set('security_2fa_required_since', now()->subDay()->toDateTimeString());
        $user = $this->user();

        $this->postLogin($user)->assertRedirect(route('dashboard'))->assertSessionHas('warning');
        $this->assertAuthenticatedAs($user);
    }

    public function test_otp_whatsapp_dikirim_dan_diverifikasi(): void
    {
        Setting::set('security_2fa_enabled', '1');
        Setting::set('whatsapp_enabled', '1');
        WhatsappGateway::query()->update(['is_default' => false]);
        WhatsappGateway::create(['name' => 'Fonnte Uji 2FA', 'provider' => 'fonnte', 'api_url' => 'https://wa-2fa.example.test/send',
            'api_key' => 'tes', 'is_active' => true, 'is_default' => true]);
        $wa = new FakeSecurityWhatsapp();
        $this->instance(WhatsappService::class, $wa);

        $user = $this->user();
        UserSecurity::create(['user_id' => $user->id, 'two_factor_method' => 'wa', 'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => TwoFactor::generateRecoveryCodes()[1]]);

        $this->postLogin($user)->assertRedirect(route('login.2fa'));
        $this->get(route('login.2fa'))->assertOk()->assertSee('Kirim kode via WhatsApp');
        $this->post(route('login.2fa.send'))->assertSessionHas('info');
        $this->assertCount(1, $wa->sent);
        $this->assertTrue(preg_match('/\*(\d{6})\*/', $wa->sent[0]['message'], $m) === 1);

        // Kirim ulang langsung → ditahan cooldown.
        $this->post(route('login.2fa.send'))->assertSessionHas('otp_error');
        $this->assertCount(1, $wa->sent);

        $wrong = $m[1] === '000000' ? '000001' : '000000';
        $this->post(route('login.2fa.verify'), ['code' => $wrong])->assertSessionHasErrors('code');
        $this->post(route('login.2fa.verify'), ['code' => $m[1]])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_otp_wa_maks_lima_percobaan(): void
    {
        Setting::set('security_2fa_enabled', '1');
        $user = $this->user();
        \Illuminate\Support\Facades\Cache::put('security:otp:login:' . $user->id, ['h' => TwoFactor::hashCode('123456'), 'n' => 0], 300);
        for ($i = 0; $i < 5; $i++) $this->assertFalse(TwoFactor::verifyOtp($user, 'login', '654321'));
        $this->assertFalse(TwoFactor::verifyOtp($user, 'login', '123456')); // sudah hangus
    }

    // ── Kunci akun ───────────────────────────────────────────────────────────

    public function test_kunci_akun_setelah_n_password_salah_dan_admin_buka_kunci(): void
    {
        Setting::set('security_lockout_attempts', '3');
        Setting::set('security_lockout_minutes', '15');
        $user = $this->user('Staf Uji Kunci');

        for ($i = 0; $i < 3; $i++) $this->postLogin($user, 'salah-' . $i)->assertSessionHasErrors('login');
        $this->assertTrue(UserSecurity::where('user_id', $user->id)->first()->isLocked());

        // Password benar pun ditolak selama terkunci.
        $this->postLogin($user)->assertSessionHasErrors('login');
        $this->assertGuest();

        $admin = $this->user();
        $this->actingAs($admin);
        $this->post(route('security.users.unlock', $user->id))->assertSessionHas('success');
        $this->assertFalse(UserSecurity::where('user_id', $user->id)->first()->isLocked());

        $this->post('/logout');
        $this->app['auth']->forgetGuards();
        $this->postLogin($user);
        $this->assertAuthenticatedAs($user);
    }

    public function test_kunci_akun_mati_tidak_pernah_mengunci(): void
    {
        $user = $this->user('Staf Uji Tanpa Kunci');
        for ($i = 0; $i < 4; $i++) $this->postLogin($user, 'salah-' . $i)->assertSessionHasErrors('login');
        $this->assertNull(UserSecurity::where('user_id', $user->id)->first());
    }

    // ── Profil & admin ───────────────────────────────────────────────────────

    public function test_enrol_dan_nonaktif_dari_profil(): void
    {
        Setting::set('security_2fa_enabled', '1');
        $user = $this->user('Staf Uji Profil 2FA');
        $this->actingAs($user);

        $this->get(route('profile'))->assertOk()->assertSee('Verifikasi 2 Langkah');
        $this->post(route('profile.security.totp.start'))->assertRedirect();
        $enc = session(\App\Http\Controllers\Features\SecurityProfileController::SETUP_SECRET);
        $this->assertIsString($enc);
        $secret = Crypt::decryptString($enc);
        $this->get(route('profile'))->assertOk()->assertSee(trim(chunk_split($secret, 4, ' ')));

        $this->post(route('profile.security.totp.confirm'), ['sec_code' => '000000'])->assertSessionHasErrors('security', null, 'security');
        $this->post(route('profile.security.totp.confirm'), ['sec_code' => Totp::code($secret, Totp::step())])
            ->assertSessionHas('security_recovery_codes');
        $this->assertTrue(TwoFactor::hasTwoFactor($user));

        // Nonaktif: password salah ditolak; password + kode pemulihan benar → mati.
        $codes = TwoFactor::regenerateRecoveryCodes($user);
        $this->post(route('profile.security.disable'), ['sec_password' => 'salah', 'sec_code' => $codes[0]]);
        $this->assertTrue(TwoFactor::hasTwoFactor($user));
        $this->post(route('profile.security.disable'), ['sec_password' => self::PASS, 'sec_code' => $codes[0]])->assertSessionHas('success');
        $this->assertFalse(TwoFactor::hasTwoFactor($user));
    }

    public function test_admin_reset_2fa_dan_artisan_darurat(): void
    {
        Setting::set('security_2fa_enabled', '1');
        Setting::set('security_lockout_attempts', '3');
        $admin = $this->user();
        $target = $this->user('Staf Uji Reset 2FA');
        $this->enrolTotp($target);

        $this->actingAs($admin);
        $this->get(route('security.index', ['q' => $target->email]))->assertOk()->assertSee($target->name);
        $this->post(route('security.users.reset-2fa', $target->id))->assertSessionHas('success');
        $this->assertFalse(TwoFactor::hasTwoFactor($target));

        // Artisan: reset + buka kunci akun Developer/Administrator yang terkunci.
        $this->enrolTotp($admin);
        UserSecurity::where('user_id', $admin->id)->update(['locked_until' => now()->addHour()]);
        $this->assertSame(0, Artisan::call('security:reset-2fa', ['email' => $admin->email]));
        $s = UserSecurity::where('user_id', $admin->id)->first();
        $this->assertFalse($s->hasTwoFactor());
        $this->assertFalse($s->isLocked());
        $this->assertSame(1, Artisan::call('security:reset-2fa', ['email' => 'tidak-ada-' . uniqid() . '@tes.local']));
    }

    public function test_pengaturan_admin_tersimpan_dan_role_wajib_menetapkan_tanggal(): void
    {
        $admin = $this->user();
        $this->actingAs($admin);
        $this->post(route('security.settings.update'), [
            'security_2fa_enabled' => '1', 'required_roles' => ['', 'Administrator'], 'security_2fa_grace_days' => 5,
            'security_2fa_remember_days' => 0, 'security_lockout_attempts' => 5, 'security_lockout_minutes' => 10,
            'security_login_history_enabled' => '1', 'security_login_retention_days' => 90,
        ])->assertRedirect(route('security.index'));

        $this->assertTrue(Security::twoFactorEnabled());
        $this->assertSame(['administrator'], Security::requiredRoles());
        $this->assertNotSame('', Security::raw('security_2fa_required_since'));
        $this->assertSame(5, Security::lockoutAttempts());
        $this->assertSame(0, Security::rememberDays());
        $this->assertFalse(Security::settings()['security_login_alert']); // checkbox tidak dikirim = mati
    }
}

class FakeSecurityWhatsapp extends WhatsappService
{
    public array $sent = [];

    public function send(string $phone, string $message, ?\App\Models\WhatsappGateway $gateway = null, string $notificationType = '', array $vars = [], array $buttons = [], string $image = '', string $footer = '', bool $useButtonEndpoint = false): bool
    {
        $this->sent[] = ['phone' => $phone, 'message' => $message];
        return true;
    }
}
