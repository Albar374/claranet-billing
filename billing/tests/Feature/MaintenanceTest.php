<?php

namespace Tests\Feature;

use App\AppModules\Operasional\MaintenanceItemModule;
use App\AppModules\Operasional\MaintenanceTaskModule;
use App\AppModules\Operasional\TkMaintenanceItemModule;
use App\AppModules\Operasional\TkMaintenanceTaskModule;
use App\AppModules\Registry;
use App\Models\Setting;
use App\Models\StaffNotification;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Features\Maintenance\Maintenance;
use App\Support\Features\Maintenance\MaintenanceException;
use App\Support\Features\Maintenance\MaintenancePlan;
use App\Support\Features\Maintenance\MaintenanceTask;
use App\Support\Features\Maintenance\MaintenanceTaskItem;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * PERAWATAN BERKALA ASET: pembuatan tugas H-N (idempoten), tandai terlambat + notifikasi sekali, aturan checklist
 * (wajib angka/foto), selesaikan → jadwal maju (lompati siklus terlewat), tiket perbaikan dari item tidak OK,
 * cakupan teknisi (langsung/tim/tanpa penanggung jawab), kepatuhan per bulan, halaman web + izin, modul aplikasi staf,
 * saklar fitur mati.
 */
class MaintenanceTest extends IntegrasiTestCase
{
    private const CONN = 'mysql';
    private static bool $tablesReady = false;

