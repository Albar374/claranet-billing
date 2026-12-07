<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Support\Features\Iot\Energy\Energy;
use App\Support\Features\Iot\Energy\EnergyMath;
use App\Support\Features\Profit\Profit;
use App\Support\Features\Profit\ProfitCostItem;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * MODUL PERANGKAT IoT — ENERGI & BIAYA LISTRIK PER POP: hitung kWh (counter + reset, mode increment, integrasi daya,
 * fallback per jam), tarif umum vs tarif lokasi, perangkat dikecualikan, laporan per lokasi / per perangkat / tren,
 * posting idempoten ke Laba per POP (profit_cost_items), command iot:energy-daily, halaman admin + ekspor + pengaturan.
 *
 * Tanggal uji jauh di depan (Maret 2031) agar tidak bercampur dengan data lain.
 */
class IotEnergyTest extends IntegrasiTestCase
{
    private const CONN = 'mysql';
    private const PERIOD = '2031-03';
    private static bool $tablesReady = false;

    /** Tabel fitur dibuat SEBELUM transaksi tes dimulai (DDL MySQL = implicit commit). */
    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$tablesReady) {
            $original = DB::getDefaultConnection();
            $files = array_merge(
                glob($app->databasePath('migrations/2026_12_08_100000_*.php')) ?: [],
                [
                    $app->databasePath('migrations/2026_11_30_120000_create_investor_tables.php'),
                    $app->databasePath('migrations/2026_12_01_120000_create_profit_tables.php'),
                    $app->databasePath('migrations/2026_12_08_150000_create_iot_energy_tables.php'),
                ]
            );
            foreach ($files as $file) {
                if (!is_file($file)) continue;
                foreach (['mysql', 'mysql_b'] as $conn) {
                    DB::setDefaultConnection($conn);
                    try { (require $file)->up(); } catch (\Throwable) { /* tes di-skip di setUp */ }
                    DB::setDefaultConnection($original);
                }
            }
            self::$tablesReady = true;
        }
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (!Energy::ready(self::CONN) || !DB::getSchemaBuilder()->hasTable('iot_readings')) {
            $this->markTestSkipped('Migration Modul IoT / Energi belum dijalankan.');
        }
        Http::fake(['*' => Http::response(['success' => true], 200)]);
        Carbon::setTestNow('2031-03-20 08:00:00');
        foreach (['iot_enabled' => '1', 'iot_energy_tariff' => '1444.70', 'iot_energy_post_profit' => '0', 'profit_enabled' => '1'] as $k => $v) {
            Setting::set($k, $v);
        }
        Energy::flush();
        if (class_exists(Profit::class)) Profit::flush();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Energy::flush();
        if (class_exists(Profit::class)) Profit::flush();
        parent::tearDown();
    }

    // ── Fixture ──────────────────────────────────────────────────────────────

    private function account(): int
    {
        return DB::table('iot_accounts')->insertGetId([
            'driver' => 'webhook', 'name' => 'Akun Energi ' . substr(uniqid(), -5), 'config' => '{}', 'is_active' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function device(int $account, ?string $locType, ?int $locId, array $capabilities = ['energy_kwh', 'power'], string $type = 'power_meter'): int
    {
        return DB::table('iot_devices')->insertGetId([
            'account_id' => $account, 'external_id' => 'en-' . uniqid('', true), 'name' => 'Meter ' . substr(uniqid(), -5),
            'type' => $type, 'capabilities' => json_encode($capabilities), 'location_type' => $locType, 'location_id' => $locId,
            'is_active' => 1, 'online' => 1, 'last_values' => '{}', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function reading(int $device, string $metric, float $value, string $at): void
    {
        DB::table('iot_readings')->insert(['device_id' => $device, 'metric' => $metric, 'value' => $value, 'recorded_at' => $at]);
    }

    private function pop(string $name): int
    {
        return DB::connection(self::CONN)->table('pops')->insertGetId(['name' => $name . ' ' . substr(uniqid(), -5), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function admin(): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $r = Role::on(self::CONN)->firstOrCreate(['name' => 'Administrator', 'guard_name' => 'web']);
        $id = DB::connection(self::CONN)->table('users')->insertGetId([
            'name' => 'Admin Energi', 'email' => 'energi_' . uniqid('', true) . '@tes.local', 'password' => bcrypt('x'),
            'is_active' => 1, 'company_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on(self::CONN)->findOrFail($id);
        $u->assignRole($r);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        return $u;
    }

    /**
     * POP P: A counter 100 → 102,5 → 104 → reset 1,5 → 3 (= 7 kWh), B increment 0,2+0,3+0,5 (= 1 kWh),
     * D counter 0 → 10 (dikecualikan). Kantor #999: C daya 1000 W tiga sampel 10 menit (= 2400 dtk = 0,6667 kWh).
     */
    private function scenario(): array
    {
        $acc = $this->account();
        $pop = $this->pop('POP Energi');
        $a = $this->device($acc, 'pop', $pop);
        $b = $this->device($acc, 'pop', $pop, ['energy_kwh', 'switch', 'energy_mode' => 'increment'], 'plug');
        $c = $this->device($acc, 'office', 999, ['power', 'energy_mode' => 'power'], 'plug');
        $d = $this->device($acc, 'pop', $pop);

        $this->reading($a, 'energy_kwh', 100.0, '2031-03-09 23:50:00');
        $this->reading($a, 'energy_kwh', 102.5, '2031-03-10 06:00:00');
        $this->reading($a, 'energy_kwh', 104.0, '2031-03-10 12:00:00');
        $this->reading($a, 'energy_kwh', 1.5, '2031-03-10 18:00:00');
        $this->reading($a, 'energy_kwh', 3.0, '2031-03-10 23:00:00');

        $this->reading($b, 'energy_kwh', 0.2, '2031-03-10 08:00:00');
        $this->reading($b, 'energy_kwh', 0.3, '2031-03-10 09:00:00');
        $this->reading($b, 'energy_kwh', 0.5, '2031-03-10 10:00:00');
        $this->reading($b, 'energy_kwh', 0.4, '2031-03-11 10:00:00');   // hari lain

        $this->reading($c, 'power', 1000, '2031-03-10 10:00:00');
        $this->reading($c, 'power', 1000, '2031-03-10 10:10:00');
        $this->reading($c, 'power', 1000, '2031-03-10 10:20:00');

        $this->reading($d, 'energy_kwh', 0.0, '2031-03-10 01:00:00');
        $this->reading($d, 'energy_kwh', 10.0, '2031-03-10 20:00:00');
        Energy::setExcluded($d, true);

        return compact('pop', 'a', 'b', 'c', 'd');
    }

    private function daily(int $device, string $date = '2031-03-10'): ?object
    {
        return DB::table('iot_energy_daily')->where('device_id', $device)->where('date', $date)->first();
    }

    // ── Perhitungan murni ────────────────────────────────────────────────────

    public function test_math_counter_reset_power_integration_and_hourly(): void
    {
        $this->assertEqualsWithDelta(7.0, EnergyMath::counterDelta([100, 102.5, 104, 1.5, 3]), 0.0001);
        $this->assertEqualsWithDelta(0.0, EnergyMath::counterDelta([5]), 0.0001);
        $this->assertEqualsWithDelta(2.0, EnergyMath::counterDelta([1, null, 'x', 3]), 0.0001);

        // 1000 W selama 1 jam penuh (sampel tiap 15 menit) = 1 kWh; jendela memotong sampel sebelum awal.
        $t0 = 1_000_000;
        $pts = [[$t0 - 300, 1000], [$t0 + 900, 1000], [$t0 + 1800, 1000], [$t0 + 2700, 1000]];
        $this->assertEqualsWithDelta(1.0, EnergyMath::integratePower($pts, $t0, $t0 + 3600, 1200), 0.0001);
        // celah > maxGap tidak dihitung penuh
        $this->assertEqualsWithDelta(1000 * 1200 / 3600 / 1000, EnergyMath::integratePower([[$t0, 1000]], $t0, $t0 + 7200, 1200), 0.0001);

        $this->assertEqualsWithDelta(1.5, EnergyMath::hourlyPower([500, 1000, 0, -3]), 0.0001);
    }

    // ── Hitung harian ────────────────────────────────────────────────────────

    public function test_compute_day_counter_increment_power_and_tariffs(): void
    {
        $s = $this->scenario();
        $this->assertSame('increment', Energy::energyMode(json_encode(['energy_kwh', 'energy_mode' => 'increment'])));
        $this->assertSame('counter', Energy::energyMode(json_encode(['energy_kwh'])));
        $this->assertSame('counter', Energy::energyMode(null));

        Energy::setTariff('pop', $s['pop'], 2000, 'B2');
        $r = Energy::computeDay(Carbon::parse('2031-03-10'));
        $this->assertSame(4, $r['saved']);

        $a = $this->daily($s['a']);
        $this->assertEqualsWithDelta(7.0, (float) $a->kwh, 0.0001);
        $this->assertSame('counter', $a->method);
        $this->assertEqualsWithDelta(14000, (float) $a->cost, 0.01);
        $this->assertSame('pop', $a->location_type);
        $this->assertSame($s['pop'], (int) $a->location_id);

        $b = $this->daily($s['b']);
        $this->assertSame('increment', $b->method);
        $this->assertEqualsWithDelta(1.0, (float) $b->kwh, 0.0001);   // bacaan 03-11 tidak ikut
        $this->assertEqualsWithDelta(2000, (float) $b->cost, 0.01);

        $c = $this->daily($s['c']);
        $this->assertSame('power', $c->method);
        $this->assertEqualsWithDelta(0.6667, (float) $c->kwh, 0.0001);
        $this->assertEqualsWithDelta(1444.70, (float) $c->tariff, 0.001);   // tarif umum
        $this->assertEqualsWithDelta(round(0.6667 * 1444.70, 2), (float) $c->cost, 0.01);

        // Idempoten: hitung ulang tidak menggandakan baris.
        Energy::computeDay(Carbon::parse('2031-03-10'));
        $this->assertSame(1, DB::table('iot_energy_daily')->where('device_id', $s['a'])->count());
    }

    public function test_increment_mode_uses_hourly_when_raw_is_gone(): void
    {
        $acc = $this->account();
        $dev = $this->device($acc, null, null, ['energy_kwh', 'energy_mode' => 'increment'], 'plug');
        foreach ([['2031-03-12 01:00:00', 0.25, 4], ['2031-03-12 02:00:00', 0.5, 2]] as [$h, $avg, $n]) {
            DB::table('iot_readings_hourly')->insert(['device_id' => $dev, 'metric' => 'energy_kwh', 'hour' => $h,
                'avg' => $avg, 'min' => 0, 'max' => $avg, 'last' => $avg, 'samples' => $n]);
        }
        Energy::computeDay(Carbon::parse('2031-03-12'));
        $row = $this->daily($dev, '2031-03-12');
        $this->assertSame('increment', $row->method);
        $this->assertEqualsWithDelta(2.0, (float) $row->kwh, 0.0001);   // 0,25×4 + 0,5×2
        $this->assertNull($row->location_type);
    }

    public function test_counter_falls_back_to_hourly_last_with_baseline(): void
    {
        $acc = $this->account();
        $dev = $this->device($acc, null, null);
        foreach ([['2031-03-10 23:00:00', 49], ['2031-03-11 00:00:00', 50], ['2031-03-11 01:00:00', 52]] as [$h, $last]) {
            DB::table('iot_readings_hourly')->insert(['device_id' => $dev, 'metric' => 'energy_kwh', 'hour' => $h,
                'avg' => $last, 'min' => $last, 'max' => $last, 'last' => $last, 'samples' => 1]);
        }
        $m = Energy::measureDay($dev, Carbon::parse('2031-03-11'));
        $this->assertSame('counter', $m['method']);
        $this->assertEqualsWithDelta(3.0, $m['kwh'], 0.0001);
        $this->assertNull(Energy::measureDay($dev, Carbon::parse('2031-03-14')));
    }

    // ── Laporan ──────────────────────────────────────────────────────────────

    public function test_report_excludes_devices_and_trend(): void
    {
        $s = $this->scenario();
        Energy::setTariff('pop', $s['pop'], 2000);
        Energy::computeDay(Carbon::parse('2031-03-10'));

        $rep = Energy::report(self::PERIOD, 'pop');
        $row = collect($rep['rows'])->firstWhere('id', $s['pop']);
        $this->assertNotNull($row);
        $this->assertEqualsWithDelta(8.0, $row['kwh'], 0.001);          // A 7 + B 1 (D dikecualikan)
        $this->assertEqualsWithDelta(16000, $row['cost'], 0.01);
        $this->assertSame(2, $row['devices']);
        $this->assertEqualsWithDelta(2000, $row['tariff'], 0.001);

        $devs = Energy::deviceRows(self::PERIOD, 'pop', $s['pop']);
        $this->assertCount(3, $devs);
        $this->assertTrue(collect($devs)->firstWhere('device_id', $s['d'])['excluded']);

        $trend = Energy::trend(self::PERIOD, 'pop', $s['pop']);
        $this->assertCount(Energy::TREND_MONTHS, $trend['kwh']);
        $this->assertEqualsWithDelta(8.0, end($trend['kwh']), 0.001);
        $this->assertEqualsWithDelta(0.0, $trend['kwh'][0], 0.001);

        Energy::setExcluded($s['d'], false);
        $row = collect(Energy::report(self::PERIOD, 'pop')['rows'])->firstWhere('id', $s['pop']);
        $this->assertEqualsWithDelta(18.0, $row['kwh'], 0.001);
    }

    // ── Posting ke Laba per POP ──────────────────────────────────────────────

    public function test_post_to_profit_is_idempotent(): void
    {
        if (!Energy::profitAvailable()) $this->markTestSkipped('Tabel Laba per POP belum ada.');
        $s = $this->scenario();
        Energy::setTariff('pop', $s['pop'], 2000);
        Energy::computeDay(Carbon::parse('2031-03-10'));

        $r = Energy::postToProfit(self::PERIOD);
        $this->assertTrue($r['ok']);
        $this->assertSame(1, $r['created']);                            // kantor tidak diposting (bukan dimensi Laba)
        $item = ProfitCostItem::where('scope_type', 'pop')->where('scope_id', $s['pop'])->where('source_text', Energy::PROFIT_MARKER . self::PERIOD)->first();
        $this->assertNotNull($item);
        $this->assertSame('listrik', $item->category);
        $this->assertSame('fixed', $item->source);
        $this->assertEqualsWithDelta(16000, (float) $item->amount, 0.01);
        $this->assertSame(self::PERIOD, $item->start_period);
        $this->assertSame(self::PERIOD, $item->end_period);

        $again = Energy::postToProfit(self::PERIOD);
        $this->assertSame(0, $again['created'] + $again['updated'] + $again['removed']);

        // Tarif berubah → item diperbarui, bukan ditambah.
        Energy::setTariff('pop', $s['pop'], 1000);
        Energy::computeDay(Carbon::parse('2031-03-10'));
        $upd = Energy::postToProfit(self::PERIOD);
        $this->assertSame(1, $upd['updated']);
        $this->assertSame(1, ProfitCostItem::where('source_text', Energy::PROFIT_MARKER . self::PERIOD)->count());
        $this->assertEqualsWithDelta(8000, (float) $item->fresh()->amount, 0.01);

        // Laba per POP membaca item tsb di kolom Listrik bulan itu saja.
        Profit::flush();
        $this->assertEqualsWithDelta(8000, Profit::report('pop', self::PERIOD)['rows'][$s['pop']]['costs']['listrik'], 0.01);
        Profit::flush();
        $this->assertEqualsWithDelta(0, Profit::report('pop', '2031-02')['rows'][$s['pop']]['costs']['listrik'], 0.01);

        // Biaya hilang (semua perangkat dikecualikan) → item dihapus.
        Energy::setExcluded($s['a'], true);
        Energy::setExcluded($s['b'], true);
        $rm = Energy::postToProfit(self::PERIOD);
        $this->assertSame(1, $rm['removed']);
        $this->assertSame(0, ProfitCostItem::where('source_text', Energy::PROFIT_MARKER . self::PERIOD)->count());
    }

    // ── Command ──────────────────────────────────────────────────────────────

    public function test_command_computes_and_posts_when_enabled(): void
    {
        $s = $this->scenario();
        Setting::set('iot_energy_post_profit', Energy::profitAvailable() ? '1' : '0');

        $this->assertSame(0, Artisan::call('iot:energy-daily', ['--date' => '2031-03-10']));
        $this->assertEqualsWithDelta(7.0, (float) $this->daily($s['a'])->kwh, 0.0001);
        if (Energy::profitAvailable()) {
            $this->assertSame(1, ProfitCostItem::where('scope_id', $s['pop'])->where('source_text', Energy::PROFIT_MARKER . self::PERIOD)->count());
        }

        // Backfill + format salah
        $this->assertSame(0, Artisan::call('iot:energy-daily', ['--from' => '2031-03-09', '--to' => '2031-03-11']));
        $this->assertNotNull($this->daily($s['b'], '2031-03-11'));
        $this->assertSame(1, Artisan::call('iot:energy-daily', ['--date' => '10-03-2031']));

        // Saklar mati → tidak menghitung (kecuali --force)
        DB::table('iot_energy_daily')->delete();
        Setting::set('iot_enabled', '0');
        Artisan::call('iot:energy-daily', ['--date' => '2031-03-10']);
        $this->assertNull($this->daily($s['a']));
        Artisan::call('iot:energy-daily', ['--date' => '2031-03-10', '--force' => true]);
        $this->assertNotNull($this->daily($s['a']));
    }

    // ── Halaman admin ────────────────────────────────────────────────────────

    public function test_admin_page_export_settings_tariff_and_exclusion(): void
    {
        $s = $this->scenario();
        Energy::computeDay(Carbon::parse('2031-03-10'));
        $this->actingAs($this->admin());

        $this->get(route('iot.energy.index', ['period' => self::PERIOD]))->assertOk()->assertSee('Energi &amp; Biaya Listrik', false)->assertSee('POP Energi');
        $this->get(route('iot.energy.index', ['period' => self::PERIOD, 'loc' => 'pop:' . $s['pop']]))->assertOk();

        $res = $this->get(route('iot.energy.export', ['period' => self::PERIOD]));
        $res->assertOk();
        $this->assertStringContainsString('energi-iot-' . self::PERIOD, (string) $res->headers->get('content-disposition'));

        $this->post(route('iot.energy.settings.update'), ['iot_energy_tariff' => '1500.5', 'iot_energy_post_profit' => '1'])->assertRedirect();
        Energy::flush();
        $this->assertEqualsWithDelta(1500.5, Energy::defaultTariff(), 0.001);
        $this->assertTrue(Energy::postProfitEnabled());

        $this->post(route('iot.energy.tariffs.store'), ['location' => 'pop:' . $s['pop'], 'tariff' => '1800', 'notes' => 'uji'])->assertRedirect();
        Energy::flush();
        $this->assertEqualsWithDelta(1800, Energy::tariffFor('pop', $s['pop']), 0.001);
        $tid = (int) DB::table('iot_energy_tariffs')->where('location_type', 'pop')->where('location_id', $s['pop'])->value('id');
        $this->delete(route('iot.energy.tariffs.destroy', $tid))->assertRedirect();
        Energy::flush();
        $this->assertEqualsWithDelta(1500.5, Energy::tariffFor('pop', $s['pop']), 0.001);

        $this->post(route('iot.energy.devices.update', $s['d']), ['exclude' => 0])->assertRedirect();
        $this->assertNotContains($s['d'], Energy::excludedIds());

        $this->post(route('iot.energy.recalculate.store'), ['period' => self::PERIOD])->assertRedirect();
        $this->assertEqualsWithDelta(7.0 * 1500.5, (float) $this->daily($s['a'])->cost, 0.05);
    }
}
