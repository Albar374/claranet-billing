<?php

namespace Tests\Feature;

use App\Models\ChurnScore;
use App\Models\Setting;
use App\Models\User;
use App\Support\Features\Churn\ChurnRisk;
use App\Support\Features\OwnerReport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * RETENSI — Pelanggan Berisiko: penilaian alasan/level (murni), sinyal dari data nyata + snapshot
 * perintah churn:score, akses halaman admin, aksi tindak lanjut (catat, WA, tiket cek jaringan),
 * bagian Laporan Owner tampil/tersembunyi sesuai churn_enabled.
 * Waktu dibekukan Rabu 25 Nov 2026 10:00.
 */
class ChurnRiskTest extends IntegrasiTestCase
{
    private const CONN = 'mysql';
    private static bool $tablesReady = false;

    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$tablesReady) {
            $file = $app->databasePath('migrations/2026_11_28_100000_create_churn_tables.php');
            $original = DB::getDefaultConnection();
            foreach (['mysql', 'mysql_b'] as $conn) {
                DB::setDefaultConnection($conn);
                try { (require $file)->up(); } catch (\Throwable) {}
                DB::setDefaultConnection($original);
            }
            self::$tablesReady = true;
        }
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (!ChurnRisk::ready(self::CONN)) {
            $this->markTestSkipped('Tabel churn belum tersedia.');
        }
        $this->withoutVite();
        Http::fake(['*' => Http::response([], 200)]);
        $this->travelTo(Carbon::parse('2026-11-25 10:00:00'));
        foreach (ChurnRisk::SETTINGS as $key => [$default]) Setting::set($key, $default, $key, 'text', 'churn');
        Setting::set('churn_enabled', '1', 'churn_enabled', 'text', 'churn');
        Setting::set('csat_low_threshold', '3');
        Setting::set('auto_suspend_days', '3');
    }

    private function admin(): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $r = Role::on('mysql')->firstOrCreate(['name' => 'Administrator', 'guard_name' => 'web']);
        $id = DB::connection('mysql')->table('users')->insertGetId([
            'name' => 'Admin Churn', 'email' => 'churn_' . uniqid() . '@tes.local',
            'password' => bcrypt('x'), 'company_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on('mysql')->findOrFail($id);
        $u->assignRole($r);
        return $u;
    }

    /** Pelanggan berisiko: telat 3 dari 4 bulan (2 di antaranya lewat toleransi isolir), 2 tiket, CSAT 2/5, ajukan turun paket. */
    private function riskyCustomer(): int
    {
        $c = $this->insertCustomer(self::CONN, ['name' => 'Churn Berisiko Uji', 'whatsapp' => '081234567890', 'join_date' => '2025-01-01']);
        $invoices = [
            ['2026-08-01', '2026-08-10', '2026-08-20 10:00:00'], // telat 10 hari → isolir
            ['2026-09-01', '2026-09-10', '2026-09-12 10:00:00'], // telat 2 hari
            ['2026-10-01', '2026-10-10', '2026-10-05 10:00:00'], // tepat waktu
            ['2026-11-01', '2026-11-10', '2026-11-25 08:00:00'], // telat 15 hari → isolir
        ];
        foreach ($invoices as [$ps, $due, $paid]) {
            $this->insertInvoice(self::CONN, $c, [
                'period_start' => $ps, 'period_end' => Carbon::parse($ps)->endOfMonth()->toDateString(),
                'invoice_date' => $ps, 'due_date' => $due, 'total_amount' => 150000, 'paid_amount' => 150000,
                'status' => 'paid', 'paid_at' => $paid,
            ]);
        }
        foreach (['2026-11-05 09:00:00', '2026-11-20 09:00:00'] as $i => $at) {
            DB::connection(self::CONN)->table('tickets')->insert([
                'ticket_number' => 'TCH-' . random_int(100000, 999999) . $i, 'type' => 'gangguan', 'customer_id' => $c,
                'title' => 'Internet lambat', 'priority' => 'medium', 'status' => 'closed', 'created_at' => $at, 'updated_at' => $at,
            ]);
        }
        DB::connection(self::CONN)->table('customer_surveys')->insert([
            'kind' => 'csat', 'token' => 'churntes' . bin2hex(random_bytes(10)), 'customer_id' => $c, 'rating' => 2,
            'responded_at' => '2026-11-21 10:00:00', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::connection(self::CONN)->table('package_change_requests')->insert([
            'customer_id' => $c, 'to_package_id' => 1, 'direction' => 'downgrade', 'status' => 'pending',
            'created_at' => '2026-11-22 10:00:00', 'updated_at' => '2026-11-22 10:00:00',
        ]);
        return $c;
    }

    private function texts(array $reasons): array
    {
        return array_column($reasons, 'text');
    }

    public function test_penilaian_alasan_dan_level(): void
    {
        $r = ChurnRisk::evaluate(['late' => 3, 'late_of' => 4, 'tickets' => 2, 'csat_low' => true, 'csat' => 2, 'downgrade' => true]);
        $this->assertSame(79, $r['score']); // 24 + 20 + 15 + 20
        $this->assertSame('tinggi', $r['level']);
        $t = $this->texts($r['reasons']);
        $this->assertContains('Telat bayar 3 dari 4 bulan terakhir', $t);
        $this->assertContains('2 tiket gangguan dalam 30 hari', $t);
        $this->assertContains('CSAT 2/5', $t);
        $this->assertContains('Mengajukan turun paket', $t);
        $this->assertSame(24, $r['reasons'][0]['points']); // urut poin terbesar

        $r = ChurnRisk::evaluate(['overdue' => 1, 'isolir_now' => true, 'hold' => true]);
        $this->assertSame(32, $r['score']);
        $this->assertSame('sedang', $r['level']);
        $this->assertContains('Sedang diisolir', $this->texts($r['reasons']));
        $this->assertContains('Mengajukan cuti berlangganan', $this->texts($r['reasons']));

        $r = ChurnRisk::evaluate(['isolir' => 2, 'csat_low' => true, 'nps' => 4]);
        $this->assertSame('rendah', $r['level']);
        $this->assertContains('Sering diisolir (2× dalam 6 bulan)', $this->texts($r['reasons']));
        $this->assertContains('NPS 4/10', $this->texts($r['reasons']));

        $r = ChurnRisk::evaluate([]);
        $this->assertSame(0, $r['score']);
        $this->assertSame('rendah', $r['level']);
        $this->assertSame([], $r['reasons']);

        // Skor dibatasi 100; bobot bisa diatur lewat setting.
        $r = ChurnRisk::evaluate(['late' => 4, 'overdue' => 2, 'isolir_now' => true, 'isolir' => 3, 'tickets' => 3, 'csat_low' => true, 'downgrade' => true, 'hold' => true]);
        $this->assertSame(100, $r['score']);
        Setting::set('churn_w_downgrade', '70', 'x', 'text', 'churn');
        $this->assertSame('tinggi', ChurnRisk::evaluate(['downgrade' => true])['level']);
    }

    public function test_perintah_churn_score_menyimpan_snapshot(): void
    {
        $c = $this->riskyCustomer();
        $calm = $this->insertCustomer(self::CONN, ['name' => 'Churn Tenang Uji']);
        $gone = $this->insertCustomer(self::CONN, ['name' => 'Churn Berhenti Uji', 'status' => 'inactive']);
        DB::connection(self::CONN)->table('churn_scores')->insert([
            'customer_id' => $gone, 'score' => 90, 'level' => 'tinggi', 'reasons' => '[]', 'computed_at' => now()->subDay(),
        ]);

        $this->assertSame(0, Artisan::call('churn:score', ['--connection' => self::CONN]));

        $s = ChurnScore::on(self::CONN)->where('customer_id', $c)->firstOrFail();
        $this->assertSame(91, $s->score); // telat 3×8 + isolir 2×6 + tiket 2×10 + CSAT 15 + turun paket 20
        $this->assertSame('tinggi', $s->level);
        $t = $s->reasonTexts();
        $this->assertContains('Telat bayar 3 dari 4 bulan terakhir', $t);
        $this->assertContains('Sering diisolir (2× dalam 6 bulan)', $t);
        $this->assertContains('2 tiket gangguan dalam 30 hari', $t);
        $this->assertContains('CSAT 2/5', $t);
        $this->assertContains('Mengajukan turun paket', $t);
        $this->assertNotNull($s->computed_at);

        $calmRow = ChurnScore::on(self::CONN)->where('customer_id', $calm)->firstOrFail();
        $this->assertSame(0, $calmRow->score);
        $this->assertSame('rendah', $calmRow->level);
        $this->assertFalse(DB::connection(self::CONN)->table('churn_scores')->where('customer_id', $gone)->exists());

        // Fitur nonaktif → perintah tidak menghitung.
        Setting::set('churn_enabled', '0', 'x', 'text', 'churn');
        DB::connection(self::CONN)->table('churn_scores')->where('customer_id', $calm)->delete();
        $this->assertSame(0, Artisan::call('churn:score', ['--connection' => self::CONN]));
        $this->assertFalse(DB::connection(self::CONN)->table('churn_scores')->where('customer_id', $calm)->exists());
    }

    public function test_halaman_butuh_login_dan_admin_bisa_akses(): void
    {
        $c = $this->riskyCustomer();
        ChurnRisk::snapshot(self::CONN, [$c]);

        $this->get(route('churn.index'))->assertRedirect();
        $this->post(route('churn.recompute'))->assertRedirect();
        $this->assertGuest();

        $this->actingAs($this->admin());
        $this->get(route('churn.index', ['level' => 'tinggi', 'scope' => 'all', 'q' => 'Churn Berisiko Uji']))
            ->assertOk()->assertSee('Churn Berisiko Uji')->assertSee('Telat bayar 3 dari 4 bulan terakhir')->assertSee('Hubungi via WA');
        $this->get(route('churn.index', ['sort' => 'name', 'dir' => 'asc', 'level' => 'semua']))->assertOk();

        $this->from(route('churn.index'))->post(route('churn.recompute'))
            ->assertRedirect(route('churn.index'))->assertSessionHas('success');

        // Kartu risiko di detail pelanggan (partial yang di-include customers.show).
        $customer = \App\Models\Customer::on(self::CONN)->findOrFail($c);
        $html = view('features.churn._customer-badge', ['customer' => $customer])->render();
        $this->assertStringContainsString('Risiko Berhenti', $html);
        $this->assertStringContainsString('Mengajukan turun paket', $html);
        Setting::set('churn_enabled', '0', 'x', 'text', 'churn');
        $this->assertStringNotContainsString('Risiko Berhenti', view('features.churn._customer-badge', ['customer' => $customer])->render());
    }

    public function test_aksi_tindak_lanjut(): void
    {
        $c = $this->riskyCustomer();
        ChurnRisk::snapshot(self::CONN, [$c]);
        $admin = $this->admin();
        $this->actingAs($admin);

        $this->from(route('churn.index'))->post(route('churn.followup', $c), ['action' => 'contacted', 'note' => 'Sudah ditelepon, minta dicek'])
            ->assertRedirect(route('churn.index'))->assertSessionHas('success');
        $f = DB::connection(self::CONN)->table('churn_followups')->where('customer_id', $c)->where('action', 'contacted')->first();
        $this->assertNotNull($f);
        $this->assertSame('Sudah ditelepon, minta dicek', $f->note);
        $this->assertSame((int) $admin->id, (int) $f->user_id);
        $this->assertSame(91, (int) $f->score);

        $res = $this->post(route('churn.whatsapp', $c));
        $res->assertRedirect();
        $this->assertStringStartsWith('https://wa.me/6281234567890?text=', $res->headers->get('Location'));
        $this->assertStringContainsString(rawurlencode('Churn Berisiko Uji'), $res->headers->get('Location'));
        $this->assertTrue(DB::connection(self::CONN)->table('churn_followups')->where('customer_id', $c)->where('action', 'wa')->exists());

        $this->from(route('churn.index'))->post(route('churn.ticket', $c), ['note' => 'Cek ODP'])
            ->assertRedirect(route('churn.index'))->assertSessionHas('success');
        $t = DB::connection(self::CONN)->table('tickets')->where('customer_id', $c)->where('status', 'open')->first();
        $this->assertNotNull($t);
        $this->assertSame('gangguan', $t->type);
        $this->assertStringContainsString('Cek jaringan proaktif', $t->title);
        $this->assertStringContainsString('Cek ODP', (string) $t->description);
        $this->assertTrue(DB::connection(self::CONN)->table('churn_followups')->where('customer_id', $c)->where('action', 'ticket')->exists());

        // Tiket kedua ditolak selama masih ada tiket gangguan terbuka.
        $this->from(route('churn.index'))->post(route('churn.ticket', $c))->assertSessionHas('error');
        $this->assertSame(1, DB::connection(self::CONN)->table('tickets')->where('customer_id', $c)->where('status', 'open')->count());

        // Aksi tidak valid ditolak validasi.
        $this->from(route('churn.index'))->post(route('churn.followup', $c), ['action' => 'hapus'])->assertSessionHasErrors('action');
    }

    public function test_bagian_laporan_owner_tampil_dan_tersembunyi(): void
    {
        $c = $this->riskyCustomer();
        ChurnRisk::snapshot(self::CONN, [$c]);

        $d = OwnerReport::build('weekly');
        $this->assertIsArray($d['churn']);
        $this->assertGreaterThanOrEqual(1, $d['churn']['count']);
        $row = collect($d['churn']['top'])->firstWhere('name', 'Churn Berisiko Uji');
        if ($row === null) {
            // Data lama di DB tes bisa memenuhi 10 teratas; pastikan pelanggan ini memang tinggi.
            $this->assertSame('tinggi', ChurnScore::on(self::CONN)->where('customer_id', $c)->value('level'));
        } else {
            $this->assertSame(91, $row['score']);
            $this->assertSame('Telat bayar 3 dari 4 bulan terakhir', $row['reason']);
        }
        $html = view('features.owner-report.pdf', ['data' => $d])->render();
        $this->assertStringContainsString('Pelanggan berisiko tinggi', $html);

        Setting::set('churn_enabled', '0', 'x', 'text', 'churn');
        $d = OwnerReport::build('weekly');
        $this->assertNull($d['churn']);
        $html = view('features.owner-report.pdf', ['data' => $d])->render();
        $this->assertStringNotContainsString('Pelanggan berisiko tinggi', $html);
    }
}
