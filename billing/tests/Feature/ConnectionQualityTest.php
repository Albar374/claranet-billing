<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\QualityAlert;
use App\Models\Setting;
use App\Support\Features\Quality\ConnectionQuality;
use App\Support\Features\Quality\QualityDataSource;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * KUALITAS KONEKSI: skor dari baris radacct tiruan, deteksi flapping (sekali, tanpa duplikat),
 * tiket otomatis on/off, API C1 (bentuk + fitur mati), dan degradasi tanpa data RADIUS.
 * RADIUS ada di koneksi terpisah → data sesi disuntik lewat QualityDataSource tiruan.
 */
class ConnectionQualityTest extends IntegrasiTestCase
{
    private static bool $tablesReady = false;

    /** Tabel fitur dibuat SEBELUM transaksi tes dimulai (DDL MySQL = implicit commit). */
    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$tablesReady) {
            $files = array_merge(
                glob($app->databasePath('migrations/2026_11_20_240000_create_incident_tables.php')) ?: [],
                glob($app->databasePath('migrations/2026_11_28_110000_create_quality_alerts_table.php')) ?: [],
            );
            $original = DB::getDefaultConnection();
            foreach (['mysql', 'mysql_b'] as $conn) {
                DB::setDefaultConnection($conn);
                foreach ($files as $f) {
                    try { (require $f)->up(); } catch (\Throwable) { /* tes terkait di-skip */ }
                }
                DB::setDefaultConnection($original);
            }
            self::$tablesReady = true;
        }
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        ConnectionQuality::flushCache();
        Setting::set('quality_enabled', '1');
        Setting::set('quality_flap_threshold', '5');
        Setting::set('quality_flap_window_hours', '6');
        Setting::set('quality_auto_ticket', '0');
        Setting::set('quality_notify_customer', '0');
        Setting::set('quality_long_offline_hours', '0');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function customer(array $attrs = []): Customer
    {
        return Customer::on('mysql')->findOrFail($this->insertCustomer('mysql', $attrs + [
            'pppoe_username'  => 'qoe-' . random_int(100000, 999999),
            'connection_type' => 'pppoe',
        ]));
    }

    private function fake(array $sessions = [], ?array $stops = [], bool $available = true): FakeQualitySource
    {
        $f = new FakeQualitySource($sessions, $stops, $available);
        $this->instance(QualityDataSource::class, $f);
        return $f;
    }

    private function needAlerts(): void
    {
        if (!Schema::connection('mysql')->hasTable('quality_alerts')) $this->markTestSkipped('Tabel quality_alerts belum ada di DB tes.');
    }

    private function api(Customer $c): array
    {
        $this->app['auth']->forgetGuards();
        return ['Authorization' => 'Bearer ' . $c->createToken('mobile-a')->plainTextToken, 'Accept' => 'application/json'];
    }

    // ── Skor dari fixture radacct ────────────────────────────────────────────

    public function test_skor_dari_baris_radacct(): void
    {
        $now = Carbon::parse('2026-11-28 12:00:00');
        $row = fn (string $start, ?string $stop, array $extra = []) => $extra + [
            'acctstarttime' => $start, 'acctstoptime' => $stop, 'acctupdatetime' => $stop ?? $start,
            'acctinputoctets' => 0, 'acctoutputoctets' => 0, 'acctterminatecause' => $stop ? 'Lost-Carrier' : '',
        ];
        $rows = [
            // Sesi aktif (segar) + gigawords: unduh = 3e9 + 1×2^32.
            $row('2026-11-28 10:00:00', null, ['acctupdatetime' => '2026-11-28 11:58:00', 'is_fresh' => 1,
                'acctinputoctets' => 1000000000, 'acctoutputoctets' => 3000000000, 'acctoutputgigawords' => 1]),
            $row('2026-11-28 06:00:00', '2026-11-28 09:59:00'),
            $row('2026-11-28 02:00:00', '2026-11-28 05:59:00'),
            // Melewati tengah malam → 1000 byte dibagi proporsional (853 / 147).
            $row('2026-11-27 12:30:00', '2026-11-28 01:59:00', ['acctoutputoctets' => 1000]),
            $row('2026-11-25 00:00:00', '2026-11-27 11:00:00', ['acctterminatecause' => 'User-Request']),
            $row('2026-11-23 00:00:00', '2026-11-24 23:00:00'),
            $row('2026-11-21 13:00:00', '2026-11-22 23:00:00'),
        ];

        $q = ConnectionQuality::analyze($rows, $now);

        $this->assertTrue($q['available']);
        $this->assertSame('online', $q['status']);
        $this->assertSame(Carbon::parse('2026-11-28 10:00:00')->toIso8601String(), $q['online_since']);
        $this->assertSame(3, $q['disconnects_1d']);
        $this->assertSame(6, $q['disconnects_7d']);
        $this->assertGreaterThan(97.0, $q['uptime_pct_7d']);
        $this->assertLessThan(99.0, $q['uptime_pct_7d']);
        // 100 − (6−2)×4 − (3−1)×5 = 74 → Baik
        $this->assertSame(74, $q['score']);
        $this->assertSame('Baik', $q['label']);
        $this->assertCount(2, $q['penalties']);
        $this->assertSame(5, $q['causes_7d']['Lost-Carrier']);

        $this->assertCount(7, $q['usage_7d']);
        $this->assertCount(30, $q['usage_30d']);
        $last = end($q['usage_7d']);
        $this->assertSame('2026-11-28', $last['date']);
        $this->assertSame(3000000000 + 4294967296 + 147, $last['download_bytes']);
        $this->assertSame(1000000000, $last['upload_bytes']);
        $prev = $q['usage_7d'][5];
        $this->assertSame('2026-11-27', $prev['date']);
        $this->assertSame(853, $prev['download_bytes']);
        $this->assertNotEmpty($q['tips']);
    }

    public function test_aturan_skor_dan_label(): void
    {
        $this->assertSame(['score' => 100, 'label' => 'Sangat baik', 'penalties' => []], ConnectionQuality::score(0, 2, 100.0, true));
        $bad = ConnectionQuality::score(10, 20, 50.0, false);
        $this->assertSame(100 - 40 - 25 - 18 - 10, $bad['score']);
        $this->assertSame('Buruk', $bad['label']);
        $this->assertSame('Cukup', ConnectionQuality::labelFor(50));
        $this->assertSame('Belum ada data', ConnectionQuality::labelFor(null));

        // Sesi hantu (terbuka tapi basi) = putus, bukan online.
        $now = Carbon::parse('2026-11-28 12:00:00');
        $q = ConnectionQuality::analyze([[
            'acctstarttime' => '2026-11-28 08:00:00', 'acctstoptime' => null, 'acctupdatetime' => '2026-11-28 09:00:00',
        ]], $now);
        $this->assertSame('offline', $q['status']);
        $this->assertSame(1, $q['disconnects_1d']);
    }

    // ── Tanpa data ──────────────────────────────────────────────────────────

    public function test_tanpa_radius_belum_ada_data_tanpa_error(): void
    {
        // RADIUS tidak dikonfigurasi → sumber bawaan (RadiusQualitySource) tidak tersedia.
        Setting::set('radius_enabled', '0');
        $c = $this->customer();
        $q = ConnectionQuality::forCustomer($c, true);
        $this->assertTrue($q['enabled']);
        $this->assertFalse($q['available']);
        $this->assertNull($q['score']);
        $this->assertSame('Belum ada data', $q['label']);
        $this->assertSame('unknown', $q['status']);
        $this->assertCount(7, $q['usage_7d']);

        // Sumber terjangkau tapi query gagal (null) → tetap "Belum ada data".
        $this->fake(sessions: [], stops: null);
        $f = app(QualityDataSource::class);
        $f->sessionsResult = null;
        $q = ConnectionQuality::forCustomer($c, true);
        $this->assertSame('Belum ada data', $q['label']);

        // Pelanggan IP statis.
        $s = $this->customer(['pppoe_username' => null, 'connection_type' => 'static', 'ip_address' => '10.9.9.9']);
        $this->assertSame('Belum ada data', ConnectionQuality::forCustomer($s, true)['label']);

        // Fitur mati.
        Setting::set('quality_enabled', '0');
        $this->assertSame(['enabled' => false], ConnectionQuality::forCustomer($c, true));
        $this->assertSame(0, ConnectionQuality::scan()['flapping']);
    }

    // ── Deteksi flapping ────────────────────────────────────────────────────

    public function test_scan_flapping_membuat_peringatan_sekali(): void
    {
        $this->needAlerts();
        $c = $this->customer();
        $this->fake([], [$c->pppoe_username => ['count' => 7, 'last_stop' => now()->subMinutes(5)->toDateTimeString()]]);

        $r = ConnectionQuality::scan();
        $this->assertSame(1, $r['flapping']);
        $this->assertSame(0, $r['tickets']);

        $alerts = QualityAlert::on('mysql')->where('customer_id', $c->id)->get();
        $this->assertCount(1, $alerts);
        $this->assertSame('flapping', $alerts[0]->type);
        $this->assertSame('open', $alerts[0]->status);
        $this->assertSame(7, $alerts[0]->detail['disconnects']);
        $this->assertNull($alerts[0]->ticket_id);

        // Pindai ulang → tidak duplikat.
        $r = ConnectionQuality::scan();
        $this->assertSame(0, $r['flapping']);
        $this->assertSame(1, $r['duplicate']);
        $this->assertSame(1, QualityAlert::on('mysql')->where('customer_id', $c->id)->count());

        // Di bawah ambang → diabaikan.
        $d = $this->customer();
        $this->fake([], [$d->pppoe_username => ['count' => 3, 'last_stop' => null]]);
        $this->assertSame(0, ConnectionQuality::scan()['flapping']);
        $this->assertSame(0, QualityAlert::on('mysql')->where('customer_id', $d->id)->count());
    }

    public function test_scan_lewati_pelanggan_dengan_tiket_terbuka(): void
    {
        $this->needAlerts();
        $c = $this->customer();
        DB::connection('mysql')->table('tickets')->insert([
            'ticket_number' => 'TKT-QOE-' . random_int(1000, 9999), 'type' => 'gangguan', 'customer_id' => $c->id,
            'title' => 'Internet putus', 'priority' => 'medium', 'status' => 'open', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->fake([], [$c->pppoe_username => ['count' => 9, 'last_stop' => null]]);
        $r = ConnectionQuality::scan();
        $this->assertSame(0, $r['flapping']);
        $this->assertSame(1, $r['in_ticket']);
        $this->assertSame(0, QualityAlert::on('mysql')->where('customer_id', $c->id)->count());
    }

    public function test_tiket_otomatis_on_off(): void
    {
        $this->needAlerts();

        // OFF (default) → tidak ada tiket.
        $off = $this->customer();
        $this->fake([], [$off->pppoe_username => ['count' => 6, 'last_stop' => null]]);
        ConnectionQuality::scan();
        $this->assertSame(0, DB::connection('mysql')->table('tickets')->where('customer_id', $off->id)->count());
        $this->assertSame('open', QualityAlert::on('mysql')->where('customer_id', $off->id)->value('status'));

        // ON → tiket gangguan "Deteksi otomatis".
        Setting::set('quality_auto_ticket', '1');
        $on = $this->customer(['name' => 'Pelanggan Flapping']);
        $this->fake([], [$on->pppoe_username => ['count' => 6, 'last_stop' => null]]);
        $r = ConnectionQuality::scan();
        $this->assertSame(1, $r['flapping']);
        $this->assertSame(1, $r['tickets']);

        $ticket = DB::connection('mysql')->table('tickets')->where('customer_id', $on->id)->first();
        $this->assertNotNull($ticket);
        $this->assertSame('gangguan', $ticket->type);
        $this->assertSame('open', $ticket->status);
        $this->assertStringContainsString('Deteksi otomatis', $ticket->title);
        $this->assertStringContainsString('Deteksi otomatis', (string) $ticket->description);

        $alert = QualityAlert::on('mysql')->where('customer_id', $on->id)->first();
        $this->assertSame('ticket_created', $alert->status);
        $this->assertSame((int) $ticket->id, (int) $alert->ticket_id);
    }

    // ── API C1 ──────────────────────────────────────────────────────────────

    public function test_api_kualitas_bentuk_dan_fitur_mati(): void
    {
        $this->getJson('/api/pelanggan/kualitas')->assertUnauthorized();

        // Jam tetap (siang) agar sesi tidak melewati tengah malam.
        Carbon::setTestNow(Carbon::parse('2026-11-28 12:00:00'));
        $c = $this->customer();
        $this->fake([
            ['acctstarttime' => now()->subHours(3)->toDateTimeString(), 'acctstoptime' => null,
             'acctupdatetime' => now()->subMinutes(2)->toDateTimeString(), 'is_fresh' => 1,
             'acctinputoctets' => 2048, 'acctoutputoctets' => 4096, 'acctterminatecause' => ''],
            ['acctstarttime' => now()->subDays(2)->toDateTimeString(), 'acctstoptime' => now()->subHours(3)->subMinute()->toDateTimeString(),
             'acctupdatetime' => null, 'acctinputoctets' => 0, 'acctoutputoctets' => 0, 'acctterminatecause' => 'Lost-Carrier'],
        ], []);

        $res = $this->getJson('/api/pelanggan/kualitas', $this->api($c))->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('enabled', true)
            ->assertJsonPath('status', 'online')
            ->assertJsonPath('disconnects_7d', 1)
            ->assertJsonPath('open_incident', null)
            ->assertJsonStructure([
                'success', 'enabled', 'status', 'online_since', 'score', 'label', 'disconnects_7d', 'uptime_pct_7d',
                'usage_7d' => [['date', 'download_bytes', 'upload_bytes']], 'tips', 'open_incident',
            ]);
        $this->assertCount(7, $res->json('usage_7d'));
        $this->assertIsInt($res->json('score'));
        $this->assertContains($res->json('label'), ['Sangat baik', 'Baik', 'Cukup', 'Buruk']);
        $this->assertNotEmpty($res->json('tips'));
        $this->assertSame(4096, $res->json('usage_7d.6.download_bytes'));

        $this->getJson('/api/pelanggan/app-config', $this->api($c))->assertOk()->assertJsonPath('features.quality', true);

        Setting::set('quality_enabled', '0');
        $this->getJson('/api/pelanggan/kualitas', $this->api($c))->assertOk()
            ->assertExactJson(['success' => true, 'enabled' => false]);
        $this->getJson('/api/pelanggan/app-config', $this->api($c))->assertOk()->assertJsonPath('features.quality', false);
    }
}

/** Sumber data tiruan (tanpa Mockery). */
class FakeQualitySource implements QualityDataSource
{
    public ?array $sessionsResult;

    public function __construct(array $sessions = [], public ?array $stops = [], public bool $on = true)
    {
        $this->sessionsResult = $sessions;
    }

    public function available(): bool { return $this->on; }

    public function sessions(string $username, CarbonInterface $since): ?array
    {
        return $this->on ? $this->sessionsResult : null;
    }

    public function stopCounts(CarbonInterface $since, int $min = 1, int $limit = 500): ?array
    {
        if (!$this->on || $this->stops === null) return null;
        return array_filter($this->stops, fn ($v) => $v['count'] >= $min);
    }

    public function offlineSince(CarbonInterface $since): ?array
    {
        return $this->on ? [] : null;
    }
}
