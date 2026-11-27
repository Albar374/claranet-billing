<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Setting;
use App\Models\TerminationCredit as CreditModel;
use App\Models\User;
use App\Support\Features\Churn\TerminationCredit;
use App\Support\Features\Wallet;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * KREDIT BERHENTI LANGGANAN: pelanggan dinonaktifkan di tengah periode → record kredit 'pending'
 * (prorata sisa hari dari invoice LUNAS), sisa hari minimum, keputusan admin (saldo / tunai / tolak),
 * fitur nonaktif → tidak ada apa pun. Waktu dibekukan Jumat 20 Nov 2026 10:00.
 */
class TerminationCreditTest extends IntegrasiTestCase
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
        if (!TerminationCredit::ready(self::CONN)) {
            $this->markTestSkipped('Tabel termination_credits belum tersedia.');
        }
        $this->withoutVite();
        Http::fake(['*' => Http::response([], 200)]);
        $this->travelTo(Carbon::parse('2026-11-20 10:00:00'));
        Setting::set('termination_credit_enabled', '1', 'x', 'text', 'churn');
        Setting::set('termination_credit_min_days', '3', 'x', 'text', 'churn');
        Setting::set('wallet_enabled', '1');
    }

    private function admin(): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $r = Role::on('mysql')->firstOrCreate(['name' => 'Administrator', 'guard_name' => 'web']);
        $id = DB::connection('mysql')->table('users')->insertGetId([
            'name' => 'Admin Kredit', 'email' => 'tcredit_' . uniqid() . '@tes.local',
            'password' => bcrypt('x'), 'company_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on('mysql')->findOrFail($id);
        $u->assignRole($r);
        return $u;
    }

    /** Pelanggan aktif dengan invoice November (lunas 300.000), Desember (lunas 310.000, dibayar di muka) & Oktober (lunas, sudah lewat). */
    private function customerWithInvoices(): array
    {
        $c = $this->insertCustomer(self::CONN, ['name' => 'Kredit Berhenti Uji']);
        $nov = $this->insertInvoice(self::CONN, $c, [
            'period_start' => '2026-11-01', 'period_end' => '2026-11-30', 'invoice_date' => '2026-11-01', 'due_date' => '2026-11-10',
            'total_amount' => 300000, 'paid_amount' => 300000, 'status' => 'paid', 'paid_at' => '2026-11-05 10:00:00',
        ]);
        $dec = $this->insertInvoice(self::CONN, $c, [
            'period_start' => '2026-12-01', 'period_end' => '2026-12-31', 'invoice_date' => '2026-11-15', 'due_date' => '2026-12-10',
            'total_amount' => 310000, 'paid_amount' => 310000, 'status' => 'paid', 'paid_at' => '2026-11-16 10:00:00',
        ]);
        $this->insertInvoice(self::CONN, $c, [
            'period_start' => '2026-10-01', 'period_end' => '2026-10-31', 'invoice_date' => '2026-10-01', 'due_date' => '2026-10-10',
            'total_amount' => 300000, 'paid_amount' => 300000, 'status' => 'paid', 'paid_at' => '2026-10-05 10:00:00',
        ]);
        return [$c, $nov, $dec];
    }

    private function stop(int $customerId): void
    {
        Customer::on(self::CONN)->findOrFail($customerId)->update(['status' => 'inactive']);
    }

    public function test_kredit_dihitung_benar_saat_pelanggan_berhenti(): void
    {
        [$c, $nov, $dec] = $this->customerWithInvoices();
        $unpaid = $this->insertInvoice(self::CONN, $c, [
            'period_start' => '2027-01-01', 'period_end' => '2027-01-31', 'total_amount' => 300000, 'paid_amount' => 0, 'status' => 'unpaid',
        ]);

        $this->stop($c);

        $rows = CreditModel::on(self::CONN)->where('customer_id', $c)->orderBy('id')->get();
        $this->assertCount(2, $rows);

        $n = $rows->firstWhere('invoice_id', $nov);
        $this->assertSame('pending', $n->status);
        $this->assertSame(30, $n->total_days);
        $this->assertSame(10, $n->days_unused);      // 21–30 Nov
        $this->assertEquals(100000, (float) $n->amount); // 300.000 × 10/30
        $this->assertSame('2026-11-20', $n->stop_date->toDateString());

        $d = $rows->firstWhere('invoice_id', $dec);
        $this->assertSame(31, $d->days_unused);      // periode belum mulai = penuh
        $this->assertEquals(310000, (float) $d->amount);

        $this->assertNull($rows->firstWhere('invoice_id', $unpaid));

        // Idempotent: dipanggil lagi tidak membuat ganda.
        $this->assertSame([], TerminationCredit::createForTermination(Customer::on(self::CONN)->findOrFail($c)));
        $this->assertSame(2, CreditModel::on(self::CONN)->where('customer_id', $c)->count());
    }

    public function test_quote_mengurangi_biaya_admin(): void
    {
        $inv = new \App\Models\Invoice([
            'period_start' => '2026-11-01', 'period_end' => '2026-11-30',
            'total_amount' => 305000, 'paid_amount' => 305000, 'admin_fee' => 5000,
        ]);
        $q = TerminationCredit::quote($inv, Carbon::parse('2026-11-15'));
        $this->assertSame(15, $q['days_unused']);
        $this->assertEquals(300000, $q['base_amount']);
        $this->assertEquals(150000, $q['amount']);
        $this->assertNull(TerminationCredit::quote($inv, Carbon::parse('2026-11-30')));
    }

    public function test_sisa_hari_minimum_dihormati(): void
    {
        $this->travelTo(Carbon::parse('2026-11-28 10:00:00'));
        $c = $this->insertCustomer(self::CONN, ['name' => 'Kredit Minimum Uji']);
        $inv = $this->insertInvoice(self::CONN, $c, [
            'period_start' => '2026-11-01', 'period_end' => '2026-11-30', 'total_amount' => 300000, 'paid_amount' => 300000,
            'status' => 'paid', 'paid_at' => '2026-11-05 10:00:00',
        ]);

        $this->stop($c); // sisa 2 hari < 3
        $this->assertSame(0, CreditModel::on(self::CONN)->where('customer_id', $c)->count());

        Setting::set('termination_credit_min_days', '2', 'x', 'text', 'churn');
        $made = TerminationCredit::createForTermination(Customer::on(self::CONN)->findOrFail($c));
        $this->assertCount(1, $made);
        $this->assertSame($inv, (int) $made[0]->invoice_id);
        $this->assertSame(2, $made[0]->days_unused);
        $this->assertEquals(20000, (float) $made[0]->amount);
    }

    public function test_setujui_masuk_saldo_tunai_dan_tolak(): void
    {
        if (!Wallet::ready(self::CONN)) $this->markTestSkipped('Tabel saldo belum tersedia.');
        [$c, $nov, $dec] = $this->customerWithInvoices();
        $this->stop($c);
        $customer = Customer::on(self::CONN)->findOrFail($c);
        $before = Wallet::balance($customer);

        $n = CreditModel::on(self::CONN)->where('invoice_id', $nov)->firstOrFail();
        TerminationCredit::decide($n, 'credited', null, 'Masuk saldo');
        $n->refresh();
        $this->assertSame('credited', $n->status);
        $this->assertNotNull($n->wallet_transaction_id);
        $this->assertNotNull($n->decided_at);
        $this->assertEquals($before + 100000, Wallet::balance($customer));
        $tx = DB::connection(self::CONN)->table('wallet_transactions')->find($n->wallet_transaction_id);
        $this->assertSame('refund', $tx->type);
        $this->assertEquals(100000, (float) $tx->amount);

        // Tidak bisa diputuskan dua kali.
        try {
            TerminationCredit::decide($n, 'credited', null);
            $this->fail('Seharusnya ditolak.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('sudah diputuskan', $e->getMessage());
        }
        $this->assertEquals($before + 100000, Wallet::balance($customer));

        // Lewat halaman admin: dikembalikan tunai → saldo tidak berubah.
        $admin = $this->admin();
        $this->get(route('termination-credits.index'))->assertRedirect();
        $this->actingAs($admin);
        $this->get(route('termination-credits.index'))->assertOk()->assertSee('Kredit Berhenti Uji');
        $d = CreditModel::on(self::CONN)->where('invoice_id', $dec)->firstOrFail();
        $this->from(route('termination-credits.index'))
            ->put(route('termination-credits.update', $d->id), ['decision' => 'refunded_cash', 'note' => 'Transfer manual'])
            ->assertRedirect(route('termination-credits.index'))->assertSessionHas('success');
        $d->refresh();
        $this->assertSame('refunded_cash', $d->status);
        $this->assertSame((int) $admin->id, (int) $d->decided_by);
        $this->assertNull($d->wallet_transaction_id);
        $this->assertEquals($before + 100000, Wallet::balance($customer));

        // Saldo nonaktif → "masuk saldo" ditolak.
        Setting::set('wallet_enabled', '0');
        $c2 = $this->insertCustomer(self::CONN, ['name' => 'Kredit Tolak Uji']);
        $this->insertInvoice(self::CONN, $c2, [
            'period_start' => '2026-11-01', 'period_end' => '2026-11-30', 'total_amount' => 300000, 'paid_amount' => 300000,
            'status' => 'paid', 'paid_at' => '2026-11-05 10:00:00',
        ]);
        $this->stop($c2);
        $r = CreditModel::on(self::CONN)->where('customer_id', $c2)->firstOrFail();
        $this->from(route('termination-credits.index'))
            ->put(route('termination-credits.update', $r->id), ['decision' => 'credited'])->assertSessionHas('error');
        $this->assertSame('pending', $r->fresh()->status);
        TerminationCredit::decide($r, 'rejected', (int) $admin->id, 'Kebijakan');
        $this->assertSame('rejected', $r->fresh()->status);
    }

    public function test_fitur_nonaktif_tidak_membuat_apa_pun(): void
    {
        Setting::set('termination_credit_enabled', '0', 'x', 'text', 'churn');
        [$c] = $this->customerWithInvoices();
        $this->stop($c);
        $this->assertSame(0, CreditModel::on(self::CONN)->where('customer_id', $c)->count());
        $this->assertSame([], TerminationCredit::createForTermination(Customer::on(self::CONN)->findOrFail($c)));
    }
}
