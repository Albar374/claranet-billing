<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\User;
use App\Support\Features\BankMutation\BankMutation;
use App\Support\Features\BankMutation\Mutation;
use App\Support\Features\BankMutation\MutationParser;
use App\Support\Features\BankMutation\TransferCode;
use App\Support\Features\CustomerNotifier;
use App\Support\Features\Wallet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * Mutasi Bank Otomatis: kode unik stabil (invoice tidak berubah), webhook HMAC (fail-closed), cocok otomatis
 * 1 kandidat → InvoiceService::pay (transfer/mutasi), idempoten per mutation_id, debit tidak diproses,
 * kandidat ganda / tanpa kandidat / di luar jendela → antrian tinjau, cocok manual, kelebihan → saldo,
 * lintas perusahaan (invoice di B), API C3 + flag app-config, saklar mati, parser CSV.
 */
class BankMutationTest extends IntegrasiTestCase
{
    private const CONN = 'mysql';
    private const SECRET = 'rahasia-webhook-uji-123';
    private static bool $tablesReady = false;

    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$tablesReady) {
            $files = [
                $app->databasePath('migrations/2026_11_20_260000_create_wallet_tables.php'),
                $app->databasePath('migrations/2026_11_24_110000_add_target_to_customer_notifications.php'),
                $app->databasePath('migrations/2026_11_29_100000_create_bank_mutation_tables.php'),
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
        CustomerNotifier::flushCache();
        if (!BankMutation::ready(self::CONN)) $this->markTestSkipped('Migration Mutasi Bank belum dijalankan.');
        $this->withoutVite();
        Http::preventStrayRequests();
        Setting::set('whatsapp_enabled', '0');
        Setting::set('customer_notif_enabled', '1');
        Setting::set('wallet_enabled', '1');
        Setting::set('bank_mutation_enabled', '1');
        Setting::set('bank_mutation_auto_match', '1');
        Setting::set('bank_mutation_window_days', '7');
        Setting::set('bank_mutation_code_max', '999');
        Setting::set('bank_mutation_extra_handling', 'ignore');
        Setting::set('bank_mutation_accounts', json_encode([['bank' => 'BCA', 'number' => '1234567890', 'name' => 'PT Uji']]));
        Setting::setSecret(BankMutation::SECRET_KEY, self::SECRET);
    }

    // ── Fixture ──────────────────────────────────────────────────────────────

    private function customer(string $conn = self::CONN, array $attrs = []): Customer
    {
        return Customer::on($conn)->findOrFail($this->insertCustomer($conn, $attrs));
    }

    private function invoice(Customer $c, float $total = 150000, array $attrs = []): Invoice
    {
        $conn = $c->getConnectionName();
        $id = $this->insertInvoice($conn, $c->id, array_merge([
            'invoice_number' => 'INV-BM-' . random_int(10000000, 99999999),
            'total_amount'   => $total,
            // unik per (customer_id, period_start)
            'period_start'   => now()->startOfMonth()->subMonths(random_int(0, 200))->toDateString(),
        ], $attrs));
        return Invoice::on($conn)->findOrFail($id);
    }

    private function webhook(array $payload, ?string $secret = self::SECRET)
    {
        $body = json_encode($payload);
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
        if ($secret !== null) $server['HTTP_SIGNATURE'] = hash_hmac('sha256', $body, $secret);
        return $this->call('POST', '/webhook/mutasi-bank', [], [], [], $server, $body);
    }

    private function credit(float $amount, string $id, array $extra = []): array
    {
        return array_merge([
            'mutation_id' => $id, 'date' => now()->format('Y-m-d H:i:s'), 'description' => 'TRSF E-BANKING CR UJI',
            'amount' => $amount, 'type' => 'CR', 'account_number' => '1234567890',
        ], $extra);
    }

    private function admin(): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $r = Role::on('mysql')->firstOrCreate(['name' => 'Administrator', 'guard_name' => 'web']);
        $id = DB::connection('mysql')->table('users')->insertGetId([
            'name' => 'Admin Mutasi', 'email' => 'bm_' . uniqid() . '@tes.local',
            'password' => bcrypt('x'), 'company_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on('mysql')->findOrFail($id);
        $u->assignRole($r);
        return $u;
    }

    private function api(Customer $c): array
    {
        $this->app['auth']->forgetGuards();
        return ['Authorization' => 'Bearer ' . $c->createToken('mobile-a')->plainTextToken, 'Accept' => 'application/json'];
    }

    // ── Kode unik ────────────────────────────────────────────────────────────

    public function test_kode_unik_stabil_unik_dan_invoice_tidak_berubah(): void
    {
        $inv1 = $this->invoice($this->customer());
        $inv2 = $this->invoice($this->customer());

        $a = BankMutation::codeFor($inv1);
        $this->assertNotNull($a);
        $this->assertGreaterThanOrEqual(1, $a->code);
        $this->assertLessThanOrEqual(999, $a->code);
        $this->assertEqualsWithDelta(150000 + $a->code, (float) $a->transfer_amount, 0.001);

        // Stabil: dipanggil lagi → kode sama, tidak ada baris baru.
        $this->assertSame($a->code, BankMutation::codeFor($inv1->fresh())->code);
        $this->assertSame(1, TransferCode::on(self::CONN)->where('invoice_id', $inv1->id)->count());

        // Nominal sama → kode berbeda.
        $b = BankMutation::codeFor($inv2);
        $this->assertNotSame($a->code, $b->code);

        // Total invoice tidak diubah oleh kode unik.
        $this->assertEqualsWithDelta(150000, (float) $inv1->fresh()->total_amount, 0.001);

        // Sisa tagihan berubah → kode dihitung ulang terhadap sisa baru.
        DB::connection(self::CONN)->table('invoices')->where('id', $inv1->id)->update(['paid_amount' => 50000, 'status' => 'partial']);
        $c = BankMutation::codeFor($inv1->fresh());
        $this->assertEqualsWithDelta(100000 + $c->code, (float) $c->transfer_amount, 0.001);

        // Invoice lunas → tidak ada kode.
        DB::connection(self::CONN)->table('invoices')->where('id', $inv2->id)->update(['status' => 'paid', 'paid_amount' => 150000]);
        $this->assertNull(BankMutation::codeFor($inv2->fresh()));
    }

    // ── Webhook ──────────────────────────────────────────────────────────────

    public function test_webhook_tanpa_signature_valid_ditolak(): void
    {
        $this->webhook([$this->credit(150001, 'm-sig-1')], null)->assertStatus(401);
        $this->webhook([$this->credit(150001, 'm-sig-2')], 'salah')->assertStatus(401);
        Setting::setSecret(BankMutation::SECRET_KEY, '');
        $this->webhook([$this->credit(150001, 'm-sig-3')], '')->assertStatus(401);
        $this->assertSame(0, Mutation::whereIn('external_id', ['m-sig-1', 'm-sig-2', 'm-sig-3'])->count());
    }

    public function test_webhook_cocok_otomatis_membayar_idempoten_dan_debit_dilewati(): void
    {
        $c = $this->customer();
        $inv = $this->invoice($c);
        $code = BankMutation::codeFor($inv);
        $amount = (float) $code->transfer_amount;
        $mid = 'moota-' . uniqid();

        $payload = [$this->credit($amount, $mid), $this->credit($amount, 'debit-' . uniqid(), ['type' => 'DB'])];
        $this->webhook($payload)->assertOk()->assertJson(['success' => true, 'credit' => 1, 'matched' => 1, 'debit_skipped' => 1]);

        $inv->refresh();
        $this->assertSame('paid', $inv->status);
        $this->assertEqualsWithDelta(150000, (float) $inv->paid_amount, 0.001);
        $this->assertEqualsWithDelta(150000, (float) $inv->total_amount, 0.001);

        $m = Mutation::where('external_id', $mid)->firstOrFail();
        $this->assertSame('matched', $m->status);
        $this->assertSame('auto', $m->match_type);
        $this->assertEqualsWithDelta($code->code, (float) $m->extra_amount, 0.001);
        $this->assertSame('ignore', $m->extra_handling);

        $p = Payment::on(self::CONN)->where('invoice_id', $inv->id)->sole();
        $this->assertSame('transfer', $p->method);
        $this->assertSame('mutasi', $p->gateway);
        $this->assertSame(BankMutation::TXN_PREFIX . $m->id, $p->gateway_transaction_id);
        $this->assertEqualsWithDelta(150000, (float) $p->amount, 0.001);
        $this->assertStringContainsString('kode unik ' . $code->code, $p->notes);

        // Debit tidak disimpan.
        $this->assertSame(0, Mutation::where('type', 'DB')->count());

        // Kirim ulang → duplikat, tidak ada pembayaran kedua.
        $this->webhook([$this->credit($amount, $mid)])->assertOk()->assertJson(['duplicate' => 1, 'credit' => 0]);
        $this->assertSame(1, Payment::on(self::CONN)->where('invoice_id', $inv->id)->count());

        if (Schema::connection(self::CONN)->hasTable('customer_notifications')) {
            $this->assertSame(1, DB::connection(self::CONN)->table('customer_notifications')
                ->where('customer_id', $c->id)->where('type', 'payment_matched')->count());
        }
    }

    public function test_kandidat_ganda_masuk_tinjau_lalu_cocok_manual(): void
    {
        $inv1 = $this->invoice($this->customer());
        $inv2 = $this->invoice($this->customer());
        $code = BankMutation::codeFor($inv1);
        $other = BankMutation::codeFor($inv2);
        // Paksa bentrok (mis. balapan alokasi) → dua kandidat.
        $other->update(['code' => $code->code, 'transfer_amount' => $code->transfer_amount]);

        $sum = BankMutation::ingest([$this->credit((float) $code->transfer_amount, 'dup-' . uniqid())]);
        $this->assertSame(1, $sum['review']);
        $m = Mutation::findOrFail($sum['ids'][0]);
        $this->assertSame('review', $m->status);
        $this->assertCount(2, $m->candidates);
        $this->assertSame('unpaid', $inv1->fresh()->status);

        // Cocok manual lewat halaman admin.
        $this->actingAs($this->admin());
        $this->get(route('bank-mutations.index'))->assertOk()->assertSee('Perlu Ditinjau');
        $this->get(route('bank-mutations.show', $m->id))->assertOk()->assertSee($inv2->invoice_number);
        $this->post(route('bank-mutations.match.update', $m->id), ['conn' => self::CONN, 'invoice_id' => $inv2->id])
            ->assertRedirect(route('bank-mutations.show', $m->id));

        $this->assertSame('paid', $inv2->fresh()->status);
        $m->refresh();
        $this->assertSame('matched', $m->status);
        $this->assertSame('manual', $m->match_type);
        $this->assertSame($inv2->id, (int) $m->invoice_id);

        // Tidak bisa dicocokkan dua kali.
        $this->post(route('bank-mutations.match.update', $m->id), ['conn' => self::CONN, 'invoice_id' => $inv1->id])
            ->assertSessionHas('error');
        $this->assertSame('unpaid', $inv1->fresh()->status);
    }

    public function test_tanpa_kandidat_dan_di_luar_jendela_tidak_dibayar(): void
    {
        $inv = $this->invoice($this->customer());
        $code = BankMutation::codeFor($inv);

        $sum = BankMutation::ingest([$this->credit(987654, 'none-' . uniqid())]);
        $this->assertSame(1, $sum['unmatched']);

        // Mutasi bertanggal 10 hari setelah kode terbit (jendela 7 hari) → tidak cocok.
        $late = BankMutation::ingest([$this->credit((float) $code->transfer_amount, 'late-' . uniqid(), [
            'date' => now()->addDays(10)->format('Y-m-d H:i:s'),
        ])]);
        $this->assertSame(1, $late['unmatched']);
        // Mutasi bertanggal sebelum kode terbit → tidak cocok.
        $early = BankMutation::ingest([$this->credit((float) $code->transfer_amount, 'early-' . uniqid(), [
            'date' => now()->subDays(3)->format('Y-m-d H:i:s'),
        ])]);
        $this->assertSame(1, $early['unmatched']);
        $this->assertSame('unpaid', $inv->fresh()->status);

        // Rekening tidak terdaftar → tinjau walau nominal cocok.
        $foreign = BankMutation::ingest([$this->credit((float) $code->transfer_amount, 'acc-' . uniqid(), ['account_number' => '999000111'])]);
        $this->assertSame(1, $foreign['review']);
        $this->assertSame('unpaid', $inv->fresh()->status);
    }

    public function test_kelebihan_kode_unik_dikreditkan_ke_saldo_bila_diatur(): void
    {
        if (!Wallet::ready(self::CONN)) $this->markTestSkipped('Tabel saldo belum ada.');
        Setting::set('bank_mutation_extra_handling', 'saldo');
        $c = $this->customer();
        $inv = $this->invoice($c);
        $code = BankMutation::codeFor($inv);

        BankMutation::ingest([$this->credit((float) $code->transfer_amount, 'saldo-' . uniqid())]);

        $this->assertSame('paid', $inv->fresh()->status);
        $this->assertEqualsWithDelta($code->code, Wallet::balance($c), 0.001);
    }

    public function test_invoice_perusahaan_b_dicocokkan_lintas_koneksi(): void
    {
        if (!BankMutation::hasTable('mysql_b', 'invoice_transfer_codes')) $this->markTestSkipped('Tabel B belum ada.');
        if (\App\Services\CompanyContext::singleCompany()) $this->markTestSkipped('Mode satu perusahaan.');
        $c = $this->customer('mysql_b');
        $inv = $this->invoice($c, 175000);
        $code = BankMutation::codeFor($inv);

        $this->webhook([$this->credit((float) $code->transfer_amount, 'b-' . uniqid())])->assertOk()->assertJson(['matched' => 1]);

        $this->assertSame('paid', Invoice::on('mysql_b')->find($inv->id)->status);
        $this->assertSame(1, Payment::on('mysql_b')->where('invoice_id', $inv->id)->where('gateway', 'mutasi')->count());
        $this->assertSame(0, Payment::on('mysql')->where('gateway_transaction_id', 'like', BankMutation::TXN_PREFIX . '%')
            ->where('invoice_id', $inv->id)->where('customer_id', $c->id)->count());
        $this->assertSame('mysql', DB::getDefaultConnection());
    }

    // ── API C3 & saklar ──────────────────────────────────────────────────────

    public function test_api_transfer_dan_flag_app_config(): void
    {
        $c = $this->customer();
        $inv = $this->invoice($c);

        $res = $this->getJson("/api/pelanggan/invoices/{$inv->id}/transfer", $this->api($c))->assertOk();
        $res->assertJsonStructure(['success', 'enabled', 'invoice_id', 'amount', 'unique_code', 'accounts' => [['bank', 'number', 'name']], 'expires_at', 'note']);
        $res->assertJson(['success' => true, 'enabled' => true, 'invoice_id' => $inv->id]);
        $this->assertSame(150000 + $res->json('unique_code'), $res->json('amount'));

        $this->getJson('/api/pelanggan/app-config', $this->api($c))->assertOk()->assertJsonPath('features.bank_transfer', true);

        // Invoice pelanggan lain → 404.
        $other = $this->invoice($this->customer());
        $this->getJson("/api/pelanggan/invoices/{$other->id}/transfer", $this->api($c))->assertNotFound();
    }

    public function test_fitur_mati_tidak_mengubah_apa_pun(): void
    {
        Setting::set('bank_mutation_enabled', '0');
        $c = $this->customer();
        $inv = $this->invoice($c);

        $this->webhook([$this->credit(150001, 'off-' . uniqid())])->assertStatus(403);
        $this->getJson("/api/pelanggan/invoices/{$inv->id}/transfer", $this->api($c))
            ->assertOk()->assertExactJson(['success' => true, 'enabled' => false]);
        $this->getJson('/api/pelanggan/app-config', $this->api($c))->assertOk()->assertJsonPath('features.bank_transfer', false);
        $this->assertNull(BankMutation::transferInfo($inv));
        $this->assertSame(0, TransferCode::on(self::CONN)->where('invoice_id', $inv->id)->count());
    }

    // ── Parser ───────────────────────────────────────────────────────────────

    public function test_parser_nominal_dan_csv(): void
    {
        $this->assertSame(1500123.0, MutationParser::parseAmount('Rp 1.500.123,00'));
        $this->assertSame(1500123.0, MutationParser::parseAmount('1,500,123.00'));
        $this->assertSame(150123.0, MutationParser::parseAmount('150.123'));
        $this->assertSame(-25000.0, MutationParser::parseAmount('-25.000'));
        $this->assertNull(MutationParser::parseAmount('abc'));

        $rows = MutationParser::parseText("Tanggal;Keterangan;Kredit;Debet\n28/11/2026;TRSF BUDI;150.123;\n28/11/2026;BIAYA ADM;;6.500\n");
        $this->assertCount(2, $rows);
        $n1 = MutationParser::normalize($rows[0], 'CR');
        $n2 = MutationParser::normalize($rows[1], 'CR');
        $this->assertSame('CR', $n1['type']);
        $this->assertSame(150123.0, $n1['amount']);
        $this->assertSame('2026-11-28', $n1['date']->toDateString());
        $this->assertSame('DB', $n2['type']);

        // Tanpa header: tanggal, keterangan, nominal, tipe.
        $plain = MutationParser::parseText("2026-11-28 10:00:00\tTRSF ANI\t200.456\tCR");
        $this->assertSame(200456.0, MutationParser::normalize($plain[0], 'CR')['amount']);
        // Hash isi stabil → impor ulang terdeteksi duplikat.
        $this->assertSame(MutationParser::normalize($plain[0], 'CR')['external_id'], MutationParser::normalize($plain[0], 'CR')['external_id']);
    }
}
