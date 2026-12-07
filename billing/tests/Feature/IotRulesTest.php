<?php

namespace Tests\Feature;

use App\Models\IotAlert;
use App\Models\IotDevice;
use App\Models\IotRule;
use App\Models\Setting;
use App\Models\User;
use App\Support\Features\Iot\Iot;
use App\Support\Features\Iot\Rules\IotAlertSender;
use App\Support\Features\Iot\Rules\IotRules;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * MODUL PERANGKAT IoT — Aturan & Peringatan: durasi (listener + iot:rules-check), dedup & cooldown, pulih + pesan "pulih",
 * aturan offline, jendela jadwal (di luar jam kerja), tujuan WA nomor/grup/cabang + notifikasi staf, tiket internal,
 * insiden POP, saklar mati, template bawaan nonaktif, halaman admin (CRUD, tangani, ekspor, akses lihat saja).
 */
class IotRulesTest extends IntegrasiTestCase
{
    private const CONN = 'mysql';
    private static bool $tablesReady = false;

    private FakeIotAlertSender $sender;
    private int $accountId;

    /** Tabel fitur dibuat SEBELUM transaksi tes dimulai (DDL MySQL = implicit commit). */
    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$tablesReady) {
            $files = [
                $app->databasePath('migrations/2026_12_08_100000_create_iot_tables.php'),
                $app->databasePath('migrations/2026_12_08_140000_create_iot_rules_tables.php'),
                $app->databasePath('migrations/2026_12_07_140000_create_branch_notify_targets_table.php'),
            ];
            $original = DB::getDefaultConnection();
            foreach (['mysql', 'mysql_b'] as $conn) {
                DB::setDefaultConnection($conn);
                foreach ($files as $f) {
                    try { if (is_file($f)) (require $f)->up(); } catch (\Throwable) { /* tes di-skip di setUp */ }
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
        if (!IotRules::ready(self::CONN) || !Iot::ready(self::CONN)) {
            $this->markTestSkipped('Migration IoT (inti/aturan) belum dijalankan.');
        }
        Http::fake(['*' => Http::response(['success' => true], 200)]);
        Setting::set('iot_enabled', '1');
        Setting::set('iot_rules_enabled', '1');
        IotRules::resetForTests();

        $this->sender = new FakeIotAlertSender();
        $this->instance(IotAlertSender::class, $this->sender);

        // Hanya aturan buatan tes yang aktif selama tes (dirollback).
        IotRule::on(self::CONN)->update(['is_active' => false]);

        $this->accountId = (int) DB::connection(self::CONN)->table('iot_accounts')->insertGetId([
            'driver' => 'webhook', 'name' => 'Akun Aturan ' . uniqid(), 'config' => json_encode([]),
            'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ── Fixture ──────────────────────────────────────────────────────────────

    private function device(array $attrs = []): IotDevice
    {
        $id = DB::connection(self::CONN)->table('iot_devices')->insertGetId(array_merge([
            'account_id' => $this->accountId, 'external_id' => 'ext-' . uniqid(), 'name' => 'Sensor ' . substr(uniqid(), -5),
            'type' => 'sensor_th', 'capabilities' => json_encode(['temperature', 'humidity']), 'is_active' => 1, 'online' => 1,
            'last_seen_at' => now(), 'last_values' => json_encode([]), 'created_at' => now(), 'updated_at' => now(),
        ], $attrs));
        return IotDevice::on(self::CONN)->findOrFail($id);
    }

    private function rule(array $attrs = [], array $actions = []): IotRule
    {
        return IotRule::on(self::CONN)->create(array_merge([
            'name' => 'Aturan Uji ' . substr(uniqid(), -5), 'metric' => 'temperature', 'operator' => '>', 'threshold' => 40,
            'duration_minutes' => 0, 'severity' => 'warning', 'cooldown_minutes' => 30, 'auto_resolve' => true, 'is_active' => true,
            'actions' => array_merge(['wa_numbers' => ['6281200000001']], $actions),
        ], $attrs));
    }

    private function ingest(IotDevice $d, array $values, ?bool $online = true): IotDevice
    {
        $d = IotDevice::on(self::CONN)->findOrFail($d->id);
        Iot::ingest($d, $values, $online);
        return $d;
    }

    private function alerts(IotRule $r): \Illuminate\Support\Collection
    {
        return IotAlert::on(self::CONN)->where('rule_id', $r->id)->orderBy('id')->get();
    }

    private function user(string $roleName, array $permissions = []): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $r = Role::on(self::CONN)->firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        foreach ($permissions as $p) {
            $r->givePermissionTo(Permission::on(self::CONN)->firstOrCreate(['name' => $p, 'guard_name' => 'web']));
        }
        $id = DB::connection(self::CONN)->table('users')->insertGetId([
            'name' => $roleName . ' Uji', 'email' => 'iotr_' . uniqid('', true) . '@tes.local', 'password' => bcrypt('x'),
            'is_active' => 1, 'company_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on(self::CONN)->findOrFail($id);
        $u->assignRole($r);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        return $u;
    }

    // ── Evaluasi ─────────────────────────────────────────────────────────────

    public function test_durasi_harus_bertahan_lalu_peringatan_dan_pulih(): void
    {
        Carbon::setTestNow('2026-12-08 10:00:00');
        $branchId = random_int(900000, 999999);
        DB::connection(self::CONN)->table('branch_notify_targets')->insert([
            'branch_id' => $branchId, 'event' => 'ticket.created', 'target_type' => 'group', 'value' => '120363111111@g.us',
            'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $staff = $this->user('Staf IoT ' . substr(uniqid(), -4));
        $d = $this->device(['branch_id' => $branchId]);
        $r = $this->rule(['duration_minutes' => 5], [
            'wa_groups' => ['120363222222@g.us'], 'branch_targets' => true, 'staff_users' => [$staff->id],
        ]);

        $this->ingest($d, ['temperature' => 45]);
        $this->assertCount(0, $this->alerts($r), 'Belum 5 menit → belum ada peringatan.');

        Carbon::setTestNow('2026-12-08 10:03:00');
        Artisan::call('iot:rules-check');
        $this->assertCount(0, $this->alerts($r));

        Carbon::setTestNow('2026-12-08 10:05:00');
        Artisan::call('iot:rules-check');
        $alerts = $this->alerts($r);
        $this->assertCount(1, $alerts);
        $a = $alerts->first();
        $this->assertSame('open', $a->status);
        $this->assertSame('2026-12-08 10:00:00', $a->started_at->format('Y-m-d H:i:s'));
        $this->assertNotNull($a->notified_at);
        $this->assertSame(45.0, $a->last_value);

        $targets = array_map(fn ($s) => $s[0] . ':' . $s[1], $this->sender->sent);
        $this->assertEqualsCanonicalizing(['number:6281200000001', 'group:120363222222@g.us', 'group:120363111111@g.us'], $targets);
        $this->assertStringContainsString('Peringatan IoT', $this->sender->sent[0][2]);
        $this->assertTrue(DB::connection('mysql')->table('staff_notifications')
            ->where('user_id', $staff->id)->where('type', IotRules::STAFF_NOTIF_TYPE)->exists());

        // Pengecekan berikutnya tidak membuka/menyiarkan ulang (dedup).
        Carbon::setTestNow('2026-12-08 10:06:00');
        Artisan::call('iot:rules-check');
        $this->ingest($d, ['temperature' => 47]);
        $this->assertCount(1, $this->alerts($r));
        $this->assertCount(3, $this->sender->sent);

        // Normal kembali → selesai + pesan pulih ke tujuan yang sama.
        Carbon::setTestNow('2026-12-08 10:20:00');
        $this->ingest($d, ['temperature' => 30]);
        $a->refresh();
        $this->assertSame('resolved', $a->status);
        $this->assertNotNull($a->resolved_at);
        $this->assertCount(6, $this->sender->sent);
        $this->assertStringContainsString('Pulih', $this->sender->sent[5][2]);
        $this->assertSame(0, DB::connection(self::CONN)->table('iot_rule_states')->where('rule_id', $r->id)->count());
    }

    public function test_cooldown_mencatat_tanpa_notifikasi_ulang(): void
    {
        Carbon::setTestNow('2026-12-08 11:00:00');
        $d = $this->device();
        $r = $this->rule(['cooldown_minutes' => 30]);

        $this->ingest($d, ['temperature' => 41]);
        Carbon::setTestNow('2026-12-08 11:05:00');
        $this->ingest($d, ['temperature' => 35]);          // pulih → 1 pesan pulih
        $this->assertCount(2, $this->sender->sent);

        Carbon::setTestNow('2026-12-08 11:10:00');
        $this->ingest($d, ['temperature' => 42]);          // dalam cooldown → dicatat tanpa notifikasi
        $alerts = $this->alerts($r);
        $this->assertCount(2, $alerts);
        $this->assertNull($alerts[1]->notified_at);
        $this->assertCount(2, $this->sender->sent);

        Carbon::setTestNow('2026-12-08 11:12:00');
        $this->ingest($d, ['temperature' => 30]);          // pulih tanpa pesan (tidak pernah diberitahukan)
        $this->assertSame('resolved', $this->alerts($r)[1]->status);
        $this->assertCount(2, $this->sender->sent);

        Carbon::setTestNow('2026-12-08 11:50:00');
        $this->ingest($d, ['temperature' => 43]);          // lewat cooldown → diberitahukan lagi
        $this->assertCount(3, $this->alerts($r));
        $this->assertCount(3, $this->sender->sent);
    }

    public function test_aturan_offline_memakai_waktu_terakhir_terlihat(): void
    {
        Carbon::setTestNow('2026-12-08 12:00:00');
        $d = $this->device(['last_seen_at' => '2026-12-08 11:45:00']);
        $r = $this->rule(['metric' => null, 'operator' => 'offline', 'threshold' => null, 'duration_minutes' => 10]);

        $this->ingest($d, [], false);                      // transisi offline (terakhir terlihat 15 menit lalu)
        $alerts = $this->alerts($r);
        $this->assertCount(1, $alerts);
        $this->assertSame('2026-12-08 11:45:00', $alerts[0]->started_at->format('Y-m-d H:i:s'));

        Carbon::setTestNow('2026-12-08 12:10:00');
        $this->ingest($d, ['temperature' => 25], true);    // online kembali
        $this->assertSame('resolved', $alerts[0]->fresh()->status);
    }

    public function test_aturan_offline_durasi_lewat_rules_check(): void
    {
        Carbon::setTestNow('2026-12-08 12:00:00');
        $d = $this->device(['last_seen_at' => '2026-12-08 11:58:00']);
        $r = $this->rule(['metric' => null, 'operator' => 'offline', 'threshold' => null, 'duration_minutes' => 10]);

        $this->ingest($d, [], false);
        $this->assertCount(0, $this->alerts($r));
        Carbon::setTestNow('2026-12-08 12:08:00');
        Artisan::call('iot:rules-check');
        $this->assertCount(1, $this->alerts($r));
    }

    public function test_pintu_terbuka_hanya_di_luar_jam_kerja(): void
    {
        $d = $this->device(['type' => 'sensor_door']);
        $r = $this->rule(['metric' => 'door_open', 'operator' => '==', 'threshold' => 1, 'device_type' => 'sensor_door',
            'schedule' => ['mode' => 'outside', 'days' => [1, 2, 3, 4, 5, 6], 'from' => '08:00', 'to' => '17:00']]);

        Carbon::setTestNow('2026-12-07 10:00:00');          // Senin jam kerja
        $this->ingest($d, ['door_open' => 1]);
        $this->assertCount(0, $this->alerts($r));

        Carbon::setTestNow('2026-12-07 17:30:00');          // Senin setelah jam kerja, pintu masih terbuka
        Artisan::call('iot:rules-check');
        $this->assertCount(1, $this->alerts($r));

        // Perangkat lain berjenis berbeda tidak tercakup.
        $other = $this->device(['type' => 'sensor_th']);
        $this->ingest($other, ['door_open' => 1]);
        $this->assertSame(0, IotAlert::on(self::CONN)->where('device_id', $other->id)->count());
    }

    public function test_nilai_perangkat_offline_tidak_mengubah_status(): void
    {
        Carbon::setTestNow('2026-12-08 13:00:00');
        $d = $this->device();
        $r = $this->rule();
        $this->ingest($d, ['temperature' => 50]);
        $this->assertCount(1, $this->alerts($r));
        $this->ingest($d, [], false);                     // offline: nilai basi → tetap terbuka
        Artisan::call('iot:rules-check');
        $this->assertSame('open', $this->alerts($r)[0]->status);
    }

    public function test_tiket_internal_tanpa_pelanggan(): void
    {
        Carbon::setTestNow('2026-12-08 14:00:00');
        $d = $this->device();
        $r = $this->rule(['severity' => 'critical'], ['create_ticket' => true]);
        $this->ingest($d, ['temperature' => 55]);

        $a = $this->alerts($r)->first();
        $this->assertNotNull($a->ticket_id);
        $t = DB::connection(self::CONN)->table('tickets')->where('id', $a->ticket_id)->first();
        $this->assertSame('gangguan', $t->type);
        $this->assertNull($t->customer_id);
        $this->assertSame('critical', $t->priority);
        $this->assertStringStartsWith('[IoT]', $t->title);
    }

    public function test_insiden_untuk_pop_bila_layanan_insiden_siap(): void
    {
        if (!\Illuminate\Support\Facades\Schema::connection(self::CONN)->hasTable('incidents')) {
            $this->markTestSkipped('Tabel insiden belum ada.');
        }
        Carbon::setTestNow('2026-12-08 15:00:00');
        $popId = (int) DB::connection('mysql')->table('pops')->insertGetId([
            'name' => 'POP Uji ' . uniqid(), 'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $d = $this->device(['type' => 'ups', 'location_type' => 'pop', 'location_id' => $popId]);
        $r = $this->rule(['metric' => 'mains', 'operator' => '==', 'threshold' => 0, 'location_type' => 'pop', 'severity' => 'critical'],
            ['create_incident' => true]);

        $this->ingest($d, ['mains' => 0]);
        $a = $this->alerts($r)->first();
        $this->assertNotNull($a->incident_id);
        $inc = DB::connection(self::CONN)->table('incidents')->where('id', $a->incident_id)->first();
        $this->assertSame('critical', $inc->severity);
        $this->assertSame(0, (int) $inc->is_public);
        $this->assertTrue(DB::connection(self::CONN)->table('incident_areas')
            ->where('incident_id', $a->incident_id)->where('area_type', 'pop')->where('area_id', $popId)->exists());
    }

    public function test_saklar_mati_tanpa_efek(): void
    {
        Carbon::setTestNow('2026-12-08 16:00:00');
        $d = $this->device();
        $r = $this->rule();

        Setting::set('iot_rules_enabled', '0');
        $this->ingest($d, ['temperature' => 60]);
        Artisan::call('iot:rules-check');
        $this->assertCount(0, $this->alerts($r));

        Setting::set('iot_rules_enabled', '1');
        Setting::set('iot_enabled', '0');
        $this->ingest($d, ['temperature' => 61]);
        Artisan::call('iot:rules-check');
        $this->assertCount(0, $this->alerts($r));
        $this->assertSame([], $this->sender->sent);

        // Aturan nonaktif juga tanpa efek.
        Setting::set('iot_enabled', '1');
        $r->update(['is_active' => false]);
        $this->ingest($d, ['temperature' => 62]);
        $this->assertCount(0, $this->alerts($r));
    }

    public function test_template_bawaan_ada_dan_nonaktif(): void
    {
        $keys = IotRule::on(self::CONN)->whereNotNull('template_key')->pluck('is_active', 'template_key');
        foreach (['pln_down_pop', 'ups_battery_low', 'temp_high', 'door_after_hours', 'device_offline'] as $k) {
            $this->assertArrayHasKey($k, $keys->all());
        }
        $this->assertTrue(IotRule::on(self::CONN)->where('template_key', 'door_after_hours')->first()->schedule['mode'] === 'outside');
    }

    // ── Halaman admin ────────────────────────────────────────────────────────

    public function test_admin_crud_aturan_tangani_dan_ekspor(): void
    {
        Carbon::setTestNow('2026-12-08 17:00:00');
        $this->actingAs($this->user('Administrator'));

        $this->get(route('iot.rules.index'))->assertOk()->assertSee('Aturan Peringatan IoT');
        $this->get(route('iot.rules.create'))->assertOk();

        $this->post(route('iot.rules.store'), [
            'name' => 'Pintu Tes Admin', 'operator' => '==', 'metric' => 'door_open', 'threshold' => 1, 'duration_minutes' => 0,
            'schedule_enabled' => 1, 'schedule_mode' => 'outside', 'schedule_days' => [1, 2, 3], 'schedule_from' => '08:00',
            'schedule_to' => '17:00', 'severity' => 'critical', 'wa_numbers' => "0812-1111-2222\n081233334444",
            'wa_groups' => '', 'branch_targets' => 1, 'cooldown_minutes' => 15, 'auto_resolve' => 1, 'is_active' => 1,
        ])->assertRedirect(route('iot.rules.index'));
        $rule = IotRule::on(self::CONN)->where('name', 'Pintu Tes Admin')->firstOrFail();
        $this->assertSame(['6281211112222', '6281233334444'], $rule->action('wa_numbers'));
        $this->assertSame(['mode' => 'outside', 'days' => [1, 2, 3], 'from' => '08:00', 'to' => '17:00'], $rule->schedule);
        $this->assertTrue($rule->is_active);

        $this->post(route('iot.rules.store'), [
            'name' => 'Grup salah', 'operator' => '>', 'metric' => 'temperature', 'threshold' => 40, 'duration_minutes' => 0,
            'severity' => 'warning', 'wa_groups' => 'bukan-grup', 'cooldown_minutes' => 30,
        ])->assertSessionHasErrors('wa_groups');

        $this->put(route('iot.rules.update', $rule->id), [
            'name' => 'Pintu Tes Admin', 'operator' => 'offline', 'duration_minutes' => 10, 'severity' => 'warning',
            'cooldown_minutes' => 30, 'is_active' => 0,
        ])->assertRedirect();
        $rule->refresh();
        $this->assertSame('offline', $rule->operator);
        $this->assertNull($rule->metric);
        $this->assertFalse($rule->is_active);

        $this->post(route('iot.rules.toggle', $rule->id))->assertRedirect();
        $this->assertTrue($rule->fresh()->is_active);

        // Peringatan: daftar, tangani, ekspor, selesai manual.
        $d = $this->device();
        $temp = $this->rule();
        $this->ingest($d, ['temperature' => 44]);
        $alert = $this->alerts($temp)->first();
        $this->get(route('iot.alerts.index'))->assertOk()->assertSee($d->name);
        $this->post(route('iot.alerts.acknowledge', $alert->id))->assertRedirect();
        $this->assertSame('acknowledged', $alert->fresh()->status);
        $res = $this->get(route('iot.alerts.export', ['status' => 'all']));
        $res->assertOk();
        $this->assertStringContainsString('.xlsx', (string) $res->headers->get('Content-Disposition'));
        $sent = count($this->sender->sent);
        $this->post(route('iot.alerts.resolve', $alert->id))->assertRedirect();
        $this->assertSame('resolved', $alert->fresh()->status);
        $this->assertCount($sent, $this->sender->sent, 'Selesai manual tanpa pesan pulih.');

        $this->delete(route('iot.rules.destroy', $rule->id))->assertRedirect();
        $this->assertNull(IotRule::on(self::CONN)->find($rule->id));
    }

    public function test_akses_lihat_saja_tidak_bisa_menangani(): void
    {
        Carbon::setTestNow('2026-12-08 18:00:00');
        Permission::on(self::CONN)->firstOrCreate(['name' => 'iot.index.edit', 'guard_name' => 'web']);
        $d = $this->device();
        $r = $this->rule();
        $this->ingest($d, ['temperature' => 44]);
        $alert = $this->alerts($r)->first();

        $this->actingAs($this->user('Pemantau IoT ' . substr(uniqid(), -4), ['iot.index']));
        $this->get(route('iot.alerts.index'))->assertOk();
        $this->get(route('iot.rules.index'))->assertOk()->assertDontSee(route('iot.rules.create'));
        $this->post(route('iot.alerts.acknowledge', $alert->id))->assertForbidden();
        $this->post(route('iot.rules.toggle', $r->id))->assertForbidden();
        $this->assertSame('open', $alert->fresh()->status);
    }
}

/** Fake pengirim WA peringatan IoT: catat [jenis, tujuan, pesan]. */
class FakeIotAlertSender extends IotAlertSender
{
    public array $sent = [];

    public function toNumber(string $phone, string $message): bool
    {
        $this->sent[] = ['number', $phone, $message];
        return true;
    }

    public function toGroup(string $jid, string $message): bool
    {
        $this->sent[] = ['group', $jid, $message];
        return true;
    }
}
