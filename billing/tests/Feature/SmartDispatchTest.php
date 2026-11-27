<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\User;
use App\Services\WhatsappService;
use App\Support\Features\CustomerNotifier;
use App\Support\Features\Dispatch\SmartDispatch;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * SMART DISPATCH: saran teknisi (jarak + beban), auto-assign tiket gangguan baru, alur Berangkat/Tiba
 * di portal teknisi → notifikasi pelanggan (feed + WA) dan info teknisi di API tiket pelanggan (C4).
 */
class SmartDispatchTest extends IntegrasiTestCase
{
    private static bool $tablesReady = false;

    /** Lokasi pelanggan uji. */
    private const LAT = -7.0;
    private const LNG = 110.0;

    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$tablesReady) {
            $file = $app->databasePath('migrations/2026_11_28_120000_create_ticket_tech_status_table.php');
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
        SmartDispatch::flushCache();
        CustomerNotifier::flushCache();
        Http::fake(['*' => Http::response(['success' => true], 200)]);
        Setting::set('dispatch_enabled', '1');
        Setting::set('dispatch_auto_assign', '0');
        Setting::set('dispatch_notify_customer', '1');
        Setting::set('dispatch_speed_kmh', '25');
        Setting::set('dispatch_load_weight_km', '3');
        Setting::set('whatsapp_enabled', '0');
        if (!Schema::connection('mysql')->hasTable(SmartDispatch::TABLE)) $this->markTestSkipped('Tabel ticket_tech_status belum ada.');
    }

    // ── Helper ───────────────────────────────────────────────────────────────

    private function teknisi(string $name, ?float $lat = null, ?float $lng = null, string $phone = '081234500001'): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $role = Role::on('mysql')->firstOrCreate(['name' => 'Teknisi', 'guard_name' => 'web']);
        $id = DB::connection('mysql')->table('users')->insertGetId([
            'name' => $name, 'email' => 'sd_' . uniqid('', true) . '@tes.local', 'password' => bcrypt('x'),
            'phone' => $phone, 'is_active' => 1, 'company_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on('mysql')->findOrFail($id);
        $u->assignRole($role);
        if ($lat !== null) {
            // Lokasi hari ini (sumber "perjalanan" — tiket lain).
            DB::connection('mysql')->table(SmartDispatch::TABLE)->insert([
                'ticket_type' => 'ticket', 'ticket_id' => 0, 'user_id' => $id, 'status' => 'arrived',
                'lat' => $lat, 'lng' => $lng, 'created_at' => now()->subMinutes(30),
            ]);
        }
        return $u;
    }

    private function customer(array $attrs = []): Customer
    {
        return Customer::on('mysql')->findOrFail($this->insertCustomer('mysql', array_merge([
            'latitude' => self::LAT, 'longitude' => self::LNG, 'whatsapp' => '081299990001',
        ], $attrs)));
    }

    private function ticket(?int $customerId, array $attrs = []): Ticket
    {
        $id = DB::connection('mysql')->table('tickets')->insertGetId(array_merge([
            'ticket_number' => 'TKT-SD-' . random_int(100000, 999999),
            'type'          => 'gangguan',
            'customer_id'   => $customerId,
            'title'         => 'Internet mati',
            'priority'      => 'medium',
            'status'        => 'open',
            'created_at'    => now(),
            'updated_at'    => now(),
        ], $attrs));
        return Ticket::on('mysql')->findOrFail($id);
    }

    private function assign(Ticket $t, User $u): void
    {
        DB::connection('mysql')->table('ticket_technicians')->insert(['ticket_id' => $t->id, 'user_id' => $u->id]);
    }

    private function api(Customer $c): array
    {
        $this->app['auth']->forgetGuards();
        return ['Authorization' => 'Bearer ' . $c->createToken('mobile-a')->plainTextToken, 'Accept' => 'application/json'];
    }

    // ── Saran ────────────────────────────────────────────────────────────────

    public function test_saran_urut_jarak_dan_beban(): void
    {
        $near = $this->teknisi('Teknisi Dekat', self::LAT - 0.009, self::LNG);     // ±1 km
        $far = $this->teknisi('Teknisi Jauh', self::LAT - 0.045, self::LNG);       // ±5 km
        $busy = $this->teknisi('Teknisi Sibuk', self::LAT - 0.0045, self::LNG);    // ±0.5 km, 3 tiket aktif
        for ($i = 0; $i < 3; $i++) $this->assign($this->ticket(null, ['status' => 'in_progress']), $busy);
        // Tiket tertutup tidak dihitung sebagai beban.
        $this->assign($this->ticket(null, ['status' => 'closed', 'closed_at' => now()]), $near);

        $t = $this->ticket($this->customer()->id);
        $rows = SmartDispatch::suggest($t, 3);

        $this->assertSame([$near->id, $far->id, $busy->id], array_column($rows, 'id'));
        $this->assertEqualsWithDelta(1.0, $rows[0]['distance_km'], 0.1);
        $this->assertSame(0, $rows[0]['load']);
        $this->assertSame(3, $rows[2]['load']);
        $this->assertSame('perjalanan', $rows[0]['source']);
        $this->assertSame(5, $rows[0]['eta_minutes']); // 1 km @25 km/j → 3 mnt, minimal 5

        // Teknisi yang sudah ditugaskan tidak disarankan lagi.
        $this->assign($t, $near);
        $this->assertNotContains($near->id, array_column(SmartDispatch::suggest($t, 3), 'id'));
    }

    public function test_tanpa_lokasi_hanya_beban(): void
    {
        $a = $this->teknisi('A Tanpa Lokasi');
        $b = $this->teknisi('B Tanpa Lokasi');
        $this->assign($this->ticket(null), $a);
        $rows = SmartDispatch::suggest($this->ticket($this->customer()->id), 3);
        $this->assertSame([$b->id, $a->id], array_column($rows, 'id'));
        $this->assertNull($rows[0]['distance_km']);
    }

    // ── Auto-assign ──────────────────────────────────────────────────────────

    public function test_auto_assign_mati_tidak_menugaskan(): void
    {
        $this->teknisi('Teknisi Dekat', self::LAT - 0.009, self::LNG);
        $t = $this->ticket($this->customer()->id);
        $this->assertNull(SmartDispatch::autoAssign($t));
        $this->assertSame([], SmartDispatch::assignedIds($t));
    }

    public function test_auto_assign_hidup_tiket_baru_dari_aplikasi(): void
    {
        Setting::set('dispatch_auto_assign', '1');
        $this->teknisi('Teknisi Jauh', self::LAT - 0.045, self::LNG);
        $near = $this->teknisi('Teknisi Dekat', self::LAT - 0.009, self::LNG);
        $c = $this->customer();

        $res = $this->postJson('/api/pelanggan/tickets', ['title' => 'Internet putus', 'priority' => 'high'], $this->api($c))
            ->assertCreated();
        $t = Ticket::on('mysql')->findOrFail($res->json('data.id'));
        $this->assertSame([$near->id], SmartDispatch::assignedIds($t));

        // Tiket pemasangan tidak di-auto-assign.
        $inst = $this->ticket(null, ['type' => 'pemasangan']);
        $this->assertNull(SmartDispatch::autoAssign($inst));
    }

    // ── Berangkat / Tiba → notifikasi + API C4 ───────────────────────────────

    public function test_berangkat_kirim_notifikasi_dan_api_c4(): void
    {
        Setting::set('whatsapp_enabled', '1');
        $wa = new FakeDispatchWhatsapp();
        $this->instance(WhatsappService::class, $wa);

        $tech = $this->teknisi('Budi Teknisi', null, null, '0812-3456-7890');
        $c = $this->customer();
        $t = $this->ticket($c->id);
        $this->assign($t, $tech);

        $this->actingAs($tech);
        $this->post(route('teknisi.tickets.otw', $t->id), ['eta_minutes' => 15, 'lat' => self::LAT - 0.05, 'lng' => self::LNG])
            ->assertRedirect()->assertSessionHas('success');

        $n = DB::connection('mysql')->table('customer_notifications')
            ->where('customer_id', $c->id)->where('type', 'ticket_tech_otw')->first();
        $this->assertNotNull($n);
        $this->assertStringContainsString('Budi Teknisi sedang menuju lokasi Anda, perkiraan tiba ±15 menit', $n->body);
        $this->assertMatchesRegularExpression('#/tiket/' . $t->id . '$#', (string) $n->url);
        if (CustomerNotifier::hasTargetColumn('mysql')) {
            $this->assertSame(['screen' => 'ticket', 'id' => $t->id], json_decode($n->target, true));
        }
        $this->assertCount(1, $wa->sent);
        $this->assertSame('081299990001', $wa->sent[0]['phone']);
        $this->assertStringContainsString('menuju lokasi', $wa->sent[0]['message']);

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/pelanggan/tickets/' . $t->id, $this->api($c))->assertOk()
            ->assertJsonPath('data.technician.name', 'Budi Teknisi')
            ->assertJsonPath('data.technician.phone', '6281234567890')
            ->assertJsonPath('data.technician.status', 'on_the_way')
            ->assertJsonPath('data.technician.eta_minutes', 15)
            ->assertJsonStructure(['data' => ['technician' => ['name', 'phone', 'status', 'eta_minutes', 'on_the_way_at']]]);

        // Tiba di lokasi.
        $this->app['auth']->forgetGuards();
        $this->actingAs($tech);
        $this->post(route('teknisi.tickets.arrived', $t->id))->assertRedirect()->assertSessionHas('success');
        $this->assertTrue(DB::connection('mysql')->table('customer_notifications')
            ->where('customer_id', $c->id)->where('type', 'ticket_tech_arrived')->exists());
        $t->refresh();
        $this->assertSame('arrived', SmartDispatch::technicianInfo($t)['status']);

        // Status tiket existing → working / done.
        DB::connection('mysql')->table('tickets')->where('id', $t->id)->update(['status' => 'in_progress']);
        $this->assertSame('working', SmartDispatch::technicianInfo($t->fresh())['status']);
        DB::connection('mysql')->table('tickets')->where('id', $t->id)->update(['status' => 'resolved']);
        $this->assertSame('done', SmartDispatch::technicianInfo($t->fresh())['status']);
    }

    public function test_api_tiket_tanpa_teknisi_null(): void
    {
        $c = $this->customer();
        $t = $this->ticket($c->id);
        $this->getJson('/api/pelanggan/tickets/' . $t->id, $this->api($c))->assertOk()
            ->assertJsonPath('data.technician', null);
    }

    public function test_notifikasi_pelanggan_bisa_dimatikan(): void
    {
        Setting::set('dispatch_notify_customer', '0');
        $tech = $this->teknisi('Teknisi Diam');
        $c = $this->customer();
        $t = $this->ticket($c->id);
        $this->assign($t, $tech);
        $this->actingAs($tech);
        $this->post(route('teknisi.tickets.otw', $t->id), ['eta_minutes' => 10])->assertRedirect();
        $this->assertFalse(DB::connection('mysql')->table('customer_notifications')
            ->where('customer_id', $c->id)->where('type', 'ticket_tech_otw')->exists());
        $this->assertSame('on_the_way', SmartDispatch::technicianInfo($t)['status']);
    }

    // ── Izin ─────────────────────────────────────────────────────────────────

    public function test_teknisi_lain_ditolak(): void
    {
        $owner = $this->teknisi('Pemilik Tiket');
        $other = $this->teknisi('Teknisi Lain');
        $t = $this->ticket($this->customer()->id);
        $this->assign($t, $owner);

        $this->actingAs($other);
        $this->post(route('teknisi.tickets.otw', $t->id), ['eta_minutes' => 10])->assertForbidden();
        $this->post(route('teknisi.tickets.arrived', $t->id))->assertForbidden();
        $this->assertFalse(DB::connection('mysql')->table(SmartDispatch::TABLE)->where('ticket_id', $t->id)->exists());
    }
}

/** WhatsappService tiruan: catat pesan, tanpa HTTP. */
class FakeDispatchWhatsapp extends WhatsappService
{
    public array $sent = [];

    public function send(string $phone, string $message, ?\App\Models\WhatsappGateway $gateway = null, string $notificationType = '', array $vars = [], array $buttons = [], string $image = '', string $footer = '', bool $useButtonEndpoint = false): bool
    {
        $this->sent[] = ['phone' => $phone, 'message' => $message, 'type' => $notificationType];
        return true;
    }
}
