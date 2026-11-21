<?php

namespace Tests\Feature\Tickets;

use App\Models\RelocationTicket;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/** Notifikasi WhatsApp tiket relokasi (channel ticket_relocation / ticket_relocation_customer). */
class RelocationTicketNotificationTest extends IntegrasiTestCase
{
    private int $customerId;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['*' => Http::response(['status' => true])]);

        \App\Models\Setting::set('whatsapp_enabled', '1', 'WhatsApp aktif');
        Role::on('mysql')->firstOrCreate(['name' => 'teknisi', 'guard_name' => 'web']); // halaman detail memuat daftar teknisi

        DB::connection('mysql')->table('whatsapp_gateways')->update(['is_default' => false]);
        DB::connection('mysql')->table('whatsapp_gateways')->insert([
            'name' => 'Tes Fonnte', 'provider' => 'fonnte', 'api_url' => 'https://wa.tes.local/send',
            'api_key' => 'k', 'is_default' => true, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach (['ticket_relocation', 'ticket_relocation_customer'] as $type) {
            DB::connection('mysql')->table('notification_channels')->updateOrInsert(
                ['notification_type' => $type],
                ['label' => $type, 'whatsapp_gateway_id' => null, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
        $tpl = [
            'ticket_relocation_tech'     => 'Halo {nama_teknisi} | {nomor_tiket} | {nama_pelanggan} | {alamat_lama} -> {alamat_baru} | {link_maps} | {perubahan} | {teknisi}',
            'ticket_relocation_customer' => 'Halo {nama_pelanggan}, tiket {nomor_tiket} ke {alamat_baru}, teknisi {teknisi}',
        ];
        foreach ($tpl as $type => $body) {
            DB::connection('mysql')->table('whatsapp_templates')->where('type', $type)->delete();
            DB::connection('mysql')->table('whatsapp_templates')->insert([
                'name' => $type, 'type' => $type, 'body' => $body, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $this->customerId = $this->insertCustomer('mysql', [
            'customer_id' => 'ZZRLK01', 'name' => 'Budi Relokasi', 'whatsapp' => '081211112222', 'address' => 'Jl. Lama 1',
        ]);
    }

    private function admin(): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $id = DB::connection('mysql')->table('users')->insertGetId([
            'name' => 'Admin Relokasi', 'email' => 'rlk_' . uniqid() . '@tes.local',
            'password' => bcrypt('x'), 'company_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on('mysql')->findOrFail($id);
        $u->assignRole(Role::on('mysql')->firstOrCreate(['name' => 'Administrator', 'guard_name' => 'web']));
        return $u;
    }

    private function technician(string $name, ?string $phone): int
    {
        return DB::connection('mysql')->table('users')->insertGetId([
            'name' => $name, 'email' => 'tek_' . uniqid() . '@tes.local', 'phone' => $phone,
            'password' => bcrypt('x'), 'company_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function ticket(array $techIds): RelocationTicket
    {
        return RelocationTicket::create([
            'customer_id' => $this->customerId, 'ticket_number' => RelocationTicket::generateNumber(),
            'technician_id' => $techIds[0] ?? null, 'technician_ids' => $techIds ?: null, 'status' => 'pending',
            'old_address' => 'Jl. Lama 1', 'old_latitude' => -7.1, 'old_longitude' => 110.1,
            'new_address' => 'Jl. Baru 9', 'new_latitude' => -7.2, 'new_longitude' => 110.2,
        ]);
    }

    /** Pesan yang terkirim ke gateway, dikelompokkan per nomor tujuan. */
    private function sentMessages(): array
    {
        $out = [];
        foreach (Http::recorded() as [$req]) $out[$req['target']][] = $req['message'];
        return $out;
    }

    public function test_buat_tiket_dengan_tombol_notifikasi_kirim_ke_teknisi_dan_pelanggan(): void
    {
        $this->actingAs($this->admin());
        $t1 = $this->technician('Teknisi Satu', '081300000001');
        $t2 = $this->technician('Teknisi Dua', '081300000002');
        $t3 = $this->technician('Teknisi Tanpa HP', null);

        $this->post(route('relocation-tickets.store'), [
            'customer_id' => $this->customerId, 'technician_ids' => [$t1, $t2, $t3],
            'new_address' => 'Jl. Baru 9', 'new_latitude' => -7.2, 'new_longitude' => 110.2,
            'send_notification' => '1',
        ])->assertRedirect()->assertSessionHas('success', fn ($m) => str_contains($m, 'WA ke 2 teknisi terkirim')
            && str_contains($m, 'WA ke pelanggan terkirim'));

        $sent = $this->sentMessages();
        $this->assertCount(3, $sent, 'teknisi tanpa HP dilewati');
        $this->assertStringContainsString('Halo Teknisi Satu | RLK-', $sent['081300000001'][0]);
        $this->assertStringContainsString('Budi Relokasi | Jl. Lama 1 -> Jl. Baru 9 | https://maps.google.com/?q=-7.2,110.2 | Lokasi saja | Teknisi Satu, Teknisi Dua, Teknisi Tanpa HP', $sent['081300000001'][0]);
        $this->assertStringContainsString('Halo Teknisi Dua', $sent['081300000002'][0]);
        $this->assertStringContainsString('Halo Budi Relokasi, tiket RLK-', $sent['6281211112222'][0]);
    }

    public function test_tombol_buat_tiket_biasa_tidak_kirim_wa(): void
    {
        $this->actingAs($this->admin());
        $t1 = $this->technician('Teknisi Satu', '081300000001');

        $this->post(route('relocation-tickets.store'), [
            'customer_id' => $this->customerId, 'technician_ids' => [$t1],
            'new_address' => 'Jl. Baru 9', 'new_latitude' => -7.2, 'new_longitude' => 110.2,
            'send_notification' => '0',
        ])->assertRedirect()->assertSessionHas('success', fn ($m) => !str_contains($m, 'WA'));

        Http::assertNothingSent();
    }

    public function test_kirim_ulang_dari_detail_dan_channel_nonaktif(): void
    {
        $this->actingAs($this->admin());
        $ticket = $this->ticket([$this->technician('Teknisi Satu', '081300000001')]);

        $this->get(route('relocation-tickets.show', $ticket))->assertOk()
            ->assertSee(route('relocation-tickets.notify-tech', $ticket))
            ->assertSee(route('relocation-tickets.notify-customer', $ticket));

        $this->post(route('relocation-tickets.notify-tech', $ticket))
            ->assertSessionHas('success', 'WA ke 1 teknisi terkirim.');
        $this->post(route('relocation-tickets.notify-customer', $ticket))
            ->assertSessionHas('success', 'WA ke pelanggan terkirim.');
        $this->assertCount(2, Http::recorded());

        // Channel teknisi dimatikan admin → tidak terkirim, pesan error jujur.
        DB::connection('mysql')->table('notification_channels')->where('notification_type', 'ticket_relocation')->update(['is_active' => false]);
        $this->post(route('relocation-tickets.notify-tech', $ticket))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'tidak terkirim'));
        $this->assertCount(2, Http::recorded());
    }

    public function test_template_dan_channel_tampil_di_pengaturan_wa(): void
    {
        $this->actingAs($this->admin());
        $this->get(route('whatsapp.templates'))->assertOk()
            ->assertSee('ticket_relocation_tech')->assertSee('ticket_relocation_customer')->assertSee('{alamat_baru}');
        $this->get(route('whatsapp.index'))->assertOk()
            ->assertSee('ticket_relocation')->assertSee('ticket_relocation_customer');
    }

    public function test_menu_titik_tiga_tabel_berisi_semua_aksi(): void
    {
        $this->actingAs($this->admin());
        $withTech = $this->ticket([$this->technician('Teknisi Satu', '081300000001')]);
        $noTech   = $this->ticket([]);

        $html = $this->get(route('relocation-tickets.index'))->assertOk()->getContent();
        $this->assertStringContainsString('fa-ellipsis-v', $html);
        foreach (['show', 'edit', 'notify-tech', 'notify-customer', 'destroy'] as $action) {
            $this->assertStringContainsString(route('relocation-tickets.' . $action, $withTech), $html, $action);
        }
        // Tanpa teknisi: menu tetap ada tapi "Kirim ke Teknisi" nonaktif (tanpa form).
        $this->assertStringNotContainsString(route('relocation-tickets.notify-tech', $noTech), $html);
        $this->assertStringContainsString('Belum ada teknisi ditugaskan', $html);
        // Tombol aksi lama (ikon terpisah) sudah tidak ada di luar menu.
        $this->assertStringNotContainsString('onsubmit="return confirm(\'Hapus tiket', $html);
    }

    public function test_tanpa_teknisi_ditolak(): void
    {
        $this->actingAs($this->admin());
        $ticket = $this->ticket([]);

        $this->get(route('relocation-tickets.show', $ticket))->assertOk()
            ->assertDontSee(route('relocation-tickets.notify-tech', $ticket));
        $this->post(route('relocation-tickets.notify-tech', $ticket))
            ->assertSessionHas('error', 'Belum ada teknisi ditugaskan pada tiket ini.');
        Http::assertNothingSent();
    }
}
