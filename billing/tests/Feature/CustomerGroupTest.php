<?php

namespace Tests\Feature;

use App\Models\CustomerGroup;
use App\Models\Invoice;
use App\Models\Setting;
use App\Models\User;
use App\Services\WhatsappService;
use App\Support\Features\CustomerGroups;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * Akun Induk: CRUD admin + anggota, rekap tagihan gabungan per periode (total/lunas/sisa), pembayaran
 * gabungan lewat InvoiceService::pay (semua invoice anggota jadi lunas + record Payment), dan penekanan
 * WA invoice anggota (mode gabungan + notify_members=0).
 *
 * Waktu dibekukan 27 Nov 2026; periode uji = 2026-11.
 */
class CustomerGroupTest extends IntegrasiTestCase
{
    private const CONN = 'mysql';

    protected function setUp(): void
    {
        parent::setUp();
        if (!CustomerGroups::ready(self::CONN)) {
            $this->markTestSkipped('Migration Akun Induk belum dijalankan.');
        }
        $this->withoutVite();
        Http::preventStrayRequests();
        $this->travelTo(Carbon::parse('2026-11-27 10:00:00'));
        Setting::set('whatsapp_enabled', '0');
        Setting::set(CustomerGroups::SETTING, '1');
    }

    private function admin(): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $r = Role::on('mysql')->firstOrCreate(['name' => 'Administrator', 'guard_name' => 'web']);
        $id = DB::connection('mysql')->table('users')->insertGetId([
            'name' => 'Admin Akun Induk', 'email' => 'cg_' . uniqid() . '@tes.local',
            'password' => bcrypt('x'), 'company_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on('mysql')->findOrFail($id);
        $u->assignRole($r);
        return $u;
    }

    private function group(array $attrs = []): CustomerGroup
    {
        return CustomerGroup::on(self::CONN)->create(array_merge([
            'name' => 'Kos Melati Uji ' . uniqid(), 'pic_name' => 'Bu Melati', 'pic_phone' => '081234500001',
            'billing_mode' => 'consolidated', 'notify_members' => true,
        ], $attrs));
    }

    private function nov(int $customerId, array $attrs = []): int
    {
        return $this->insertInvoice(self::CONN, $customerId, array_merge([
            'invoice_number' => 'INV-CG-' . random_int(10000000, 99999999),
            'period_start' => '2026-11-01', 'period_end' => '2026-11-30',
            'invoice_date' => '2026-11-01', 'due_date' => '2026-11-10',
        ], $attrs));
    }

    /** 4 anggota: A unpaid 150rb, B lunas 200rb, C partial 100rb (bayar 40rb), D tanpa invoice. Plus invoice di luar periode/cancelled. */
    private function fixture(CustomerGroup $g): array
    {
        $a = $this->insertCustomer(self::CONN, ['name' => 'CG Kamar A']);
        $b = $this->insertCustomer(self::CONN, ['name' => 'CG Kamar B']);
        $c = $this->insertCustomer(self::CONN, ['name' => 'CG Kamar C']);
        $d = $this->insertCustomer(self::CONN, ['name' => 'CG Kamar D']);
        $res = CustomerGroups::addMembers($g, [$a, $b, $c, $d]);
        $this->assertSame(4, $res['added']);

        $inv = [
            'a' => $this->nov($a, ['total_amount' => 150000]),
            'b' => $this->nov($b, ['total_amount' => 200000, 'paid_amount' => 200000, 'status' => 'paid', 'paid_at' => now()]),
            'c' => $this->nov($c, ['total_amount' => 100000, 'paid_amount' => 40000, 'status' => 'partial']),
        ];
        // Di luar periode & dibatalkan → tidak dihitung.
        $this->insertInvoice(self::CONN, $a, ['invoice_number' => 'INV-CG-OKT-' . random_int(1000, 9999),
            'period_start' => '2026-10-01', 'period_end' => '2026-10-31', 'invoice_date' => '2026-10-01',
            'due_date' => '2026-10-10', 'total_amount' => 150000]);
        $this->insertInvoice(self::CONN, $c, ['invoice_number' => 'INV-CG-BTL-' . random_int(1000, 9999),
            'period_start' => '2026-11-15', 'period_end' => '2026-11-30', 'invoice_date' => '2026-11-15',
            'due_date' => '2026-11-20', 'total_amount' => 99000, 'status' => 'cancelled']);
        return ['customers' => compact('a', 'b', 'c', 'd'), 'invoices' => $inv];
    }

    public function test_crud_dan_anggota(): void
    {
        $this->actingAs($this->admin());
        $this->get(route('customer-groups.index'))->assertOk();

        $this->post(route('customer-groups.store'), [
            'name' => 'PT Uji Korporat', 'pic_name' => 'Pak Budi', 'pic_phone' => '081299990000',
            'billing_mode' => 'consolidated', 'notify_members' => '0',
        ])->assertRedirect();
        $g = CustomerGroup::on(self::CONN)->where('name', 'PT Uji Korporat')->firstOrFail();
        $this->assertFalse($g->notify_members);
        $this->assertSame('6281299990000', $g->picWhatsapp());

        $this->from(route('customer-groups.show', $g))->put(route('customer-groups.update', $g), [
            'name' => 'PT Uji Korporat Baru', 'billing_mode' => 'separate', 'notify_members' => '1',
        ])->assertRedirect(route('customer-groups.show', $g));
        $g->refresh();
        $this->assertSame('PT Uji Korporat Baru', $g->name);
        $this->assertSame('separate', $g->billing_mode);
        $this->assertTrue($g->notify_members);

        $c1 = $this->insertCustomer(self::CONN, ['name' => 'CG Cabang Satu']);
        $c2 = $this->insertCustomer(self::CONN, ['name' => 'CG Cabang Dua']);
        $this->from(route('customer-groups.show', $g))->post(route('customer-groups.members.store', $g), ['customer_ids' => [$c1, $c2]])
            ->assertSessionHas('success');
        $this->assertSame(2, $g->members()->count());

        // Pelanggan sudah anggota akun induk lain → dilewati.
        $other = $this->group();
        $this->assertSame(['added' => 0, 'skipped' => ['CG Cabang Satu']], CustomerGroups::addMembers($other, [$c1]));
        $this->assertSame($g->id, CustomerGroups::groupFor(\App\Models\Customer::on(self::CONN)->findOrFail($c1))?->id);

        $this->getJson(route('customer-groups.search-customers', ['q' => 'CG Cabang']))->assertOk()
            ->assertJsonFragment(['name' => 'CG Cabang Satu', 'group' => 'PT Uji Korporat Baru']);
        $this->get(route('customer-groups.show', $g))->assertOk()->assertSee('CG Cabang Dua');
        $this->get(route('customer-groups.print', [$g, 'period' => '2026-11']))->assertOk()->assertSee('TAGIHAN GABUNGAN');

        $this->from(route('customer-groups.show', $g))->delete(route('customer-groups.members.destroy', [$g, $c2]))->assertSessionHas('success');
        $this->assertSame(1, $g->members()->count());

        $this->delete(route('customer-groups.destroy', $g))->assertRedirect(route('customer-groups.index'));
        $this->assertNull(CustomerGroup::on(self::CONN)->find($g->id));
        $this->assertSame(0, DB::connection(self::CONN)->table('customer_group_members')->where('group_id', $g->id)->count());
    }

    public function test_route_admin_butuh_login(): void
    {
        $g = $this->group();
        $this->get(route('customer-groups.index'))->assertRedirect();
        $this->post(route('customer-groups.pay', $g), ['period' => '2026-11', 'method' => 'cash'])->assertRedirect();
        $this->assertGuest();
        // Link publik wajib bertanda tangan.
        $this->get(route('customer-groups.public', ['group' => $g->id, 'period' => '2026-11']))->assertForbidden();
    }

    public function test_statement_total_lunas_dan_sisa(): void
    {
        $g = $this->group();
        $f = $this->fixture($g);

        $s = CustomerGroups::statement($g, '2026-11');
        $t = $s['totals'];
        $this->assertSame('2026-11', $s['period']);
        $this->assertSame('November 2026', $s['period_label']);
        $this->assertSame(4, $t['members']);
        $this->assertSame(3, $t['invoices']);
        $this->assertEquals(450000, $t['total']);
        $this->assertEquals(240000, $t['paid']);
        $this->assertEquals(210000, $t['remaining']);
        $this->assertSame(1, $t['paid_count']);
        $this->assertSame(2, $t['unpaid_count']);
        $this->assertSame(1, $t['without_invoice']);
        $this->assertCount(4, $s['rows']);

        $ids = CustomerGroups::unpaidInvoiceIds($g, '2026-11');
        sort($ids);
        $expected = [$f['invoices']['a'], $f['invoices']['c']];
        sort($expected);
        $this->assertSame($expected, $ids);

        // Pesan WA ke PIC: daftar layanan + total sisa + rekening (tanpa kirim).
        $msg = CustomerGroups::waMessage($g, $s, 'https://contoh.test/rincian');
        $this->assertStringContainsString('tagihan gabungan', $msg);
        $this->assertStringContainsString('CG Kamar A', $msg);
        $this->assertStringContainsString('Rp 210.000', $msg);
        $this->assertStringContainsString('https://contoh.test/rincian', $msg);

        // Periode lain: hanya invoice Oktober anggota A.
        $this->assertSame(1, CustomerGroups::statement($g, '2026-10')['totals']['invoices']);
    }

    public function test_pembayaran_gabungan_melunasi_semua_invoice_anggota(): void
    {
        $g = $this->group();
        $f = $this->fixture($g);
        $this->actingAs($this->admin());

        $this->from(route('customer-groups.show', $g))->post(route('customer-groups.pay', $g), [
            'period' => '2026-11', 'method' => 'transfer', 'notes' => 'ref BCA 123',
        ])->assertRedirect(route('customer-groups.show', $g))->assertSessionHas('success');

        foreach (['a' => 150000, 'b' => 200000, 'c' => 100000] as $k => $total) {
            $inv = Invoice::on(self::CONN)->findOrFail($f['invoices'][$k]);
            $this->assertSame('paid', $inv->status, "invoice {$k}");
            $this->assertEquals($total, (float) $inv->paid_amount, "invoice {$k}");
        }
        // Payment lewat jalur per invoice: A = 150rb, C = sisa 60rb; B (sudah lunas) tidak dibayar lagi.
        $pays = DB::connection(self::CONN)->table('payments')
            ->whereIn('invoice_id', array_values($f['invoices']))->get()->keyBy('invoice_id');
        $this->assertCount(2, $pays);
        $this->assertEquals(150000, (float) $pays[$f['invoices']['a']]->amount);
        $this->assertEquals(60000, (float) $pays[$f['invoices']['c']]->amount);
        $this->assertSame('transfer', $pays[$f['invoices']['a']]->method);
        $this->assertStringContainsString('Pembayaran gabungan Akun Induk', (string) $pays[$f['invoices']['a']]->notes);
        $this->assertStringContainsString('ref BCA 123', (string) $pays[$f['invoices']['c']]->notes);

        $t = CustomerGroups::statement($g, '2026-11')['totals'];
        $this->assertEquals(0, $t['remaining']);
        $this->assertSame(3, $t['paid_count']);

        // Dijalankan ulang → tidak ada yang dibayar dua kali.
        $again = CustomerGroups::payPeriod($g, '2026-11', 'cash');
        $this->assertSame(0, $again['paid']);
        $this->assertSame(2, DB::connection(self::CONN)->table('payments')->whereIn('invoice_id', array_values($f['invoices']))->count());
    }

    public function test_wa_invoice_anggota_ditekan_untuk_mode_gabungan_tanpa_notifikasi(): void
    {
        Http::fake();
        $g = $this->group(['notify_members' => false]);
        $cid = $this->insertCustomer(self::CONN, ['name' => 'CG Senyap', 'whatsapp' => '081277770000']);
        CustomerGroups::addMembers($g, [$cid]);
        $invId = $this->nov($cid);
        $customer = \App\Models\Customer::on(self::CONN)->findOrFail($cid);

        $this->assertTrue(CustomerGroups::suppressInvoiceNotification($customer));
        $this->assertTrue(app(WhatsappService::class)->sendInvoiceNotification(Invoice::on(self::CONN)->findOrFail($invId)));
        Http::assertNothingSent();

        // notify_members=1 → tidak ditekan.
        $g->update(['notify_members' => true]);
        $this->assertFalse(CustomerGroups::suppressInvoiceNotification($customer));

        // Mode terpisah → tidak ditekan walau notify_members=0.
        $g->update(['notify_members' => false, 'billing_mode' => 'separate']);
        $this->assertFalse(CustomerGroups::suppressInvoiceNotification($customer));

        // Fitur dimatikan → tidak ditekan.
        $g->update(['billing_mode' => 'consolidated']);
        $this->assertTrue(CustomerGroups::suppressInvoiceNotification($customer));
        Setting::set(CustomerGroups::SETTING, '0');
        $this->assertFalse(CustomerGroups::suppressInvoiceNotification($customer));

        // Bukan anggota → tidak ditekan.
        Setting::set(CustomerGroups::SETTING, '1');
        $lone = \App\Models\Customer::on(self::CONN)->findOrFail($this->insertCustomer(self::CONN, ['name' => 'CG Sendiri']));
        $this->assertFalse(CustomerGroups::suppressInvoiceNotification($lone));
    }
}
