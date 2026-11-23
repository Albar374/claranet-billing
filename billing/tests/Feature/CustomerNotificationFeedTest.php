<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Setting;
use App\Support\Features\CustomerNotifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * GET /api/pelanggan/notifikasi/feed?after_id=N — feed polling aplikasi pelanggan (tanpa Firebase).
 * Fokus: wajib token, tanpa after_id → data kosong, after_id → hanya yang lebih baru (maks 20, urut naik),
 * isolasi antar pelanggan, struktur target, saklar master & poll_minutes.
 */
class CustomerNotificationFeedTest extends IntegrasiTestCase
{
    private const URL = '/api/pelanggan/notifikasi/feed';
    private static bool $tablesReady = false;

    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$tablesReady) {
            $f = $app->databasePath('migrations/2026_11_24_110000_add_target_to_customer_notifications.php');
            $original = DB::getDefaultConnection();
            foreach (['mysql', 'mysql_b'] as $conn) {
                DB::setDefaultConnection($conn);
                try { (require $f)->up(); } catch (\Throwable) {}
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
        Setting::set('customer_notif_poll_minutes', '15');
    }

    private function customer(): Customer
    {
        return Customer::on('mysql')->findOrFail($this->insertCustomer('mysql', []));
    }

    private function api(Customer $c): array
    {
        $this->app['auth']->forgetGuards();
        return ['Authorization' => 'Bearer ' . $c->createToken('mobile-a')->plainTextToken, 'Accept' => 'application/json'];
    }

    /** Insert mentah (tanpa saklar/dedup) — menyerupai notifikasi lama. */
    private function notif(int $customerId, array $attrs = []): int
    {
        $row = array_merge([
            'customer_id' => $customerId, 'type' => 'invoice_created', 'title' => 'Tagihan Baru',
            'body' => 'Tagihan INV-1 telah diterbitkan.', 'url' => null, 'read_at' => null,
            'created_at' => now(), 'updated_at' => now(),
        ], $attrs);
        if (!Schema::connection('mysql')->hasColumn('customer_notifications', 'target')) unset($row['target']);
        return DB::connection('mysql')->table('customer_notifications')->insertGetId($row);
    }

    public function test_wajib_token(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
        $this->getJson(self::URL . '?after_id=0')->assertUnauthorized();
    }

    public function test_tanpa_after_id_hanya_latest_id(): void
    {
        $c = $this->customer();
        $this->notif($c->id);
        $last = $this->notif($c->id, ['read_at' => now()]);
        $this->notif($this->customer()->id); // milik orang lain, id lebih besar

        $this->getJson(self::URL, $this->api($c))->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('enabled', true)
            ->assertJsonPath('poll_minutes', 15)
            ->assertJsonPath('latest_id', $last)
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('has_more', false)
            ->assertJsonCount(0, 'data');
    }

    public function test_pelanggan_tanpa_notifikasi_after_id_nol(): void
    {
        $c = $this->customer();
        $this->getJson(self::URL, $this->api($c))->assertOk()->assertJsonPath('latest_id', 0)->assertJsonCount(0, 'data');

        // Notifikasi pertama setelah instal → after_id=0 harus menerimanya.
        $id = $this->notif($c->id);
        $this->getJson(self::URL . '?after_id=0', $this->api($c))->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $id)->assertJsonPath('latest_id', $id);
    }

    public function test_after_id_hanya_yang_lebih_baru_urut_naik(): void
    {
        $c = $this->customer();
        $a = $this->notif($c->id, ['title' => 'A']);
        $b = $this->notif($c->id, ['title' => 'B']);
        $d = $this->notif($c->id, ['title' => 'C']);

        $res = $this->getJson(self::URL . '?after_id=' . $a, $this->api($c))->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('latest_id', $d)
            ->assertJsonPath('data.0.id', $b)
            ->assertJsonPath('data.1.id', $d)
            ->assertJsonStructure([
                'success', 'enabled', 'poll_minutes', 'latest_id', 'unread_count', 'has_more',
                'data' => [['id', 'type', 'title', 'body', 'url', 'read', 'created_at', 'target' => ['screen', 'id']]],
            ]);
        $this->assertNotNull($res->json('data.0.created_at'));

        $this->getJson(self::URL . '?after_id=' . $d, $this->api($c))->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_maksimal_20_dan_has_more(): void
    {
        $c = $this->customer();
        $ids = [];
        for ($i = 0; $i < 23; $i++) $ids[] = $this->notif($c->id, ['title' => "N{$i}"]);
        $after = $ids[0] - 1;

        $res = $this->getJson(self::URL . '?after_id=' . $after, $this->api($c))->assertOk()
            ->assertJsonCount(20, 'data')->assertJsonPath('has_more', true);
        $this->assertSame($ids[0], $res->json('data.0.id'));
        $this->assertSame($ids[19], $res->json('data.19.id'));

        $this->getJson(self::URL . '?after_id=' . $ids[19], $this->api($c))->assertOk()
            ->assertJsonCount(3, 'data')->assertJsonPath('has_more', false);
    }

    public function test_isolasi_antar_pelanggan(): void
    {
        $me = $this->customer();
        $other = $this->customer();
        $mine = $this->notif($me->id, ['title' => 'Punya saya']);
        $this->notif($other->id, ['title' => 'Rahasia orang lain']);

        $res = $this->getJson(self::URL . '?after_id=0', $this->api($me))->assertOk();
        $this->assertSame([$mine], array_column($res->json('data'), 'id'));
        $this->assertStringNotContainsString('Rahasia orang lain', $res->getContent());
    }

    public function test_struktur_target(): void
    {
        $c = $this->customer();
        $hasCol = Schema::connection('mysql')->hasColumn('customer_notifications', 'target');

        // Notifikasi lama tanpa kolom target → diturunkan dari type/url.
        $this->notif($c->id, ['type' => 'invoice_paid', 'url' => 'https://isp.test/pelanggan/invoices/55']);
        $this->notif($c->id, ['type' => 'ticket_updated', 'url' => 'https://isp.test/pelanggan/tickets']);
        $this->notif($c->id, ['type' => 'wallet', 'url' => null]);
        $this->notif($c->id, ['type' => 'sesuatu_lain']);
        if ($hasCol) {
            $this->notif($c->id, ['type' => 'outage_started', 'target' => '{"screen":"outage","id":9}']);
        }

        $data = $this->getJson(self::URL . '?after_id=0', $this->api($c))->assertOk()->json('data');
        $targets = array_column($data, 'target');
        $this->assertSame(['screen' => 'invoice', 'id' => 55], $targets[0]);
        $this->assertSame(['screen' => 'ticket', 'id' => null], $targets[1]);
        $this->assertSame(['screen' => 'wallet', 'id' => null], $targets[2]);
        $this->assertSame(['screen' => 'notifications', 'id' => null], $targets[3]);
        if ($hasCol) $this->assertSame(['screen' => 'outage', 'id' => 9], $targets[4]);

        foreach ($targets as $t) {
            $this->assertContains($t['screen'], CustomerNotifier::SCREENS);
        }
    }

    public function test_master_mati_data_kosong(): void
    {
        $c = $this->customer();
        $id = $this->notif($c->id);
        Setting::set('customer_notif_enabled', '0');

        $this->getJson(self::URL . '?after_id=0', $this->api($c))->assertOk()
            ->assertJsonPath('enabled', false)
            ->assertJsonPath('latest_id', $id)
            ->assertJsonCount(0, 'data');
    }

    public function test_poll_minutes_minimal_15(): void
    {
        $c = $this->customer();
        Setting::set('customer_notif_poll_minutes', '5');
        $this->getJson(self::URL, $this->api($c))->assertOk()->assertJsonPath('poll_minutes', 15);
        Setting::set('customer_notif_poll_minutes', '30');
        $this->getJson(self::URL, $this->api($c))->assertOk()->assertJsonPath('poll_minutes', 30);
    }

    public function test_after_id_tidak_valid_dianggap_tanpa_after_id(): void
    {
        $c = $this->customer();
        $this->notif($c->id);
        $this->getJson(self::URL . '?after_id=abc', $this->api($c))->assertOk()->assertJsonCount(0, 'data');
    }
}