    /** Tabel fitur dibuat SEBELUM transaksi tes dimulai (DDL MySQL = implicit commit). */
    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$tablesReady) {
            $file = $app->databasePath('migrations/2026_11_30_110000_create_maintenance_tables.php');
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
        if (!Maintenance::ready(self::CONN)) $this->markTestSkipped('Migration Perawatan Berkala belum dijalankan.');
        Http::fake(['*' => Http::response(['success' => true], 200)]);
        foreach ([
            'maintenance_enabled' => '1', 'maintenance_lead_days' => '3', 'maintenance_notify_admin' => '1',
            'maintenance_ticket_enabled' => '1', 'whatsapp_enabled' => '0',
        ] as $k => $v) {
            Setting::set($k, $v);
        }
        Registry::flush();
    }

    protected function tearDown(): void
    {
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
            'name' => 'Staf Rawat ' . substr(uniqid(), -5), 'email' => 'mnt_' . uniqid('', true) . '@tes.local', 'password' => bcrypt('x'),
            'is_active' => 1, 'company_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on(self::CONN)->findOrFail($id);
        $u->assignRole($r);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        return $u;
    }

    private function teknisi(): User
    {
        return $this->user('Teknisi');
    }

    private function plan(array $attrs = [], ?array $checklist = null): MaintenancePlan
    {
        return Maintenance::savePlan(array_merge([
            'name'           => 'Cek Genset ' . substr(uniqid(), -4),
            'asset_type'     => 'other',
            'asset_label'    => 'Genset POP Uji ' . substr(uniqid(), -4),
            'interval_value' => 1,
            'interval_unit'  => 'month',
            'next_due_at'    => now()->addDays(2)->toDateString(),
            'is_active'      => true,
            'checklist'      => $checklist ?? [
                ['label' => 'Kondisi fisik', 'require_photo' => false, 'require_value' => false],
                ['label' => 'Tegangan aki', 'require_photo' => false, 'require_value' => true, 'unit' => 'V'],
                ['label' => 'Foto panel', 'require_photo' => true, 'require_value' => false],
            ],
        ], $attrs));
    }

    private function notifCount(User $u): int
    {
        return StaffNotification::where('user_id', $u->id)->where('type', Maintenance::STAFF_NOTIF_TYPE)->count();
    }

    /** Isi semua butir OK (nilai & foto palsu bila wajib). */
    private function fillAll(User $u, MaintenanceTask $t): void
    {
        foreach ($t->items()->get() as $it) {
            Maintenance::fillItem($u, $it, 'ok', $it->require_value ? 12.6 : null, null,
                $it->require_photo ? 'maintenance/photos/uji-' . $it->id . '.jpg' : null);
        }
    }

    // ── Pembuatan tugas & terlambat ──────────────────────────────────────────

    public function test_generate_membuat_tugas_dalam_jendela_dan_idempoten(): void
    {
        $tek = $this->teknisi();
        $soon = $this->plan(['assigned_user_id' => $tek->id]);
        $later = $this->plan(['assigned_user_id' => $tek->id, 'next_due_at' => now()->addDays(10)->toDateString()]);
        $late = $this->plan(['assigned_user_id' => $tek->id, 'next_due_at' => now()->subDays(5)->toDateString()]);

        $r = Maintenance::generate();
        $this->assertGreaterThanOrEqual(2, $r['created']);

        $tSoon = MaintenanceTask::where('plan_id', $soon->id)->get();
        $this->assertCount(1, $tSoon);
        $this->assertSame('pending', $tSoon->first()->status);
        $this->assertSame(3, $tSoon->first()->items()->count());
        $this->assertTrue((bool) $tSoon->first()->items()->where('label', 'Tegangan aki')->value('require_value'));
        $this->assertSame(0, MaintenanceTask::where('plan_id', $later->id)->count());

        $tLate = MaintenanceTask::where('plan_id', $late->id)->firstOrFail();
        $this->assertSame('overdue', $tLate->status);
        $this->assertNotNull($tLate->overdue_notified_at);

        // 2 tugas baru + 1 terlambat → 3 notifikasi teknisi (+1 ringkasan admin bila role Teknisi DB uji ber-izin edit);
        // jalankan ulang: tidak ada duplikat.
        $expected = 3 + (in_array((int) $tek->id, Maintenance::adminIds(), true) ? 1 : 0);
        $this->assertSame($expected, $this->notifCount($tek));
        Artisan::call('maintenance:generate');
        Maintenance::generate();
        $this->assertSame(1, MaintenanceTask::where('plan_id', $soon->id)->count());
        $this->assertSame(1, MaintenanceTask::where('plan_id', $late->id)->count());
        $this->assertSame($expected, $this->notifCount($tek));
    }

    public function test_fitur_mati_tidak_membuat_tugas(): void
    {
        Setting::set('maintenance_enabled', '0');
        $p = $this->plan();
        $r = Maintenance::generate();
        $this->assertSame(0, $r['created']);
        $this->assertSame(0, MaintenanceTask::where('plan_id', $p->id)->count());
        $this->assertFalse(Maintenance::enabled());
    }

    // ── Checklist & selesai ──────────────────────────────────────────────────

    public function test_aturan_checklist_dan_selesai_memajukan_jadwal(): void
    {
        $tek = $this->teknisi();
        $due = now()->subDays(40)->startOfDay();
        $p = $this->plan(['assigned_user_id' => $tek->id, 'next_due_at' => $due->toDateString()]);
        $t = Maintenance::generateForPlan($p, null, true);
        $this->assertNotNull($t);
        $this->assertNull(Maintenance::generateForPlan($p, null, true)); // masih ada tugas terbuka

        $items = $t->items()->get()->keyBy('label');
        try {
            Maintenance::fillItem($tek, $items['Tegangan aki'], 'ok', null, null, null);
            $this->fail('Nilai wajib harus ditolak.');
        } catch (MaintenanceException $e) {
            $this->assertStringContainsString('wajib diisi', $e->getMessage());
        }
        try {
            Maintenance::fillItem($tek, $items['Foto panel'], 'ok', null, null, null);
            $this->fail('Foto wajib harus ditolak.');
        } catch (MaintenanceException $e) {
            $this->assertStringContainsString('Foto', $e->getMessage());
        }

        Maintenance::fillItem($tek, $items['Kondisi fisik'], 'ok', null, 'bersih', null);
        try {
            Maintenance::complete($tek, $t);
            $this->fail('Checklist belum lengkap harus ditolak.');
        } catch (MaintenanceException $e) {
            $this->assertStringContainsString('belum lengkap', $e->getMessage());
        }

        Maintenance::fillItem($tek, $items['Tegangan aki'], 'not_ok', '11.2', 'drop', null);
        Maintenance::fillItem($tek, $items['Foto panel'], 'ok', null, null, 'maintenance/photos/uji.jpg');
        $done = Maintenance::complete($tek, $t, 'aman');

        $this->assertSame('done', $done->status);
        $this->assertSame(2, $done->items_ok);
        $this->assertSame(1, $done->items_not_ok);
        $this->assertFalse($done->onTime());
        $p->refresh();
        // Terlambat 40 hari, interval 1 bulan → siklus yang terlewat dilompati (due + 2 bulan, sudah di masa depan).
        $expected = Maintenance::nextDue(Maintenance::nextDue($due, 1, 'month'), 1, 'month');
        $this->assertSame($expected->toDateString(), $p->next_due_at->toDateString());
        $this->assertTrue($p->next_due_at->gt(now()));
        $this->assertSame(now()->toDateString(), $p->last_done_at->toDateString());
        $this->assertEqualsWithDelta(11.2, (float) MaintenanceTaskItem::find($items['Tegangan aki']->id)->value, 0.001);

        try {
            Maintenance::fillItem($tek, $items['Kondisi fisik'], 'ok', null, null, null);
            $this->fail('Tugas selesai tidak boleh diisi lagi.');
        } catch (MaintenanceException $e) {
            $this->assertStringContainsString('ditutup', $e->getMessage());
        }
    }

    public function test_item_tidak_ok_membuat_tiket_perbaikan(): void
    {
        $tek = $this->teknisi();
        $p = $this->plan(['assigned_user_id' => $tek->id]);
        $t = Maintenance::generateForPlan($p, null, true);
        $item = $t->items()->where('label', 'Kondisi fisik')->firstOrFail();

        $item = Maintenance::fillItem($tek, $item, 'not_ok', null, 'kabel terkelupas', null, true);
        $this->assertNotNull($item->ticket_id);
        $ticket = Ticket::findOrFail($item->ticket_id);
        $this->assertSame('gangguan', $ticket->type);
        $this->assertSame('open', $ticket->status);
        $this->assertNull($ticket->customer_id);
        $this->assertStringContainsString('Kondisi fisik', $ticket->title);
        $this->assertTrue(DB::connection(self::CONN)->table('ticket_technicians')->where('ticket_id', $ticket->id)->where('user_id', $tek->id)->exists());

        // Isi ulang tidak membuat tiket kedua.
        $again = Maintenance::fillItem($tek, $item, 'not_ok', null, 'masih', null, true);
        $this->assertSame($item->ticket_id, $again->ticket_id);

        // Saklar tiket mati → hanya ditandai.
        Setting::set('maintenance_ticket_enabled', '0');
        $other = $t->items()->where('label', 'Tegangan aki')->firstOrFail();
        $other = Maintenance::fillItem($tek, $other, 'not_ok', 9, null, null, true);
        $this->assertNull($other->ticket_id);
    }

    public function test_batal_memajukan_jadwal_tanpa_tanggal_selesai(): void
    {
        $admin = $this->user();
        $due = now()->addDays(1)->startOfDay();
        $p = $this->plan(['next_due_at' => $due->toDateString(), 'interval_value' => 2, 'interval_unit' => 'week']);
        $t = Maintenance::generateForPlan($p, null, true);
        Maintenance::cancel($admin, $t, 'aset dipindah');
        $p->refresh();
        $this->assertSame('cancelled', $t->fresh()->status);
        $this->assertSame($due->copy()->addWeeks(2)->toDateString(), $p->next_due_at->toDateString());
        $this->assertNull($p->last_done_at);
    }

    // ── Cakupan teknisi ──────────────────────────────────────────────────────

    public function test_cakupan_tugas_teknisi(): void
    {
        $a = $this->teknisi();
        $b = $this->teknisi();
        $teamRole = 'Tim Genset Uji ' . substr(uniqid(), -4);
        $b->assignRole(Role::on(self::CONN)->firstOrCreate(['name' => $teamRole, 'guard_name' => 'web']));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $b = User::on(self::CONN)->findOrFail($b->id);

        $tA = Maintenance::generateForPlan($this->plan(['assigned_user_id' => $a->id]), null, true);
        $tTeam = Maintenance::generateForPlan($this->plan(['assigned_role' => $teamRole]), null, true);
        $tAll = Maintenance::generateForPlan($this->plan(), null, true);

        $ids = fn (User $u) => Maintenance::myTasks($u)->whereIn('id', [$tA->id, $tTeam->id, $tAll->id])->pluck('id')->map(fn ($v) => (int) $v)->sort()->values()->all();
        $this->assertSame(collect([$tA->id, $tAll->id])->sort()->values()->all(), $ids($a));
        $this->assertSame(collect([$tTeam->id, $tAll->id])->sort()->values()->all(), $ids($b));
        $this->assertTrue(Maintenance::isAssigned($a, $tA));
        $this->assertFalse(Maintenance::isAssigned($b, $tA));
        $this->assertTrue(Maintenance::isAssigned($b, $tTeam));
        $this->assertContains((int) $b->id, Maintenance::assigneeIds($tTeam));
    }

    // ── Kepatuhan ────────────────────────────────────────────────────────────

    public function test_kepatuhan_per_bulan(): void
    {
        $prev = now()->startOfMonth()->subMonth();
        $label = 'Kepatuhan ' . uniqid();
        $base = ['title' => $label, 'asset_type' => 'other', 'asset_label' => $label];
        $mk = fn (array $a) => MaintenanceTask::create(array_merge($base, $a));
        $mk(['due_date' => $prev->copy()->addDays(4)->toDateString(), 'status' => 'done', 'completed_at' => $prev->copy()->addDays(4)->setTime(10, 0)]);
        $mk(['due_date' => $prev->copy()->addDays(5)->toDateString(), 'status' => 'done', 'completed_at' => $prev->copy()->addDays(9)->setTime(10, 0)]);
        $mk(['due_date' => $prev->copy()->addDays(6)->toDateString(), 'status' => 'overdue']);
        $mk(['due_date' => $prev->copy()->addDays(7)->toDateString(), 'status' => 'cancelled']);

        $before = collect(Maintenance::compliance(2))->firstWhere('month', $prev->format('Y-m'));
        // Data lain di DB uji bisa ada — bandingkan selisih dengan baseline tanpa tugas uji.
        MaintenanceTask::where('title', $label)->delete();
        $base0 = collect(Maintenance::compliance(2))->firstWhere('month', $prev->format('Y-m'));

        $this->assertSame(3, $before['total'] - $base0['total']);
        $this->assertSame(2, $before['done'] - $base0['done']);
        $this->assertSame(1, $before['on_time'] - $base0['on_time']);
        $this->assertSame(1, $before['late_open'] - $base0['late_open']);
        if ($base0['total'] === 0) {
            $this->assertEqualsWithDelta(33.3, $before['pct'], 0.05);
        }
    }

    // ── Halaman web & izin ───────────────────────────────────────────────────

    public function test_halaman_admin_dan_izin(): void
    {
        $admin = $this->user();
        $this->actingAs($admin);
        $this->get(route('maintenance.index'))->assertOk()->assertSee('Perawatan Berkala Aset');
        $this->get(route('maintenance.plans.create'))->assertOk();

        $this->post(route('maintenance.plans.store'), [
            'name' => 'Rawat UPS Uji', 'asset_type' => 'other', 'asset_label' => 'UPS Server Uji',
            'interval_value' => 3, 'interval_unit' => 'month', 'next_due_at' => now()->addDay()->toDateString(), 'is_active' => '1',
            'checklist' => [
                ['label' => 'Tegangan output', 'require_photo' => '0', 'require_value' => '1', 'unit' => 'V'],
                ['label' => '', 'require_photo' => '0', 'require_value' => '0', 'unit' => ''],
            ],
        ])->assertRedirect(route('maintenance.plans'));
        $plan = MaintenancePlan::where('name', 'Rawat UPS Uji')->firstOrFail();
        $this->assertCount(1, $plan->checklistItems());
        $this->assertSame('V', $plan->checklistItems()[0]['unit']);

        $this->get(route('maintenance.plans'))->assertOk()->assertSee('Rawat UPS Uji');
        $this->get(route('maintenance.plans.edit', $plan->id))->assertOk()->assertSee('Tegangan output');

        $this->post(route('maintenance.plans.generate.store', $plan->id))->assertRedirect();
        $task = MaintenanceTask::where('plan_id', $plan->id)->firstOrFail();
        $this->get(route('maintenance.tasks'))->assertOk()->assertSee('Rawat UPS Uji');
        $this->get(route('maintenance.tasks', ['view' => 'calendar', 'month' => $task->due_date->format('Y-m')]))->assertOk()->assertSee('UPS Server Uji');
        $this->get(route('maintenance.tasks.show', $task->id))->assertOk()->assertSee('Tegangan output');

        $item = $task->items()->firstOrFail();
        $this->post(route('maintenance.items.update', $item->id), ['result' => 'ok'])->assertSessionHas('error'); // nilai wajib
        $this->post(route('maintenance.items.update', $item->id), ['result' => 'ok', 'value' => '220'])->assertSessionHas('success');
        $this->post(route('maintenance.tasks.complete.update', $task->id), ['notes' => 'oke'])->assertSessionHas('success');
        $this->assertSame('done', $task->fresh()->status);
        $this->get(route('maintenance.history', ['asset_type' => 'other', 'asset_label' => 'UPS Server Uji']))->assertOk()->assertSee('Rawat UPS Uji');

        $this->post(route('maintenance.settings.update'), ['maintenance_enabled' => '1', 'maintenance_lead_days' => '5'])->assertSessionHas('success');
        $this->assertSame(5, Maintenance::leadDays());

        // Rencana dengan riwayat → dinonaktifkan, bukan dihapus.
        $this->delete(route('maintenance.plans.destroy', $plan->id))->assertRedirect(route('maintenance.plans'));
        $this->assertFalse((bool) $plan->fresh()->is_active);

        // Lihat saja: halaman boleh, tulis ditolak.
        $viewer = $this->user('Staf Lihat Rawat ' . substr(uniqid(), -4), ['maintenance.index']);
        $this->actingAs($viewer);
        $this->get(route('maintenance.index'))->assertOk();
        $this->post(route('maintenance.plans.store'), ['name' => 'X'])->assertRedirect();
        $this->assertSame(0, MaintenancePlan::where('name', 'X')->count());

        $this->actingAs($this->user('Staf Uji Tanpa Izin Rawat ' . substr(uniqid(), -4)));
        $this->get(route('maintenance.index'))->assertRedirect(route('dashboard'));
    }

    public function test_portal_teknisi_isi_dan_selesai(): void
    {
        $tek = $this->teknisi();
        $other = $this->teknisi();
        $p = $this->plan(['assigned_user_id' => $tek->id], [
            ['label' => 'Bersihkan ODP', 'require_photo' => true, 'require_value' => false],
        ]);
        $t = Maintenance::generateForPlan($p, null, true);
        $item = $t->items()->firstOrFail();

        $this->actingAs($other);
        $this->get(route('teknisi.maintenance.index'))->assertOk()->assertDontSee($p->name);
        $this->get(route('teknisi.maintenance.show', $t->id))->assertRedirect(route('teknisi.maintenance.index'));
        $this->post(route('teknisi.maintenance.items.update', $item->id), ['result' => 'ok'])->assertSessionHas('error');

        $this->actingAs($tek);
        $this->get(route('teknisi.maintenance.index'))->assertOk()->assertSee($p->name);
        $this->get(route('teknisi.maintenance.show', $t->id))->assertOk()->assertSee('Bersihkan ODP');
        $this->post(route('teknisi.maintenance.items.update', $item->id), ['result' => 'ok'])->assertSessionHas('error'); // foto wajib

        if (function_exists('imagecreatetruecolor')) {
            Storage::fake('public');
            $this->post(route('teknisi.maintenance.items.update', $item->id), [
                'result' => 'ok', 'photo' => UploadedFile::fake()->image('odp.jpg', 640, 480),
            ])->assertSessionHas('success');
            $photo = $item->fresh()->photo;
            $this->assertNotNull($photo);
            $this->assertStringStartsWith(Maintenance::PHOTO_FOLDER . '/', $photo);
            Storage::disk('public')->assertExists($photo);
        } else {
            Maintenance::fillItem($tek, $item, 'ok', null, null, 'maintenance/photos/uji.jpg');
        }

        $this->actingAs($other);
        $this->post(route('teknisi.maintenance.complete', $t->id))->assertSessionHas('error');
        $this->actingAs($tek);
        $this->post(route('teknisi.maintenance.complete', $t->id), ['notes' => 'selesai'])->assertSessionHas('success');
        $this->assertSame('done', $t->fresh()->status);

        Setting::set('maintenance_enabled', '0');
        $this->get(route('teknisi.maintenance.index'))->assertRedirect(route('teknisi.dashboard'));
    }

    // ── Modul aplikasi staf ──────────────────────────────────────────────────

    public function test_modul_aplikasi_staf(): void
    {
        $tek = $this->teknisi();
        $other = $this->teknisi();
        $mine = Maintenance::generateForPlan($this->plan(['assigned_user_id' => $tek->id, 'name' => 'Tugas Saya Uji']), null, true);
        $notMine = Maintenance::generateForPlan($this->plan(['assigned_user_id' => $other->id]), null, true);

        $map = Registry::map();
        $this->assertSame(TkMaintenanceTaskModule::class, $map['tk-perawatan-tugas'] ?? null);
        $this->assertSame(TkMaintenanceItemModule::class, $map['tk-perawatan-checklist'] ?? null);
        $this->assertSame(MaintenanceTaskModule::class, $map['perawatan-tugas'] ?? null);
        $this->assertSame(MaintenanceItemModule::class, $map['perawatan-checklist'] ?? null);
        $this->assertSame(['tk-perawatan-tugas', 'tk-perawatan-checklist'], array_column(Registry::siblings('tk-perawatan-tugas'), 'key'));
        $this->assertSame(['perawatan-tugas', 'perawatan-checklist'], array_column(Registry::siblings('perawatan-tugas'), 'key'));

        $req = Request::create('/api/staff/m/tk-perawatan-tugas', 'GET');
        $m = Registry::get('tk-perawatan-tugas');
        $m->bind($tek, $req);
        $this->assertTrue($m->canView($tek));
        $ids = $m->query($tek, $req)->pluck('maintenance_tasks.id')->map(fn ($v) => (int) $v)->all();
        $this->assertContains($mine->id, $ids);
        $this->assertNotContains($notMine->id, $ids);
        $row = $m->row($m->query($tek, $req)->whereKey($mine->id)->firstOrFail());
        $this->assertSame('Tugas Saya Uji', $row['title']);
        $this->assertSame('teknisi.maintenance.complete', $m->action('selesai')->routeName());
        $detail = $m->detail($m->query($tek, $req)->whereKey($mine->id)->firstOrFail());
        $this->assertCount(3, $detail['sections'][0]['fields']);

        $im = Registry::get('tk-perawatan-checklist');
        $im->bind($tek, $req);
        $itemRows = $im->query($tek, $req)->get();
        $this->assertSame(3, $itemRows->where('task_id', $mine->id)->count());
        $this->assertSame(0, $itemRows->where('task_id', $notMine->id)->count());
        $isi = $im->action('isi');
        $this->assertSame('teknisi.maintenance.items.update', $isi->routeName());
        $input = $isi->buildInput($itemRows->first(), ['result' => 'not_ok', 'value' => '5', 'create_ticket' => true]);
        $this->assertSame('not_ok', $input['result']);
        $this->assertSame('1', $input['create_ticket']);
        $this->assertIsArray($im->filters());
        $this->assertIsArray($im->detailFields());

        $admin = $this->user();
        foreach (['perawatan-tugas', 'perawatan-checklist'] as $key) {
            $am = Registry::get($key);
            $am->bind($admin, $req);
            $this->assertTrue($am->canView($admin));
            $this->assertGreaterThanOrEqual(2, $am->query($admin, $req)->count());
        }
        $this->assertSame('maintenance.items.update', (new MaintenanceItemModule())->action('isi')->routeName());

        Setting::set('maintenance_enabled', '0');
        $this->assertFalse((new TkMaintenanceTaskModule())->canView($tek));
        $this->assertFalse((new MaintenanceTaskModule())->canView($admin));
    }
}
