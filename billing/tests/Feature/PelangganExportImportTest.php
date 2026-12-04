<?php

namespace Tests\Feature;

use App\Imports\CustomerGroupMemberImport;
use App\Models\CustomerGroup;
use App\Models\User;
use App\Support\DataTransfer\Registry;
use App\Support\Features\Churn\TerminationCredit;
use App\Support\Features\Csat;
use App\Support\Features\CustomerGroups;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * Ekspor & impor modul Pelanggan & Penjualan (1.0.62):
 *  - Ekspor Excel: Survei Kepuasan (csat.export), Akun Induk (customer-groups.export + export-statement),
 *    Request Pemasangan (installation-requests.export), Kredit Berhenti (termination-credits.export).
 *  - User dengan nominal disensor diblokir GuardNominalExport.
 *  - Import keanggotaan Akun Induk (registry 'akun-induk-anggota'): buat/perbarui akun induk, tambah anggota,
 *    idempoten, tolak anggota akun induk lain / pelanggan tak dikenal / mode tak valid.
 */
class PelangganExportImportTest extends IntegrasiTestCase
{
    private const CONN = 'mysql';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        $this->travelTo(Carbon::parse('2026-11-27 10:00:00'));
    }

    private function makeAdmin(bool $hideNominal = false): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $r = Role::on('mysql')->firstOrCreate(['name' => 'Administrator', 'guard_name' => 'web']);
        $id = DB::connection('mysql')->table('users')->insertGetId([
            'name' => 'Admin Ekspor Pelanggan', 'email' => 'pel_' . uniqid() . '@tes.local', 'password' => bcrypt('x'),
            'company_id' => 1, 'hide_nominal' => $hideNominal, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on('mysql')->findOrFail($id);
        $u->assignRole($r);
        return $u;
    }

    private function assertXlsx($res, string $prefix): void
    {
        $res->assertOk();
        $this->assertStringContainsString($prefix, (string) $res->headers->get('content-disposition'));
        $this->assertStringContainsString('.xlsx', (string) $res->headers->get('content-disposition'));
    }

    /** Baris import seperti hasil WithHeadingRow (Collection per baris). */
    private function rows(array $rows): Collection
    {
        return collect($rows)->map(fn ($r) => collect($r));
    }

    // ── Ekspor ──────────────────────────────────────────────────────────────

    public function test_ekspor_survei_kepuasan(): void
    {
        if (!Csat::ready(self::CONN)) $this->markTestSkipped('Tabel customer_surveys belum ada.');
        $c = $this->insertCustomer(self::CONN, ['name' => 'Survei Ekspor Uji']);
        DB::connection(self::CONN)->table('customer_surveys')->insert([
            ['kind' => 'csat', 'token' => str_repeat('a', 30) . uniqid(), 'ticket_type' => 'gangguan', 'customer_id' => $c,
             'name' => 'Survei Ekspor Uji', 'sent_at' => now()->subDay(), 'responded_at' => now(), 'rating' => 2,
             'comment' => 'Lambat', 'created_at' => now()->subDay(), 'updated_at' => now()],
            ['kind' => 'nps', 'token' => str_repeat('b', 30) . uniqid(), 'ticket_type' => null, 'customer_id' => $c,
             'name' => 'Survei Ekspor Uji', 'sent_at' => now()->subDay(), 'responded_at' => now(), 'nps_score' => 9,
             'comment' => null, 'created_at' => now()->subDay(), 'updated_at' => now()],
        ]);

        $this->actingAs($this->makeAdmin());
        $this->get(route('csat.index'))->assertOk()->assertSee('Ekspor Excel');
        $this->assertXlsx($this->get(route('csat.export', ['type' => 'gangguan', 'from' => '2026-11-01', 'to' => '2026-11-30'])), 'survei-kepuasan-');
    }

    public function test_ekspor_akun_induk_dan_tagihan_gabungan(): void
    {
        if (!CustomerGroups::ready(self::CONN)) $this->markTestSkipped('Tabel Akun Induk belum ada.');
        $g = CustomerGroup::on(self::CONN)->create(['name' => 'Ekspor Akun Uji ' . uniqid(), 'billing_mode' => 'consolidated', 'notify_members' => true]);
        $c = $this->insertCustomer(self::CONN, ['name' => 'Anggota Ekspor Uji']);
        CustomerGroups::addMembers($g, [$c]);
        $this->insertInvoice(self::CONN, $c, ['invoice_number' => 'INV-PEL-' . random_int(100000, 999999),
            'period_start' => '2026-11-01', 'period_end' => '2026-11-30', 'invoice_date' => '2026-11-01', 'due_date' => '2026-11-10']);

        $this->actingAs($this->makeAdmin());
        $this->get(route('customer-groups.index'))->assertOk()->assertSee('Ekspor Excel')->assertSee('form-imp-akun-induk-anggota');
        $this->assertXlsx($this->get(route('customer-groups.export', ['q' => 'Ekspor Akun Uji'])), 'akun-induk-');
        $this->get(route('customer-groups.show', [$g, 'period' => '2026-11']))->assertOk()
            ->assertSee(route('customer-groups.export-statement', [$g, 'period' => '2026-11']), false);
        $this->assertXlsx($this->get(route('customer-groups.export-statement', [$g, 'period' => '2026-11'])), 'tagihan-gabungan-');
    }

    public function test_ekspor_request_pemasangan(): void
    {
        DB::connection('mysql')->table('installation_requests')->insert([
            'name' => 'Calon Ekspor Uji', 'address' => 'Jl. Uji 1', 'whatsapp' => '081200001111',
            'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($this->makeAdmin());
        $this->get(route('installation-requests.index'))->assertOk()->assertSee('Ekspor Excel');
        $this->assertXlsx($this->get(route('installation-requests.export', ['search' => 'Calon Ekspor', 'status' => 'pending'])), 'request-pemasangan-');
        $this->assertXlsx($this->get(route('installation-requests.export')), 'request-pemasangan-');
    }

    public function test_ekspor_kredit_berhenti(): void
    {
        if (!TerminationCredit::ready(self::CONN)) $this->markTestSkipped('Tabel termination_credits belum ada.');
        $c = $this->insertCustomer(self::CONN, ['name' => 'Kredit Ekspor Uji']);
        DB::connection(self::CONN)->table('termination_credits')->insert([
            'customer_id' => $c, 'stop_date' => '2026-11-20', 'period_start' => '2026-11-01', 'period_end' => '2026-11-30',
            'total_days' => 30, 'days_unused' => 10, 'base_amount' => 300000, 'amount' => 100000, 'status' => 'pending',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($this->makeAdmin());
        $this->get(route('termination-credits.index'))->assertOk()->assertSee('Ekspor Excel');
        $this->assertXlsx($this->get(route('termination-credits.export', ['status' => 'semua'])), 'kredit-berhenti-semua-');
    }

    public function test_sensor_nominal_memblokir_ekspor(): void
    {
        $this->actingAs($this->makeAdmin(hideNominal: true));
        $this->get(route('installation-requests.export'))->assertRedirect();
        $this->get(route('customer-groups.export'))->assertRedirect();
        $this->get(route('csat.export'))->assertRedirect();
        $this->get(route('termination-credits.export'))->assertRedirect();
        $this->get(route('installation-requests.index'))->assertOk()->assertDontSee('Ekspor Excel');
    }

    // ── Import keanggotaan Akun Induk ───────────────────────────────────────

    public function test_registry_akun_induk_anggota(): void
    {
        $t = Registry::get('akun-induk-anggota');
        $this->assertNotNull($t);
        $this->assertSame('billing', $t['group']);
        $this->assertSame(CustomerGroupMemberImport::class, $t['import']);
        $this->assertIsObject(($t['template'])());
        $this->assertIsObject(($t['export'])());

        $this->actingAs($this->makeAdmin());
        $this->assertXlsx($this->get(route('settings.import.template', 'akun-induk-anggota')), 'template-akun-induk-anggota');
        $this->assertXlsx($this->get(route('settings.import.export', 'akun-induk-anggota')), 'data-akun-induk-anggota-');
    }

    public function test_import_anggota_akun_induk_upsert_dan_validasi(): void
    {
        if (!CustomerGroups::ready(self::CONN)) $this->markTestSkipped('Tabel Akun Induk belum ada.');
        $name = 'Kos Import Uji ' . uniqid();
        $c1 = $this->insertCustomer(self::CONN, ['name' => 'Import Kamar 1']);
        $c2 = $this->insertCustomer(self::CONN, ['name' => 'Import Kamar 2']);
        $c3 = $this->insertCustomer(self::CONN, ['name' => 'Import Kamar 3']);
        $code = fn (int $id) => DB::connection(self::CONN)->table('customers')->where('id', $id)->value('customer_id');

        $other = CustomerGroup::on(self::CONN)->create(['name' => 'Akun Lain Uji ' . uniqid(), 'billing_mode' => 'separate', 'notify_members' => true]);
        CustomerGroups::addMembers($other, [$c3]);

        $imp = new CustomerGroupMemberImport();
        $imp->collection($this->rows([
            ['akun_induk' => $name, 'customer_id' => $code($c1), 'mode_tagihan' => 'gabungan', 'kirim_wa_anggota' => 'tidak',
             'nama_pic' => 'Bu Kos', 'telepon_pic' => '081233334444'],
            ['akun_induk' => mb_strtoupper($name), 'customer_id' => $code($c2)],       // nama beda huruf → akun induk sama
            ['akun_induk' => $name, 'customer_id' => $code($c3)],                       // anggota akun induk lain → ditolak
            ['akun_induk' => $name, 'customer_id' => 'TIDAK-ADA-999'],                  // pelanggan tak dikenal
            ['akun_induk' => $name, 'customer_id' => $code($c1), 'mode_tagihan' => 'bulanan'], // mode tak valid
            ['akun_induk' => '', 'customer_id' => $code($c2)],                          // akun induk wajib
        ]));

        $this->assertSame(2, $imp->imported);
        $this->assertSame(4, $imp->skipped);
        $this->assertCount(4, $imp->errors);
        $this->assertStringContainsString('sudah anggota akun induk', implode(' | ', $imp->errors));
        $this->assertStringContainsString('tidak ditemukan', implode(' | ', $imp->errors));

        $g = CustomerGroup::on(self::CONN)->where('name', $name)->firstOrFail();
        $this->assertSame('consolidated', $g->billing_mode);
        $this->assertFalse($g->notify_members);
        $this->assertSame('Bu Kos', $g->pic_name);
        $members = DB::connection(self::CONN)->table('customer_group_members')->where('group_id', $g->id)->pluck('customer_id')->map(fn ($v) => (int) $v)->sort()->values()->all();
        $this->assertSame([$c1, $c2], $members);
        $this->assertSame((int) $other->id, (int) DB::connection(self::CONN)->table('customer_group_members')->where('customer_id', $c3)->value('group_id'));

        // Import ulang (idempoten) + perbarui data akun induk: tidak ada anggota/akun induk ganda.
        $imp2 = new CustomerGroupMemberImport();
        $imp2->collection($this->rows([
            ['akun_induk' => $name, 'customer_id' => $code($c1), 'mode_tagihan' => 'terpisah', 'nama_pic' => 'Pak Kos'],
            ['akun_induk' => $name, 'customer_id' => $code($c2)],
        ]));
        $this->assertSame(0, $imp2->imported);
        $this->assertSame(1, $imp2->updated);
        $this->assertSame(2, $imp2->skipped);
        $this->assertSame([], $imp2->errors);
        $this->assertSame(1, CustomerGroup::on(self::CONN)->where('name', $name)->count());
        $g->refresh();
        $this->assertSame('separate', $g->billing_mode);
        $this->assertSame('Pak Kos', $g->pic_name);
        $this->assertSame(2, DB::connection(self::CONN)->table('customer_group_members')->where('group_id', $g->id)->count());
    }
}
