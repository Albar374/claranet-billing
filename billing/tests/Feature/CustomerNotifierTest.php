<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerNotification;
use App\Models\IncidentUpdate;
use App\Models\Incident;
use App\Models\Setting;
use App\Services\PushNotificationService;
use App\Support\Features\CustomerNotifier;
use App\Support\Features\Incidents\IncidentService;
use App\Support\Features\Upgrade\PackageChange;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * CustomerNotifier: saklar master/per-tipe, anti-duplikat 10 menit, push FCM (dimock),
 * kirim massal (insiden), dan pemanggil (ubah paket, insiden).
 */
class CustomerNotifierTest extends IntegrasiTestCase
{
    private static bool $tablesReady = false;

    /** DDL dijalankan SEBELUM transaksi tes (DDL MySQL = implicit commit). */
    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$tablesReady) {
            $files = array_merge(
                glob($app->databasePath('migrations/2026_11_20_240000_create_incident_tables.php')) ?: [],
                glob($app->databasePath('migrations/2026_11_24_110000_add_target_to_customer_notifications.php')) ?: [],
            );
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
        Setting::set('customer_notif_enabled', '1');
        if (!Schema::connection('mysql')->hasColumn('customer_notifications', 'target')) {
            $this->markTestSkipped('Kolom customer_notifications.target belum ada di DB tes.');
        }
    }

    private function customer(string $conn = 'mysql'): Customer
    {
        return Customer::on($conn)->findOrFail($this->insertCustomer($conn, []));
    }

    /** FCM tiruan (tanpa Mockery — image produksi tanpa dev deps). */
    private ?CustomerNotifierFakePush $push = null;
    private ?int $pushTimes = null;
    /** @var callable|null */
    private $pushCheck = null;

    /** FCM tiruan: $times = jumlah panggilan notifyCustomer yang diharapkan (null = tidak dicek). */
    private function fakePush(bool $enabled = false, ?int $times = null, ?callable $check = null, bool $throw = false): void
    {
        $this->push = new CustomerNotifierFakePush($enabled, $throw);
        $this->pushTimes = $times;
        $this->pushCheck = $check;
        $this->instance(PushNotificationService::class, $this->push);
    }

    protected function assertPostConditions(): void
    {
        if ($this->push && $this->pushTimes !== null) {
            $this->assertCount($this->pushTimes, $this->push->calls, 'Jumlah panggilan FCM notifyCustomer');
        }
        if ($this->push && $this->pushCheck) {
            foreach ($this->push->calls as $args) {
                $this->assertTrue((bool) ($this->pushCheck)(...$args), 'Argumen FCM notifyCustomer tidak sesuai');
            }
        }
        parent::assertPostConditions();
    }

    private function notifCount(int $customerId, ?string $type = null, string $conn = 'mysql'): int
    {
        return CustomerNotification::on($conn)->where('customer_id', $customerId)
            ->when($type, fn ($q) => $q->where('type', $type))->count();
    }

    // ── send ─────────────────────────────────────────────────────────────────

    public function test_send_membuat_notifikasi_dengan_target(): void
    {
        $this->fakePush(false, 0);
        $c = $this->customer();

        $n = CustomerNotifier::send($c->id, 'wallet_topup', 'Top up berhasil', 'Saldo bertambah.', null, ['screen' => 'wallet', 'id' => 7]);

        $this->assertNotNull($n);
        $this->assertSame('wallet_topup', $n->type);
        $this->assertSame(['screen' => 'wallet', 'id' => 7], json_decode($n->fresh()->target, true));
        $this->assertSame(['screen' => 'wallet', 'id' => 7], CustomerNotifier::targetFor($n->fresh()));
    }

    public function test_target_kosong_diturunkan_dari_tipe_dan_url(): void
    {
        $this->fakePush();
        $c = $this->customer();

        $n = CustomerNotifier::send($c->id, 'invoice_created', 'Tagihan', 'Tagihan baru', 'https://x.test/pelanggan/invoices/55');
        $this->assertSame(['screen' => 'invoice', 'id' => 55], CustomerNotifier::targetFor($n->fresh()));

        // Target tidak valid → diturunkan juga.
        $n = CustomerNotifier::send($c->id, 'progress_added', 'Tiket', 'Update', null, ['screen' => 'ngawur', 'id' => 1]);
        $this->assertSame(['screen' => 'ticket', 'id' => null], CustomerNotifier::targetFor($n->fresh()));

        $this->assertSame('notifications', CustomerNotifier::deriveTarget('lainnya')['screen']);
        $this->assertSame('upgrade', CustomerNotifier::deriveTarget('hold_approved')['screen']);
        $this->assertSame('outage', CustomerNotifier::deriveTarget('incident')['screen']);
    }

    public function test_setting_master_mati_tidak_membuat_notifikasi(): void
    {
        $this->fakePush(true, 0);
        $c = $this->customer();
        Setting::set('customer_notif_enabled', '0');

        $this->assertNull(CustomerNotifier::send($c->id, 'boost_started', 'Boost', 'Aktif'));
        $this->assertSame(0, $this->notifCount($c->id));
        $this->assertSame(0, CustomerNotifier::sendMany([$c->id], 'outage_started', 'Gangguan', 'x'));
        $this->assertSame(0, $this->notifCount($c->id));
    }

    public function test_setting_per_tipe_mati(): void
    {
        $this->fakePush();
        $c = $this->customer();
        Setting::set('customer_notif_boost_started_enabled', '0');

        $this->assertNull(CustomerNotifier::send($c->id, 'boost_started', 'Boost', 'Aktif'));
        $this->assertNotNull(CustomerNotifier::send($c->id, 'boost_ended', 'Boost', 'Selesai'));
        $this->assertSame(0, $this->notifCount($c->id, 'boost_started'));
        $this->assertSame(1, $this->notifCount($c->id, 'boost_ended'));
    }

    public function test_duplikat_dalam_10_menit_dilewati(): void
    {
        $this->fakePush();
        $c = $this->customer();
        $other = $this->customer();
        $t = ['screen' => 'boost', 'id' => 3];

        $this->assertNotNull(CustomerNotifier::send($c->id, 'boost_started', 'Boost', 'A', null, $t));
        $this->assertNull(CustomerNotifier::send($c->id, 'boost_started', 'Boost', 'B', null, $t));
        // Target lain / pelanggan lain / tipe lain → bukan duplikat.
        $this->assertNotNull(CustomerNotifier::send($c->id, 'boost_started', 'Boost', 'A', null, ['screen' => 'boost', 'id' => 4]));
        $this->assertNotNull(CustomerNotifier::send($other->id, 'boost_started', 'Boost', 'A', null, $t));
        $this->assertNotNull(CustomerNotifier::send($c->id, 'boost_ended', 'Boost', 'A', null, $t));

        // Target tanpa id: duplikat hanya bila isinya sama.
        $this->assertNotNull(CustomerNotifier::send($c->id, 'wallet', 'Saldo', 'Top up 50rb'));
        $this->assertNull(CustomerNotifier::send($c->id, 'wallet', 'Saldo', 'Top up 50rb'));
        $this->assertNotNull(CustomerNotifier::send($c->id, 'wallet', 'Saldo', 'Top up 100rb'));

        // Lewat 10 menit → boleh lagi.
        $this->travel(11)->minutes();
        $this->assertNotNull(CustomerNotifier::send($c->id, 'boost_started', 'Boost', 'C', null, $t));
        $this->assertSame(3, $this->notifCount($c->id, 'boost_started'));
    }

    public function test_push_fcm_sekali_dengan_data_target(): void
    {
        $c = $this->customer();
        $this->fakePush(true, 1, function ($id, $title, $body, $data, $type) use ($c) {
            return $id === $c->id && $type === 'contract_sent' && $title === 'Kontrak'
                && $data['screen'] === 'contract' && $data['target_id'] === '9' && isset($data['notification_id']);
        });

        $this->assertNotNull(CustomerNotifier::send($c->id, 'contract_sent', 'Kontrak', 'Tanda tangani', null, ['screen' => 'contract', 'id' => 9]));
        // Duplikat → tidak push lagi (times(1)).
        $this->assertNull(CustomerNotifier::send($c->id, 'contract_sent', 'Kontrak', 'Tanda tangani', null, ['screen' => 'contract', 'id' => 9]));
    }

    public function test_push_false_tidak_memanggil_fcm(): void
    {
        $this->fakePush(true, 0);
        $c = $this->customer();
        $this->assertNotNull(CustomerNotifier::send($c->id, 'incident', 'Info', 'x', null, ['screen' => 'outage', 'id' => 1], false));
    }

    public function test_fcm_error_tidak_menggagalkan(): void
    {
        $this->fakePush(true, null, null, true);
        $c = $this->customer();
        $this->assertNotNull(CustomerNotifier::send($c->id, 'boost_started', 'Boost', 'Aktif'));
        $this->assertSame(1, $this->notifCount($c->id));
    }

    public function test_koneksi_perusahaan_b(): void
    {
        if (!Schema::connection('mysql_b')->hasColumn('customer_notifications', 'target')) {
            $this->markTestSkipped('Kolom target belum ada di DB B tes.');
        }
        $this->fakePush();
        $c = $this->customer('mysql_b');
        $this->assertNotNull(CustomerNotifier::send($c->id, 'wallet_topup', 'Top up', 'ok', null, ['screen' => 'wallet', 'id' => 1], true, 'mysql_b'));
        $this->assertSame(1, $this->notifCount($c->id, 'wallet_topup', 'mysql_b'));
    }

    // ── sendMany ─────────────────────────────────────────────────────────────

    public function test_send_many_dan_dedup_massal(): void
    {
        $a = $this->customer();
        $b = $this->customer();
        $this->fakePush(true, 3); // putaran 1: a & b (id ganda disatukan) · putaran 2: b saja

        $t = ['screen' => 'outage', 'id' => 77];
        $this->assertSame(2, CustomerNotifier::sendMany([$a->id, $b->id, $a->id], 'outage_started', 'Gangguan', 'x', null, $t));

        // a masih punya notifikasi < 10 menit → dilewati; notifikasi b dihapus → b dapat lagi.
        DB::connection('mysql')->table('customer_notifications')->where('customer_id', $b->id)->delete();
        $this->assertSame(1, CustomerNotifier::sendMany([$a->id, $b->id], 'outage_started', 'Gangguan', 'x', null, $t));
        $this->assertSame(1, $this->notifCount($a->id, 'outage_started'));
        $this->assertSame(1, $this->notifCount($b->id, 'outage_started'));

        // Tanpa dedup (update lanjutan insiden) + tanpa push.
        $this->assertSame(2, CustomerNotifier::sendMany([$a->id, $b->id], 'incident', 'Info', 'x', null, $t, false, null, false));
        $this->assertSame(2, CustomerNotifier::sendMany([$a->id, $b->id], 'incident', 'Info', 'x', null, $t, false, null, false));
    }

    // ── Pemanggil ────────────────────────────────────────────────────────────

    public function test_ubah_paket_tercatat_sekali_push_sekali(): void
    {
        $c = $this->customer();
        $this->fakePush(true, 1, fn ($id, $title, $body, $data, $type) => $type === 'package_change_approved' && $data['screen'] === 'upgrade');

        PackageChange::notifyCustomer($c, 'Ubah Paket Disetujui', 'Paket Anda kini X.', 'package_change_approved', 12);

        $n = CustomerNotification::on('mysql')->where('customer_id', $c->id)->sole();
        $this->assertSame('package_change_approved', $n->type);
        $this->assertSame(['screen' => 'upgrade', 'id' => 12], CustomerNotifier::targetFor($n));
    }

    public function test_insiden_mulai_lanjutan_dan_selesai(): void
    {
        foreach (['incidents', 'incident_updates', 'incident_customers'] as $t) {
            if (!Schema::connection('mysql')->hasTable($t)) $this->markTestSkipped("Tabel {$t} belum ada.");
        }
        $this->fakePush(false);
        $me = $this->customer();
        $other = $this->customer();

        $incId = DB::connection('mysql')->table('incidents')->insertGetId([
            'title' => 'Putus FO Uji', 'severity' => 'major', 'status' => 'investigating',
            'is_global' => false, 'is_public' => false, 'started_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::connection('mysql')->table('incident_customers')->insert(['incident_id' => $incId, 'customer_id' => $me->id]);
        $incident = Incident::on('mysql')->findOrFail($incId);
        $svc = app(IncidentService::class);

        $u1 = IncidentUpdate::create(['incident_id' => $incId, 'status' => 'investigating', 'message' => 'Tim menuju lokasi.']);
        $this->assertSame(1, $svc->portalNotify($incident, $u1));
        $u2 = IncidentUpdate::create(['incident_id' => $incId, 'status' => 'identified', 'message' => 'Kabel putus.']);
        $this->assertSame(1, $svc->portalNotify($incident, $u2));
        $u3 = IncidentUpdate::create(['incident_id' => $incId, 'status' => 'resolved', 'message' => 'Sudah normal.']);
        $this->assertSame(1, $svc->portalNotify($incident, $u3));

        $types = CustomerNotification::on('mysql')->where('customer_id', $me->id)->orderBy('id')->pluck('type')->all();
        $this->assertSame(['outage_started', 'incident', 'outage_resolved'], $types);
        $last = CustomerNotification::on('mysql')->where('customer_id', $me->id)->latest('id')->first();
        $this->assertSame(['screen' => 'outage', 'id' => $incId], CustomerNotifier::targetFor($last));
        $this->assertSame(0, $this->notifCount($other->id));
    }
}

class CustomerNotifierFakePush extends PushNotificationService
{
    public array $calls = [];

    public function __construct(private bool $on = false, private bool $throw = false) {}

    public function isEnabled(): bool
    {
        return $this->on;
    }

    public function notifyCustomer(int $customerId, string $title, string $body, array $data = [], string $type = ''): void
    {
        $this->calls[] = [$customerId, $title, $body, $data, $type];
        if ($this->throw) {
            throw new \RuntimeException('FCM down');
        }
    }
}
