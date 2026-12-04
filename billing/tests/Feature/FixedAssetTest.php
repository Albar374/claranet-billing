<?php

namespace Tests\Feature;

use App\Imports\FixedAssetImport;
use App\Models\AccAccount;
use App\Models\AccJournal;
use App\Models\AccJournalLine;
use App\Models\Setting;
use App\Models\User;
use App\Support\Features\FixedAsset\Asset;
use App\Support\Features\FixedAsset\Depreciation;
use App\Support\Features\FixedAsset\FixedAsset;
use App\Support\Features\FixedAsset\FixedAssetException;
use App\Support\Features\FixedAsset\FixedAssetJournal;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * ASET TETAP & PENYUSUTAN: jadwal garis lurus (pembulatan bulan terakhir) & saldo menurun ganda (tidak di bawah residu),
 * assets:depreciate idempoten + menyusul bulan terlewat + saklar, jurnal Akuntansi seimbang (penyusutan & pelepasan
 * laba/rugi), kunci data keuangan setelah disusutkan, laporan per lokasi/POP + partial Laba per POP, impor, halaman web + izin.
 */
class FixedAssetTest extends IntegrasiTestCase
{
    private const CONN = 'mysql';
    private static bool $tablesReady = false;

    /** Tabel fitur dibuat SEBELUM transaksi tes dimulai (DDL MySQL = implicit commit). */
    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$tablesReady) {
            $file = $app->databasePath('migrations/2026_12_06_110000_create_fixed_assets_tables.php');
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
        if (!FixedAsset::ready(self::CONN)) $this->markTestSkipped('Migration Aset Tetap belum dijalankan.');
        Http::preventStrayRequests();
        FixedAsset::flush();
        Setting::set('fixed_assets_enabled', '1');
        Setting::set('fixed_assets_journal_enabled', '0');
        Setting::set('fixed_assets_journal_start', '');
        foreach (array_keys(FixedAssetJournal::ACCOUNT_SETTINGS) as $k) Setting::set($k, '0');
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
            'name' => 'Staf Aset ' . substr(uniqid(), -5), 'email' => 'aset_' . uniqid('', true) . '@tes.local', 'password' => bcrypt('x'),
            'is_active' => 1, 'company_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on(self::CONN)->findOrFail($id);
        $u->assignRole($r);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        return $u;
    }

    private function code(): string
    {
        return 'UJI-AT-' . strtoupper(substr(uniqid(), -7));
    }

    private function asset(array $attrs = []): Asset
    {
        return FixedAsset::save(array_merge([
            'code' => $this->code(), 'name' => 'Aset Uji', 'category' => 'olt',
            'acquisition_date' => now()->startOfMonth()->subMonthsNoOverflow(3)->addDays(4)->toDateString(),
            'cost' => 1200000, 'residual_value' => 0, 'useful_life_months' => 12, 'method' => 'straight_line',
        ], $attrs));
    }

    private function pop(): int
    {
        $id = DB::connection(self::CONN)->table('pops')->insertGetId([
            'name' => 'POP Aset Uji ' . substr(uniqid(), -5), 'created_at' => now(), 'updated_at' => now(),
        ]);
        FixedAsset::flush();
        return (int) $id;
    }

    private function account(string $type): int
    {
        return (int) AccAccount::create([
            'code' => 'U' . strtoupper(substr(uniqid(), -8)) . random_int(0, 9), 'name' => 'Akun Uji ' . $type . ' ' . uniqid(),
            'type' => $type, 'normal_balance' => AccAccount::normalFor($type), 'is_active' => true, 'opening_balance' => 0,
        ])->id;
    }

    /** Petakan semua akun jurnal aset tetap + aktifkan jurnal. Tes dilewati bila tabel akuntansi tidak ada. */
    private function enableJournal(): array
    {
        if (!Schema::hasTable('acc_journals') || !Schema::hasTable('acc_accounts')) $this->markTestSkipped('Tabel Akuntansi tidak ada.');
        $ids = [
            'fixed_assets_expense_account'  => $this->account('EXPENSE'),
            'fixed_assets_accum_account'    => $this->account('ASSET'),
            'fixed_assets_asset_account'    => $this->account('ASSET'),
            'fixed_assets_proceeds_account' => $this->account('ASSET'),
            'fixed_assets_gain_account'     => $this->account('REVENUE'),
            'fixed_assets_loss_account'     => $this->account('EXPENSE'),
        ];
        foreach ($ids as $k => $v) Setting::set($k, (string) $v);
        Setting::set('fixed_assets_journal_enabled', '1');
        return $ids;
    }

    private function assertBalanced(int $journalId): void
    {
        $d = round((float) AccJournalLine::where('journal_id', $journalId)->sum('debit'), 2);
        $c = round((float) AccJournalLine::where('journal_id', $journalId)->sum('credit'), 2);
        $this->assertGreaterThan(0, $d);
        $this->assertEqualsWithDelta($d, $c, 0.001, "Jurnal #{$journalId} tidak seimbang");
    }

    private function lineSum(int $journalId, int $accountId, string $side): float
    {
        return round((float) AccJournalLine::where('journal_id', $journalId)->where('account_id', $accountId)->sum($side), 2);
    }

    // ── Jadwal ───────────────────────────────────────────────────────────────

    public function test_jadwal_garis_lurus_pembulatan_di_bulan_terakhir(): void
    {
        $a = $this->asset(['cost' => 1000, 'useful_life_months' => 3, 'acquisition_date' => '2026-01-20']);
        $s = FixedAsset::schedule($a);
        $this->assertSame(['2026-01', '2026-02', '2026-03'], array_keys($s));
        $this->assertEqualsWithDelta(333.33, $s['2026-01']['amount'], 0.001);
        $this->assertEqualsWithDelta(333.34, $s['2026-03']['amount'], 0.001);
        $this->assertEqualsWithDelta(1000, $s['2026-03']['accumulated'], 0.001);
        $this->assertEqualsWithDelta(0, $s['2026-03']['book_value'], 0.001);

        // Nilai buku per tanggal: hanya bulan yang sudah berakhir.
        $pos = FixedAsset::positionAt($a, '2026-02-10');
        $this->assertEqualsWithDelta(333.33, $pos['accumulated'], 0.001);
        $this->assertEqualsWithDelta(666.67, $pos['book_value'], 0.001);
        $before = FixedAsset::positionAt($a, '2025-12-31');
        $this->assertFalse($before['acquired']);
        $this->assertEqualsWithDelta(0, $before['book_value'], 0.001);
    }

    public function test_jadwal_saldo_menurun_ganda_tidak_di_bawah_residu(): void
    {
        $a = $this->asset(['cost' => 1000000, 'residual_value' => 100000, 'useful_life_months' => 10, 'method' => 'double_declining', 'acquisition_date' => '2025-03-01']);
        $s = array_values(FixedAsset::schedule($a));
        $this->assertCount(10, $s);
        $this->assertEqualsWithDelta(200000, $s[0]['amount'], 0.001);       // 1.000.000 × 2/10
        $this->assertEqualsWithDelta(160000, $s[1]['amount'], 0.001);       // 800.000 × 2/10
        $this->assertEqualsWithDelta(900000, end($s)['accumulated'], 0.001);
        $this->assertEqualsWithDelta(100000, end($s)['book_value'], 0.001);
        foreach ($s as $row) $this->assertGreaterThanOrEqual(100000 - 0.001, $row['book_value']);
    }

    public function test_validasi_simpan_dan_kunci_setelah_disusutkan(): void
    {
        try {
            $this->asset(['residual_value' => 2000000]);
            $this->fail('Residu > harga harus ditolak.');
        } catch (FixedAssetException $e) {
            $this->assertStringContainsString('residu', $e->getMessage());
        }
        $a = $this->asset();
        try {
            $this->asset(['code' => $a->code]);
            $this->fail('Kode ganda harus ditolak.');
        } catch (FixedAssetException $e) {
            $this->assertStringContainsString('sudah dipakai', $e->getMessage());
        }
        $auto = $this->asset(['code' => '']);
        $this->assertStringStartsWith('AT-' . now()->format('Y') . '-', $auto->code);

        FixedAsset::depreciateAsset($a, FixedAsset::previousPeriod());
        $data = ['code' => $a->code, 'name' => 'Nama Baru', 'category' => 'olt', 'acquisition_date' => $a->acquisition_date->toDateString(),
            'cost' => 1200000, 'residual_value' => 0, 'useful_life_months' => 12, 'method' => 'straight_line'];
        $this->assertSame('Nama Baru', FixedAsset::save($data, $a)->name); // data non-keuangan tetap bisa diubah
        $this->expectException(FixedAssetException::class);
        FixedAsset::save(['cost' => 1500000] + $data, $a);
    }

    // ── Pembukuan ────────────────────────────────────────────────────────────

    public function test_command_idempoten_menyusul_bulan_dan_saklar(): void
    {
        $a = $this->asset();
        $prev = FixedAsset::previousPeriod();

        Setting::set('fixed_assets_enabled', '0');
        $this->assertSame(0, Artisan::call('assets:depreciate', ['--period' => $prev]));
        $this->assertSame(0, Depreciation::where('fixed_asset_id', $a->id)->count());

        Setting::set('fixed_assets_enabled', '1');
        $this->assertSame(0, Artisan::call('assets:depreciate', ['--period' => $prev]));
        $rows = Depreciation::where('fixed_asset_id', $a->id)->orderBy('period')->get();
        $this->assertCount(3, $rows); // bulan perolehan s.d. bulan lalu
        $this->assertSame($prev, $rows->last()->period);
        $this->assertEqualsWithDelta(300000, (float) $rows->last()->accumulated, 0.001);
        $this->assertNull($rows->first()->journal_id); // jurnal nonaktif

        $this->assertSame(0, Artisan::call('assets:depreciate', ['--period' => $prev]));
        $this->assertSame(3, Depreciation::where('fixed_asset_id', $a->id)->count());

        $this->assertSame(1, Artisan::call('assets:depreciate', ['--period' => 'salah']));
        $this->assertSame(1, Artisan::call('assets:depreciate', ['--period' => now()->addMonths(2)->format('Y-m')]));
    }

    public function test_jurnal_penyusutan_seimbang_dan_periode_mulai(): void
    {
        $acc = $this->enableJournal();
        $a = $this->asset();
        $prev = FixedAsset::previousPeriod();
        Setting::set('fixed_assets_journal_start', $prev);

        $r = FixedAsset::depreciateUpTo($prev);
        $this->assertGreaterThanOrEqual(3, $r['created']);
        $rows = Depreciation::where('fixed_asset_id', $a->id)->orderBy('period')->get();
        $this->assertCount(3, $rows);
        $this->assertNull($rows[0]->journal_id);
        $this->assertSame('Sebelum periode mulai jurnal', $rows[0]->journal_note);
        $jid = (int) $rows[2]->journal_id;
        $this->assertGreaterThan(0, $jid);
        $this->assertBalanced($jid);
        $j = AccJournal::findOrFail($jid);
        $this->assertSame(FixedAssetJournal::SOURCE_DEPRECIATION, $j->source_type);
        $this->assertSame('POSTED', $j->status);
        $this->assertSame(FixedAsset::periodEnd($prev), $j->journal_date->toDateString());
        $this->assertEqualsWithDelta(100000, $this->lineSum($jid, $acc['fixed_assets_expense_account'], 'debit'), 0.001);
        $this->assertEqualsWithDelta(100000, $this->lineSum($jid, $acc['fixed_assets_accum_account'], 'credit'), 0.001);

        // Mulai jurnal dikosongkan → baris lama ikut dijurnal (sekali saja).
        Setting::set('fixed_assets_journal_start', '');
        $this->assertSame(2, FixedAssetJournal::postPending($a->id));
        $this->assertSame(0, FixedAssetJournal::postPending($a->id));
        $this->assertSame(3, AccJournal::where('source_type', FixedAssetJournal::SOURCE_DEPRECIATION)
            ->whereIn('source_id', $rows->pluck('id'))->count());
    }

    public function test_akun_belum_lengkap_tidak_membuat_jurnal(): void
    {
        if (!Schema::hasTable('acc_journals')) $this->markTestSkipped('Tabel Akuntansi tidak ada.');
        Setting::set('fixed_assets_journal_enabled', '1');
        $a = $this->asset();
        $before = AccJournal::count();
        FixedAsset::depreciateAsset($a, FixedAsset::previousPeriod());
        $this->assertSame($before, AccJournal::count());
        $d = Depreciation::where('fixed_asset_id', $a->id)->first();
        $this->assertNull($d->journal_id);
        $this->assertStringContainsString('belum diatur', (string) $d->journal_note);

        // Akun kas/bank / tidak ada → ditolak di pengaturan.
        $this->expectException(FixedAssetException::class);
        FixedAsset::saveSettings(['fixed_assets_expense_account' => 99999999]);
    }

    public function test_pelepasan_jual_laba_dan_hapus_rugi_dengan_jurnal(): void
    {
        $acc = $this->enableJournal();

        $sold = $this->asset();
        $sold = FixedAsset::dispose($sold, ['disposal_type' => 'sold', 'disposed_at' => now()->toDateString(), 'disposal_price' => 900000]);
        // 4 bulan disusutkan (bulan perolehan s.d. bulan pelepasan) = 400.000 → nilai buku 800.000 → laba 100.000
        $this->assertSame(4, Depreciation::where('fixed_asset_id', $sold->id)->count());
        $this->assertEqualsWithDelta(800000, (float) $sold->disposal_book_value, 0.001);
        $this->assertEqualsWithDelta(100000, (float) $sold->disposal_gain, 0.001);
        $this->assertTrue($sold->isDisposed());
        $jid = (int) $sold->disposal_journal_id;
        $this->assertGreaterThan(0, $jid);
        $this->assertBalanced($jid);
        $this->assertEqualsWithDelta(400000, $this->lineSum($jid, $acc['fixed_assets_accum_account'], 'debit'), 0.001);
        $this->assertEqualsWithDelta(900000, $this->lineSum($jid, $acc['fixed_assets_proceeds_account'], 'debit'), 0.001);
        $this->assertEqualsWithDelta(1200000, $this->lineSum($jid, $acc['fixed_assets_asset_account'], 'credit'), 0.001);
        $this->assertEqualsWithDelta(100000, $this->lineSum($jid, $acc['fixed_assets_gain_account'], 'credit'), 0.001);
        $this->assertEqualsWithDelta(0, FixedAsset::positionAt($sold, now()->endOfDay())['book_value'], 0.001);

        // Semua jurnal penyusutan aset ini juga seimbang.
        foreach (Depreciation::where('fixed_asset_id', $sold->id)->pluck('journal_id') as $dj) {
            $this->assertNotNull($dj);
            $this->assertBalanced((int) $dj);
        }

        $off = $this->asset();
        $off = FixedAsset::dispose($off, ['disposal_type' => 'written_off', 'disposed_at' => now()->toDateString(), 'disposal_price' => 5000]);
        $this->assertEqualsWithDelta(0, (float) $off->disposal_price, 0.001); // dihapus: harga jual diabaikan
        $this->assertEqualsWithDelta(-800000, (float) $off->disposal_gain, 0.001);
        $this->assertBalanced((int) $off->disposal_journal_id);
        $this->assertEqualsWithDelta(800000, $this->lineSum((int) $off->disposal_journal_id, $acc['fixed_assets_loss_account'], 'debit'), 0.001);

        try {
            FixedAsset::dispose($off, ['disposal_type' => 'sold', 'disposed_at' => now()->toDateString()]);
            $this->fail('Aset yang sudah dilepas tidak boleh dilepas lagi.');
        } catch (FixedAssetException $e) {
            $this->assertStringContainsString('sudah dilepas', $e->getMessage());
        }
        try {
            FixedAsset::delete($off);
            $this->fail('Aset yang sudah dilepas tidak boleh dihapus.');
        } catch (FixedAssetException) {
        }

        // Tanggal pelepasan sebelum bulan terakhir yang dibukukan → ditolak.
        $late = $this->asset();
        FixedAsset::depreciateAsset($late, FixedAsset::previousPeriod());
        $this->expectException(FixedAssetException::class);
        FixedAsset::dispose($late, ['disposal_type' => 'written_off', 'disposed_at' => Carbon::parse($late->acquisition_date)->toDateString()]);
    }

    // ── Laporan ──────────────────────────────────────────────────────────────

    public function test_laporan_per_lokasi_dan_partial_laba_pop(): void
    {
        $pop = $this->pop();
        $a = $this->asset(['location_type' => 'pop', 'location_id' => $pop, 'cost' => 2400000, 'useful_life_months' => 24]);
        $b = $this->asset(['location_type' => 'other', 'location_note' => 'Gudang uji']);
        $period = FixedAsset::previousPeriod();

        $rep = FixedAsset::byLocation($period, 'pop');
        $row = collect($rep['rows'])->firstWhere('id', $pop);
        $this->assertNotNull($row);
        $this->assertSame(1, $row['count']);
        $this->assertEqualsWithDelta(100000, $row['depreciation'], 0.001);
        $this->assertEqualsWithDelta(2400000 - 300000, $row['book_value'], 0.001);
        $this->assertNull(collect($rep['rows'])->firstWhere('name', $b->locationLabel()));

        $p = FixedAsset::forProfitEntity('pop', $pop, $period);
        $this->assertEqualsWithDelta(100000, $p['total'], 0.001);
        $this->assertCount(1, $p['assets']);
        $this->assertSame(0.0, FixedAsset::forProfitEntity('odc', $pop, $period)['total']);

        $html = view('features.fixed-assets._profit-pop', ['dimension' => 'pop', 'entityId' => $pop, 'period' => $period])->render();
        $this->assertStringContainsString($a->code, $html);
        Setting::set('fixed_assets_enabled', '0');
        $off = view('features.fixed-assets._profit-pop', ['dimension' => 'pop', 'entityId' => $pop, 'period' => $period])->render();
        $this->assertStringNotContainsString($a->code, $off);

        $m = FixedAsset::monthly((int) substr($period, 0, 4), ['category' => 'olt']);
        $this->assertArrayHasKey('olt', $m['rows']);
        $this->assertGreaterThanOrEqual(100000, $m['rows']['olt']['months'][$period]);
    }

    public function test_import_aset_buat_perbarui_dan_tolak(): void
    {
        $pop = $this->pop();
        $popName = FixedAsset::locationOptions()['pop'][$pop];
        $code = $this->code();
        $imp = new FixedAssetImport();
        $imp->collection(collect([
            collect(['kode' => $code, 'nama' => 'OLT Impor', 'kategori' => 'OLT', 'tanggal_perolehan' => '15/01/2026', 'harga_perolehan' => '45.000.000',
                'nilai_residu' => '', 'umur_bulan' => 60, 'metode' => 'garis lurus', 'jenis_lokasi' => 'pop', 'lokasi' => $popName, 'nomor_seri' => 'SN-IMP-1']),
            collect(['kode' => '', 'nama' => 'Kategori Salah', 'kategori' => 'pesawat', 'tanggal_perolehan' => '2026-01-01', 'harga_perolehan' => 1000, 'umur_bulan' => 12]),
            collect(['kode' => '', 'nama' => 'Tanpa Harga', 'kategori' => 'lainnya', 'tanggal_perolehan' => '2026-01-01', 'umur_bulan' => 12]),
        ]));
        $this->assertSame(1, $imp->imported);
        $this->assertSame(2, $imp->skipped);
        $a = Asset::where('code', $code)->firstOrFail();
        $this->assertEqualsWithDelta(45000000, (float) $a->cost, 0.001);
        $this->assertSame('2026-01-15', $a->acquisition_date->toDateString());
        $this->assertSame('pop', $a->location_type);
        $this->assertSame($pop, $a->location_id);

        $upd = new FixedAssetImport();
        $upd->collection(collect([collect(['kode' => strtolower($code), 'nama' => 'OLT Impor Baru', 'catatan' => 'diperbarui'])]));
        $this->assertSame(1, $upd->updated);
        $a->refresh();
        $this->assertSame('OLT Impor Baru', $a->name);
        $this->assertSame('SN-IMP-1', $a->serial_number); // kolom kosong tidak menimpa
        $this->assertEqualsWithDelta(45000000, (float) $a->cost, 0.001);
    }

    // ── Web ──────────────────────────────────────────────────────────────────

    public function test_halaman_admin_dan_izin(): void
    {
        $admin = $this->user();
        $this->actingAs($admin);
        $this->get(route('fixed-assets.index'))->assertOk()->assertSee('Aset Tetap');
        $this->get(route('fixed-assets.create'))->assertOk();

        $code = $this->code();
        $pop = $this->pop();
        $this->post(route('fixed-assets.store'), [
            'code' => $code, 'name' => 'Router Form Uji', 'category' => 'router', 'acquisition_date' => now()->subMonths(2)->toDateString(),
            'cost' => '6000000', 'residual_value' => '0', 'useful_life_months' => '48', 'method' => 'double_declining',
            'location_type' => 'pop', 'location_ids' => ['pop' => $pop, 'zone' => '', 'office' => ''],
        ])->assertRedirect();
        $a = Asset::where('code', $code)->firstOrFail();
        $this->assertSame($pop, $a->location_id);
        $this->get(route('fixed-assets.show', $a->id))->assertOk()->assertSee($code);
        $this->get(route('fixed-assets.edit', $a->id))->assertOk();
        foreach (['register', 'monthly', 'location'] as $tab) {
            $this->get(route('fixed-assets.reports', ['tab' => $tab]))->assertOk();
        }
        $this->get(route('fixed-assets.export'))->assertOk();
        $this->get(route('fixed-assets.reports.depreciation.export', ['year' => now()->year]))->assertOk();
        $this->get(route('fixed-assets.reports.location.export'))->assertOk();
        $this->get(route('fixed-assets.schedule.export', $a->id))->assertOk();

        $this->post(route('fixed-assets.run'), ['period' => FixedAsset::previousPeriod()])->assertSessionHas('success');
        $this->assertGreaterThanOrEqual(2, Depreciation::where('fixed_asset_id', $a->id)->count());
        $this->post(route('fixed-assets.settings.update'), ['fixed_assets_enabled' => '1'])->assertSessionHas('success');
        $this->post(route('fixed-assets.dispose', $a->id), ['disposal_type' => 'sold', 'disposed_at' => now()->toDateString(), 'disposal_price' => '1000000'])
            ->assertSessionHas('success');
        $this->assertTrue($a->refresh()->isDisposed());

        // Lihat saja: halaman boleh, tulis ditolak.
        $viewer = $this->user('Staf Lihat Aset ' . substr(uniqid(), -4), ['fixed-assets.index']);
        $this->actingAs($viewer);
        $this->get(route('fixed-assets.index'))->assertOk();
        $this->get(route('fixed-assets.show', $a->id))->assertOk();
        $blocked = $this->code();
        $this->post(route('fixed-assets.store'), ['code' => $blocked, 'name' => 'X', 'category' => 'olt', 'acquisition_date' => now()->toDateString(),
            'cost' => 1000, 'useful_life_months' => 12])->assertRedirect();
        $this->assertSame(0, Asset::where('code', $blocked)->count());
        $this->post(route('fixed-assets.run'), ['period' => FixedAsset::previousPeriod()])->assertForbidden();

        // Tanpa izin: ditolak.
        $nobody = $this->user('Staf Tanpa Aset ' . substr(uniqid(), -4), ['dashboard']);
        $this->actingAs($nobody);
        $this->get(route('fixed-assets.index'))->assertRedirect(route('dashboard'));
    }
}
