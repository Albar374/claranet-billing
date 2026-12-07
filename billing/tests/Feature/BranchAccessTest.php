<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Setting;
use App\Models\User;
use App\Support\Features\Branch\BranchAccess;
use App\Support\Features\Branch\BranchCustomerObserver;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * MULTI CABANG (inti): user terbatas hanya melihat cabangnya di daftar pelanggan/invoice/tiket,
 * 404 saat membuka pelanggan/invoice/tiket cabang lain, Administrator & user tanpa penugasan
 * melihat semua, switcher session, fitur mati = perilaku identik, console tidak terpengaruh,
 * observer & branch:sync mengisi cabang dari pemetaan zona/regional.
 */
class BranchAccessTest extends IntegrasiTestCase
{
    private const CONN = 'mysql';
    private static bool $tablesReady = false;

    private int $branchA;
    private int $branchB;
    private string $tag;
    private int $seq = 10;

    /** Tabel fitur dibuat SEBELUM transaksi tes dimulai (DDL MySQL = implicit commit). */
    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$tablesReady) {
            $files = [
                $app->databasePath('migrations/2026_12_07_100000_create_branches_tables.php'),
                $app->databasePath('migrations/2026_12_07_100100_add_branch_id_columns.php'),
            ];
            $original = DB::getDefaultConnection();
            foreach (['mysql', 'mysql_b'] as $conn) {
                DB::setDefaultConnection($conn);
                foreach ($files as $f) {
                    try { (require $f)->up(); } catch (\Throwable) { /* tes di-skip di setUp */ }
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
        if (!BranchAccess::ready(self::CONN)) $this->markTestSkipped('Migration Multi Cabang belum dijalankan.');
        Http::fake(['*' => Http::response(['success' => true], 200)]);
        Setting::set('branch_enabled', '1');
        Setting::set('branch_unassigned_sees_all', '1');

        $this->tag = 'CBG' . substr(uniqid(), -6);
        $this->branchA = $this->branch('Cabang Utara');
        $this->branchB = $this->branch('Cabang Selatan');
    }

    // ── Fixture ──────────────────────────────────────────────────────────────

    private function branch(string $name): int
    {
        return (int) DB::connection(self::CONN)->table('branches')->insertGetId([
            'code' => strtoupper(substr($name, -3)) . random_int(1000, 9999), 'name' => $name . ' ' . $this->tag,
            'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function zone(?int $branchId = null, ?int $regionalId = null): int
    {
        return (int) DB::connection(self::CONN)->table('zones')->insertGetId([
            'name' => 'Zona ' . $this->tag . ' ' . substr(uniqid(), -4), 'is_active' => 1,
            'branch_id' => $branchId, 'regional_id' => $regionalId, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function customer(?int $branchId, string $label, array $attrs = []): int
    {
        return $this->insertCustomer(self::CONN, array_merge([
            'name' => $this->tag . ' ' . $label, 'branch_id' => $branchId, 'whatsapp' => '081234567890',
            'service_status' => 'aktif',
        ], $attrs));
    }

    private function ticket(int $customerId, string $label): int
    {
        return (int) DB::connection(self::CONN)->table('tickets')->insertGetId([
            'ticket_number' => 'TKT-' . $this->tag . (++$this->seq), 'customer_id' => $customerId,
            'title' => $this->tag . ' Gangguan ' . $label, 'priority' => 'medium', 'status' => 'open',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function user(string $roleName, array $perms = []): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $r = Role::on(self::CONN)->firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        foreach ($perms as $p) {
            $r->givePermissionTo(Permission::on(self::CONN)->firstOrCreate(['name' => $p, 'guard_name' => 'web']));
        }
        $id = DB::connection(self::CONN)->table('users')->insertGetId([
            'name' => 'Staf Cabang ' . substr(uniqid(), -5), 'email' => 'cabang_' . uniqid('', true) . '@tes.local',
            'password' => bcrypt('x'), 'is_active' => 1, 'company_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on(self::CONN)->findOrFail($id);
        $u->assignRole($r);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        return $u;
    }

    private function staff(): User
    {
        return $this->user('Staf Cabang Uji', ['customers.index', 'invoices.index', 'tickets.index']);
    }

    // ── Tes ──────────────────────────────────────────────────────────────────

    public function test_user_terbatas_hanya_melihat_cabangnya_di_daftar(): void
    {
        $ca = $this->customer($this->branchA, 'Alfa');
        $cb = $this->customer($this->branchB, 'Bravo');
        $this->insertInvoice(self::CONN, $ca, ['invoice_number' => 'INV-' . $this->tag . 'A']);
        $this->insertInvoice(self::CONN, $cb, ['invoice_number' => 'INV-' . $this->tag . 'B']);
        $this->ticket($ca, 'Alfa');
        $this->ticket($cb, 'Bravo');

        $u = $this->staff();
        BranchAccess::syncUserBranches($u, [$this->branchA], self::CONN);
        $this->assertSame([$this->branchA], BranchAccess::allowedIds($u));

        $this->actingAs($u);
        $this->get(route('customers.index', ['search' => $this->tag]))
            ->assertOk()->assertSee($this->tag . ' Alfa')->assertDontSee($this->tag . ' Bravo');
        $this->get(route('invoices.index', ['search' => $this->tag, 'month' => '', 'year' => '']))
            ->assertOk()->assertSee('INV-' . $this->tag . 'A')->assertDontSee('INV-' . $this->tag . 'B');
        $this->get(route('tickets.index', ['search' => $this->tag]))
            ->assertOk()->assertSee($this->tag . ' Gangguan Alfa')->assertDontSee($this->tag . ' Gangguan Bravo');

        // Query langsung (dipakai laporan/ekspor) ikut tersaring.
        $ids = BranchAccess::applyToCustomers(Customer::query()->where('name', 'like', $this->tag . '%'))->pluck('id')->all();
        $this->assertSame([$ca], $ids);
    }

    public function test_404_saat_membuka_data_cabang_lain(): void
    {
        $ca = $this->customer($this->branchA, 'Alfa');
        $cb = $this->customer($this->branchB, 'Bravo');
        $invB = $this->insertInvoice(self::CONN, $cb, ['invoice_number' => 'INV-' . $this->tag . 'B']);
        $tB = $this->ticket($cb, 'Bravo');

        $u = $this->staff();
        BranchAccess::syncUserBranches($u, [$this->branchA], self::CONN);
        $this->actingAs($u);

        $this->get(route('customers.show', $cb))->assertNotFound();
        $this->get(route('invoices.show', $invB))->assertNotFound();
        $this->get(route('tickets.detail', $tB))->assertNotFound();

        $this->assertTrue(BranchAccess::canAccessCustomer(Customer::findOrFail($ca), $u));
        $this->assertFalse(BranchAccess::canAccessCustomer(Customer::findOrFail($cb), $u));
        // Pelanggan tanpa cabang hanya untuk user tanpa batas.
        $this->assertFalse(BranchAccess::canAccessCustomer(Customer::findOrFail($this->customer(null, 'Tanpa')), $u));
    }

    public function test_admin_dan_user_tanpa_penugasan_melihat_semua(): void
    {
        $ca = $this->customer($this->branchA, 'Alfa');
        $cb = $this->customer($this->branchB, 'Bravo');

        $admin = $this->user('Administrator');
        BranchAccess::syncUserBranches($admin, [$this->branchA], self::CONN); // diabaikan untuk Administrator
        $this->assertNull(BranchAccess::allowedIds($admin));
        $this->actingAs($admin);
        $this->get(route('customers.index', ['search' => $this->tag]))
            ->assertOk()->assertSee($this->tag . ' Alfa')->assertSee($this->tag . ' Bravo');

        // Switcher header: admin memilih cabang B → daftar hanya B, detail A tetap boleh dibuka.
        $this->withSession([BranchAccess::SESSION_KEY => $this->branchB])
            ->get(route('customers.index', ['search' => $this->tag]))
            ->assertOk()->assertDontSee($this->tag . ' Alfa')->assertSee($this->tag . ' Bravo');

        $staff = $this->staff();
        $this->assertNull(BranchAccess::allowedIds($staff));           // tanpa penugasan, sees_all = 1
        Setting::set('branch_unassigned_sees_all', '0');
        $this->assertSame([], BranchAccess::allowedIds($staff));       // tanpa penugasan, sees_all = 0
        $this->assertSame([], BranchAccess::applyToCustomers(Customer::query()->whereIn('id', [$ca, $cb]), 'customers.branch_id', $staff)->pluck('id')->all());

        // User terbatas >1 cabang boleh memakai switcher; cabang di luar izin diabaikan.
        BranchAccess::syncUserBranches($staff, [$this->branchA, $this->branchB], self::CONN);
        $this->assertEqualsCanonicalizing([$this->branchA, $this->branchB], BranchAccess::allowedIds($staff));
        $this->assertCount(2, BranchAccess::options($staff));
    }

    public function test_fitur_mati_perilaku_identik(): void
    {
        $this->customer($this->branchA, 'Alfa');
        $this->customer($this->branchB, 'Bravo');
        $cb = $this->customer($this->branchB, 'Charlie');
        $tB = $this->ticket($cb, 'Charlie');

        $u = $this->staff();
        BranchAccess::syncUserBranches($u, [$this->branchA], self::CONN);
        Setting::set('branch_enabled', '0');

        $this->assertNull(BranchAccess::allowedIds($u));
        $this->assertNull(BranchAccess::effectiveIds($u));
        $q = Customer::query()->where('status', 'active');
        $sql = $q->toSql();
        $this->assertSame($sql, BranchAccess::applyViaCustomer(BranchAccess::applyToCustomers($q, 'customers.branch_id', $u), 'id', $u)->toSql());

        $this->actingAs($u);
        $this->get(route('customers.index', ['search' => $this->tag]))
            ->assertOk()->assertSee($this->tag . ' Alfa')->assertSee($this->tag . ' Bravo');
        $this->assertNotSame(404, $this->get(route('tickets.detail', $tB))->status());
    }

    public function test_console_tidak_terpengaruh_dan_sinkron_pemetaan(): void
    {
        // Tanpa user login (console/queue/scheduler) → tanpa batas.
        $this->assertNull(BranchAccess::allowedIds());
        $this->assertNull(BranchAccess::effectiveIds());

        $regional = (int) DB::connection(self::CONN)->table('regionals')->insertGetId([
            'name' => 'Regional ' . $this->tag, 'is_active' => 1, 'branch_id' => $this->branchB,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $zA = $this->zone($this->branchA);
        $zNone = $this->zone(null, $regional);
        $c1 = $this->customer(null, 'Satu', ['zone_id' => $zA]);
        $c2 = $this->customer(null, 'Dua', ['zone_id' => $zNone, 'regional_id' => $regional]);
        $c3 = $this->customer(null, 'Tiga');

        // Observer (dipanggil langsung agar observer RADIUS tidak ikut jalan).
        $m = new Customer(['name' => 'X', 'zone_id' => $zA]);
        (new BranchCustomerObserver())->saving($m);
        $this->assertSame($this->branchA, (int) $m->branch_id);
        $keep = new Customer(['name' => 'Y', 'zone_id' => $zA, 'branch_id' => $this->branchB]);
        (new BranchCustomerObserver())->saving($keep);
        $this->assertSame($this->branchB, (int) $keep->branch_id);

        $branchOf = fn (int $id) => DB::connection(self::CONN)->table('customers')->where('id', $id)->value('branch_id');

        Artisan::call('branch:sync', ['--dry-run' => true, '--connection' => self::CONN]);
        $this->assertNull($branchOf($c1));

        Artisan::call('branch:sync', ['--connection' => self::CONN]);
        $this->assertSame($this->branchA, (int) $branchOf($c1));
        $this->assertSame($this->branchB, (int) $branchOf($c2));
        $this->assertNull($branchOf($c3));

        // --force memetakan ulang yang sudah bercabang.
        DB::connection(self::CONN)->table('zones')->where('id', $zA)->update(['branch_id' => $this->branchB]);
        Artisan::call('branch:sync', ['--connection' => self::CONN]);
        $this->assertSame($this->branchA, (int) $branchOf($c1));
        Artisan::call('branch:sync', ['--force' => true, '--connection' => self::CONN]);
        $this->assertSame($this->branchB, (int) $branchOf($c1));

        // Fitur mati → observer no-op.
        Setting::set('branch_enabled', '0');
        $off = new Customer(['name' => 'Z', 'zone_id' => $zA]);
        (new BranchCustomerObserver())->saving($off);
        $this->assertNull($off->branch_id);
    }
}
