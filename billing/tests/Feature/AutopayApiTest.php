<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerWallet;
use App\Models\Invoice;
use App\Models\Setting;
use App\Support\Features\CustomerNotifier;
use App\Support\Features\Wallet;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * API aplikasi pelanggan "Bayar Otomatis": GET/POST /api/pelanggan/saldo/auto-bayar.
 * Fokus: wajib token, toggle, kekurangan saldo (shortfall), perkiraan tagihan dari harga paket,
 * fitur saldo mati, isolasi antar pelanggan, riwayat bayar dari saldo.
 */
class AutopayApiTest extends IntegrasiTestCase
{
    private const URL = '/api/pelanggan/saldo/auto-bayar';
    private static bool $tablesReady = false;

    /** Tabel fitur dibuat SEBELUM transaksi tes dimulai (DDL MySQL = implicit commit). */
    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$tablesReady) {
            $files = [
                $app->databasePath('migrations/2026_11_20_260000_create_wallet_tables.php'),
                $app->databasePath('migrations/2026_11_24_110000_add_target_to_customer_notifications.php'),
                $app->databasePath('migrations/2026_11_25_110000_create_wallet_autopay_reminders_table.php'),
            ];
            $original = DB::getDefaultConnection();
            foreach (['mysql', 'mysql_b'] as $conn) {
                DB::setDefaultConnection($conn);
                foreach ($files as $f) {
                    try { (require $f)->up(); } catch (\Throwable) { /* tes terkait di-skip */ }
                }
                DB::setDefaultConnection($original);
            }
            self::$tablesReady = true;
        }
        CustomerNotifier::flushCache();
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (!Wallet::ready('mysql')) $this->markTestSkipped('Tabel saldo belum ada.');
        Setting::set('wallet_enabled', '1');
        Setting::set('wallet_notify_wa', '0');
        Setting::set('wallet_autopay_default', '0');
        Setting::set('default_use_admin_fee', '1');
        Setting::set('admin_fee', '5000');
        Setting::set('invoice_due_days', '5');
    }

    private function customer(array $attrs = []): Customer
    {
        return Customer::on('mysql')->findOrFail($this->insertCustomer('mysql', $attrs));
    }

    private function api(Customer $c): array
    {
        $this->app['auth']->forgetGuards();
        return ['Authorization' => 'Bearer ' . $c->createToken('mobile-a')->plainTextToken, 'Accept' => 'application/json'];
    }

    private function package(float $price): int
    {
        return DB::connection('mysql')->table('packages')->insertGetId([
            'name' => 'Paket Autopay ' . uniqid(), 'price' => $price, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_wajib_token(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
        $this->postJson(self::URL, ['enabled' => true])->assertUnauthorized();
    }

    public function test_toggle_auto_bayar(): void
    {
        $c = $this->customer();

        $this->getJson(self::URL, $this->api($c))->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('enabled', true)
            ->assertJsonPath('auto_pay', false)
            ->assertJsonStructure(['success', 'enabled', 'auto_pay', 'balance', 'next_invoice', 'shortfall', 'pay_day_info', 'history']);

        $this->postJson(self::URL, ['enabled' => true], $this->api($c))->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('auto_pay', true)
            ->assertJsonPath('summary.auto_pay', true)
            ->assertJsonStructure(['summary' => ['balance', 'next_invoice', 'shortfall', 'pay_day_info', 'history']]);
        $this->assertTrue((bool) CustomerWallet::on('mysql')->where('customer_id', $c->id)->value('auto_pay'));
        $this->getJson(self::URL, $this->api($c))->assertOk()->assertJsonPath('auto_pay', true);

        $this->postJson(self::URL, ['enabled' => false], $this->api($c))->assertOk()->assertJsonPath('auto_pay', false);
        $this->assertFalse((bool) CustomerWallet::on('mysql')->where('customer_id', $c->id)->value('auto_pay'));

        $this->postJson(self::URL, [], $this->api($c))->assertStatus(422);
    }

    public function test_shortfall_dari_tagihan_belum_lunas_tertua(): void
    {
        $c = $this->customer();
        Wallet::credit($c, 50000, 'topup', 'uji');
        $old = $this->insertInvoice('mysql', $c->id, [
            'invoice_number' => 'INV-AP-OLD-' . uniqid(), 'total_amount' => 150000, 'paid_amount' => 20000, 'status' => 'partial',
            'period_start' => '2026-08-01', 'period_end' => '2026-08-31', 'invoice_date' => '2026-08-01', 'due_date' => '2026-08-05',
        ]);
        $this->insertInvoice('mysql', $c->id, [
            'total_amount' => 999000, 'status' => 'unpaid',
            'period_start' => '2026-09-01', 'period_end' => '2026-09-30', 'invoice_date' => '2026-09-01', 'due_date' => '2026-09-05',
        ]);

        $this->getJson(self::URL, $this->api($c))->assertOk()
            ->assertJsonPath('balance', 50000)
            ->assertJsonPath('next_invoice.id', $old)
            ->assertJsonPath('next_invoice.amount', 130000)
            ->assertJsonPath('next_invoice.due_date', '2026-08-05')
            ->assertJsonPath('next_invoice.estimated', false)
            ->assertJsonPath('shortfall', 80000);

        Wallet::credit($c, 100000, 'topup', 'uji 2');
        $this->getJson(self::URL, $this->api($c))->assertOk()
            ->assertJsonPath('balance', 150000)
            ->assertJsonPath('shortfall', 0);
    }

    public function test_perkiraan_tagihan_dari_harga_paket(): void
    {
        $c = $this->customer(['package_id' => $this->package(100000), 'status' => 'active']);

        $expectedDue = today()->startOfMonth()->addMonthNoOverflow()->addDays(4)->toDateString();
        $this->getJson(self::URL, $this->api($c))->assertOk()
            ->assertJsonPath('next_invoice.estimated', true)
            ->assertJsonPath('next_invoice.id', null)
            ->assertJsonPath('next_invoice.amount', 105000) // paket + biaya admin
            ->assertJsonPath('next_invoice.due_date', $expectedDue)
            ->assertJsonPath('shortfall', 105000);

        // Tanpa paket → tidak ada perkiraan.
        $this->getJson(self::URL, $this->api($this->customer()))->assertOk()
            ->assertJsonPath('next_invoice', null)
            ->assertJsonPath('shortfall', 0);
    }

    public function test_fitur_saldo_mati(): void
    {
        Setting::set('wallet_enabled', '0');
        $c = $this->customer();
        $this->getJson(self::URL, $this->api($c))->assertOk()
            ->assertJson(['success' => true, 'enabled' => false, 'auto_pay' => false, 'next_invoice' => null, 'history' => []]);
        $this->postJson(self::URL, ['enabled' => true], $this->api($c))->assertNotFound()->assertJsonPath('enabled', false);
        $this->assertFalse((bool) CustomerWallet::on('mysql')->where('customer_id', $c->id)->value('auto_pay'));
    }

    public function test_isolasi_antar_pelanggan_dan_riwayat(): void
    {
        $me = $this->customer();
        $other = $this->customer(['name' => 'Orang Lain']);
        Wallet::credit($other, 500000, 'topup', 'orang lain');
        $otherInv = $this->insertInvoice('mysql', $other->id, ['total_amount' => 75000]);
        Wallet::debit($other, 10000, 'payment', 'Bayar tagihan orang lain', Invoice::on('mysql')->find($otherInv));

        $myInvNumber = 'INV-AP-ME-' . uniqid();
        $myInv = $this->insertInvoice('mysql', $me->id, [
            'invoice_number' => $myInvNumber, 'total_amount' => 60000, 'paid_amount' => 60000, 'status' => 'paid',
            'period_start' => '2026-07-01', 'period_end' => '2026-07-31', 'invoice_date' => '2026-07-01', 'due_date' => '2026-07-05',
        ]);
        Wallet::credit($me, 60000, 'topup', 'uji');
        Wallet::debit($me, 60000, 'payment', Wallet::AUTO_NOTE_PREFIX . ' tagihan ' . $myInvNumber, Invoice::on('mysql')->find($myInv));

        $res = $this->getJson(self::URL, $this->api($me))->assertOk()
            ->assertJsonPath('balance', 0)
            ->assertJsonPath('next_invoice', null)
            ->assertJsonCount(1, 'history')
            ->assertJsonPath('history.0.invoice_number', $myInvNumber)
            ->assertJsonPath('history.0.amount', 60000);
        $this->assertNotNull($res->json('history.0.paid_at'));

        // Mengaktifkan milik sendiri tidak menyentuh dompet orang lain.
        $this->postJson(self::URL, ['enabled' => true], $this->api($me))->assertOk();
        $this->assertFalse((bool) CustomerWallet::on('mysql')->where('customer_id', $other->id)->value('auto_pay'));
    }
}
