<?php

namespace Tests\Feature;

use App\Models\BranchNotifyTarget;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Features\Branch\BranchAccess;
use App\Support\Features\Branch\BranchNotify;
use App\Support\Features\Branch\BranchNotifySender;
use App\Support\Features\Branch\BranchStaff;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * MULTI CABANG — Operasional per cabang: urutan/penyaringan teknisi per cabang (non-ketat & ketat),
 * penyaringan query modul aplikasi staf untuk user token, notifikasi WA per cabang (tiket baru,
 * pembayaran, gabungan pelanggan baru, overdue lewat command, dedup), saklar mati = tanpa efek,
 * admin tujuan notifikasi (validasi grup/nomor).
 */
class BranchOpsTest extends IntegrasiTestCase
{
    private const CONN = 'mysql';
    private static bool $tablesReady = false;

    private int $branchA;
    private int $branchB;
    private string $tag;
    private FakeBranchNotifySender $sender;

    /** Tabel fitur dibuat SEBELUM transaksi tes dimulai (DDL MySQL = implicit commit). */
    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$tablesReady) {
            $files = [
                $app->databasePath('migrations/2026_12_07_100000_create_branches_tables.php'),
                $app->databasePath('migrations/2026_12_07_100100_add_branch_id_columns.php'),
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
        if (!BranchAccess::ready(self::CONN) || !BranchNotify::ready(self::CONN)) {
            $this->markTestSkipped('Migration Multi Cabang belum dijalankan.');
        }
        Http::fake(['*' => Http::response(['success' => true], 200)]);
        Setting::set('branch_enabled', '1');
        Setting::set('branch_unassigned_sees_all', '1');
        Setting::set('branch_strict_technicians', '0');
        Setting::set('branch_notify_enabled', '1');
        Setting::set('branch_notify_overdue_hours', '24');
        BranchNotify::resetForTests();

        $this->sender = new FakeBranchNotifySender();
        $this->instance(BranchNotifySender::class, $this->sender);

        $this->tag = 'OPS' . substr(uniqid(), -6);
        $this->branchA = $this->branch('Cabang Barat');
        $this->branchB = $this->branch('Cabang Timur');
    }

    // ── Fixture ──────────────────────────────────────────────────────────────

    private function branch(string $name): int
    {
        return (int) DB::connection(self::CONN)->table('branches')->insertGetId([
            'code' => 'B' . random_int(100000, 999999), 'name' => $name . ' ' . $this->tag,
            'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function customer(?int $branchId, string $label): int
    {
        return $this->insertCustomer(self::CONN, [
            'name' => $this->tag . ' ' . $label, 'branch_id' => $branchId, 'whatsapp' => '081234567890',
        ]);
    }

    private function ticket(int $customerId, array $attrs = []): int
    {
        return (int) DB::connection(self::CONN)->table('tickets')->insertGetId(array_merge([
            'ticket_number' => 'TKT-' . $this->tag . random_int(1000, 9999), 'customer_id' => $customerId,
            'title' => $this->tag . ' Gangguan', 'priority' => 'medium', 'status' => 'open',
            'created_at' => now(), 'updated_at' => now(),
        ], $attrs));
    }

    private function user(string $roleName): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $r = Role::on(self::CONN)->firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        $id = DB::connection(self::CONN)->table('users')->insertGetId([
            'name' => 'Ops ' . substr(uniqid(), -5), 'email' => 'ops_' . uniqid('', true) . '@tes.local',
            'password' => bcrypt('x'), 'is_active' => 1, 'company_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on(self::CONN)->findOrFail($id);
        $u->assignRole($r);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        return $u;
    }

    private function target(int $branchId, string $event, string $type = 'number', ?string $value = null): BranchNotifyTarget
    {
        return BranchNotifyTarget::on(self::CONN)->create([
            'branch_id' => $branchId, 'event' => $event, 'target_type' => $type,
            'value' => $value ?? ($type === 'group' ? '120363' . random_int(100000, 999999) . '@g.us' : '62812' . random_int(1000000, 9999999)),
            'is_active' => true,
        ]);
    }

    private function techs(array $ids): \Illuminate\Support\Collection
    {
        return collect($ids)->map(fn ($id) => (object) ['id' => $id, 'name' => 'Teknisi ' . $id]);
    }

    // ── Teknisi per cabang ─────────────────────────────────────────────────────

    public function test_teknisi_cabang_di_atas_dan_mode_ketat_hanya_cabang(): void
    {
        $t1 = $this->user('Staf Ops Uji');
        $t2 = $this->user('Staf Ops Uji');
        $t3 = $this->user('Staf Ops Uji');
        BranchAccess::syncUserBranches($t3, [$this->branchA], self::CONN);

        $list = $this->techs([$t1->id, $t2->id, $t3->id]);
        $this->assertSame([$t3->id, $t1->id, $t2->id], BranchStaff::arrange($list, $this->branchA)->pluck('id')->all());
        $this->assertSame([$t3->id], BranchStaff::preferred($list, $this->branchA)->pluck('id')->all());

        // Cabang tanpa teknisi → daftar utuh (penugasan tidak buntu).
        $this->assertSame([$t1->id, $t2->id, $t3->id], BranchStaff::arrange($list, $this->branchB)->pluck('id')->all());

        Setting::set('branch_strict_technicians', '1');
        $this->assertSame([$t3->id], BranchStaff::arrange($list, $this->branchA)->pluck('id')->all());

        // Fitur mati → urutan asli.
        Setting::set('branch_enabled', '0');
        $this->assertNull(BranchStaff::technicianIdsFor($this->branchA));
        $this->assertSame([$t1->id, $t2->id, $t3->id], BranchStaff::arrange($list, $this->branchA)->pluck('id')->all());
    }

    public function test_cabang_tiket_dari_pelanggan_dan_opsi_aplikasi_staf(): void
    {
        $c = $this->customer($this->branchA, 'Alfa');
        $tk = Ticket::on(self::CONN)->findOrFail($this->ticket($c));
        $this->assertSame($this->branchA, BranchStaff::branchIdForTicket($tk));
        $this->assertSame($this->branchA, BranchStaff::branchIdForCustomer($c));

        $staff = $this->user('Staf Ops Uji');
        $tech = $this->user('Staf Ops Uji');
        BranchAccess::syncUserBranches($staff, [$this->branchA], self::CONN);
        BranchAccess::syncUserBranches($tech, [$this->branchA], self::CONN);

        $opts = [999999001 => 'Lain', $tech->id => 'Teknisi Cabang'];
        $this->assertSame([$tech->id, 999999001], array_keys(BranchStaff::arrangeOptions($opts, $staff)));
        Setting::set('branch_strict_technicians', '1');
        $this->assertSame([$tech->id], array_keys(BranchStaff::arrangeOptions($opts, $staff)));
    }

    // ── Aplikasi staf: penyaringan query modul ──────────────────────────────────

    public function test_query_modul_staf_disaring_cabang_user_token(): void
    {
        $ca = $this->customer($this->branchA, 'Alfa');
        $cb = $this->customer($this->branchB, 'Bravo');
        $this->insertInvoice(self::CONN, $ca, ['invoice_number' => 'INV-' . $this->tag . 'A']);
        $this->insertInvoice(self::CONN, $cb, ['invoice_number' => 'INV-' . $this->tag . 'B']);
        $this->ticket($ca, ['title' => $this->tag . ' A']);
        $this->ticket($cb, ['title' => $this->tag . ' B']);

        $u = $this->user('Staf Ops Uji');
        BranchAccess::syncUserBranches($u, [$this->branchA], self::CONN);

        $names = BranchStaff::scopeModuleQuery(Customer::on(self::CONN)->where('name', 'like', $this->tag . '%'), $u)->pluck('id')->all();
        $this->assertSame([$ca], array_map('intval', $names));

        $inv = BranchStaff::scopeModuleQuery(Invoice::on(self::CONN)->where('invoice_number', 'like', 'INV-' . $this->tag . '%'), $u)->pluck('customer_id')->all();
        $this->assertSame([$ca], array_map('intval', $inv));

        $tix = BranchStaff::scopeModuleQuery(Ticket::on(self::CONN)->where('title', 'like', $this->tag . '%'), $u)->pluck('customer_id')->all();
        $this->assertSame([$ca], array_map('intval', $tix));

        // Administrator → tanpa batas.
        $admin = $this->user('Administrator');
        $this->assertCount(2, BranchStaff::scopeModuleQuery(Customer::on(self::CONN)->where('name', 'like', $this->tag . '%'), $admin)->get());

        // Fitur mati → identik.
        Setting::set('branch_enabled', '0');
        $this->assertCount(2, BranchStaff::scopeModuleQuery(Customer::on(self::CONN)->where('name', 'like', $this->tag . '%'), $u)->get());
    }

    // ── Notifikasi per cabang ─────────────────────────────────────────────────

    public function test_tiket_baru_dikirim_ke_tujuan_cabangnya_sekali(): void
    {
        $ta = $this->target($this->branchA, 'ticket.created', 'group');
        $this->target($this->branchB, 'ticket.created');
        $this->target($this->branchA, 'payment.received'); // event lain tidak ikut

        $tk = Ticket::on(self::CONN)->findOrFail($this->ticket($this->customer($this->branchA, 'Alfa')));
        BranchNotify::ticketCreated($tk);
        BranchNotify::ticketCreated($tk); // dedup

        $this->assertCount(1, $this->sender->sent);
        $this->assertSame(['group', $ta->value], [$this->sender->sent[0][0], $this->sender->sent[0][1]]);
        $this->assertStringContainsString($tk->ticket_number, $this->sender->sent[0][2]);
        $this->assertStringContainsString('Cabang Barat', $this->sender->sent[0][2]);
        $this->assertNotNull($ta->fresh()->last_sent_at);
    }

    public function test_pembayaran_diterima_ke_cabang_pelanggan(): void
    {
        $t = $this->target($this->branchB, 'payment.received');
        $c = $this->customer($this->branchB, 'Bravo');
        $inv = $this->insertInvoice(self::CONN, $c, ['invoice_number' => 'INV-' . $this->tag . 'P']);
        $pid = DB::connection(self::CONN)->table('payments')->insertGetId([
            'payment_number' => 'PAY-' . $this->tag, 'invoice_id' => $inv, 'customer_id' => $c,
            'amount' => 150000, 'method' => 'cash', 'paid_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        BranchNotify::paymentReceived(Payment::on(self::CONN)->findOrFail($pid));

        $this->assertCount(1, $this->sender->sent);
        $this->assertSame(['number', $t->value], [$this->sender->sent[0][0], $this->sender->sent[0][1]]);
        $this->assertStringContainsString('Rp 150.000', $this->sender->sent[0][2]);
        $this->assertStringContainsString('INV-' . $this->tag . 'P', $this->sender->sent[0][2]);
    }

    public function test_pelanggan_baru_massal_digabung_satu_pesan(): void
    {
        $this->target($this->branchA, 'customer.new');
        $items = [];
        foreach (range(1, 5) as $i) {
            $items[] = ['event' => 'customer.new', 'branch_id' => $this->branchA, 'conn' => self::CONN, 'branch' => 'Cabang Barat',
                        'message' => "pesan {$i}", 'line' => "• Pelanggan {$i}", 'dedupe' => "customer:{$this->tag}:{$i}"];
        }
        BranchNotify::process($items);

        $this->assertCount(1, $this->sender->sent);
        $this->assertStringContainsString('Jumlah: *5*', $this->sender->sent[0][2]);
        $this->assertStringContainsString('• Pelanggan 5', $this->sender->sent[0][2]);
    }

    public function test_command_overdue_sekali_per_hari_dan_saklar_mati(): void
    {
        $this->target($this->branchA, 'ticket.overdue');
        $old = $this->ticket($this->customer($this->branchA, 'Alfa'), ['created_at' => now()->subHours(30)]);
        $this->ticket($this->customer($this->branchA, 'Muda'), ['created_at' => now()->subHours(2)]);   // belum overdue
        $this->ticket($this->customer($this->branchB, 'Bravo'), ['created_at' => now()->subHours(30)]); // cabang tanpa tujuan

        Artisan::call('branch:notify-overdue');
        Artisan::call('branch:notify-overdue');

        $this->assertCount(1, $this->sender->sent);
        $num = DB::connection(self::CONN)->table('tickets')->where('id', $old)->value('ticket_number');
        $this->assertStringContainsString($num, $this->sender->sent[0][2]);

        // Saklar mati → tidak ada kiriman baru.
        Setting::set('branch_notify_enabled', '0');
        $tk = Ticket::on(self::CONN)->findOrFail($this->ticket($this->customer($this->branchA, 'Charlie')));
        $this->target($this->branchA, 'ticket.created');
        BranchNotify::ticketCreated($tk);
        $this->assertCount(1, $this->sender->sent);
    }

    // ── Admin tujuan notifikasi ─────────────────────────────────────────────────

    public function test_admin_tambah_tujuan_dan_validasi_grup(): void
    {
        $this->actingAs($this->user('Administrator'));

        $this->from('/cabang')->post(route('branches.notify.store'), [
            'branch_id' => $this->branchA, 'event' => 'ticket.created', 'target_type' => 'number', 'value' => '0812-3456-7890',
        ])->assertRedirect();
        $this->assertTrue(BranchNotifyTarget::on(self::CONN)->where('branch_id', $this->branchA)->where('value', '6281234567890')->exists());

        $this->from('/cabang')->post(route('branches.notify.store'), [
            'branch_id' => $this->branchA, 'event' => 'ticket.created', 'target_type' => 'group', 'value' => 'bukan-grup',
        ])->assertSessionHasErrors('value');

        $this->from('/cabang')->post(route('branches.notify.settings.update'), [
            'branch_strict_technicians' => '1', 'branch_notify_overdue_hours' => 12,
        ])->assertRedirect();
        $this->assertSame('1', (string) Setting::get('branch_strict_technicians'));
        $this->assertSame('0', (string) Setting::get('branch_notify_enabled'));
        $this->assertSame('12', (string) Setting::get('branch_notify_overdue_hours'));
    }
}

/** Fake pengirim WA notifikasi cabang: catat [jenis, tujuan, pesan]. */
class FakeBranchNotifySender extends BranchNotifySender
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
