<?php

namespace Tests\Feature;

use App\AppModules\Poles\PoleModule;
use App\AppModules\Poles\TkPoleModule;
use App\AppModules\Registry;
use App\Models\Setting;
use App\Models\StaffNotification;
use App\Models\User;
use App\Support\Features\Poles\Pole;
use App\Support\Features\Poles\PoleLease;
use App\Support\Features\Poles\PoleLeasePayment;
use App\Support\Features\Poles\PolePermit;
use App\Support\Features\Poles\Poles;
use App\Support\Features\Poles\PolesException;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * SEWA TIANG & IZIN JARINGAN: registri tiang (validasi kode/koordinat, impor CSV), kontrak sewa (tagihan per periode,
 * pembayaran memajukan jatuh tempo, Transaksi Kas opsional, hapus hanya pembayaran terakhir), izin (cakupan, status
 * berlaku), pengingat poles:remind (idempoten per tanggal, saklar), halaman web + izin + berkas private, portal teknisi,
 * modul aplikasi staf.
 */
class PolesTest extends IntegrasiTestCase
{
    private const CONN = 'mysql';
    private static bool $tablesReady = false;

    /** Tabel fitur dibuat SEBELUM transaksi tes dimulai (DDL MySQL = implicit commit). */
    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$tablesReady) {
            $file = $app->databasePath('migrations/2026_12_01_150000_create_poles_tables.php');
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
        if (!Poles::ready(self::CONN)) $this->markTestSkipped('Migration Sewa Tiang & Izin belum dijalankan.');
        Http::fake(['*' => Http::response(['success' => true], 200)]);
        foreach (['poles_enabled' => '1', 'poles_remind_days' => '30', 'poles_wa_numbers' => '', 'whatsapp_enabled' => '0'] as $k => $v) {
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
            'name' => 'Staf Tiang ' . substr(uniqid(), -5), 'email' => 'pole_' . uniqid('', true) . '@tes.local', 'password' => bcrypt('x'),
            'is_active' => 1, 'company_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on(self::CONN)->findOrFail($id);
        $u->assignRole($r);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        return $u;
    }

    private function code(): string
    {
        return 'UJI-' . strtoupper(substr(uniqid(), -7));
    }

    private function pole(array $attrs = []): Pole
    {
        return Poles::savePole(array_merge(['code' => $this->code(), 'owner_type' => 'pln', 'status' => 'active'], $attrs));
    }

    private function lease(array $attrs = [], array $poleIds = []): PoleLease
    {
        return Poles::saveLease(array_merge([
            'name' => 'Sewa Uji ' . substr(uniqid(), -4), 'lessor_type' => 'pln', 'lessor_name' => 'PLN ULP Uji',
            'pole_count' => 10, 'price_per_pole' => 5000, 'billing_period' => 'monthly',
            'start_date' => '2026-11-01', 'next_due_date' => '2026-12-10', 'pole_ids' => $poleIds,
        ], $attrs));
    }

    private function csv(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'poles') . '.csv';
        file_put_contents($path, $content);
        return $path;
    }

    private function notifCount(User $u): int
    {
        return StaffNotification::where('user_id', $u->id)->where('type', Poles::STAFF_NOTIF_TYPE)->count();
    }

    // ── Tiang ────────────────────────────────────────────────────────────────

    public function test_tiang_validasi_kode_dan_koordinat(): void
    {
        $p = $this->pole(['code' => ' uji-abc ' . substr(uniqid(), -4), 'latitude' => '-6.2', 'longitude' => '106.8']);
        $this->assertStringStartsWith('UJI-ABC', $p->code);
        $this->assertEqualsWithDelta(-6.2, (float) $p->latitude, 0.000001);
        $this->assertTrue($p->hasLocation());

        try {
            $this->pole(['code' => $p->code]);
            $this->fail('Kode ganda harus ditolak.');
        } catch (PolesException $e) {
            $this->assertStringContainsString('sudah dipakai', $e->getMessage());
        }
        $this->expectException(PolesException::class);
        $this->pole(['latitude' => '95', 'longitude' => '106']);
    }

    public function test_ubah_sebagian_tidak_menimpa_kolom_lain(): void
    {
        $p = $this->pole(['owner_name' => 'PLN Kota', 'address' => 'Jl. A', 'latitude' => -6.1, 'longitude' => 106.1]);
        Poles::savePole(['status' => 'damaged'], $p);
        $p = $p->fresh();
        $this->assertSame('damaged', $p->status);
        $this->assertSame('PLN Kota', $p->owner_name);
        $this->assertSame('Jl. A', $p->address);
        $this->assertTrue($p->hasLocation());
    }

    public function test_impor_csv_buat_ubah_dan_lewati(): void
    {
        $existing = $this->pole(['address' => 'Lama']);
        $new = $this->code();
        $path = $this->csv("code;owner_type;owner_name;latitude;longitude;address;zone;status;notes\n"
            . "{$existing->code};telkom;;;;Alamat Baru;;rusak;\n"
            . "{$new};Milik Sendiri;Tim Uji;-6,25;106,85;Gg. Uji;;planned;catatan\n"
            . ";pln;;;;;;;\n"
            . $this->code() . ";antah;;;;;;;\n");
        $r = Poles::importCsv($path);
        @unlink($path);

        $this->assertSame(1, $r['created']);
        $this->assertSame(1, $r['updated']);
        $this->assertSame(2, $r['skipped']);
        $this->assertCount(2, $r['errors']);
        $e = $existing->fresh();
        $this->assertSame('telkom', $e->owner_type);
        $this->assertSame('damaged', $e->status);
        $this->assertSame('Alamat Baru', $e->address);
        $n = Pole::where('code', $new)->firstOrFail();
        $this->assertSame('sendiri', $n->owner_type);
        $this->assertSame('planned', $n->status);
        $this->assertEqualsWithDelta(-6.25, (float) $n->latitude, 0.000001);

        $this->expectException(PolesException::class);
        $bad = $this->csv("kode,pemilik\nA,pln\n");
        try {
            Poles::importCsv($bad);
        } finally {
            @unlink($bad);
        }
    }

    // ── Sewa & pembayaran ────────────────────────────────────────────────────

    public function test_sewa_tagihan_pembayaran_dan_hapus(): void
    {
        $byCount = $this->lease();
        $this->assertSame(10, $byCount->billedPoles());
        $this->assertEqualsWithDelta(50000, $byCount->periodAmount(), 0.01);

        $p1 = $this->pole();
        $p2 = $this->pole();
        $byList = $this->lease(['billing_period' => 'yearly', 'price_per_pole' => 120000, 'next_due_date' => '2026-12-31'], [$p1->id, $p2->id]);
        $this->assertSame(2, $byList->billedPoles());
        $this->assertEqualsWithDelta(240000, $byList->periodAmount(), 0.01);
        $this->assertEqualsWithDelta(20000, $byList->monthlyCost(), 0.01);

        $accountId = null;
        if (Schema::connection(self::CONN)->hasTable('finance_accounts') && Schema::connection(self::CONN)->hasTable('finance_transactions')) {
            $accountId = DB::connection(self::CONN)->table('finance_accounts')->insertGetId([
                'name' => 'Kas Uji Tiang', 'type' => 'cash', 'opening_balance' => 0, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $pay1 = Poles::recordPayment($byCount, ['paid_at' => '2026-12-09', 'finance_account_id' => $accountId]);
        $this->assertSame('2026-12-10', $pay1->period_start->toDateString());
        $this->assertSame('2027-01-09', $pay1->period_end->toDateString());
        $this->assertEqualsWithDelta(50000, (float) $pay1->amount, 0.01);
        $this->assertSame('2027-01-10', $byCount->fresh()->next_due_date->toDateString());
        if ($accountId) {
            $trx = DB::connection(self::CONN)->table('finance_transactions')->where('id', $pay1->finance_transaction_id)->first();
            $this->assertNotNull($trx);
            $this->assertSame('expense', $trx->type);
            $this->assertEqualsWithDelta(50000, (float) $trx->amount, 0.01);
        }

        $pay2 = Poles::recordPayment($byCount, ['paid_at' => '2027-01-08', 'amount' => 45000]);
        $this->assertEqualsWithDelta(45000, (float) $pay2->amount, 0.01);
        $this->assertSame('2027-02-10', $byCount->fresh()->next_due_date->toDateString());

        // Hanya pembayaran terakhir yang boleh dihapus.
        try {
            Poles::deletePayment($pay1);
            $this->fail('Pembayaran lama tidak boleh dihapus.');
        } catch (PolesException) {
            $this->assertTrue(PoleLeasePayment::whereKey($pay1->id)->exists());
        }
        Poles::deletePayment($pay2);
        $this->assertFalse(PoleLeasePayment::whereKey($pay2->id)->exists());
        $this->assertSame('2027-01-10', $byCount->fresh()->next_due_date->toDateString());

        // Tahunan + akhir kontrak terlewati → berakhir.
        $short = $this->lease(['billing_period' => 'yearly', 'end_date' => '2027-06-30', 'next_due_date' => '2026-12-31']);
        Poles::recordPayment($short, ['paid_at' => '2026-12-30']);
        $this->assertSame('ended', $short->fresh()->status);
        $this->assertSame('2027-12-31', $short->fresh()->next_due_date->toDateString());

        $this->expectException(PolesException::class);
        $this->lease(['pole_count' => 0]);
    }

    // ── Izin ─────────────────────────────────────────────────────────────────

    public function test_izin_cakupan_dan_status_berlaku(): void
    {
        $today = Carbon::parse('2026-12-01');
        $p = $this->pole();
        $permit = Poles::savePermit([
            'permit_type' => 'tiang', 'title' => 'Izin Tiang Uji', 'issuer' => 'Dinas PUPR', 'scope_type' => 'poles',
            'pole_ids' => [$p->id], 'valid_from' => '2026-01-01', 'valid_until' => '2026-12-20',
        ]);
        $this->assertSame([$p->id], $permit->poles()->pluck('poles.id')->map(fn ($v) => (int) $v)->all());
        $this->assertSame('expiring', $permit->validityState($today));
        $this->assertSame('expired', $permit->validityState(Carbon::parse('2026-12-21')));
        $this->assertSame('valid', $permit->validityState(Carbon::parse('2026-10-01')));
        $this->assertStringContainsString('Tiang tertentu (1)', $permit->scopeLabel());

        $open = Poles::savePermit(['permit_type' => 'penyelenggara', 'title' => 'NIB Uji', 'issuer' => 'OSS', 'scope_type' => 'all']);
        $this->assertSame('no_expiry', $open->validityState($today));

        try {
            Poles::savePermit(['permit_type' => 'tiang', 'title' => 'X', 'issuer' => 'Y', 'scope_type' => 'poles', 'pole_ids' => []]);
            $this->fail('Cakupan tiang tanpa tiang harus ditolak.');
        } catch (PolesException) {
            $this->assertTrue(true);
        }
        Poles::deletePole($p);
        $this->assertSame(0, DB::connection(self::CONN)->table('pole_permit_items')->where('pole_id', $p->id)->count());
    }

    // ── Pengingat ────────────────────────────────────────────────────────────

    public function test_pengingat_idempoten_dan_saklar(): void
    {
        $admin = $this->user();
        $today = Carbon::parse('2026-12-01');
        $soon = $this->lease(['next_due_date' => '2026-12-15']);
        $late = $this->lease(['next_due_date' => '2026-11-20']);
        $far = $this->lease(['next_due_date' => '2027-03-01']);
        $permit = Poles::savePermit(['permit_type' => 'galian', 'title' => 'Izin Galian Uji', 'issuer' => 'Pemkab', 'scope_type' => 'all',
            'valid_until' => '2026-12-20']);

        $before = $this->notifCount($admin);
        $r = Poles::remind(null, $today);
        $this->assertGreaterThanOrEqual(2, $r['leases']);
        $this->assertGreaterThanOrEqual(1, $r['permits']);
        $this->assertSame($before + 1, $this->notifCount($admin)); // satu ringkasan per perusahaan
        $this->assertSame('2026-12-15', $soon->fresh()->reminded_for?->toDateString());
        $this->assertSame('2026-11-20', $late->fresh()->overdue_notified_for?->toDateString());
        $this->assertNull($far->fresh()->reminded_for);
        $this->assertSame('2026-12-20', $permit->fresh()->reminded_for?->toDateString());

        // Kedua kali: tidak ada yang baru.
        $again = Poles::remind(null, $today);
        $this->assertSame(0, $again['leases'] + $again['permits']);
        $this->assertSame($before + 1, $this->notifCount($admin));

        // Dibayar → jatuh tempo baru → diingatkan lagi saat masuk jendela.
        Poles::recordPayment($soon, ['paid_at' => '2026-12-14']);
        $third = Poles::remind(null, Carbon::parse('2026-12-20'));
        $this->assertGreaterThanOrEqual(1, $third['leases']);

        Setting::set('poles_enabled', '0');
        $off = Poles::remind(null, Carbon::parse('2027-01-01'));
        $this->assertSame(0, $off['leases'] + $off['permits'] + $off['notified']);
        $this->assertSame(0, Artisan::call('poles:remind'));
    }

    // ── Web ──────────────────────────────────────────────────────────────────

    public function test_halaman_admin_izin_dan_berkas_private(): void
    {
        Storage::fake('private');
        $admin = $this->user();
        $this->actingAs($admin);
        $this->get(route('poles.index'))->assertOk()->assertSee('Sewa Tiang');
        $this->get(route('poles.poles.create'))->assertOk();

        $code = $this->code();
        $this->post(route('poles.poles.store'), [
            'code' => $code, 'owner_type' => 'telkom', 'status' => 'active', 'latitude' => '-6.3', 'longitude' => '106.9',
            'photo' => UploadedFile::fake()->create('tiang.jpg', 30, 'image/jpeg'),
        ])->assertRedirect();
        $pole = Pole::where('code', $code)->firstOrFail();
        $this->assertNotNull($pole->photo);
        $this->assertStringStartsWith('poles/', $pole->photo);
        Storage::disk('private')->assertExists($pole->photo);
        $this->get(route('poles.files.show', ['kind' => 'tiang', 'id' => $pole->id]))->assertOk();
        $this->get(route('poles.poles'))->assertOk()->assertSee($code);
        $this->get(route('poles.poles.show', $pole->id))->assertOk()->assertSee($code);
        $this->get(route('poles.map'))->assertOk()->assertSee($code);
        $this->get(route('poles.import.template'))->assertOk();

        $this->post(route('poles.leases.store'), [
            'name' => 'Sewa Form Uji', 'lessor_type' => 'telkom', 'lessor_name' => 'Telkom Witel', 'price_per_pole' => '7500',
            'billing_period' => 'monthly', 'start_date' => '2026-11-01', 'pole_ids' => [$pole->id],
        ])->assertRedirect();
        $lease = PoleLease::where('name', 'Sewa Form Uji')->firstOrFail();
        $this->assertSame('2026-11-01', $lease->next_due_date->toDateString());
        $this->get(route('poles.leases'))->assertOk()->assertSee('Sewa Form Uji');
        $this->get(route('poles.leases.show', $lease->id))->assertOk()->assertSee('Telkom Witel');
        $this->post(route('poles.payments.store', $lease->id), [
            'paid_at' => '2026-11-02', 'method' => 'transfer', 'proof' => UploadedFile::fake()->create('bukti.pdf', 20, 'application/pdf'),
        ])->assertSessionHas('success');
        $payment = PoleLeasePayment::where('lease_id', $lease->id)->firstOrFail();
        $this->assertEqualsWithDelta(7500, (float) $payment->amount, 0.01);
        Storage::disk('private')->assertExists($payment->proof_path);
        $this->get(route('poles.files.show', ['kind' => 'bukti', 'id' => $payment->id]))->assertOk();

        $this->post(route('poles.permits.store'), [
            'permit_type' => 'tiang', 'title' => 'Izin Form Uji', 'issuer' => 'Dinas Uji', 'scope_type' => 'all',
            'valid_until' => now()->addDays(10)->toDateString(),
            'document' => UploadedFile::fake()->create('izin.pdf', 40, 'application/pdf'),
        ])->assertRedirect(route('poles.permits'));
        $permit = PolePermit::where('title', 'Izin Form Uji')->firstOrFail();
        Storage::disk('private')->assertExists($permit->document_path);
        $this->get(route('poles.permits'))->assertOk()->assertSee('Izin Form Uji');
        $this->get(route('poles.permits.edit', $permit->id))->assertOk();
        $this->get(route('poles.files.show', ['kind' => 'dokumen', 'id' => $permit->id]))->assertOk();

        $this->post(route('poles.settings.update'), ['poles_enabled' => '1', 'poles_remind_days' => '14', 'poles_wa_numbers' => '081234567890'])
            ->assertSessionHas('success');
        $this->assertSame(14, Poles::remindDays());

        // Lihat saja: halaman & berkas boleh, tulis ditolak.
        $viewer = $this->user('Staf Lihat Tiang ' . substr(uniqid(), -4), ['poles.index']);
        $this->actingAs($viewer);
        $this->get(route('poles.index'))->assertOk();
        $this->get(route('poles.poles.show', $pole->id))->assertOk();
        $this->get(route('poles.files.show', ['kind' => 'tiang', 'id' => $pole->id]))->assertOk();
        $this->post(route('poles.poles.store'), ['code' => 'TIDAK-BOLEH', 'owner_type' => 'pln', 'status' => 'active'])->assertRedirect();
        $this->assertSame(0, Pole::where('code', 'TIDAK-BOLEH')->count());

        // Tanpa izin: halaman & berkas ditolak.
        $this->actingAs($this->user('Staf Uji Tanpa Izin Tiang ' . substr(uniqid(), -4)));
        $this->get(route('poles.index'))->assertRedirect(route('dashboard'));
        $this->get(route('poles.files.show', ['kind' => 'tiang', 'id' => $pole->id]))->assertRedirect(route('dashboard'));

        // Hapus tiang → foto ikut terhapus.
        $this->actingAs($admin);
        $photo = $pole->photo;
        $this->delete(route('poles.poles.destroy', $pole->id))->assertRedirect(route('poles.poles'));
        Storage::disk('private')->assertMissing($photo);
    }

    public function test_portal_teknisi_tambah_dan_perbarui(): void
    {
        Storage::fake('private');
        $tek = $this->user('Teknisi');
        $this->actingAs($tek);
        $this->get(route('teknisi.poles.index'))->assertOk();

        $code = $this->code();
        $this->post(route('teknisi.poles.store'), [
            'code' => $code, 'owner_type' => 'pln', 'latitude' => '-6.11', 'longitude' => '106.22',
            'photo' => UploadedFile::fake()->create('lapangan.jpg', 30, 'image/jpeg'),
        ])->assertRedirect();
        $p = Pole::where('code', $code)->firstOrFail();
        $this->assertSame((int) $tek->id, (int) $p->created_by);
        Storage::disk('private')->assertExists($p->photo);
        $this->get(route('teknisi.poles.edit', $p->id))->assertOk()->assertSee($code);
        $this->get(route('teknisi.poles.photo', $p->id))->assertOk();

        $this->put(route('teknisi.poles.update', $p->id), ['status' => 'damaged', 'notes' => 'Miring'])->assertSessionHas('success');
        $p = $p->fresh();
        $this->assertSame('damaged', $p->status);
        $this->assertSame('Miring', $p->notes);
        $this->assertTrue($p->hasLocation()); // GPS tidak dikirim → tidak berubah

        Setting::set('poles_enabled', '0');
        $this->get(route('teknisi.poles.index'))->assertRedirect(route('teknisi.dashboard'));
    }

    // ── Modul aplikasi staf ──────────────────────────────────────────────────

    public function test_modul_aplikasi_staf(): void
    {
        $p = $this->pole(['latitude' => -6.5, 'longitude' => 106.5, 'address' => 'Jl. Modul']);
        $map = Registry::map();
        $this->assertSame(PoleModule::class, $map['tiang'] ?? null);
        $this->assertSame(TkPoleModule::class, $map['tk-tiang'] ?? null);

        $admin = $this->user();
        $req = Request::create('/api/staff/m/tiang', 'GET');
        $m = Registry::get('tiang');
        $m->bind($admin, $req);
        $this->assertTrue($m->canView($admin));
        $row = $m->row($m->query($admin, $req)->whereKey($p->id)->firstOrFail());
        $this->assertSame($p->code, $row['title']);
        $input = $m->toWebInput(['code' => 'X', 'location' => '-6.1,106.2', 'status' => 'active'], 'create');
        $this->assertSame('-6.1', $input['latitude']);
        $this->assertSame('106.2', $input['longitude']);
        $this->assertSame('poles.poles.store', $m->route('store'));
        $this->assertSame('poles.files.show', $m->action('foto')->routeName());

        $tek = $this->user('Teknisi');
        $tm = Registry::get('tk-tiang');
        $tm->bind($tek, $req);
        $this->assertTrue($tm->canView($tek));
        $this->assertSame('teknisi.poles.update', $tm->route('update'));
        $tin = $tm->toWebInput(['status' => 'damaged', 'location' => '-6.3,106.4'], 'edit', $p);
        $this->assertSame('damaged', $tin['status']);
        $this->assertSame('-6.3', $tin['latitude']);
        $this->assertArrayNotHasKey('code', $tin);
        $this->assertIsArray($tm->detailFields());

        Setting::set('poles_enabled', '0');
        $this->assertFalse((new PoleModule())->canView($admin));
        $this->assertFalse((new TkPoleModule())->canView($tek));
    }
}
