<?php

namespace Tests\Feature;

use App\AppModules\Registry;
use App\AppModules\Sla\SlaBoardModule;
use App\Models\Setting;
use App\Models\StaffNotification;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Features\Sla\BusinessCalendar;
use App\Support\Features\Sla\Sla;
use App\Support\Features\Sla\SlaPolicy;
use App\Support\Features\Sla\TicketSla;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * SLA TIKET & ESKALASI: kalender jam kerja (+libur), pemilihan kebijakan paling spesifik, hitung batas waktu via observer,
 * respons/selesai dari perubahan status, tangga eskalasi L1→L2→L3 (sekali per level, idempoten), baseline tanpa notifikasi
 * untuk tiket lama, laporan kepatuhan, halaman web + izin + ekspor, badge detail tiket, modul aplikasi staf, saklar mati.
 */
class SlaTest extends IntegrasiTestCase
{
    private const CONN = 'mysql';
    private static bool $tablesReady = false;

    /** Tabel fitur dibuat SEBELUM transaksi tes dimulai (DDL MySQL = implicit commit). */
    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$tablesReady) {
            $file = $app->databasePath('migrations/2026_12_05_130000_create_sla_tables.php');
            $original = DB::getDefaultConnection();
            foreach (['mysql', 'mysql_b'] as $conn) {
                DB::setDefaultConnection($conn);
                try { (require $file)->up(); } catch (\Throwable) { /* tes di-skip di setUp */ }
                DB::setDefaultConnection($original);
            }
            self::$tablesReady = true;
        }
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        Sla::flush();
        if (!Sla::ready(self::CONN)) $this->markTestSkipped('Migration SLA Tiket belum dijalankan.');
        Http::fake(['*' => Http::response(['success' => true], 200)]);
        foreach ([
            'sla_enabled' => '1', 'sla_work_start' => '08:00', 'sla_work_end' => '17:00', 'sla_work_days' => '1,2,3,4,5,6',
            'sla_holidays' => '', 'sla_l2_role' => '', 'sla_wa_enabled' => '0', 'sla_escalate_max_days' => '30',
            'whatsapp_enabled' => '0',
        ] as $k => $v) {
            Setting::set($k, $v);
        }
        // Tabel per-tes bersih (dibungkus transaksi).
        DB::connection(self::CONN)->table('sla_policies')->delete();
        DB::connection(self::CONN)->table('ticket_sla')->delete();
        Sla::flush();
        Registry::flush();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Registry::flush();
        parent::tearDown();
    }

    // ── Fixture ──────────────────────────────────────────────────────────────

    private function user(string $roleName = 'Administrator', array $perms = []): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $r = Role::on(self::CONN)->firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        foreach ($perms as $p) {
            $r->givePermissionTo(Permission::on(self::CONN)->firstOrCreate(['name' => $p, 'guard_name' => 'web']));
        }
        $id = DB::connection(self::CONN)->table('users')->insertGetId([
            'name' => 'Staf SLA ' . substr(uniqid(), -5), 'email' => 'sla_' . uniqid('', true) . '@tes.local', 'password' => bcrypt('x'),
            'is_active' => 1, 'company_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on(self::CONN)->findOrFail($id);
        $u->assignRole($r);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        return $u;
    }

    private function policy(array $attrs = []): SlaPolicy
    {
        return SlaPolicy::create(array_merge([
            'name' => 'Kebijakan Uji ' . substr(uniqid(), -4), 'ticket_type' => null, 'priority' => null,
            'response_hours' => 1, 'resolve_hours' => 4, 'business_hours' => false, 'warn_percent' => 50,
            'l3_after_hours' => 2, 'l2_role' => null, 'is_active' => true,
        ], $attrs));
    }

    /** Tiket lewat Eloquent (memicu observer). */
    private function ticket(array $attrs = []): Ticket
    {
        return Ticket::create(array_merge([
            'ticket_number' => 'TKT-SLA-' . random_int(100000, 999999),
            'type' => 'gangguan', 'title' => 'Internet mati uji SLA', 'priority' => 'medium', 'status' => 'open',
        ], $attrs));
    }

    private function slaOf(Ticket $t): ?TicketSla
    {
        return TicketSla::on(self::CONN)->where('ticket_id', $t->id)->first();
    }

    private function notifCount(int $userId): int
    {
        return StaffNotification::where('user_id', $userId)->where('type', Sla::STAFF_NOTIF_TYPE)->count();
    }

    // ── Kalender & kebijakan ─────────────────────────────────────────────────

    public function test_kalender_jam_kerja_dan_libur(): void
    {
        $cal = new BusinessCalendar('08:00', '17:00', [1, 2, 3, 4, 5, 6], ['2026-12-08']);
        // Senin 16:00 + 2 jam → Senin sisa 1 jam, Selasa 8 Des libur → Rabu 09:00.
        $this->assertSame('2026-12-09 09:00', $cal->addMinutes(Carbon::parse('2026-12-07 16:00'), 120)->format('Y-m-d H:i'));
        // Sabtu 16:30 + 60 menit → Minggu libur mingguan → Senin 08:30.
        $this->assertSame('2026-12-14 08:30', $cal->addMinutes(Carbon::parse('2026-12-12 16:30'), 60)->format('Y-m-d H:i'));
        // Sebelum jam kerja → mulai dari 08:00.
        $this->assertSame('2026-12-07 09:30', $cal->addMinutes(Carbon::parse('2026-12-07 06:10'), 90)->format('Y-m-d H:i'));
        // Konfigurasi tidak valid → 24/7.
        $bad = new BusinessCalendar('17:00', '08:00', [1]);
        $this->assertSame('2026-12-07 18:00', $bad->addMinutes(Carbon::parse('2026-12-07 16:00'), 120)->format('Y-m-d H:i'));
        $this->assertSame(['2026-12-25', '2027-01-01'], BusinessCalendar::parseHolidays("2026-12-25 Natal\n2027-01-01, x"));
    }

    public function test_kebijakan_paling_spesifik_dipilih(): void
    {
        $umum = $this->policy(['name' => 'Umum']);
        $jenis = $this->policy(['name' => 'Gangguan', 'ticket_type' => 'gangguan']);
        $kritis = $this->policy(['name' => 'Kritis', 'priority' => 'critical']);
        $both = $this->policy(['name' => 'Gangguan Kritis', 'ticket_type' => 'gangguan', 'priority' => 'critical']);
        $this->policy(['name' => 'Nonaktif', 'ticket_type' => 'gangguan', 'priority' => 'high', 'is_active' => false]);
        $pol = Sla::policies(self::CONN);

        $t = new Ticket(['type' => 'gangguan', 'priority' => 'critical']);
        $this->assertSame($both->id, Sla::matchPolicy($t, $pol)->id);
        $t = new Ticket(['type' => 'gangguan', 'priority' => 'high']);
        $this->assertSame($jenis->id, Sla::matchPolicy($t, $pol)->id);
        $t = new Ticket(['type' => 'pemasangan', 'priority' => 'critical']);
        $this->assertSame($kritis->id, Sla::matchPolicy($t, $pol)->id);
        $t = new Ticket(['type' => 'survei', 'priority' => 'low']);
        $this->assertSame($umum->id, Sla::matchPolicy($t, $pol)->id);
    }

    // ── Observer ─────────────────────────────────────────────────────────────

    public function test_observer_menghitung_batas_waktu_respons_dan_selesai(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-07 16:00:00')); // Senin
        $this->policy(['ticket_type' => 'gangguan', 'response_hours' => 2, 'resolve_hours' => 10, 'business_hours' => true, 'warn_percent' => 50]);
        $t = $this->ticket();
        $s = $this->slaOf($t);
        $this->assertNotNull($s);
        $this->assertSame('2026-12-08 09:00', $s->response_due_at->format('Y-m-d H:i'));   // 1 jam Senin + 1 jam Selasa
        $this->assertSame('2026-12-08 17:00', $s->resolve_due_at->format('Y-m-d H:i'));    // 1 jam Senin + 9 jam Selasa
        $this->assertSame('2026-12-07 17:00', $s->response_warn_at->format('Y-m-d H:i'));
        $this->assertSame('on_track', Sla::stateOf($s));

        Carbon::setTestNow(Carbon::parse('2026-12-08 08:30:00'));
        $t->update(['status' => 'in_progress']);
        $s = $this->slaOf($t);
        $this->assertSame('2026-12-08 08:30', $s->responded_at->format('Y-m-d H:i'));
        $this->assertFalse($s->response_breached);

        Carbon::setTestNow(Carbon::parse('2026-12-09 10:00:00'));
        $t->update(['status' => 'resolved']);
        $s = $this->slaOf($t);
        $this->assertNotNull($s->resolved_at);
        $this->assertTrue($s->resolve_breached);
        $this->assertSame('missed', Sla::stateOf($s));

        // Dibuka lagi → belum selesai.
        $t->update(['status' => 'in_progress']);
        $this->assertNull($this->slaOf($t)->resolved_at);
    }

    public function test_tanpa_kebijakan_cocok_tidak_ada_sla_dan_ganti_prioritas_menghitung_ulang(): void
    {
        $this->policy(['priority' => 'critical', 'resolve_hours' => 2]);
        $t = $this->ticket(['priority' => 'low']);
        $this->assertNull($this->slaOf($t));
        $t->update(['priority' => 'critical']);
        $this->assertNotNull($this->slaOf($t));
        $t->update(['priority' => 'low']);
        $this->assertNull($this->slaOf($t));
    }

    public function test_fitur_mati_tidak_menghitung_dan_tidak_eskalasi(): void
    {
        Setting::set('sla_enabled', '0');
        $this->policy();
        $t = $this->ticket();
        $this->assertNull($this->slaOf($t));
        Artisan::call('sla:check');
        $this->assertNull($this->slaOf($t));
        $this->assertSame('', trim(view('features.sla._ticket-badge', ['ticket' => $t])->render()));
    }

    // ── Eskalasi ─────────────────────────────────────────────────────────────

    public function test_tangga_eskalasi_sekali_per_level(): void
    {
        $tek = $this->user('teknisi');
        $koord = $this->user('Koordinator Uji SLA');
        $admin = $this->user('Administrator');

        Carbon::setTestNow(Carbon::parse('2026-12-07 10:00:00'));
        $this->policy(['l2_role' => 'Koordinator Uji SLA']); // 24/7: respons 1j, selesai 4j, L1 50%, L3 +2j
        $t = $this->ticket();
        DB::connection(self::CONN)->table('ticket_technicians')->insert(['ticket_id' => $t->id, 'user_id' => $tek->id]);

        Carbon::setTestNow(Carbon::parse('2026-12-07 10:20:00'));
        $t->update(['status' => 'in_progress']);

        Carbon::setTestNow(Carbon::parse('2026-12-07 11:00:00'));
        Artisan::call('sla:check');
        $this->assertSame(0, $this->slaOf($t)->escalation_level);

        Carbon::setTestNow(Carbon::parse('2026-12-07 12:30:00')); // resolve_warn 12:00
        Artisan::call('sla:check');
        Artisan::call('sla:check');
        $this->assertSame(1, $this->slaOf($t)->escalation_level);
        $this->assertSame(1, $this->notifCount($tek->id));
        $this->assertSame(0, $this->notifCount($koord->id));

        Carbon::setTestNow(Carbon::parse('2026-12-07 14:30:00')); // lewat target 14:00
        Artisan::call('sla:check');
        $s = $this->slaOf($t);
        $this->assertSame(2, $s->escalation_level);
        $this->assertTrue($s->resolve_breached);
        $this->assertFalse($s->response_breached);
        $this->assertSame(1, $this->notifCount($koord->id));
        $this->assertSame(0, $this->notifCount($admin->id));

        Carbon::setTestNow(Carbon::parse('2026-12-07 16:00:00')); // 14:00 + 2 jam
        Artisan::call('sla:check');
        Artisan::call('sla:check');
        $this->assertSame(3, $this->slaOf($t)->escalation_level);
        $this->assertSame(1, $this->notifCount($admin->id));
        $this->assertSame(2, $this->notifCount($koord->id));
        $this->assertSame(1, $this->notifCount($tek->id));
        $this->assertSame('breached', Sla::stateOf($this->slaOf($t)));
    }

    public function test_tiket_lama_tanpa_event_mendapat_baseline_tanpa_notifikasi(): void
    {
        $tek = $this->user('teknisi');
        Carbon::setTestNow(Carbon::parse('2026-12-07 20:00:00'));
        $this->policy();
        $id = DB::connection(self::CONN)->table('tickets')->insertGetId([
            'ticket_number' => 'TKT-SLA-' . random_int(100000, 999999), 'type' => 'gangguan', 'title' => 'Tiket lama',
            'priority' => 'medium', 'status' => 'open', 'created_at' => now()->subHours(10), 'updated_at' => now()->subHours(10),
        ]);
        DB::connection(self::CONN)->table('ticket_technicians')->insert(['ticket_id' => $id, 'user_id' => $tek->id]);

        Artisan::call('sla:check');
        $s = TicketSla::on(self::CONN)->where('ticket_id', $id)->firstOrFail();
        $this->assertSame(3, $s->escalation_level);     // sudah lewat target + 2 jam
        $this->assertTrue($s->response_breached);
        $this->assertSame(0, $this->notifCount($tek->id));

        // Backfill idempoten (baris sudah ada → tidak dihitung sebagai baru, level tidak turun).
        Artisan::call('sla:backfill', ['--days' => 30]);
        $this->assertSame(3, TicketSla::on(self::CONN)->where('ticket_id', $id)->value('escalation_level'));
    }

    // ── Laporan ──────────────────────────────────────────────────────────────

    public function test_laporan_kepatuhan_per_jenis(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-07 08:00:00'));
        $this->policy(); // respons 1j, selesai 4j
        $ok = $this->ticket(['title' => 'Tepat']);
        $late = $this->ticket(['title' => 'Telat']);
        Carbon::setTestNow(Carbon::parse('2026-12-07 08:30:00'));
        $ok->update(['status' => 'resolved']);
        Carbon::setTestNow(Carbon::parse('2026-12-07 13:00:00'));
        $late->update(['status' => 'resolved']);

        $rep = Sla::report('2026-12', 'type');
        $row = collect($rep['rows'])->firstWhere('key', 'gangguan');
        $this->assertSame(2, $row['total']);
        $this->assertSame(1, $row['res_met']);
        $this->assertSame(2, $row['res_eval']);
        $this->assertEquals(50.0, $row['res_pct']);
        $this->assertEquals(50.0, $rep['total']['resp_pct']); // respons = selesai (langsung resolved)
        $this->assertEquals(165.0, $row['res_avg']);           // (30 + 300) / 2 menit

        $byTech = Sla::report('2026-12', 'technician');
        $this->assertSame('Belum ada teknisi', $byTech['rows'][0]['label']);
    }

    // ── Web, badge, modul aplikasi ───────────────────────────────────────────

    public function test_halaman_admin_izin_ekspor_dan_badge(): void
    {
        $admin = $this->user();
        $this->actingAs($admin);
        $this->get(route('sla.index'))->assertOk()->assertSee('SLA Tiket');
        $this->get(route('sla.policies.create'))->assertOk();
        $this->post(route('sla.policies.store'), [
            'name' => 'Gangguan Tinggi Uji', 'ticket_type' => 'gangguan', 'priority' => 'high', 'response_hours' => '1.5',
            'resolve_hours' => '6', 'business_hours' => '1', 'warn_percent' => '80', 'l3_after_hours' => '3', 'is_active' => '1',
        ])->assertRedirect(route('sla.policies'));
        $p = SlaPolicy::where('name', 'Gangguan Tinggi Uji')->firstOrFail();
        $this->assertTrue($p->business_hours);
        $this->assertEquals(1.5, $p->response_hours);
        $this->get(route('sla.policies'))->assertOk()->assertSee('Gangguan Tinggi Uji');
        $this->get(route('sla.policies.edit', $p->id))->assertOk();
        $this->put(route('sla.policies.update', $p->id), [
            'name' => 'Gangguan Tinggi Uji 2', 'ticket_type' => 'gangguan', 'priority' => 'high', 'response_hours' => '2',
            'resolve_hours' => '6', 'business_hours' => '0', 'warn_percent' => '80', 'l3_after_hours' => '3', 'is_active' => '1',
        ])->assertRedirect(route('sla.policies'));
        $this->assertFalse($p->fresh()->business_hours);

        $t = $this->ticket(['priority' => 'high']);
        $this->assertNotNull($this->slaOf($t));
        $this->get(route('sla.index'))->assertOk()->assertSee($t->ticket_number);
        $this->get(route('sla.index', ['state' => 'breached']))->assertOk()->assertDontSee($t->ticket_number);
        $this->assertStringContainsString('Target respons', view('features.sla._ticket-badge', ['ticket' => $t])->render());

        $this->get(route('sla.report'))->assertOk()->assertSee('Laporan Kepatuhan SLA');
        $res = $this->get(route('sla.report.export', ['month' => now()->format('Y-m'), 'group' => 'type']));
        $res->assertOk();
        $this->assertStringContainsString('sla-tiket-', (string) $res->headers->get('content-disposition'));

        $this->post(route('sla.settings.update'), [
            'sla_enabled' => '1', 'sla_work_start' => '07:30', 'sla_work_end' => '16:00', 'sla_work_days' => [1, 2, 3, 4, 5],
            'sla_holidays' => "2026-12-25 Natal", 'sla_escalate_max_days' => '14',
        ])->assertSessionHas('success');
        $this->assertSame('1,2,3,4,5', (string) setting('sla_work_days'));
        $this->assertSame('07:30', (string) setting('sla_work_start'));

        $this->post(route('sla.recompute.store'))->assertSessionHas('success');
        $this->delete(route('sla.policies.destroy', $p->id))->assertRedirect(route('sla.policies'));
        $this->assertNull(SlaPolicy::find($p->id));

        // Hanya lihat: halaman terbuka, aksi tulis ditolak.
        $viewer = $this->user('Staf Lihat SLA ' . substr(uniqid(), -4), [Sla::PERMISSION]);
        $this->actingAs($viewer);
        $this->get(route('sla.index'))->assertOk();
        $this->post(route('sla.policies.store'), ['name' => 'X'])->assertRedirect();
        $this->assertNull(SlaPolicy::where('name', 'X')->first());

        // Tanpa izin → dasbor.
        $this->actingAs($this->user('Staf Tanpa SLA ' . substr(uniqid(), -4)));
        $this->get(route('sla.index'))->assertRedirect(route('dashboard'));
    }

    public function test_modul_aplikasi_staf(): void
    {
        $admin = $this->user();
        Carbon::setTestNow(Carbon::parse('2026-12-07 10:00:00'));
        $this->policy();
        $t = $this->ticket(['title' => 'Tiket Modul SLA']);

        $this->assertSame(SlaBoardModule::class, Registry::map()['sla-papan'] ?? null);
        $req = Request::create('/api/staff/m/sla-papan', 'GET');
        $m = Registry::get('sla-papan');
        $m->bind($admin, $req);
        $this->assertTrue($m->canView($admin));
        $this->assertFalse($m->canWrite($admin));
        $row = $m->row($m->query($admin, $req)->where('ticket_sla.ticket_id', $t->id)->firstOrFail());
        $this->assertStringContainsString('Tiket Modul SLA', $row['title']);
        $this->assertSame('success', $row['badge']['tone']);

        Setting::set('sla_enabled', '0');
        $this->assertFalse($m->canView($admin));
    }
}
