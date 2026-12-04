<?php

namespace Tests\Feature;

use App\AppModules\DeviceRetrieval\TkDeviceRetrievalItemModule;
use App\AppModules\Registry;
use App\Models\Customer;
use App\Models\CustomerDismantle;
use App\Models\DismantleTicket;
use App\Models\InventoryTransaction;
use App\Models\Setting;
use App\Models\User;
use App\Services\WhatsappService;
use App\Support\Features\DeviceRetrieval\DeviceRetrieval;
use App\Support\Features\DeviceRetrieval\DeviceRetrievalException;
use App\Support\Features\DeviceRetrieval\DeviceRetrievalItem;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * PENARIKAN PERANGKAT PELANGGAN BERHENTI: tugas tarik otomatis saat status → inactive (idempoten, saklar mati = tidak ada
 * apa pun), daftar perangkat dari inventaris / SN pelanggan, hasil per perangkat (kembali baik → stok gudang, rusak,
 * hilang → perlu ditagih, menolak), tiket selesai otomatis, laporan umur & nilai hilang, pengingat WA, halaman admin +
 * portal teknisi (cakupan teknisi), modul aplikasi staf.
 */
class DeviceRetrievalTest extends IntegrasiTestCase
{
    private const CONN = 'mysql';
    private static bool $tablesReady = false;

