<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\WhatsappService;
use App\Support\Features\Inventory\LowStock;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * STOK MENIPIS: deteksi barang stok <= minimum, peringatan harian (dedupe per barang per hari),
 * draft pembelian + tandai diterima (stok masuk), izin halaman.
 */
class LowStockTest extends IntegrasiTestCase
{
    private static bool $tablesReady = false;

    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$tablesReady) {
            $file = $app->databasePath('migrations/2026_11_28_120100_create_purchase_drafts_tables.php');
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
        if (!LowStock::ready()) $this->markTestSkipped('Tabel draft pembelian belum ada.');
        Http::fake(['*' => Http::response(['success' => true], 200)]);
        Setting::set('inventory_lowstock_enabled', '1');
        Setting::set('inventory_reorder_multiplier', '2');
        Setting::set('inventory_lowstock_wa', '');
        Setting::set('whatsapp_enabled', '0');
        // Mulai dari gudang kosong (data barang tes lain di-rollback, tapi DB tes bisa berisi sisa).
        DB::connection('mysql')->table('inventory_items')->update(['stock_minimum' => 0]);
    }

    // ── Helper ───────────────────────────────────────────────────────────────

    private function item(string $name, int $current, int $minimum, array $attrs = []): int
    {
        return DB::connection('mysql')->table('inventory_items')->insertGetId(array_merge([
            'code' => 'LS' . random_int(10000000, 99999999), 'name' => $name, 'unit' => 'pcs',
            'cost_price' => 10000, 'sell_price' => 15000,
            'stock_current' => $current, 'stock_minimum' => $minimum, 'is_active' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ], $attrs));
    }

    private function user(string $roleName): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $r = Role::on('mysql')->firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        $id = DB::connection('mysql')->table('users')->insertGetId([
            'name' => $roleName . ' Uji', 'email' => 'ls_' . uniqid('', true) . '@tes.local', 'password' => bcrypt('x'),
            'is_active' => 1, 'company_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on('mysql')->findOrFail($id);
        $u->assignRole($r);
        return $u;
    }

    private function notifCount(int $userId): int
    {
        return DB::connection('mysql')->table('staff_notifications')
            ->where('user_id', $userId)->where('type', LowStock::STAFF_NOTIF_TYPE)->count();
    }

    // ── Tes ──────────────────────────────────────────────────────────────────

    public function test_deteksi_dan_saran_qty(): void
    {
        $low = $this->item('Kabel Drop', 2, 5);
        $equal = $this->item('Konektor', 5, 5);
        $this->item('Aman', 10, 5);
        $this->item('Tanpa Minimum', 0, 0);
        $this->item('Nonaktif', 1, 5, ['is_active' => 0]);

        $items = LowStock::items();
        $this->assertEqualsCanonicalizing([$low, $equal], $items->pluck('id')->map(fn ($v) => (int) $v)->all());
        $this->assertSame($low, (int) $items->first()->id); // paling kritis dulu
        $this->assertSame(8, $items->firstWhere('id', $low)->suggested_qty);   // 2×5−2
        $this->assertSame(5, $items->firstWhere('id', $equal)->suggested_qty); // 2×5−5

        Setting::set('inventory_reorder_multiplier', '3');
        $this->assertSame(13, LowStock::suggestedQty(2, 5));
    }

    public function test_peringatan_harian_dedupe_per_barang(): void
    {
        $gudang = $this->user('Gudang');
        $this->item('Kabel Drop', 2, 5);
        Setting::set('whatsapp_enabled', '1');
        Setting::set('inventory_lowstock_wa', '081211112222, 081233334444');
        $wa = new FakeLowStockWhatsapp();
        $this->instance(WhatsappService::class, $wa);

        Artisan::call('inventory:low-stock');
        $this->assertSame(1, $this->notifCount($gudang->id));
        $this->assertCount(2, $wa->sent);
        $this->assertStringContainsString('Kabel Drop', $wa->sent[0]['message']);

        // Jalan lagi di hari yang sama → tidak dikirim ulang.
        Artisan::call('inventory:low-stock');
        $this->assertSame(1, $this->notifCount($gudang->id));
        $this->assertCount(2, $wa->sent);

        // Barang baru yang menipis di hari yang sama → hanya barang baru.
        $this->item('ONU Baru', 0, 3);
        Artisan::call('inventory:low-stock');
        $this->assertSame(2, $this->notifCount($gudang->id));
        $last = DB::connection('mysql')->table('staff_notifications')->where('user_id', $gudang->id)->orderByDesc('id')->first();
        $this->assertStringContainsString('ONU Baru', $last->body);
        $this->assertStringNotContainsString('Kabel Drop', $last->body);

        // Saklar mati → tidak ada apa-apa.
        Setting::set('inventory_lowstock_enabled', '0');
        $this->item('Lainnya', 0, 2);
        Artisan::call('inventory:low-stock');
        $this->assertSame(2, $this->notifCount($gudang->id));
    }

    public function test_buat_draft_dan_terima_menambah_stok(): void
    {
        $a = $this->item('Kabel Drop', 2, 5);
        $b = $this->item('Konektor', 5, 5);

        $id = LowStock::createDraft([$a, $b], [$a => 7]);
        $this->assertNotNull($id);
        $d = LowStock::draft($id);
        $this->assertSame('draft', $d->status);
        $this->assertMatchesRegularExpression('/^PO-\d{8}-\d{3}$/', $d->number);
        $rows = LowStock::draftItems($id)->keyBy('inventory_item_id');
        $this->assertSame(7, (int) $rows[$a]->qty);
        $this->assertSame(5, (int) $rows[$b]->qty); // saran otomatis

        $this->assertTrue(LowStock::setStatus($id, 'ordered'));
        $res = LowStock::receive($id, [$rows[$b]->id => 4]);
        $this->assertSame(['added' => 2, 'manual' => 0], $res);
        $this->assertSame(9, (int) DB::connection('mysql')->table('inventory_items')->where('id', $a)->value('stock_current'));
        $this->assertSame(9, (int) DB::connection('mysql')->table('inventory_items')->where('id', $b)->value('stock_current'));
        $this->assertTrue(DB::connection('mysql')->table('inventory_transactions')
            ->where('inventory_item_id', $a)->where('type', 'in')->where('quantity', 7)->exists());
        $this->assertSame('received', LowStock::draft($id)->status);

        // Sudah diterima → tidak bisa diterima / dibatalkan lagi.
        $this->assertNull(LowStock::receive($id));
        $this->assertFalse(LowStock::setStatus($id, 'cancelled'));
    }

    public function test_halaman_dan_izin(): void
    {
        $a = $this->item('Kabel Drop', 2, 5);

        $this->actingAs($this->user('Administrator'));
        $this->get(route('inventory.low-stock'))->assertOk()->assertSee('Kabel Drop');
        $this->post(route('inventory.low-stock.drafts.store'), ['item_ids' => [$a], 'qty' => [$a => 6], 'supplier_name' => 'PT Uji'])
            ->assertRedirect();
        $draft = DB::connection('mysql')->table('purchase_drafts')->where('supplier_name', 'PT Uji')->first();
        $this->assertNotNull($draft);
        $this->get(route('inventory.low-stock.drafts.show', $draft->id))->assertOk()->assertSee($draft->number);
        $this->get(route('inventory.low-stock.drafts.show', ['draft' => $draft->id, 'print' => 1]))->assertOk()->assertSee('Cetak');

        // Staf tanpa izin Stok Menipis → ditolak.
        $before = DB::connection('mysql')->table('purchase_drafts')->count();
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->user('Staf Uji Tanpa Izin'));
        $this->get(route('inventory.low-stock'))->assertRedirect(route('dashboard'));
        $this->post(route('inventory.low-stock.drafts.store'), ['item_ids' => [$a]])->assertRedirect();
        $this->assertSame($before, DB::connection('mysql')->table('purchase_drafts')->count());
    }
}

/** WhatsappService tiruan: catat pesan, tanpa HTTP. */
class FakeLowStockWhatsapp extends WhatsappService
{
    public array $sent = [];

    public function send(string $phone, string $message, ?\App\Models\WhatsappGateway $gateway = null, string $notificationType = '', array $vars = [], array $buttons = [], string $image = '', string $footer = '', bool $useButtonEndpoint = false): bool
    {
        $this->sent[] = ['phone' => $phone, 'message' => $message, 'type' => $notificationType];
        return true;
    }
}
