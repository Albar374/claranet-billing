<?php

namespace Tests\Feature;

use App\AppModules\Registry;
use App\Models\Setting;
use App\Models\User;
use App\Services\Analytics\AnalyticsQuery;
use App\Services\Analytics\ChurnService;
use App\Services\Analytics\RevenueForecastService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * Analitik Bisnis: skor churn berbasis aturan, proyeksi pendapatan, halaman web (izin & sensor nominal),
 * ringkasan untuk alat owner MyAsistant, dan modul native staf.
 * Semua tulisan DB di dalam transaksi (IntegrasiTestCase → di-rollback). Data uji diisolasi
 * dengan zona khusus (konstruktor service menerima filter zona).
 */
class BusinessAnalyticsTest extends IntegrasiTestCase
{
    private int $zone;
    private int $package;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        AnalyticsQuery::flushSchemaCache();
        Setting::set('auto_suspend_days', '3');
        Setting::set('default_use_admin_fee', '1');
        Setting::set('admin_fee', '5000');
        Setting::set('csat_low_threshold', '3');

        $this->zone = DB::connection('mysql')->table('zones')->insertGetId([
            'name' => 'Zona Analitik ' . uniqid(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->package = DB::connection('mysql')->table('packages')->insertGetId([
            'name' => 'Paket Analitik 20M', 'price' => 100000, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function customer(array $attrs = []): int
    {
        return $this->insertCustomer('mysql', array_merge([
            'name'       => 'Analitik ' . uniqid(),
            'zone_id'    => $this->zone,
            'package_id' => $this->package,
            'join_date'  => now()->subYears(2)->toDateString(),
        ], $attrs));
    }

    private function invoice(int $customerId, array $attrs): int
    {
        return $this->insertInvoice('mysql', $customerId, array_merge(['is_manual' => 0], $attrs));
    }

    private function ticket(int $customerId, Carbon $at, string $type = 'gangguan'): void
    {
        DB::connection('mysql')->table('tickets')->insert([
            'ticket_number' => 'TKT-AN-' . random_int(100000, 999999),
            'type' => $type, 'customer_id' => $customerId, 'title' => 'Internet mati',
            'status' => 'open', 'created_at' => $at, 'updated_at' => $at,
        ]);
    }

    private function churn(): ChurnService
    {
        return new ChurnService('mysql', 'isp', [$this->zone]);
    }

    private function row(array $rows, int $id): ?array
    {
        foreach ($rows as $r) if ($r['id'] === $id) return $r;
        return null;
    }

    private function admin(bool $hideNominal = false, string $role = 'Administrator'): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $r = Role::on('mysql')->firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        $id = DB::connection('mysql')->table('users')->insertGetId([
            'name' => 'Admin Analitik', 'email' => 'anl_' . uniqid() . '@tes.local', 'password' => bcrypt('x'),
            'company_id' => 1, 'hide_nominal' => $hideNominal, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on('mysql')->findOrFail($id);
        $u->assignRole($r);
        return $u;
    }

    /** Skenario pelanggan berisiko tinggi: tunggakan, telat bayar, isolir & banyak gangguan. */
    private function riskyCustomer(): int
    {
        $id = $this->customer(['name' => 'Budi Berisiko', 'service_status' => 'isolir']);
        // Dibayar 10 hari setelah jatuh tempo (> toleransi isolir 3 hari) dan 1 hari setelahnya.
        // Tiap invoice diberi periode berbeda: invoices punya unique (customer_id, period_start),
        // jadi periode default (bulan ini) tidak boleh dipakai dua kali. Skor churn memakai due_date/paid_at.
        $period = fn (int $monthsAgo) => [
            'period_start' => now()->startOfMonth()->subMonthsNoOverflow($monthsAgo)->toDateString(),
            'period_end'   => now()->startOfMonth()->subMonthsNoOverflow($monthsAgo)->endOfMonth()->toDateString(),
        ];
        $due1 = now()->startOfMonth()->subMonthsNoOverflow(3)->addDays(9);
        $this->invoice($id, $period(3) + ['due_date' => $due1->toDateString(),
            'status' => 'paid', 'paid_amount' => 150000, 'paid_at' => $due1->copy()->addDays(10)]);
        $due2 = now()->startOfMonth()->subMonthsNoOverflow(2)->addDays(9);
        $this->invoice($id, $period(2) + ['due_date' => $due2->toDateString(),
            'status' => 'paid', 'paid_amount' => 150000, 'paid_at' => $due2->copy()->addDay()]);
        // Dua tagihan terbuka lewat jatuh tempo (terlama 40 hari).
        $this->invoice($id, $period(1) + ['due_date' => now()->subDays(40)->toDateString(), 'status' => 'overdue']);
        $this->invoice($id, $period(0) + ['due_date' => now()->subDays(10)->toDateString(), 'status' => 'unpaid']);
        foreach ([5, 20, 60] as $d) $this->ticket($id, now()->subDays($d));
        $this->ticket($id, now()->subDays(120)); // di luar 90 hari → tidak dihitung
        return $id;
    }

    // ── Churn ────────────────────────────────────────────────────────────────

    public function test_skor_churn_berbasis_aturan_dan_penjelasannya(): void
    {
        $risky = $this->riskyCustomer();
        $clean = $this->customer(['name' => 'Siti Lancar']);
        $fresh = $this->customer(['name' => 'Andi Baru', 'join_date' => now()->subMonth()->subDays(3)->toDateString()]);

        $data = $this->churn()->compute(true);

        $r = $this->row($data['rows'], $risky);
        $this->assertNotNull($r);
        $this->assertSame(25, $r['f']['tunggakan'][0]);   // 15 + 5 (>30 hari) + 5 (≥ 2 tagihan)
        $this->assertSame(14, $r['f']['telat_bayar'][0]); // 2 × 7
        $this->assertSame(15, $r['f']['isolir'][0]);      // sedang isolir 10 + 1 × 5
        $this->assertSame(15, $r['f']['gangguan'][0]);    // 3 tiket × 5
        $this->assertSame(69, $r['score']);
        $this->assertSame('tinggi', $r['level']);
        $this->assertEquals(100000.0, $r['mrr']);

        $this->assertNull($this->row($data['rows'], $clean), 'Pelanggan lancar bersekor 0 tidak masuk daftar.');
        $baru = $this->row($data['rows'], $fresh);
        $this->assertSame(6, $baru['score']);
        $this->assertSame('rendah', $baru['level']);

        $this->assertSame(3, $data['total']);
        $this->assertSame(['tinggi' => 1, 'sedang' => 0, 'rendah' => 2], $data['counts']);
        $this->assertSame($risky, $data['rows'][0]['id'], 'Urut skor tertinggi dulu.');

        $h = $this->churn()->hydrate([$r])[0];
        $this->assertSame('Budi Berisiko', $h['customer']['name']);
        $this->assertSame('Paket Analitik 20M', $h['customer']['package']);
        $this->assertSame('tunggakan', $h['factors'][0]['kode']);
        $teks = implode(' | ', array_column($h['factors'], 'teks'));
        $this->assertStringContainsString('2 tagihan lewat jatuh tempo, terlama 40 hari', $teks);
        $this->assertStringContainsString('Sedang diisolir', $teks);
        $this->assertStringContainsString('3 tiket gangguan', $teks);
        $this->assertNotEmpty($h['advice']);
    }

    public function test_survei_redaman_dan_pelanggan_nonaktif(): void
    {
        $id = $this->customer(['name' => 'Rina Redaman']);
        if (DB::connection('mysql')->getSchemaBuilder()->hasColumn('customers', 'rx_last')) {
            DB::connection('mysql')->table('customers')->where('id', $id)->update(['rx_initial' => -19.5, 'rx_last' => -25.0]);
        }
        if (DB::connection('mysql')->getSchemaBuilder()->hasTable('customer_surveys')) {
            DB::connection('mysql')->table('customer_surveys')->insert([
                'kind' => 'nps', 'token' => 'tok' . uniqid(), 'customer_id' => $id, 'nps_score' => 2,
                'responded_at' => now()->subDays(10), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $off = $this->customer(['status' => 'inactive']);
        $this->invoice($off, ['due_date' => now()->subDays(50)->toDateString(), 'status' => 'overdue']);

        $rows = $this->churn()->compute(true)['rows'];
        $r = $this->row($rows, $id);
        $this->assertNotNull($r);
        if (isset($r['f']['redaman'])) $this->assertSame(10, $r['f']['redaman'][0]); // turun 5,5 dB
        if (isset($r['f']['survei'])) $this->assertSame(12, $r['f']['survei'][0]);   // NPS ≤ 3
        $this->assertNull($this->row($rows, $off), 'Pelanggan nonaktif tidak dinilai.');
    }

    public function test_summary_churn_untuk_owner_berupa_angka_mentah(): void
    {
        $this->riskyCustomer();
        $s = ChurnService::summary('mysql');

        foreach (['total_dinilai', 'per_level', 'rata_rata_skor', 'pendapatan_berisiko', 'teratas', 'dihitung_pada'] as $k) {
            $this->assertArrayHasKey($k, $s);
        }
        $this->assertIsInt($s['total_dinilai']);
        $this->assertSame(['tinggi', 'sedang', 'rendah'], array_keys($s['per_level']));
        $this->assertIsFloat($s['pendapatan_berisiko']);
        $this->assertLessThanOrEqual(5, count($s['teratas']));
        $this->assertNotEmpty($s['teratas']);
        $top = $s['teratas'][0];
        foreach (['id', 'customer_id', 'nama', 'skor', 'level', 'faktor', 'saran', 'mrr'] as $k) $this->assertArrayHasKey($k, $top);
        $this->assertIsInt($top['skor']);

        // Pemanggilan lewat instance (pola IntegrasiGateway) memakai koneksi default.
        $this->assertSame($s['total_dinilai'], app(ChurnService::class)->summary()['total_dinilai']);
    }

    // ── Proyeksi pendapatan ──────────────────────────────────────────────────

    public function test_mrr_proyeksi_koleksi_piutang_dan_tren(): void
    {
        $addon = DB::connection('mysql')->table('addons')->insertGetId(['name' => 'IP Publik', 'price' => 20000, 'created_at' => now(), 'updated_at' => now()]);
        $free = DB::connection('mysql')->table('packages')->insertGetId(['name' => 'Paket Gratis', 'price' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $d = $this->customer(['addon_ids' => json_encode([$addon]), 'discount_type' => 'percentage', 'discount_value' => 10]);
        $this->customer(['package_id' => $free, 'join_date' => now()->toDateString()]);
        $this->customer(['status' => 'inactive', 'updated_at' => now()]);

        // Koleksi historis: bulan −1 lunas penuh, bulan −2 terbayar separuh → 75%.
        $m1 = now()->subMonth()->startOfMonth();
        $inv1 = $this->invoice($d, ['period_start' => $m1->toDateString(), 'period_end' => $m1->copy()->endOfMonth()->toDateString(),
            'due_date' => $m1->copy()->addDays(9)->toDateString(), 'total_amount' => 100000, 'paid_amount' => 100000,
            'status' => 'paid', 'paid_at' => $m1->copy()->addDays(5)]);
        $m2 = now()->subMonths(2)->startOfMonth();
        $this->invoice($d, ['period_start' => $m2->toDateString(), 'period_end' => $m2->copy()->endOfMonth()->toDateString(),
            'due_date' => now()->subDays(45)->toDateString(), 'total_amount' => 100000, 'paid_amount' => 50000, 'status' => 'partial']);
        DB::connection('mysql')->table('payments')->insert([
            'payment_number' => 'PAY-AN-' . random_int(10000, 99999), 'invoice_id' => $inv1, 'customer_id' => $d,
            'amount' => 100000, 'method' => 'cash', 'paid_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $svc = new RevenueForecastService('mysql', 'isp', [$this->zone]);
        $r = $svc->report(true);

        // (100.000 + 20.000) − 10% = 108.000; paket gratis tanpa addon tidak ditagih; nonaktif tidak dihitung.
        $this->assertEquals(108000.0, $r['mrr']['mrr']);
        $this->assertSame(2, $r['mrr']['pelanggan_aktif']);
        $this->assertSame(1, $r['mrr']['pelanggan_berbayar']);
        $this->assertSame(now()->addMonthNoOverflow()->format('Y-m'), $r['proyeksi']['periode']);
        $this->assertEquals(113000.0, $r['proyeksi']['tagihan']); // + biaya admin 5.000
        $this->assertEquals(0.75, $r['proyeksi']['tingkat_koleksi']);
        $this->assertSame(2, $r['proyeksi']['basis_bulan']);
        $this->assertEquals(84750.0, $r['proyeksi']['pemasukan']);

        $this->assertEquals(50000.0, $r['piutang']['total']);
        $this->assertSame(1, $r['piutang']['jumlah_pelanggan']);
        $this->assertEquals(50000.0, $r['piutang']['aging']['31_60']['nominal']);

        $this->assertCount(12, $r['tren']);
        $last = end($r['tren']);
        $this->assertSame(now()->format('Y-m'), $last['bulan']);
        $this->assertSame(1, $last['baru']);
        $this->assertSame(1, $last['berhenti']);
        $this->assertSame(0, $last['net']);
        $this->assertEquals(100000.0, $last['pendapatan']);

        $s = RevenueForecastService::summary('mysql');
        foreach (['mrr', 'proyeksi_bulan_depan', 'piutang', 'tren', 'pendapatan_hilang_risiko_tinggi', 'dihitung_pada'] as $k) {
            $this->assertArrayHasKey($k, $s);
        }
        $this->assertIsFloat($s['mrr']);
        $this->assertIsFloat($s['proyeksi_bulan_depan']['pemasukan']);
        $this->assertCount(3, $s['tren']);
        $this->assertSame(array_keys(RevenueForecastService::AGING), array_keys($s['piutang']['aging']));
    }

    public function test_diskon_di_luar_periode_tidak_dihitung(): void
    {
        $c = (object) ['package_id' => 1, 'reseller_id' => null, 'addon_ids' => null, 'discount_type' => 'fixed',
            'discount_value' => 30000, 'discount_period_from' => now()->addMonths(2)->toDateString(), 'discount_period_to' => null];
        $pricing = ['packages' => [1 => 100000.0], 'addons' => [], 'reseller' => []];

        $this->assertEquals(100000.0, RevenueForecastService::valueOf($c, $pricing, now())['value']);
        $this->assertEquals(70000.0, RevenueForecastService::valueOf($c, $pricing, now()->addMonths(3))['value']);
        // Diskon tak boleh melebihi subtotal.
        $c->discount_period_from = null; $c->discount_value = 500000;
        $this->assertEquals(0.0, RevenueForecastService::valueOf($c, $pricing, now())['value']);
    }

    // ── Halaman web ──────────────────────────────────────────────────────────

    public function test_halaman_analitik_tampil_untuk_admin(): void
    {
        $this->riskyCustomer();
        $this->actingAs($this->admin());

        $this->get(route('analytics.index'))->assertOk()
            ->assertSee('Analitik Bisnis')
            ->assertSee('Budi Berisiko')
            ->assertSee('Pelanggan Berisiko')
            ->assertSee('Export Excel')
            ->assertSee('Rp 100.000');

        $this->get(route('analytics.index', ['level' => 'rendah']))->assertOk()->assertDontSee('Budi Berisiko');
        $this->get(route('analytics.index', ['q' => 'Budi Beris']))->assertOk()->assertSee('Budi Berisiko');

        $this->get(route('dashboard'))->assertOk()->assertSee('href="' . route('analytics.index') . '"', false);

        $res = $this->get(route('analytics.export'));
        $res->assertOk();
        $this->assertStringContainsString('analitik-churn-', (string) $res->headers->get('content-disposition'));
    }

    public function test_sensor_nominal_tidak_mengirim_angka_rupiah(): void
    {
        $this->riskyCustomer();
        $this->actingAs($this->admin(hideNominal: true));

        $this->get(route('analytics.index'))->assertOk()
            ->assertSee('Rp ••••')
            ->assertDontSee('Rp 100.000')
            ->assertDontSee('Export Excel');

        // Ekspor berisi nominal diblokir GuardNominalExport.
        $this->get(route('analytics.export'))->assertRedirect();
    }

    public function test_tanpa_izin_ditolak(): void
    {
        $this->actingAs($this->admin(role: 'Staf Analitik Uji ' . uniqid()));
        $this->get(route('analytics.index'))->assertRedirect(route('dashboard'));
    }

    // ── Modul native staf ────────────────────────────────────────────────────

    public function test_modul_native_ringkasan_dan_daftar_berisiko(): void
    {
        $risky = $this->riskyCustomer();
        $user = $this->admin();

        Registry::flush();
        $m = Registry::get('business-analytics');
        $this->assertNotNull($m);
        $this->assertSame(['analytics.index'], $m->menuRoutes());
        $this->assertSame('analytics.index', $m->permission());

        $req = Request::create('/api/staff/m/business-analytics', 'GET');
        $rows = $m->bind($user, $req)->query($user, $req)->orderBy('sort_key')->get();
        $ids = $rows->pluck('id')->all();
        $this->assertContains('mrr', $ids);
        $this->assertContains('level-tinggi', $ids);
        $this->assertContains('c' . $risky, $ids);

        $row = $m->row($rows->firstWhere('id', 'c' . $risky));
        $this->assertSame('Budi Berisiko', $row['title']);
        $this->assertStringStartsWith('Skor ', $row['meta']);
        $this->assertSame('danger', $row['badge']['tone']);
    }
}
