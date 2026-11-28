<?php

namespace Tests\Feature;

use App\AppModules\Kapasitas\OdpCapacityModule;
use App\Models\Odp;
use App\Models\Setting;
use App\Models\User;
use App\Support\Features\Capacity\Capacity;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * KAPASITAS JARINGAN: keterisian port ODP/ODC, permintaan belum tercover + petunjuk ekspansi,
 * notifikasi staf hanya saat level naik, halaman & izin, modul aplikasi staf.
 */
class CapacityTest extends IntegrasiTestCase
{
    private const CONN = 'mysql';

    private static bool $tablesReady = false;

    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$tablesReady) {
            $file = $app->databasePath('migrations/2026_11_29_140000_create_network_ops_tables.php');
            $original = DB::getDefaultConnection();
            foreach (['mysql', 'mysql_b'] as $conn) {
                DB::setDefaultConnection($conn);
                try { (require $file)->up(); } catch (\Throwable) {}
                DB::setDefaultConnection($original);
            }
            try { (require $app->databasePath('migrations/2026_11_29_140100_add_network_ops_permissions.php'))->up(); } catch (\Throwable) {}
            self::$tablesReady = true;
        }
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (!Capacity::ready()) $this->markTestSkipped('Tabel capacity_alert_marks belum ada.');
        Setting::set('capacity_enabled', '1');
        Setting::set('capacity_notify_enabled', '1');
        Setting::set('capacity_warn_pct', '80');
        Setting::set('capacity_demand_days', '180');
        Capacity::flush();
    }

    // ── Helper ───────────────────────────────────────────────────────────────

    private function odc(int $capacity): int
    {
        return DB::connection(self::CONN)->table('odcs')->insertGetId([
            'name' => 'ODC Kap ' . substr(uniqid(), -6), 'capacity' => $capacity, 'is_active' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function odp(string $name, int $capacity, float $lat, float $lng, ?int $odc = null): int
    {
        return DB::connection(self::CONN)->table('odps')->insertGetId([
            'name' => $name . ' ' . substr(uniqid(), -6), 'capacity' => $capacity, 'latitude' => $lat, 'longitude' => $lng,
            'odc_id' => $odc, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function fill(int $odp, int $n, string $status = 'active'): array
    {
        $ids = [];
        for ($i = 0; $i < $n; $i++) $ids[] = $this->insertCustomer(self::CONN, ['odp_id' => $odp, 'status' => $status]);
        return $ids;
    }

    private function prospect(float $lat, float $lng, string $status = 'pending'): int
    {
        return DB::connection(self::CONN)->table('prospect_customers')->insertGetId([
            'name' => 'Calon Kap ' . substr(uniqid(), -5), 'address' => 'Jl. Uji', 'status' => $status,
            'latitude' => $lat, 'longitude' => $lng, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function user(string $roleName): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $r = Role::on('mysql')->firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        $id = DB::connection('mysql')->table('users')->insertGetId([
            'name' => $roleName . ' Uji', 'email' => 'cap_' . uniqid('', true) . '@tes.local', 'password' => bcrypt('x'),
            'is_active' => 1, 'company_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on('mysql')->findOrFail($id);
        $u->assignRole($r);
        return $u;
    }

    private function notifCount(int $userId): int
    {
        return DB::connection(self::CONN)->table('staff_notifications')
            ->where('user_id', $userId)->where('type', Capacity::STAFF_NOTIF_TYPE)->count();
    }

    private function odpRow(int $id): ?array
    {
        Capacity::flush();
        return collect(Capacity::odps())->firstWhere('id', $id);
    }

    // ── Tes ──────────────────────────────────────────────────────────────────

    public function test_keterisian_odp_dan_odc(): void
    {
        $odc = $this->odc(2);
        $ok = $this->odp('ODP Aman', 4, 5.5, -40.0, $odc);
        $warn = $this->odp('ODP Hampir', 5, 5.7, -40.0, $odc);
        $full = $this->odp('ODP Penuh', 2, 5.6, -40.0);
        $this->fill($ok, 3);
        $this->fill($warn, 4);
        $this->fill($full, 2);
        $this->fill($full, 1, 'inactive'); // off permanen tidak memakai port

        $r = $this->odpRow($ok);
        $this->assertSame([3, 1, 75.0, 'ok'], [$r['used'], $r['free'], $r['pct'], $r['level']]);
        $this->assertSame('warn', $this->odpRow($warn)['level']);
        $r = $this->odpRow($full);
        $this->assertSame([2, 0, 'full'], [$r['used'], $r['free'], $r['level']]);

        $c = collect(Capacity::odcs())->firstWhere('id', $odc);
        $this->assertSame([2, 0, 'full', 7], [$c['used'], $c['free'], $c['level'], $c['customers']]);

        Setting::set('capacity_warn_pct', '70');
        $this->assertSame('warn', $this->odpRow($ok)['level']);
        $this->assertSame('none', Capacity::level(3, 0));
    }

    public function test_permintaan_belum_tercover_dan_petunjuk(): void
    {
        $ok = $this->odp('ODP Aman', 4, 5.5, -40.0);
        // Titik di tengah satu kotak grid (0,005°) supaya pengelompokan pasti satu area.
        $full = $this->odp('ODP Penuh', 1, 5.6025, -39.9975);
        $this->fill($full, 1);

        $covered = $this->prospect(5.5005, -40.0);          // ±55 m dari ODP ber-port kosong
        $nearFull = $this->prospect(5.6027, -39.9975);      // ±22 m dari ODP penuh
        $nearFull2 = $this->prospect(5.6026, -39.9974);
        $far = $this->prospect(5.9525, -39.9975);           // jauh dari ODP mana pun
        $done = $this->prospect(5.9525, -39.9975, 'activated'); // sudah terpasang → bukan permintaan
        $req = DB::connection(self::CONN)->table('installation_requests')->insertGetId([
            'name' => 'Request Kap', 'address' => 'Jl. Uji', 'whatsapp' => '081200000000',
            'maps_pin' => '5.6024,-39.9976', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $un = collect(Capacity::uncoveredDemand())
            ->filter(fn ($p) => ($p['source'] === 'prospect' && in_array($p['id'], [$covered, $nearFull, $nearFull2, $far, $done], true))
                || ($p['source'] === 'request' && $p['id'] === $req));
        $prospects = $un->where('source', 'prospect')->keyBy('id');
        $this->assertFalse($prospects->has($covered));
        $this->assertFalse($prospects->has($done));
        $this->assertSame('full', $prospects[$nearFull]['reason']);
        $this->assertSame('far', $prospects[$far]['reason']);
        $this->assertSame('full', $un->firstWhere('source', 'request')['reason']);

        $hints = Capacity::expansionHints($un->values()->all());
        $this->assertSame(3, $hints[0]['count']);           // 2 calon + 1 request di dekat ODP penuh
        $this->assertSame(3, $hints[0]['full']);
        $this->assertStringContainsString('penuh', $hints[0]['hint']);
        $this->assertSame(1, $hints[1]['count']);
        $this->assertStringContainsString('maps.google.com', $hints[1]['maps']);
    }

    public function test_notifikasi_hanya_saat_level_naik(): void
    {
        $admin = $this->user('Administrator');
        $odp = $this->odp('ODP Notif', 5, 5.8, -40.0);
        $this->fill($odp, 4); // 80% → hampir penuh

        Artisan::call('capacity:check');
        $this->assertSame(1, $this->notifCount($admin->id));
        $mark = DB::connection(self::CONN)->table('capacity_alert_marks')->where('kind', 'odp')->where('ref_id', $odp)->first();
        $this->assertSame('warn', $mark->level);
        $last = DB::connection(self::CONN)->table('staff_notifications')->where('user_id', $admin->id)->orderByDesc('id')->first();
        $this->assertStringContainsString('ODP Notif', $last->body);

        // Level sama → tidak dikirim ulang.
        Artisan::call('capacity:check');
        $this->assertSame(1, $this->notifCount($admin->id));

        // Naik ke penuh → notifikasi lagi.
        $extra = $this->fill($odp, 1);
        Artisan::call('capacity:check');
        $this->assertSame(2, $this->notifCount($admin->id));
        $this->assertSame('full', DB::connection(self::CONN)->table('capacity_alert_marks')->where('kind', 'odp')->where('ref_id', $odp)->value('level'));

        // Kembali aman → tanda dihapus, tanpa notifikasi.
        DB::connection(self::CONN)->table('customers')->where('odp_id', $odp)->limit(3)->update(['odp_id' => null]);
        Artisan::call('capacity:check');
        $this->assertSame(2, $this->notifCount($admin->id));
        $this->assertFalse(DB::connection(self::CONN)->table('capacity_alert_marks')->where('kind', 'odp')->where('ref_id', $odp)->exists());

        // Notifikasi mati → command tidak melakukan apa pun.
        Setting::set('capacity_notify_enabled', '0');
        $this->fill($odp, 4);
        Artisan::call('capacity:check');
        $this->assertSame(2, $this->notifCount($admin->id));
        $this->assertNotEmpty($extra);
    }

    public function test_halaman_izin_dan_modul_aplikasi(): void
    {
        $odp = $this->odp('ODP Halaman', 2, 5.6, -40.0);
        $this->fill($odp, 2);
        $this->prospect(5.6003, -40.0);

        $this->actingAs($this->user('Administrator'));
        $this->get(route('capacity.index'))->assertOk()->assertSee('ODP Halaman');
        $this->get(route('capacity.index', ['tab' => 'odc']))->assertOk();
        $this->get(route('capacity.index', ['tab' => 'demand']))->assertOk()->assertSee('Petunjuk ekspansi');
        $this->get(route('capacity.index', ['level' => 'full', 'q' => 'ODP Halaman']))->assertOk()->assertSee('ODP Halaman');

        // Modul aplikasi staf: badge sesuai level.
        Capacity::flush();
        $module = new OdpCapacityModule();
        $row = $module->row(Odp::on('mysql')->findOrFail($odp));
        $this->assertSame('danger', $row['badge']['tone']);
        $this->assertStringContainsString('2 / 2 port', $row['meta']);

        // Pengaturan (admin) → fitur mati.
        $this->put(route('capacity.settings.update'), ['capacity_warn_pct' => 90, 'capacity_demand_days' => 30])->assertRedirect();
        $this->assertSame('0', (string) Setting::get('capacity_enabled'));
        $this->assertSame('90', (string) Setting::get('capacity_warn_pct'));
        $this->get(route('capacity.index'))->assertOk()->assertSee('nonaktif');

        // Tanpa izin → ditolak.
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->user('Staf Uji Tanpa Izin Kapasitas'));
        $this->get(route('capacity.index'))->assertRedirect(route('dashboard'));
    }
}
