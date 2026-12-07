<?php

namespace Tests\Feature;

use App\Imports\BranchImport;
use App\Imports\BranchZoneMapImport;
use App\Models\Branch;
use App\Models\Setting;
use App\Models\User;
use App\Support\DataTransfer\Registry as DataTransferRegistry;
use App\Support\Features\Branch\BranchAdmin;
use App\Support\WebMenu;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * MULTI CABANG — ADMIN: halaman /cabang (CRUD + profil + rekening + logo), izin lihat vs edit, user terbatas = baca-saja,
 * penugasan user (per cabang & dari Edit User), pemetaan zona/regional (per baris & massal), pratinjau + Sinkronkan
 * (branch:sync), pengaturan, pemilih cabang header (session branch_active_id, validasi), partial form pelanggan,
 * import cabang & pemetaan zona, saklar fitur.
 */
class BranchAdminTest extends IntegrasiTestCase
{
    private const CONN = 'mysql';
    private static bool $tablesReady = false;

    private string $tag;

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
        if (!BranchAdmin::ready(self::CONN)) $this->markTestSkipped('Migration Multi Cabang belum dijalankan.');
        Http::fake(['*' => Http::response(['success' => true], 200)]);
        Setting::set('branch_enabled', '1');
        Setting::set('branch_unassigned_sees_all', '1');
        Setting::set('branch_invoice_profile', '0');
        $this->tag = substr(strtoupper(uniqid()), -6);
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
            'name' => 'User Cabang ' . substr(uniqid(), -6), 'email' => 'cabang_' . uniqid('', true) . '@tes.local', 'password' => bcrypt('x'),
            'is_active' => 1, 'company_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on(self::CONN)->findOrFail($id);
        $u->assignRole($r);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        return $u;
    }

    private function branch(string $name, bool $active = true): int
    {
        return (int) DB::connection(self::CONN)->table('branches')->insertGetId([
            'code' => 'T' . $this->tag . substr(strtoupper(md5($name)), 0, 4), 'name' => $name . ' ' . $this->tag,
            'is_active' => $active ? 1 : 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function zone(string $name, ?int $branchId = null, ?int $regionalId = null): int
    {
        return (int) DB::connection(self::CONN)->table('zones')->insertGetId([
            'name' => $name . ' ' . $this->tag, 'is_active' => 1, 'branch_id' => $branchId, 'regional_id' => $regionalId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function regional(string $name, ?int $branchId = null): int
    {
        return (int) DB::connection(self::CONN)->table('regionals')->insertGetId([
            'name' => $name . ' ' . $this->tag, 'is_active' => 1, 'branch_id' => $branchId, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function assign(int $userId, int $branchId): void
    {
        DB::connection(self::CONN)->table('branch_user')->insert(['branch_id' => $branchId, 'user_id' => $userId, 'created_at' => now(), 'updated_at' => now()]);
    }

    // ── Tes ──────────────────────────────────────────────────────────────────

    public function test_admin_tambah_ubah_hapus_cabang_dan_profil(): void
    {
        $admin = $this->user();
        $this->actingAs($admin);
        $code = 'NEW' . $this->tag;

        $this->get(route('branches.index'))->assertOk()->assertSee('Daftar Cabang')->assertSee('Pemetaan Zona');

        $this->post(route('branches.store'), [
            'code' => strtolower($code), 'name' => 'Cabang Baru', 'is_active' => '1', 'address' => 'Jl. Cabang 1',
            'whatsapp' => '081200000001', 'email' => 'cabang@tes.local', 'head_user_id' => $admin->id,
            'bank_accounts' => [['bank' => 'BCA', 'number' => '123', 'holder' => 'PT Tes'], ['bank' => '', 'number' => '', 'holder' => '']],
            'invoice_note' => 'Bayar di loket',
        ])->assertRedirect(route('branches.index', ['tab' => 'cabang']));

        $b = Branch::query()->where('code', $code)->firstOrFail(); // kode di-uppercase
        $this->assertSame('Cabang Baru', $b->name);
        $this->assertTrue($b->is_active);
        $this->assertSame($admin->id, (int) $b->head_user_id);
        $this->assertSame([['bank' => 'BCA', 'number' => '123', 'holder' => 'PT Tes']], $b->bank_accounts);

        // Kode unik
        $this->post(route('branches.store'), ['code' => $code, 'name' => 'Duplikat'])->assertSessionHasErrors('code');

        // Ubah (checkbox aktif tidak dikirim → nonaktif), rekening dikosongkan
        $this->put(route('branches.update', $b->id), [
            'code' => $code, 'name' => 'Cabang Diubah', 'is_active' => '0', 'bank_accounts' => [],
        ])->assertRedirect();
        $b->refresh();
        $this->assertSame('Cabang Diubah', $b->name);
        $this->assertFalse($b->is_active);
        $this->assertNull($b->bank_accounts);

        // Logo (butuh GD)
        if (function_exists('imagecreatetruecolor')) {
            Storage::fake('public');
            $this->put(route('branches.update', $b->id), ['code' => $code, 'name' => 'Cabang Diubah', 'logo' => UploadedFile::fake()->image('logo.png', 64, 64)])
                ->assertRedirect();
            $b->refresh();
            $this->assertStringStartsWith('branches/', (string) $b->logo_path);
            Storage::disk('public')->assertExists($b->logo_path);
        }

        // Hapus ditolak bila masih ada pelanggan
        $cust = $this->insertCustomer(self::CONN, ['branch_id' => $b->id]);
        $this->delete(route('branches.destroy', $b->id))->assertSessionHas('error');
        $this->assertNotNull(Branch::find($b->id));

        // Tanpa pelanggan → terhapus, zona dilepas
        DB::connection(self::CONN)->table('customers')->where('id', $cust)->update(['branch_id' => null]);
        $z = $this->zone('Zona Hapus', $b->id);
        $this->assign($admin->id, $b->id);
        $this->delete(route('branches.destroy', $b->id))->assertSessionHas('success');
        $this->assertNull(Branch::find($b->id));
        $this->assertNull(DB::connection(self::CONN)->table('zones')->where('id', $z)->value('branch_id'));
        $this->assertSame(0, DB::connection(self::CONN)->table('branch_user')->where('branch_id', $b->id)->count());
    }

    public function test_izin_lihat_saja_dan_user_terbatas_baca_saja(): void
    {
        $bA = $this->branch('Cabang A');

        // Tanpa izin → dialihkan ke dashboard
        $this->actingAs($this->user('Staf Tanpa Cabang ' . $this->tag));
        $this->get(route('branches.index'))->assertRedirect(route('dashboard'));

        // Lihat saja → halaman OK, tulis ditolak
        $viewer = $this->user('Viewer Cabang ' . $this->tag, ['branches.index']);
        $this->actingAs($viewer);
        $this->get(route('branches.index'))->assertOk()->assertSee('akses <b>lihat</b>', false);
        $this->post(route('branches.store'), ['code' => 'X' . $this->tag, 'name' => 'Tidak Boleh'])->assertRedirect();
        $this->assertFalse(Branch::query()->where('code', 'X' . $this->tag)->exists());

        // Punya Edit tetapi dibatasi ke satu cabang → baca-saja (tidak bisa menambah dirinya ke cabang lain)
        $editor = $this->user('Editor Terbatas ' . $this->tag, ['branches.index', 'branches.index.edit']);
        $this->assign($editor->id, $bA);
        $bB = $this->branch('Cabang B');
        $this->assertFalse(BranchAdmin::canManage($editor));
        $this->actingAs($editor);
        $this->post(route('branches.users.update', $bB), ['user_ids' => [$editor->id]])->assertForbidden();
        $this->get(route('branches.index'))->assertOk()->assertSee('Cabang A ' . $this->tag)
            ->assertViewHas('branches', fn ($bs) => $bs->contains('id', $bA) && !$bs->contains('id', $bB))
            ->assertViewHas('canManage', false);

        // Fitur mati → tidak ada pembatasan → editor boleh mengelola
        Setting::set('branch_enabled', '0');
        $this->assertTrue(BranchAdmin::canManage($editor));
    }

    public function test_penugasan_user_per_cabang_dan_dari_edit_user(): void
    {
        $this->actingAs($this->user());
        $bA = $this->branch('Cabang A');
        $bB = $this->branch('Cabang B');
        $u1 = $this->user('Staf Cabang ' . $this->tag);
        $u2 = $this->user('Staf Cabang ' . $this->tag);

        $this->post(route('branches.users.update', $bA), ['user_ids' => [$u1->id, $u2->id, 99999999]])->assertRedirect();
        $this->assertEqualsCanonicalizing([$u1->id, $u2->id], DB::connection(self::CONN)->table('branch_user')->where('branch_id', $bA)->pluck('user_id')->map(fn ($v) => (int) $v)->all());

        $this->post(route('branches.users.update', $bA), ['user_ids' => [$u2->id]])->assertRedirect();
        $this->assertSame([$u2->id], DB::connection(self::CONN)->table('branch_user')->where('branch_id', $bA)->pluck('user_id')->map(fn ($v) => (int) $v)->all());

        // Dari halaman Edit User
        $this->get(route('users.edit', $u1))->assertOk()->assertSee('Simpan Cabang');
        $this->post(route('branches.user-branches.update', $u1->id), ['branch_ids' => [$bA, $bB]])->assertRedirect();
        $this->assertEqualsCanonicalizing([$bA, $bB], BranchAdmin::userBranchIds($u1->id));
        $this->post(route('branches.user-branches.update', $u1->id), [])->assertRedirect();
        $this->assertSame([], BranchAdmin::userBranchIds($u1->id));

        // Fitur mati → kartu Cabang tidak tampil di Edit User
        Setting::set('branch_enabled', '0');
        $this->get(route('users.edit', $u1))->assertOk()->assertDontSee('Simpan Cabang');
    }

    public function test_pemetaan_zona_regional_pratinjau_dan_sinkron(): void
    {
        $this->actingAs($this->user());
        $bA = $this->branch('Cabang A');
        $bB = $this->branch('Cabang B');
        $z1 = $this->zone('Zona 1');
        $z2 = $this->zone('Zona 2');
        $r1 = $this->regional('Regional 1');

        // Per baris
        $this->post(route('branches.zones.update'), ['mode' => 'rows', 'map' => [$z1 => $bA, $z2 => '']])->assertSessionHas('success');
        $this->assertSame($bA, (int) DB::connection(self::CONN)->table('zones')->where('id', $z1)->value('branch_id'));
        $this->assertNull(DB::connection(self::CONN)->table('zones')->where('id', $z2)->value('branch_id'));

        // Massal
        $this->post(route('branches.zones.update'), ['mode' => 'bulk', 'ids' => [$z1, $z2], 'bulk_branch_id' => $bB])->assertSessionHas('success');
        $this->assertSame(2, DB::connection(self::CONN)->table('zones')->whereIn('id', [$z1, $z2])->where('branch_id', $bB)->count());
        $this->post(route('branches.zones.update'), ['mode' => 'bulk', 'ids' => []])->assertSessionHas('error');
        // Cabang tak dikenal diabaikan
        $this->post(route('branches.zones.update'), ['mode' => 'rows', 'map' => [$z1 => 99999999]]);
        $this->assertSame($bB, (int) DB::connection(self::CONN)->table('zones')->where('id', $z1)->value('branch_id'));

        $this->post(route('branches.regionals.update'), ['mode' => 'rows', 'map' => [$r1 => $bA]])->assertSessionHas('success');
        $this->assertSame($bA, (int) DB::connection(self::CONN)->table('regionals')->where('id', $r1)->value('branch_id'));

        // Pelanggan tanpa cabang: via zona (z1 → B) & via regional (zona tanpa cabang → regional A)
        $z3 = $this->zone('Zona 3');
        $c1 = $this->insertCustomer(self::CONN, ['zone_id' => $z1]);
        $c2 = $this->insertCustomer(self::CONN, ['zone_id' => $z3, 'regional_id' => $r1]);
        DB::connection(self::CONN)->table('customers')->whereIn('id', [$c1, $c2])->update(['branch_id' => null]);

        $before = BranchAdmin::syncPreview();
        $this->assertGreaterThanOrEqual(1, $before['fill_by_branch'][$bB] ?? 0);
        $this->assertGreaterThanOrEqual(1, $before['fill_by_branch'][$bA] ?? 0);
        $this->get(route('branches.index', ['tab' => 'sinkron']))->assertOk()->assertSee('Pratinjau Sinkron');

        $this->post(route('branches.sync.store'))->assertRedirect(route('branches.index', ['tab' => 'sinkron']));
        $this->assertSame($bB, (int) DB::connection(self::CONN)->table('customers')->where('id', $c1)->value('branch_id'));
        $this->assertSame($bA, (int) DB::connection(self::CONN)->table('customers')->where('id', $c2)->value('branch_id'));
    }

    public function test_pengaturan_dan_pemilih_cabang_header(): void
    {
        $admin = $this->user();
        $this->actingAs($admin);
        $bA = $this->branch('Cabang A');
        $bB = $this->branch('Cabang B');
        $bOff = $this->branch('Cabang Mati', false);

        $this->post(route('branches.settings.update'), ['branch_enabled' => '1', 'branch_invoice_profile' => '1'])->assertSessionHas('success');
        $this->assertSame('1', (string) Setting::get('branch_enabled'));
        $this->assertSame('0', (string) Setting::get('branch_unassigned_sees_all'));
        $this->assertSame('1', (string) Setting::get('branch_invoice_profile'));
        Setting::set('branch_unassigned_sees_all', '1');

        // Header menampilkan pemilih (admin tanpa batas, >1 cabang aktif)
        $this->get(route('branches.index'))->assertOk()->assertSee(route('branch.switch'), false)->assertSee('Semua cabang');

        $this->from(route('customers.index'))->post(route('branch.switch'), ['branch_id' => $bA])->assertRedirect(route('customers.index'));
        $this->assertSame($bA, (int) session('branch_active_id'));
        // Halaman detail → dikupas ke daftar
        $this->from(url('/customers/123/edit'))->post(route('branch.switch'), ['branch_id' => $bB])->assertRedirect(url('/customers'));
        $this->assertSame($bB, (int) session('branch_active_id'));
        // Cabang nonaktif / tak dikenal ditolak
        $this->post(route('branch.switch'), ['branch_id' => $bOff])->assertSessionHas('error');
        $this->assertSame($bB, (int) session('branch_active_id'));
        // Semua cabang
        $this->post(route('branch.switch'), ['branch_id' => ''])->assertRedirect();
        $this->assertNull(session('branch_active_id'));

        // User terbatas satu cabang tidak boleh memilih cabang lain
        $staff = $this->user('Staf Satu Cabang ' . $this->tag, ['customers.index']);
        $this->assign($staff->id, $bA);
        $this->actingAs($staff);
        $this->post(route('branch.switch'), ['branch_id' => $bB])->assertSessionHas('error');
        $this->assertNull(session('branch_active_id'));

        // Fitur mati → pemilih tidak tampil, menonaktifkan menghapus cabang aktif
        $this->actingAs($admin);
        $this->withSession(['branch_active_id' => $bA])->post(route('branches.settings.update'), [])->assertSessionHas('success');
        $this->assertNull(session('branch_active_id'));
        $this->get(route('branches.index'))->assertOk()->assertDontSee(route('branch.switch'), false)->assertSee('sedang <b>nonaktif</b>', false);
    }

    public function test_partial_form_pelanggan(): void
    {
        $bA = $this->branch('Cabang A');
        $bB = $this->branch('Cabang B');
        $admin = $this->user();
        $this->actingAs($admin);
        // Render di luar request HTTP: old() butuh session, @error butuh $errors.
        request()->setLaravelSession(app('session.store'));
        view()->share('errors', new \Illuminate\Support\ViewErrorBag());

        $html = view('features.branch._customer_select', ['customer' => null, 'wrap' => true])->render();
        $this->assertStringContainsString('name="branch_id"', $html);
        $this->assertStringContainsString('Cabang A ' . $this->tag, $html);
        $this->assertStringContainsString('Otomatis dari zona', $html);

        // Terbatas tepat satu cabang → hidden input cabangnya
        $staff = $this->user('Staf Form ' . $this->tag);
        $this->assign($staff->id, $bB);
        $this->actingAs($staff);
        $html = view('features.branch._customer_select', ['customer' => null])->render();
        $this->assertStringContainsString('type="hidden" name="branch_id" value="' . $bB . '"', $html);
        $this->assertStringNotContainsString('<select', $html);

        // Fitur mati → kosong
        Setting::set('branch_enabled', '0');
        $this->actingAs($admin);
        $this->assertSame('', trim(view('features.branch._customer_select', ['customer' => null])->render()));
    }

    public function test_import_cabang_dan_pemetaan_zona_serta_menu(): void
    {
        $this->actingAs($this->user());
        $code = 'IMP' . $this->tag;

        $imp = new BranchImport();
        $imp->collection(collect([
            collect(['kode' => $code, 'nama' => 'Cabang Impor', 'aktif' => 'ya', 'rekening' => 'BCA|111|PT A; BRI|222|PT A']),
            collect(['kode' => '', 'nama' => 'Tanpa Kode']),
            collect(['kode' => 'BARU' . $this->tag, 'nama' => '']),
        ]));
        $this->assertSame(1, $imp->imported);
        $this->assertSame(2, $imp->skipped);
        $b = Branch::query()->where('code', $code)->firstOrFail();
        $this->assertCount(2, $b->bank_accounts);

        // Perbarui: kolom kosong tidak menimpa
        $imp = new BranchImport();
        $imp->collection(collect([collect(['kode' => strtolower($code), 'nama' => '', 'alamat' => 'Jl. Baru'])]));
        $this->assertSame(1, $imp->updated);
        $b->refresh();
        $this->assertSame('Cabang Impor', $b->name);
        $this->assertSame('Jl. Baru', $b->address);
        $this->assertCount(2, $b->bank_accounts);

        $z = $this->zone('Zona Impor');
        $zoneName = 'Zona Impor ' . $this->tag;
        $imp = new BranchZoneMapImport();
        $imp->collection(collect([
            collect(['zona' => $zoneName, 'kode_cabang' => $code]),
            collect(['zona' => 'Tidak Ada ' . $this->tag, 'kode_cabang' => $code]),
            collect(['zona' => $zoneName, 'kode_cabang' => 'TIDAKADA']),
        ]));
        $this->assertSame(1, $imp->updated);
        $this->assertSame(2, $imp->skipped);
        $this->assertSame($b->id, (int) DB::connection(self::CONN)->table('zones')->where('id', $z)->value('branch_id'));

        // Provider Import Data & menu
        $this->assertNotNull(DataTransferRegistry::get('cabang'));
        $this->assertNotNull(DataTransferRegistry::get('pemetaan-zona-cabang'));
        $routes = collect(WebMenu::admin(auth()->user()))->flatMap(fn ($g) => $g['items'] ?? [])->pluck('route')->all();
        $this->assertContains('branches.index', $routes);

        // User tanpa izin kelola → import ditolak
        $this->actingAs($this->user('Staf Impor ' . $this->tag));
        $imp = new BranchImport();
        $imp->collection(collect([collect(['kode' => 'NO' . $this->tag, 'nama' => 'X'])]));
        $this->assertSame(0, $imp->imported);
        $this->assertNotEmpty($imp->errors);
    }
}
