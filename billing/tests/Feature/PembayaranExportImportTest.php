<?php

namespace Tests\Feature;

use App\Exports\Generic\RowsExport;
use App\Imports\CollectorAssignmentImport;
use App\Imports\WalletBalanceImport;
use App\Models\Customer;
use App\Models\Setting;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Support\DataTransfer\Registry;
use App\Support\Features\Approval\ActionRegistry;
use App\Support\Features\Approval\Approval;
use App\Support\Features\BankMutation\BankMutation;
use App\Support\Features\BankMutation\Mutation;
use App\Support\Features\Collector\Collector;
use App\Support\Features\Collector\CollectorAssignment;
use App\Support\Features\Prepaid\Prepaid;
use App\Support\Features\Wallet;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * Ekspor & Impor modul Pembayaran & Penagihan (1.0.62):
 *  - ekspor Excel Mutasi Bank (+log, template CSV), Kolektor (rekap, kunjungan, setoran), Prabayar (pelanggan, riwayat),
 *    Saldo (dompet, bayar otomatis) → 200 xlsx, mengikuti filter halaman, diblokir untuk user bersensor nominal;
 *  - impor penugasan kolektor (upsert idempoten + validasi) & saldo awal/penyesuaian (lewat Wallet, catatan wajib,
 *    pengurangan yang butuh Persetujuan Berjenjang ditolak).
 */
class PembayaranExportImportTest extends IntegrasiTestCase
{
    private const CONN = 'mysql';
    private static bool $tablesReady = false;