    /** Tabel fitur dibuat SEBELUM transaksi tes dimulai (DDL MySQL = implicit commit). */
    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$tablesReady) {
            $file = $app->databasePath('migrations/2026_12_06_140000_create_device_retrieval_tables.php');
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
        if (!DeviceRetrieval::ready(self::CONN)) $this->markTestSkipped('Migration Penarikan Perangkat belum dijalankan.');
        $this->withoutVite();
        Http::fake(['*' => Http::response(['success' => true], 200)]);
        foreach ([
            'device_retrieval_enabled' => '1', 'device_retrieval_auto_create' => '1', 'device_retrieval_lost_charge' => '1',
            'device_retrieval_default_technician_id' => '0', 'device_retrieval_default_value' => '0',
            'device_retrieval_wa_reminder' => '0', 'device_retrieval_reminder_after_days' => '3',
            'device_retrieval_reminder_interval_days' => '7', 'device_retrieval_reminder_max' => '3',
            'whatsapp_enabled' => '0', 'termination_credit_enabled' => '0',
        ] as $k => $v) {
            Setting::set($k, $v);
        }
        Registry::flush();
    }

    protected function tearDown(): void
    {
        Registry::flush();
        parent::tearDown();
    }

    // ── Fixture ──────────────────────────────────────────────────────────────

    private function user(string $roleName = 'Administrator'): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $r = Role::on(self::CONN)->firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        $id = DB::connection(self::CONN)->table('users')->insertGetId([
            'name' => $roleName . ' Tarik ' . substr(uniqid(), -5), 'email' => 'drt_' . uniqid('', true) . '@tes.local', 'password' => bcrypt('x'),
            'is_active' => 1, 'company_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on(self::CONN)->findOrFail($id);
        $u->assignRole($r);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        return $u;
    }

    private function teknisi(): User
    {
        return $this->user('Teknisi');
    }

    private function customer(array $attrs = []): Customer
    {
        $id = $this->insertCustomer(self::CONN, array_merge(['name' => 'Pelanggan Tarik ' . substr(uniqid(), -4), 'whatsapp' => '6281200001111'], $attrs));
        return Customer::on(self::CONN)->findOrFail($id);
    }

    /** Barang inventaris + transaksi "keluar ke pelanggan" (insert mentah: tanpa observer mirror). @return array{0:int,1:int} [itemId, trxId] */
    private function installedDevice(Customer $c, string $sn = 'ZTEGTARIK01', int $stock = 5): array
    {
        $itemId = DB::connection('mysql')->table('inventory_items')->insertGetId([
            'code' => 'DR' . random_int(10000000, 99999999), 'name' => 'ONT Uji Tarik', 'unit' => 'pcs',
            'cost_price' => 350000, 'sell_price' => 450000, 'stock_current' => $stock, 'stock_minimum' => 0, 'is_active' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $trxId = DB::connection('mysql')->table('inventory_transactions')->insertGetId([
            'reference_number' => 'TRX-DRTEST-' . random_int(100000, 999999), 'inventory_item_id' => $itemId, 'type' => 'out',
            'quantity' => 1, 'stock_before' => $stock + 1, 'stock_after' => $stock, 'unit_price' => 400000,
            'reason' => 'Pasang ke pelanggan', 'related_type' => Customer::class, 'related_id' => $c->id, 'sn' => $sn,
            'approved_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        return [$itemId, $trxId];
    }

    private function stop(Customer $c): void
    {
        Customer::on(self::CONN)->findOrFail($c->id)->update(['status' => 'inactive']);
    }

    private function items(DismantleTicket $t)
    {
        return DeviceRetrievalItem::on(self::CONN)->where('dismantle_ticket_id', $t->id)->orderBy('id')->get();
    }

    // ── Pembuatan tugas ──────────────────────────────────────────────────────

    public function test_pelanggan_berhenti_membuat_tugas_dari_inventaris_dan_idempoten(): void
    {
        $tek = $this->teknisi();
        Setting::set('device_retrieval_default_technician_id', (string) $tek->id);
        $c = $this->customer();
        [, $trxId] = $this->installedDevice($c);

        $this->stop($c);

        $t = DeviceRetrieval::openTicketFor($c);
        $this->assertNotNull($t);
        $this->assertSame('in_progress', $t->status);
        $this->assertSame($tek->id, (int) $t->technician_id);
        $this->assertStringStartsWith('DMT-', $t->ticket_number);
        $this->assertSame('in_progress', CustomerDismantle::on(self::CONN)->where('customer_id', $c->id)->value('equipment_status'));

        $items = $this->items($t);
        $this->assertCount(1, $items);
        $this->assertSame('inventory', $items[0]->source);
        $this->assertSame($trxId, (int) $items[0]->inventory_transaction_id);
        $this->assertSame('ZTEGTARIK01', $items[0]->sn);
        $this->assertEquals(400000, (float) $items[0]->unit_value);
        $this->assertSame('ONT Uji Tarik', $t->equipment_list[0]['name'] ?? null);

        // Dipanggil ulang (manual / observer lagi) → tiket yang sama, tanpa baris ganda.
        $again = DeviceRetrieval::createTask($c->fresh(), null, 'manual');
        $this->assertSame($t->id, $again->id);
        $this->assertCount(1, $this->items($t));
        $this->assertSame(1, DismantleTicket::on(self::CONN)->where('customer_dismantle_id', $t->customer_dismantle_id)->count());
    }

    public function test_tanpa_inventaris_memakai_sn_pelanggan(): void
    {
        $c = $this->customer(['olt_sn' => 'HWTCSNPEL01']);
        $this->stop($c);
        $t = DeviceRetrieval::openTicketFor($c);
        $this->assertNotNull($t);
        $items = $this->items($t);
        $this->assertCount(1, $items);
        $this->assertSame('customer', $items[0]->source);
        $this->assertSame('ONT / Modem', $items[0]->name);
        $this->assertSame('HWTCSNPEL01', $items[0]->sn);
        $this->assertNull($t->technician_id);
    }

    public function test_fitur_mati_atau_otomatis_mati_tidak_membuat_apa_pun(): void
    {
        Setting::set('device_retrieval_enabled', '0');
        $c = $this->customer();
        $this->stop($c);
        $this->assertNull(DeviceRetrieval::openTicketFor($c));
        $this->assertSame(0, DeviceRetrievalItem::on(self::CONN)->where('customer_id', $c->id)->count());

        Setting::set('device_retrieval_enabled', '1');
        Setting::set('device_retrieval_auto_create', '0');
        $c2 = $this->customer();
        $this->stop($c2);
        $this->assertNull(DeviceRetrieval::openTicketFor($c2));

        // Perubahan status lain (bukan → inactive) tidak memicu apa pun.
        Setting::set('device_retrieval_auto_create', '1');
        $c3 = $this->customer();
        Customer::on(self::CONN)->findOrFail($c3->id)->update(['status' => 'off_sementara']);
        $this->assertNull(DeviceRetrieval::openTicketFor($c3));
    }

    // ── Hasil per perangkat ──────────────────────────────────────────────────

    public function test_kembali_baik_masuk_stok_gudang_dan_tugas_selesai(): void
    {
        $tek = $this->teknisi();
        Setting::set('device_retrieval_default_technician_id', (string) $tek->id);
        $c = $this->customer();
        [$itemId, $trxId] = $this->installedDevice($c, 'ZTEGBAIK01', 5);
        $this->stop($c);
        $t = DeviceRetrieval::openTicketFor($c);
        $it = $this->items($t)->first();

        $done = DeviceRetrieval::recordOutcome($it, 'returned_good', $tek, 'Lengkap dengan adaptor');

        $this->assertSame('returned_good', $done->outcome);
        $this->assertNotNull($done->stock_transaction_id);
        $this->assertSame(6, (int) DB::connection('mysql')->table('inventory_items')->where('id', $itemId)->value('stock_current'));
        $this->assertNotNull(DB::connection('mysql')->table('inventory_transactions')->where('id', $trxId)->value('returned_at'));
        $in = InventoryTransaction::findOrFail($done->stock_transaction_id);
        $this->assertSame('in', $in->type);
        $this->assertSame('ZTEGBAIK01', $in->sn);

        $t->refresh();
        $this->assertSame('done', $t->status);
        $this->assertNotNull($t->completed_at);
        $this->assertSame('taken', CustomerDismantle::on(self::CONN)->whereKey($t->customer_dismantle_id)->value('equipment_status'));

        // Sekali catat: tidak bisa dicatat ulang (stok tidak dobel).
        try {
            DeviceRetrieval::recordOutcome($it, 'returned_good', $tek);
            $this->fail('Hasil ganda harus ditolak.');
        } catch (DeviceRetrievalException) {
        }
        $this->assertSame(6, (int) DB::connection('mysql')->table('inventory_items')->where('id', $itemId)->value('stock_current'));
    }

    public function test_rusak_hilang_menolak_laporan_dan_tandai_ditagih(): void
    {
        $c = $this->customer(['olt_sn' => 'SNRUSAK01']);
        [$itemId, $trxId] = $this->installedDevice($c, 'ZTEGRUSAK1', 3);
        $t = DeviceRetrieval::createTask($c, null, 'manual');
        $router = DeviceRetrieval::addManualItem($t, ['name' => 'Router WiFi', 'sn' => 'RTR-1', 'qty' => 1, 'unit_value' => 250000]);
        $stb = DeviceRetrieval::addManualItem($t, ['name' => 'STB', 'qty' => 2, 'unit_value' => 100000]);
        [$ont] = $this->items($t)->all();

        $before = (int) DB::connection('mysql')->table('inventory_items')->where('id', $itemId)->value('stock_current');
        $ont = DeviceRetrieval::recordOutcome($ont, 'damaged', null, 'Adaptor terbakar');
        $this->assertSame($before, (int) DB::connection('mysql')->table('inventory_items')->where('id', $itemId)->value('stock_current'));
        $this->assertSame('damaged', InventoryTransaction::findOrFail($ont->stock_transaction_id)->type);
        $this->assertNotNull(DB::connection('mysql')->table('inventory_transactions')->where('id', $trxId)->value('returned_at'));

        $router = DeviceRetrieval::recordOutcome($router, 'lost');
        $this->assertTrue($router->charge_flag);
        $this->assertNull($router->stock_transaction_id);
        $this->assertSame('in_progress', $t->fresh()->status); // STB belum dicatat

        DeviceRetrieval::recordOutcome($stb, 'refused', null, 'Pelanggan tidak di rumah, menolak');
        $this->assertSame('done', $t->fresh()->status);

        $s = DeviceRetrieval::summary(self::CONN);
        $this->assertGreaterThanOrEqual(1, $s['lost']);
        $this->assertGreaterThanOrEqual(250000.0, $s['lost_value']);
        $this->assertGreaterThanOrEqual(1, $s['to_charge']);
        $this->assertGreaterThanOrEqual(1, $s['refused']);
        $this->assertGreaterThanOrEqual(1, $s['damaged']);
        $toCharge = $s['to_charge'];

        DeviceRetrieval::markCharged($router->fresh(), 'INV-MANUAL-01');
        $this->assertSame($toCharge - 1, DeviceRetrieval::summary(self::CONN)['to_charge']);
        $this->expectException(DeviceRetrievalException::class);
        DeviceRetrieval::markCharged($stb->fresh());
    }

    public function test_umur_perangkat_belum_kembali_dan_tugas_batal_tidak_dihitung(): void
    {
        $this->travelTo(Carbon::parse('2026-10-01 09:00:00'));
        $c = $this->customer();
        $t = DeviceRetrieval::createTask($c, null, 'manual');
        $cancelled = DeviceRetrieval::createTask($this->customer(), null, 'manual');
        $cancelled->update(['status' => 'cancelled']);

        $this->travelTo(Carbon::parse('2026-11-10 09:00:00')); // 40 hari
        $q = DeviceRetrieval::outstandingQuery(self::CONN);
        $ids = (clone $q)->pluck('id')->all();
        $this->assertContains($this->items($t)->first()->id, $ids);
        $this->assertNotContains($this->items($cancelled)->first()->id, $ids);

        $in31 = DeviceRetrieval::applyAging(DeviceRetrieval::outstandingQuery(self::CONN), '31-60')->pluck('id')->all();
        $in0 = DeviceRetrieval::applyAging(DeviceRetrieval::outstandingQuery(self::CONN), '0-7')->pluck('id')->all();
        $this->assertContains($this->items($t)->first()->id, $in31);
        $this->assertNotContains($this->items($t)->first()->id, $in0);
        $this->assertSame(40, $this->items($t)->first()->ageDays());
        $this->assertGreaterThanOrEqual(1, DeviceRetrieval::summary(self::CONN)['aging']['31-60']);
    }

    // ── Pengingat WA ─────────────────────────────────────────────────────────

    public function test_pengingat_wa_sekali_per_jeda_dan_hanya_saat_aktif(): void
    {
        $wa = new FakeDeviceRetrievalWhatsapp();
        $this->instance(WhatsappService::class, $wa);
        $this->travelTo(Carbon::parse('2026-11-01 09:00:00'));
        $c = $this->customer(['olt_sn' => 'SNWA01', 'whatsapp' => '6281299990000']);
        $this->stop($c);
        Setting::set('whatsapp_enabled', '1');

        // Pengingat mati → command tidak mengirim.
        Artisan::call('device-retrieval:remind');
        $this->assertCount(0, array_filter($wa->sent, fn ($m) => $m['phone'] === '6281299990000'));

        Setting::set('device_retrieval_wa_reminder', '1');
        Artisan::call('device-retrieval:remind'); // baru 0 hari < 3
        $this->assertCount(0, array_filter($wa->sent, fn ($m) => $m['phone'] === '6281299990000'));

        $this->travelTo(Carbon::parse('2026-11-05 09:00:00'));
        Artisan::call('device-retrieval:remind');
        $mine = array_values(array_filter($wa->sent, fn ($m) => $m['phone'] === '6281299990000'));
        $this->assertCount(1, $mine);
        $this->assertStringContainsString('SNWA01', $mine[0]['message']);
        $item = DeviceRetrievalItem::on(self::CONN)->where('customer_id', $c->id)->firstOrFail();
        $this->assertSame(1, $item->reminder_count);

        Artisan::call('device-retrieval:remind'); // jeda 7 hari belum lewat
        $this->assertCount(1, array_filter($wa->sent, fn ($m) => $m['phone'] === '6281299990000'));

        $this->travelTo(Carbon::parse('2026-11-13 09:00:00'));
        Artisan::call('device-retrieval:remind');
        $this->assertCount(2, array_filter($wa->sent, fn ($m) => $m['phone'] === '6281299990000'));
    }

    // ── Halaman web ──────────────────────────────────────────────────────────

    public function test_halaman_admin_buat_tugas_manual_dan_catat_hasil(): void
    {
        $admin = $this->user();
        $tek = $this->teknisi();
        $c = $this->customer(['olt_sn' => 'SNWEB01']);
        $this->actingAs($admin);

        // Kartu detail pelanggan: tersembunyi untuk pelanggan aktif tanpa tugas, tombol muncul untuk pelanggan tidak aktif.
        $card = fn () => view('features.device-retrieval._customer-card', ['customer' => Customer::on(self::CONN)->findOrFail($c->id)])->render();
        $this->assertStringNotContainsString('Buat Tugas Tarik', $card());
        Customer::on(self::CONN)->whereKey($c->id)->update(['status' => 'off_sementara']); // query builder: tanpa observer
        $this->assertStringContainsString('Buat Tugas Tarik', $card());

        $this->post(route('device-retrieval.tasks.store', $c->id), ['technician_ids' => [$tek->id], 'notes' => 'Ambil sore'])->assertRedirect();
        $t = DeviceRetrieval::openTicketFor($c);
        $this->assertNotNull($t);
        $this->assertSame($tek->id, (int) $t->technician_id);

        $this->get(route('device-retrieval.index'))->assertOk()->assertSee($t->ticket_number);
        $this->get(route('device-retrieval.tasks.show', $t->id))->assertOk()->assertSee('SNWEB01');
        $this->get(route('device-retrieval.report', ['tab' => 'outstanding']))->assertOk()->assertSee('SNWEB01');
        $this->get(route('device-retrieval.report', ['tab' => 'lost']))->assertOk();
        $this->get(route('device-retrieval.export'))->assertOk();

        $this->post(route('device-retrieval.items.store', $t->id), ['name' => 'Router Tambahan', 'qty' => 1, 'unit_value' => 150000])->assertRedirect();
        $items = $this->items($t);
        $this->assertCount(2, $items);

        $this->post(route('device-retrieval.items.update', $items[1]->id), ['outcome' => 'lost', 'notes' => 'Dijual pelanggan'])->assertRedirect();
        $this->assertSame('lost', $items[1]->fresh()->outcome);

        $this->post(route('device-retrieval.settings.update'), [
            'device_retrieval_enabled' => '1', 'device_retrieval_wa_reminder' => '1', 'device_retrieval_reminder_after_days' => '5',
        ])->assertRedirect();
        $this->assertSame('1', (string) setting('device_retrieval_wa_reminder'));
        $this->assertSame('5', (string) setting('device_retrieval_reminder_after_days'));
        $this->assertSame('0', (string) setting('device_retrieval_auto_create'));
    }

    public function test_portal_teknisi_hanya_tugas_sendiri(): void
    {
        $tek = $this->teknisi();
        $other = $this->teknisi();
        Setting::set('device_retrieval_default_technician_id', (string) $tek->id);
        $c = $this->customer(['olt_sn' => 'SNTEK01']);
        $this->stop($c);
        $t = DeviceRetrieval::openTicketFor($c);
        $it = $this->items($t)->first();

        $this->actingAs($other);
        $this->get(route('teknisi.device-retrieval.show', $t->id))->assertRedirect(route('teknisi.device-retrieval.index'));
        $this->post(route('teknisi.device-retrieval.items.update', $it->id), ['outcome' => 'refused'])->assertRedirect();
        $this->assertNull($it->fresh()->outcome);

        $this->actingAs($tek);
        $this->get(route('teknisi.device-retrieval.index'))->assertOk()->assertSee($c->name);
        $this->get(route('teknisi.device-retrieval.show', $t->id))->assertOk()->assertSee('SNTEK01');
        $this->post(route('teknisi.device-retrieval.items.update', $it->id), ['outcome' => 'refused', 'notes' => 'Menolak'])->assertRedirect();
        $this->assertSame('refused', $it->fresh()->outcome);
        $this->assertSame('done', $t->fresh()->status);

        // Fitur mati → portal menolak.
        Setting::set('device_retrieval_enabled', '0');
        $this->get(route('teknisi.device-retrieval.index'))->assertRedirect(route('teknisi.dashboard'));
    }

    public function test_modul_aplikasi_staf(): void
    {
        $tek = $this->teknisi();
        $other = $this->teknisi();
        Setting::set('device_retrieval_default_technician_id', (string) $tek->id);
        $c = $this->customer(['olt_sn' => 'SNAPP01']);
        $this->stop($c);
        $it = DeviceRetrievalItem::on(self::CONN)->where('customer_id', $c->id)->firstOrFail();

        $this->assertSame(TkDeviceRetrievalItemModule::class, Registry::map()['tk-tarik-perangkat'] ?? null);
        $req = Request::create('/api/staff/m/tk-tarik-perangkat', 'GET');
        $m = Registry::get('tk-tarik-perangkat');
        $m->bind($tek, $req);
        $this->assertTrue($m->canView($tek));
        $this->assertContains($it->id, $m->query($tek, $req)->pluck('id')->map(fn ($v) => (int) $v)->all());
        $this->assertNotContains($it->id, $m->query($other, $req)->pluck('id')->map(fn ($v) => (int) $v)->all());
        $row = $m->row($m->query($tek, $req)->whereKey($it->id)->firstOrFail());
        $this->assertStringContainsString('ONT / Modem', $row['title']);
        $this->assertSame('teknisi.device-retrieval.items.update', $m->action('catat')->routeName());

        Setting::set('device_retrieval_enabled', '0');
        $this->assertFalse((new TkDeviceRetrievalItemModule())->canView($tek));
    }
}

/** WhatsappService tiruan: catat pesan, tanpa HTTP. */
class FakeDeviceRetrievalWhatsapp extends WhatsappService
{
    public array $sent = [];

    public function send(string $phone, string $message, ?\App\Models\WhatsappGateway $gateway = null, string $notificationType = '', array $vars = [], array $buttons = [], string $image = '', string $footer = '', bool $useButtonEndpoint = false): bool
    {
        $this->sent[] = ['phone' => $phone, 'message' => $message];
        return true;
    }
}
