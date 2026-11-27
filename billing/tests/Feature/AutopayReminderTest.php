<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Setting;
use App\Models\User;
use App\Support\Features\Autopay;
use App\Support\Features\CustomerNotifier;
use App\Support\Features\Wallet;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * Pengingat "saldo kurang untuk bayar otomatis" (wallet:autopay-reminder) + ringkasan admin Saldo.
 * Fokus: hanya saldo kurang, hanya H-N sesuai setting, anti-dobel per invoice per hari-ke,
 * auto_pay=0 dilewati, setting mati, halaman admin & pengaturan.
 */
class AutopayReminderTest extends IntegrasiTestCase
{
    private const TYPE = 'autopay_low_balance';
    private static bool $tablesReady = false;
    private int $seq = 0;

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
                    try { (require $f)->up(); } catch (\Throwable) {}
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
        if (!Wallet::ready('mysql') || !Schema::connection('mysql')->hasTable('customer_notifications')) {
            $this->markTestSkipped('Tabel saldo / notifikasi belum ada.');
        }
        Setting::set('wallet_enabled', '1');
        Setting::set('wallet_notify_wa', '0');
        Setting::set('whatsapp_enabled', '0');
        Setting::set('customer_notif_enabled', '1');
        Setting::set('customer_notif_' . self::TYPE . '_enabled', '1');
        Setting::set('wallet_autopay_reminder_enabled', '1');
        Setting::set('wallet_autopay_reminder_days', '3,1');
    }

    /** Pelanggan + dompet + satu invoice belum lunas jatuh tempo $dueInDays hari lagi. */
    private function scenario(bool $autoPay, float $balance, int $dueInDays, float $amount = 150000): array
    {
        $c = Customer::on('mysql')->findOrFail($this->insertCustomer('mysql', ['name' => 'Autopay ' . uniqid()]));
        Wallet::setAutoPay($c, $autoPay);
        if ($balance > 0) Wallet::credit($c, $balance, 'topup', 'uji');
        $this->seq++;
        $start = now()->startOfMonth()->subMonths(12 + $this->seq);
        $inv = $this->insertInvoice('mysql', $c->id, [
            'invoice_number' => 'INV-RM-' . uniqid(),
            'total_amount'   => $amount,
            'status'         => 'unpaid',
            'period_start'   => $start->toDateString(),
            'period_end'     => $start->copy()->endOfMonth()->toDateString(),
            'invoice_date'   => $start->toDateString(),
            'due_date'       => today()->addDays($dueInDays)->toDateString(),
        ]);
        return [$c, $inv];
    }

    private function reminders(int $customerId): int
    {
        return DB::connection('mysql')->table('customer_notifications')
            ->where('customer_id', $customerId)->where('type', self::TYPE)->count();
    }

    private function runReminder(): void
    {
        Artisan::call('wallet:autopay-reminder');
    }

    public function test_hanya_pelanggan_saldo_kurang(): void
    {
        [$low] = $this->scenario(true, 50000, 3);
        [$enough] = $this->scenario(true, 200000, 3);

        $this->runReminder();

        $this->assertSame(1, $this->reminders($low->id));
        $this->assertSame(0, $this->reminders($enough->id));

        $n = DB::connection('mysql')->table('customer_notifications')->where('customer_id', $low->id)->where('type', self::TYPE)->first();
        $this->assertSame('Saldo kurang untuk bayar otomatis', $n->title);
        $this->assertStringContainsString('Tagihan Rp 150.000 jatuh tempo ' . today()->addDays(3)->format('d/m/Y'), $n->body);
        $this->assertStringContainsString('Saldo Rp 50.000, kurang Rp 100.000', $n->body);
        if (Schema::connection('mysql')->hasColumn('customer_notifications', 'target')) {
            $this->assertSame(['screen' => 'wallet', 'id' => null], json_decode((string) $n->target, true));
        }
    }

    public function test_hanya_hari_sesuai_setting(): void
    {
        [$h2] = $this->scenario(true, 0, 2);
        [$h1] = $this->scenario(true, 0, 1);
        [$h5] = $this->scenario(true, 0, 5);

        $this->runReminder();

        $this->assertSame(0, $this->reminders($h2->id));
        $this->assertSame(1, $this->reminders($h1->id));
        $this->assertSame(0, $this->reminders($h5->id));

        Setting::set('wallet_autopay_reminder_days', '5');
        $this->runReminder();
        $this->assertSame(1, $this->reminders($h5->id));
    }

    public function test_anti_dobel_per_invoice_per_hari_ke(): void
    {
        [$c, $inv] = $this->scenario(true, 10000, 3);

        $this->runReminder();
        $this->runReminder();

        $this->assertSame(1, $this->reminders($c->id));
        $this->assertSame(1, DB::connection('mysql')->table(Autopay::REMINDER_TABLE)->where('invoice_id', $inv)->count());
        $this->assertTrue(Autopay::alreadyReminded('mysql', $inv, 3));
        $this->assertFalse(Autopay::alreadyReminded('mysql', $inv, 1));

        // Hari-ke berbeda (H-1) untuk invoice yang sama tetap boleh.
        DB::connection('mysql')->table('invoices')->where('id', $inv)->update(['due_date' => today()->addDay()->toDateString()]);
        $r = Autopay::remindLowBalance();
        $this->assertSame(1, $r['sent']);
        $this->assertSame(2, DB::connection('mysql')->table(Autopay::REMINDER_TABLE)->where('invoice_id', $inv)->count());
    }

    public function test_tagihan_lebih_lama_ikut_dihitung(): void
    {
        // Saldo 150rb cukup utk invoice H-3 saja, tetapi ada tunggakan lama 100rb yang dibayar duluan.
        [$c] = $this->scenario(true, 150000, 3);
        $this->insertInvoice('mysql', $c->id, [
            'total_amount' => 100000, 'status' => 'overdue',
            'period_start' => '2025-01-01', 'period_end' => '2025-01-31', 'invoice_date' => '2025-01-01',
            'due_date' => today()->subDays(20)->toDateString(),
        ]);

        $this->runReminder();

        $this->assertSame(1, $this->reminders($c->id));
        $body = DB::connection('mysql')->table('customer_notifications')->where('customer_id', $c->id)->where('type', self::TYPE)->value('body');
        $this->assertStringContainsString('kurang Rp 100.000', $body);
    }

    public function test_auto_pay_mati_dilewati(): void
    {
        [$c] = $this->scenario(false, 0, 3);
        $this->runReminder();
        $this->assertSame(0, $this->reminders($c->id));
    }

    public function test_setting_mati(): void
    {
        [$c] = $this->scenario(true, 0, 3);

        Setting::set('wallet_autopay_reminder_enabled', '0');
        $this->runReminder();
        $this->assertSame(0, $this->reminders($c->id));

        Setting::set('wallet_autopay_reminder_enabled', '1');
        Setting::set('wallet_enabled', '0');
        $this->runReminder();
        $this->assertSame(0, $this->reminders($c->id));

        Setting::set('wallet_enabled', '1');
        $this->runReminder();
        $this->assertSame(1, $this->reminders($c->id));
    }

    public function test_reminder_days_parsing(): void
    {
        $this->assertSame([3, 1], Autopay::reminderDays('3,1'));
        $this->assertSame([7, 3, 0], Autopay::reminderDays(' 0; 3 , 7,3, x, 99'));
        $this->assertSame([], Autopay::reminderDays(''));
    }

    // ── Admin ────────────────────────────────────────────────────────────────

    private function admin(): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $r = Role::on('mysql')->firstOrCreate(['name' => 'Administrator', 'guard_name' => 'web']);
        $id = DB::connection('mysql')->table('users')->insertGetId([
            'name' => 'Admin Saldo', 'email' => 'saldo_' . uniqid() . '@tes.local', 'password' => bcrypt('x'),
            'company_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on('mysql')->findOrFail($id);
        $u->assignRole($r);
        return $u;
    }

    public function test_ringkasan_admin(): void
    {
        [$low, $inv] = $this->scenario(true, 20000, 3);
        DB::connection('mysql')->table('invoices')->where('id', $inv)->update(['due_date' => today()->subDays(2)->toDateString(), 'status' => 'overdue']);
        $paidInv = $this->insertInvoice('mysql', $low->id, [
            'invoice_number' => 'INV-RM-PAID-' . uniqid(), 'total_amount' => 10000, 'paid_amount' => 10000, 'status' => 'paid',
            'period_start' => '2025-02-01', 'period_end' => '2025-02-28', 'invoice_date' => '2025-02-01', 'due_date' => '2025-02-05',
        ]);
        Wallet::debit($low, 10000, 'payment', Wallet::AUTO_NOTE_PREFIX . ' tagihan X', Invoice::on('mysql')->find($paidInv));
        $this->scenario(false, 0, 3); // auto_pay mati → tidak dihitung

        $s = Autopay::adminStats('mysql');
        $this->assertSame(1, $s['active']);
        $this->assertSame(1, $s['paid_count']);
        $this->assertEquals(10000.0, $s['paid_amount']);
        $this->assertSame(1, $s['failed_count']);
        $this->assertEquals(150000.0, $s['failed_amount']);
        $this->assertSame(1, $s['low_count']);
        $this->assertSame($low->id, $s['low'][0]['customer_id']);
        $this->assertEquals(140000.0, $s['low'][0]['shortfall']);

        $this->withoutVite();
        $this->actingAs($this->admin());
        $this->get(route('saldo.index'))->assertOk()
            ->assertSee('Bayar Otomatis')
            ->assertSee('Terbayar otomatis bulan ini')
            ->assertSee($low->name);

        $this->get(route('saldo.laporan'))->assertOk()
            ->assertSee('wallet_autopay_reminder_days', false)
            ->assertSee('wallet_autopay_reminder_time', false);

        $this->post(route('saldo.settings.update'), [
            'wallet_enabled' => '1', 'wallet_min_topup' => 10000, 'wallet_max_topup' => 5000000,
            'wallet_autopay_reminder_enabled' => '1', 'wallet_autopay_reminder_time' => '08:30', 'wallet_autopay_reminder_days' => '5, 2,2',
        ])->assertRedirect();
        $this->assertSame('08:30', Autopay::reminderTime());
        $this->assertSame([5, 2], Autopay::reminderDays());

        $this->post(route('saldo.settings.update'), [
            'wallet_enabled' => '1', 'wallet_min_topup' => 10000, 'wallet_max_topup' => 5000000,
        ])->assertRedirect();
        $this->assertFalse(Autopay::reminderEnabled());
    }
}
