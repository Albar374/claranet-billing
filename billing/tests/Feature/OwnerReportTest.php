<?php

namespace Tests\Feature;

use App\Mail\OwnerReportMail;
use App\Models\OwnerReport as OwnerReportModel;
use App\Models\Setting;
use App\Models\User;
use App\Models\WhatsappGateway;
use App\Support\Features\OwnerReport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * Laporan Owner Otomatis: build() (struktur & angka pada fixture kecil, dibandingkan sebagai selisih terhadap
 * data yang sudah ada), generate menyimpan record + PDF (Storage::fake), pengiriman WA (Http::fake gateway
 * fonnte) & email (Mail::fake), scheduler tidak membuat laporan ganda untuk periode yang sama, route admin
 * butuh login, link file publik wajib bertanda tangan.
 *
 * Waktu dibekukan di Rabu 25 Nov 2026 → minggu terakhir lengkap = 16–22 Nov 2026, bulan = Oktober 2026.
 */
class OwnerReportTest extends IntegrasiTestCase
{
    private const CONN = 'mysql';

    protected function setUp(): void
    {
        parent::setUp();
        if (!OwnerReport::ready(self::CONN)) {
            $this->markTestSkipped('Migration Laporan Owner belum dijalankan.');
        }
        $this->withoutVite();
        Http::preventStrayRequests();
        Storage::fake(OwnerReport::DISK);
        $this->travelTo(Carbon::parse('2026-11-25 10:00:00'));
        Setting::set('owner_report_send_wa', '0');
        Setting::set('owner_report_send_email', '0');
        Setting::set('owner_report_wa_numbers', '');
        Setting::set('owner_report_emails', '');
    }