    /** Tabel fitur dibuat SEBELUM transaksi tes dimulai (DDL MySQL = implicit commit). */
    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$tablesReady) {
            $files = [
                $app->databasePath('migrations/2026_11_20_260000_create_wallet_tables.php'),
                $app->databasePath('migrations/2026_11_24_110000_add_target_to_customer_notifications.php'),
                $app->databasePath('migrations/2026_11_28_140000_create_prepaid_tables.php'),
                $app->databasePath('migrations/2026_11_29_100000_create_bank_mutation_tables.php'),
                $app->databasePath('migrations/2026_11_29_110000_create_collector_tables.php'),
                $app->databasePath('migrations/2026_12_01_100000_create_approval_requests_table.php'),
            ];
            $original = DB::getDefaultConnection();
            foreach (['mysql', 'mysql_b'] as $conn) {
                DB::setDefaultConnection($conn);
                foreach ($files as $f) {
                    try { if (is_file($f)) (require $f)->up(); } catch (\Throwable) { /* tes terkait di-skip */ }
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
        BankMutation::flushCache();
        if (!Wallet::ready(self::CONN) || !Prepaid::ready(self::CONN) || !Collector::ready(self::CONN) || !BankMutation::ready(self::CONN)) {
            $this->markTestSkipped('Migration Saldo / Prabayar / Kolektor / Mutasi Bank belum dijalankan.');
        }
        Http::preventStrayRequests();
        foreach (['whatsapp_enabled' => '0', 'wallet_enabled' => '1', 'approval_enabled' => '0'] as $k => $v) {
            Setting::set($k, $v);
        }
    }

    // ── Fixture ──────────────────────────────────────────────────────────────

    private function staff(string $roleName = 'Administrator', array $perms = [], bool $hideNominal = false): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $r = Role::on(self::CONN)->firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        foreach ($perms as $p) {
            $r->givePermissionTo(Permission::on(self::CONN)->firstOrCreate(['name' => $p, 'guard_name' => 'web']));
        }
        $id = DB::connection(self::CONN)->table('users')->insertGetId([
            'name' => 'Staf Bayar ' . substr(uniqid(), -6), 'email' => 'bayar_' . uniqid('', true) . '@tes.local', 'password' => bcrypt('x'),
            'is_active' => 1, 'company_id' => 1, 'hide_nominal' => $hideNominal, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on(self::CONN)->findOrFail($id);
        $u->assignRole($r);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        return $u;
    }

    private function customer(array $attrs = []): Customer
    {
        return Customer::on(self::CONN)->findOrFail($this->insertCustomer(self::CONN, $attrs));
    }

    private function zone(string $name): int
    {
        return DB::connection(self::CONN)->table('zones')->insertGetId([
            'name' => $name, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function mutation(string $status, string $desc, float $amount = 150123): Mutation
    {
        return Mutation::create([
            'external_id' => 'tes-' . uniqid('', true), 'source' => 'manual', 'type' => 'CR', 'amount' => $amount,
            'description' => $desc, 'mutation_date' => now(), 'status' => $status,
            'match_type' => $status === 'matched' ? 'manual' : null,
        ]);
    }

    /** Baris sheet ekspor (tanpa heading). */
    private function sheetRows(RowsExport $e): array
    {
        return $e->array();
    }

    private static function hasCell(array $rows, string $needle): bool
    {
        foreach ($rows as $r) {
            foreach ($r as $v) {
                if (is_string($v) && str_contains($v, $needle)) return true;
            }
        }
        return false;
    }

    private function importRows(object $importer, array $rows): object
    {
        $importer->collection(collect($rows)->map(fn ($r) => collect($r)));
        return $importer;
    }

    // ── Ekspor ───────────────────────────────────────────────────────────────

    public function test_semua_ekspor_halaman_mengunduh_xlsx(): void
    {
        $this->mutation('review', 'TRSF UJI EKSPOR');
        $c = $this->customer(['billing_type' => 'prepaid']);
        Wallet::credit($c, 50000, 'topup', 'Saldo tes');
        Wallet::setAutoPay($c, true);
        $this->actingAs($this->staff());

        foreach ([
            route('bank-mutations.export', ['tab' => 'all']),
            route('bank-mutations.export-log'),
            route('collector.export'),
            route('collector.export-visits'),
            route('collector.deposits.export', ['status' => 'all']),
            route('prepaid.export'),
            route('prepaid.export-history', ['from' => now()->startOfMonth()->toDateString(), 'to' => now()->toDateString()]),
            route('saldo.export'),
            route('saldo.export-autopay'),
        ] as $url) {
            $res = $this->get($url);
            $res->assertOk();
            $this->assertStringContainsString('spreadsheetml', (string) $res->headers->get('Content-Type'), $url);
        }

        $tpl = $this->get(route('bank-mutations.template'));
        $tpl->assertOk();
        $this->assertStringContainsString('text/csv', (string) $tpl->headers->get('Content-Type'));
        $this->assertStringContainsString('tanggal;keterangan;nominal;tipe;rekening', $tpl->getContent());
    }

    public function test_ekspor_mengikuti_filter_halaman(): void
    {
        $this->freezeTime();
        Excel::fake();
        $this->mutation('matched', 'TRSF COCOK ' . uniqid());
        $review = $this->mutation('review', 'TRSF TINJAU UNIK');
        $matched = $this->mutation('matched', 'TRSF SUDAH COCOK UNIK');
        $a = $this->customer(['billing_type' => 'prepaid', 'name' => 'Prabayar Satu Unik']);
        $this->customer(['billing_type' => 'prepaid', 'name' => 'Prabayar Dua Lain']);
        $this->customer(['billing_type' => 'postpaid', 'name' => 'Pascabayar Unik']);
        Wallet::credit($a, 75000, 'topup', 'Saldo tes');
        $this->actingAs($this->staff());

        $this->get(route('bank-mutations.export', ['tab' => 'matched']))->assertOk();
        Excel::assertDownloaded('mutasi-bank-' . now()->format('Ymd-His') . '.xlsx', function (RowsExport $e) use ($review, $matched) {
            $rows = $this->sheetRows($e);
            return self::hasCell($rows, $matched->description) && !self::hasCell($rows, $review->description);
        });

        $this->get(route('prepaid.export', ['search' => 'Unik']))->assertOk();
        Excel::assertDownloaded('pelanggan-prabayar-' . now()->format('Ymd-His') . '.xlsx', function (RowsExport $e) {
            $rows = $this->sheetRows($e);
            return self::hasCell($rows, 'Prabayar Satu Unik') && !self::hasCell($rows, 'Prabayar Dua Lain') && !self::hasCell($rows, 'Pascabayar Unik');
        });

        $this->get(route('saldo.export', ['filter' => 'positive', 'search' => $a->customer_id]))->assertOk();
        Excel::assertDownloaded('saldo-pelanggan-' . now()->format('Ymd-His') . '.xlsx', function (RowsExport $e) use ($a) {
            $rows = $this->sheetRows($e);
            return count($rows) === 1 && $rows[0][0] === $a->customer_id && (float) $rows[0][3] === 75000.0;
        });
    }

    public function test_ekspor_diblokir_untuk_user_bersensor_nominal(): void
    {
        $this->actingAs($this->staff('Administrator', [], true));

        foreach ([route('saldo.export'), route('collector.deposits.export'), route('bank-mutations.export'), route('prepaid.export-history')] as $url) {
            $this->get($url)->assertRedirect()->assertSessionHas('error');
        }
    }

    // ── Impor: penugasan kolektor ────────────────────────────────────────────

    public function test_impor_penugasan_kolektor_idempoten_dan_validasi(): void
    {
        $this->actingAs($this->staff());
        $kol = $this->staff('Kolektor Uji Impor', ['collector.tasks']);
        $zoneName = 'Area Impor ' . substr(uniqid(), -5);
        $zoneId = $this->zone($zoneName);
        $c = $this->customer();

        $rows = [
            ['kolektor_email' => $kol->email, 'kolektor_nama' => '', 'area' => $zoneName, 'id_pelanggan' => '', 'nama_pelanggan' => ''],
            ['kolektor_email' => strtoupper($kol->email), 'kolektor_nama' => '', 'area' => '', 'id_pelanggan' => $c->customer_id, 'nama_pelanggan' => 'info'],
            ['kolektor_email' => 'tidak.ada@tes.local', 'kolektor_nama' => '', 'area' => $zoneName, 'id_pelanggan' => '', 'nama_pelanggan' => ''],
            ['kolektor_email' => $kol->email, 'kolektor_nama' => '', 'area' => 'Zona Tidak Ada ' . uniqid(), 'id_pelanggan' => '', 'nama_pelanggan' => ''],
            ['kolektor_email' => $kol->email, 'kolektor_nama' => '', 'area' => '', 'id_pelanggan' => '', 'nama_pelanggan' => ''],
            ['kolektor_email' => '', 'kolektor_nama' => '', 'area' => '', 'id_pelanggan' => '', 'nama_pelanggan' => ''],   // baris kosong
        ];
        $imp = $this->importRows(new CollectorAssignmentImport(), $rows);
        $this->assertSame(2, $imp->imported);
        $this->assertCount(3, $imp->errors);
        $this->assertTrue(CollectorAssignment::where('user_id', $kol->id)->where('zone_id', $zoneId)->whereNull('customer_id')->exists());
        $this->assertTrue(CollectorAssignment::where('user_id', $kol->id)->whereNull('zone_id')->where('customer_id', $c->id)->exists());

        // Impor ulang → tidak menggandakan.
        $again = $this->importRows(new CollectorAssignmentImport(), array_slice($rows, 0, 2));
        $this->assertSame(0, $again->imported);
        $this->assertSame(2, $again->skipped);
        $this->assertSame(2, CollectorAssignment::where('user_id', $kol->id)->count());

        // Terdaftar di Registry + ekspor berkolom sama dengan template.
        $type = Registry::get('penugasan-kolektor');
        $this->assertNotNull($type);
        $this->assertSame(CollectorAssignmentImport::class, $type['import']);
        $export = ($type['export'])();
        $this->assertTrue(self::hasCell($export->array(), $kol->email));
        $this->assertSame(['kolektor_email', 'kolektor_nama', 'area', 'id_pelanggan', 'nama_pelanggan'], $export->headings());
    }

    // ── Impor: saldo awal / penyesuaian ──────────────────────────────────────

    public function test_impor_saldo_target_idempoten_penyesuaian_dan_validasi(): void
    {
        $this->actingAs($this->staff());
        $a = $this->customer();
        $b = $this->customer();
        Wallet::credit($b, 100000, 'topup', 'Saldo tes');
        $kecil = $this->customer();
        Wallet::credit($kecil, 5000, 'topup', 'Saldo tes');

        $rows = [
            ['id_pelanggan' => $a->customer_id, 'saldo_target' => 150000, 'penyesuaian' => '', 'catatan' => 'Saldo awal migrasi', 'referensi' => ''],
            ['id_pelanggan' => $b->customer_id, 'saldo_target' => '', 'penyesuaian' => -30000, 'catatan' => 'Koreksi top up', 'referensi' => ''],
            ['id_pelanggan' => $b->customer_id, 'saldo_target' => '', 'penyesuaian' => 20000, 'catatan' => '', 'referensi' => ''],          // catatan wajib
            ['id_pelanggan' => 'TIDAKADA' . uniqid(), 'saldo_target' => 1000, 'penyesuaian' => '', 'catatan' => 'x', 'referensi' => ''],   // pelanggan tak ada
            ['id_pelanggan' => $a->customer_id, 'saldo_target' => 1000, 'penyesuaian' => 1000, 'catatan' => 'x', 'referensi' => ''],      // dua kolom
            ['id_pelanggan' => $kecil->customer_id, 'saldo_target' => '', 'penyesuaian' => -9000, 'catatan' => 'Lebih dari saldo', 'referensi' => ''], // saldo kurang
        ];
        $imp = $this->importRows(new WalletBalanceImport(), $rows);
        $this->assertSame(2, $imp->imported, implode(' | ', $imp->errors));
        $this->assertCount(4, $imp->errors);
        $this->assertEquals(150000.0, Wallet::balance($a));
        $this->assertEquals(70000.0, Wallet::balance($b));
        $this->assertEquals(5000.0, Wallet::balance($kecil));
        $tx = WalletTransaction::where('customer_id', $a->id)->latest('id')->first();
        $this->assertSame('adjustment', $tx->type);
        $this->assertStringContainsString('Saldo awal migrasi', (string) $tx->note);

        // Impor ulang dua baris valid → tidak ada perubahan (target sudah sesuai, penyesuaian sudah tercatat).
        $again = $this->importRows(new WalletBalanceImport(), array_slice($rows, 0, 2));
        $this->assertSame(0, $again->imported);
        $this->assertEquals(150000.0, Wallet::balance($a));
        $this->assertEquals(70000.0, Wallet::balance($b));

        // Referensi berbeda → penyesuaian baru yang sama nilainya tetap diproses.
        $ref = $this->importRows(new WalletBalanceImport(), [
            ['id_pelanggan' => $b->customer_id, 'saldo_target' => '', 'penyesuaian' => -30000, 'catatan' => 'Koreksi top up', 'referensi' => 'KOREKSI-2'],
        ]);
        $this->assertSame(1, $ref->imported);
        $this->assertEquals(40000.0, Wallet::balance($b));

        // Ekspor registry: kolom sama dengan template, saldo_target = saldo sekarang.
        $export = (Registry::get('saldo-pelanggan')['export'])();
        $this->assertSame(['id_pelanggan', 'nama_pelanggan', 'saldo_target', 'penyesuaian', 'catatan', 'referensi'], $export->headings());
        $this->assertTrue(collect($export->array())->contains(fn ($r) => $r[0] === $a->customer_id && (float) $r[2] === 150000.0));
    }

    public function test_impor_pengurangan_saldo_yang_butuh_persetujuan_ditolak(): void
    {
        Approval::flushCache();
        if (!Approval::ready(self::CONN)) $this->markTestSkipped('Migration approval_requests belum dijalankan.');
        Setting::set('approval_enabled', '1');
        Setting::set('approval_wa_numbers', '');
        foreach (['approval_action_wallet_debit', 'approval_threshold_wallet_debit'] as $sk) {
            Setting::query()->where('key', $sk)->delete();
            Cache::forget('setting.' . $sk);
        }
        $c = $this->customer();
        Wallet::credit($c, 100000, 'topup', 'Saldo tes');
        $this->actingAs($this->staff('Staf Uji Impor Saldo'));
        $this->assertTrue(ActionRegistry::needs('wallet_debit', 30000.0));

        $imp = $this->importRows(new WalletBalanceImport(), [
            ['id_pelanggan' => $c->customer_id, 'saldo_target' => '', 'penyesuaian' => -30000, 'catatan' => 'Koreksi', 'referensi' => ''],
            ['id_pelanggan' => $c->customer_id, 'saldo_target' => '', 'penyesuaian' => 10000, 'catatan' => 'Bonus', 'referensi' => ''],
            ['id_pelanggan' => $c->customer_id, 'saldo_target' => 50000, 'penyesuaian' => '', 'catatan' => 'Turunkan saldo', 'referensi' => ''],
        ]);
        $this->assertSame(1, $imp->imported);
        $this->assertCount(2, $imp->errors);
        $this->assertStringContainsString('Persetujuan Berjenjang', $imp->errors[0]);
        $this->assertEquals(110000.0, Wallet::balance($c));
        $this->assertSame(0, DB::connection(self::CONN)->table('approval_requests')->where('action_key', 'wallet_debit')->where('status', 'pending')->count());
    }
}