    private function admin(): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $r = Role::on('mysql')->firstOrCreate(['name' => 'Administrator', 'guard_name' => 'web']);
        $id = DB::connection('mysql')->table('users')->insertGetId([
            'name' => 'Admin Laporan Owner', 'email' => 'owner_rpt_' . uniqid() . '@tes.local',
            'password' => bcrypt('x'), 'company_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on('mysql')->findOrFail($id);
        $u->assignRole($r);
        return $u;
    }

    /** Fixture kecil: 1 pelanggan baru minggu lalu, 1 tagihan lunas minggu lalu, 1 tunggakan 46 hari, 2 pembayaran. */
    private function fixture(): int
    {
        $c = $this->insertCustomer(self::CONN, ['name' => 'Owner Baru Uji', 'join_date' => '2026-11-18']);
        $paid = $this->insertInvoice(self::CONN, $c, [
            'invoice_date' => '2026-11-17', 'period_start' => '2026-11-17', 'period_end' => '2026-12-16',
            'due_date' => '2026-11-27', 'total_amount' => 200000, 'paid_amount' => 200000, 'status' => 'paid',
        ]);
        $this->insertInvoice(self::CONN, $c, [
            'invoice_date' => '2026-10-01', 'period_start' => '2026-10-01', 'period_end' => '2026-10-31',
            'due_date' => '2026-10-10', 'total_amount' => 150000, 'paid_amount' => 0, 'status' => 'unpaid',
        ]);
        foreach ([['2026-11-19 10:00:00', 200000, 'cash'], ['2026-11-10 09:00:00', 100000, 'transfer']] as [$at, $amt, $m]) {
            DB::connection(self::CONN)->table('payments')->insert([
                'payment_number' => 'PAY-OWN-' . random_int(100000, 999999), 'invoice_id' => $paid, 'customer_id' => $c,
                'amount' => $amt, 'method' => $m, 'paid_at' => $at, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        return $c;
    }

    public function test_periode_dan_label(): void
    {
        [$s, $e, $ps, $pe] = OwnerReport::range('weekly');
        $this->assertSame('2026-11-16', $s->toDateString());
        $this->assertSame('2026-11-22', $e->toDateString());
        $this->assertSame('2026-11-09', $ps->toDateString());
        $this->assertSame('2026-11-15', $pe->toDateString());
        $this->assertSame('16–22 November 2026', OwnerReport::periodLabel('weekly', $s, $e));

        [$s, $e] = OwnerReport::range('monthly');
        $this->assertSame('2026-10-01', $s->toDateString());
        $this->assertSame('2026-10-31', $e->toDateString());
        $this->assertSame('Oktober 2026', OwnerReport::periodLabel('monthly', $s, $e));
        $this->assertSame('28 Oktober – 3 November 2026', OwnerReport::periodLabel('weekly', '2026-10-28', '2026-11-03'));
    }

    public function test_build_struktur_dan_angka(): void
    {
        $before = OwnerReport::build('weekly');
        $this->fixture();
        $d = OwnerReport::build('weekly');

        foreach (['company_name', 'logo_path', 'period', 'period_label', 'prev_label', 'start', 'end', 'generated_at',
                  'revenue', 'invoices', 'arrears', 'customers', 'tickets', 'incidents', 'network', 'highlights'] as $k) {
            $this->assertArrayHasKey($k, $d);
        }
        $this->assertSame('weekly', $d['period']);
        $this->assertSame('16–22 November 2026', $d['period_label']);
        $this->assertSame('9–15 November 2026', $d['prev_label']);
        $this->assertInstanceOf(\Carbon\Carbon::class, $d['start']);
        $this->assertCount(7, $d['revenue']['daily']);
        $this->assertCount(4, $d['arrears']['aging']);
        $this->assertSame('0–30 hari', $d['arrears']['aging'][0]['label']);
        $this->assertGreaterThanOrEqual(3, count($d['highlights']));
        $this->assertLessThanOrEqual(6, count($d['highlights']));

        // Pendapatan
        $this->assertSame(200000, $d['revenue']['total'] - $before['revenue']['total']);
        $this->assertSame(100000, $d['revenue']['prev'] - $before['revenue']['prev']);
        if ($before['revenue']['total'] === 0 && $before['revenue']['prev'] === 0) {
            $this->assertEquals(100.0, $d['revenue']['change_pct']);
            $this->assertSame('Tunai', $d['revenue']['by_method'][0]['label']);
            $this->assertStringContainsString('naik 100%', $d['highlights'][0]);
        }
        $day = collect($d['revenue']['daily'])->firstWhere('date', '2026-11-19');
        $dayBefore = collect($before['revenue']['daily'])->firstWhere('date', '2026-11-19');
        $this->assertSame(200000, $day['amount'] - $dayBefore['amount']);

        // Tagihan & koleksi
        $this->assertSame(1, $d['invoices']['issued_count'] - $before['invoices']['issued_count']);
        $this->assertSame(200000, $d['invoices']['issued_amount'] - $before['invoices']['issued_amount']);
        $this->assertSame(1, $d['invoices']['paid_count'] - $before['invoices']['paid_count']);

        // Tunggakan: 150.000, jatuh tempo 10 Okt → 46 hari → bucket 31–60
        $this->assertSame(150000, $d['arrears']['total_amount'] - $before['arrears']['total_amount']);
        $this->assertSame(1, $d['arrears']['customer_count'] - $before['arrears']['customer_count']);
        $this->assertSame(150000, $d['arrears']['aging'][1]['amount'] - $before['arrears']['aging'][1]['amount']);

        // Pelanggan baru
        $this->assertSame(1, $d['customers']['new'] - $before['customers']['new']);
        $this->assertSame(1, $d['customers']['active'] - $before['customers']['active']);
        $this->assertContains('Owner Baru Uji', array_column($d['customers']['new_list'], 'name'));
        $this->assertSame($d['customers']['new'] - $d['customers']['stopped'], $d['customers']['net_change']);

        // Ringkasan tersimpan bisa dipulihkan (tanggal kembali jadi Carbon).
        $h = OwnerReport::hydrate(OwnerReport::serialize($d));
        $this->assertSame('2026-11-16', $h['start']->toDateString());
        $this->assertSame($d['revenue']['total'], $h['revenue']['total']);
    }

    public function test_generate_menyimpan_record_pdf_dan_mengirim_wa_email(): void
    {
        $this->fixture();
        Mail::fake();
        Http::fake(['wa-owner.example.test/*' => Http::response(['status' => true], 200)]);
        Setting::set('whatsapp_enabled', '1');
        WhatsappGateway::query()->update(['is_default' => false]);
        WhatsappGateway::create([
            'name' => 'Fonnte Uji', 'provider' => 'fonnte', 'api_url' => 'https://wa-owner.example.test/send',
            'api_key' => 'tes', 'is_active' => true, 'is_default' => true,
        ]);
        Setting::set('owner_report_send_wa', '1');
        Setting::set('owner_report_wa_numbers', '081234567890');
        Setting::set('owner_report_send_email', '1');
        Setting::set('owner_report_emails', 'owner@example.test');

        $r = OwnerReport::generate('weekly', true);

        $this->assertSame('sent', $r->status, (string) $r->error);
        $this->assertSame('2026-11-16', $r->period_start->toDateString());
        $this->assertSame('2026-11-22', $r->period_end->toDateString());
        $this->assertSame('16–22 November 2026', $r->period_label);
        $this->assertNotEmpty($r->file_path);
        Storage::disk(OwnerReport::DISK)->assertExists($r->file_path);
        $this->assertStringStartsWith('%PDF', (string) Storage::disk(OwnerReport::DISK)->get($r->file_path));
        $this->assertIsArray($r->summary);
        $this->assertSame('weekly', $r->summary['period']);

        $this->assertCount(2, $r->sent_to);
        $this->assertSame(['wa', 'email'], array_column($r->sent_to, 'channel'));
        $this->assertSame('6281234567890', $r->sent_to[0]['to']);
        $this->assertTrue($r->sent_to[0]['ok'] && $r->sent_to[1]['ok']);

        Http::assertSent(fn ($req) => str_contains($req->url(), 'wa-owner.example.test')
            && str_contains((string) $req['message'], 'LAPORAN OWNER MINGGUAN')
            && str_contains((string) $req['message'], '/laporan-owner/file/' . $r->id)
            && str_contains((string) $req['message'], 'signature='));
        Mail::assertSent(OwnerReportMail::class, fn (OwnerReportMail $m) => $m->hasTo('owner@example.test') && $m->report->is($r));

        // Buat ulang periode sama → record yang sama diperbarui, bukan dobel.
        $again = OwnerReport::generate('weekly', false);
        $this->assertSame($r->id, $again->id);
        $this->assertSame('generated', $again->status);
        $this->assertSame(1, OwnerReportModel::on(self::CONN)->where('period', 'weekly')->whereDate('period_start', '2026-11-16')->count());
    }

    public function test_kirim_tanpa_tujuan_berstatus_failed(): void
    {
        $r = OwnerReport::generate('monthly', true);
        $this->assertSame('failed', $r->status);
        $this->assertSame([], $r->sent_to);
        $this->assertStringContainsString('Tidak ada tujuan', (string) $r->error);
        Storage::disk(OwnerReport::DISK)->assertExists($r->file_path);
    }

    public function test_scheduler_tidak_dobel_untuk_periode_sama(): void
    {
        Setting::set('owner_report_enabled', '1');
        Setting::set('owner_report_weekly_enabled', '1');
        Setting::set('owner_report_weekly_day', '3'); // Rabu 25 Nov 2026
        Setting::set('owner_report_monthly_enabled', '0');

        $count = fn () => OwnerReportModel::on(self::CONN)->where('period', 'weekly')->whereDate('period_start', '2026-11-16')->count();

        $this->assertSame(0, \Illuminate\Support\Facades\Artisan::call('report:owner'));
        $this->assertSame(1, $count());
        $this->assertSame(0, \Illuminate\Support\Facades\Artisan::call('report:owner'));
        $this->assertSame(0, \Illuminate\Support\Facades\Artisan::call('report:owner weekly'));
        $this->assertSame(1, $count());
        $this->assertSame(0, OwnerReportModel::on(self::CONN)->where('period', 'monthly')->whereDate('period_start', '2026-10-01')->count());

        // Bukan hari kirim → tidak membuat apa-apa.
        Setting::set('owner_report_weekly_day', '1');
        $this->assertSame([], OwnerReport::duePeriods());

        // Master mati → mode jadwal tidak membuat laporan bulanan walau tanggalnya cocok.
        Setting::set('owner_report_enabled', '0');
        Setting::set('owner_report_monthly_enabled', '1');
        Setting::set('owner_report_monthly_day', '25');
        $this->assertSame(0, \Illuminate\Support\Facades\Artisan::call('report:owner'));
        $this->assertSame(0, OwnerReportModel::on(self::CONN)->where('period', 'monthly')->whereDate('period_start', '2026-10-01')->count());
    }

    public function test_route_admin_butuh_login(): void
    {
        $this->get(route('owner-report.index'))->assertRedirect();
        $this->get(route('owner-report.preview', ['period' => 'weekly']))->assertRedirect();
        $this->post(route('owner-report.generate'), ['period' => 'weekly'])->assertRedirect();
        $this->assertGuest();

        $this->actingAs($this->admin());
        $this->get(route('owner-report.index'))->assertOk();
        $this->get(route('owner-report.preview', ['period' => 'weekly']))->assertOk()->assertSee('16–22 November 2026');

        $this->from(route('owner-report.index'))->post(route('owner-report.generate'), ['period' => 'weekly', 'send' => 0])
            ->assertRedirect(route('owner-report.index'))->assertSessionHas('success');
        $r = OwnerReportModel::on(self::CONN)->where('period', 'weekly')->whereDate('period_start', '2026-11-16')->firstOrFail();
        $this->get(route('owner-report.download', $r))->assertOk()->assertHeader('content-type', 'application/pdf');

        $this->from(route('owner-report.index'))->post(route('owner-report.settings'), [
            'enabled' => '1', 'weekly_enabled' => '1', 'weekly_day' => 2, 'monthly_day' => 5, 'send_time' => '08:30',
            'wa_numbers' => '081234567890, 0812 9999 8888', 'emails' => 'a@example.test', 'send_wa' => '1',
        ])->assertRedirect(route('owner-report.index'))->assertSessionHas('success');
        $s = OwnerReport::settings();
        $this->assertTrue($s['enabled']);
        $this->assertFalse($s['monthly_enabled']);
        $this->assertSame(2, $s['weekly_day']);
        $this->assertSame('08:30', $s['send_time']);
        $this->assertSame('6281234567890, 6281299998888', $s['wa_numbers']);
        $this->assertFalse($s['send_email']);
    }

    public function test_file_publik_wajib_bertanda_tangan(): void
    {
        $r = OwnerReport::generate('weekly', false);

        $this->get('/laporan-owner/file/' . $r->id . '?c=1')->assertForbidden();
        $this->get(OwnerReport::signedUrl($r) . 'x')->assertForbidden();

        $this->get(OwnerReport::signedUrl($r))->assertOk()->assertHeader('content-type', 'application/pdf');

        // Link kedaluwarsa setelah 14 hari.
        $url = OwnerReport::signedUrl($r);
        $this->travel(15)->days();
        $this->get($url)->assertForbidden();
    }
}
