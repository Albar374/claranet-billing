<?php

namespace Tests\Feature\Integrasi;

use App\Http\Middleware\SetCompanyContext;
use App\Models\User;
use App\Services\AiAssistantTools;
use App\Services\CompanyContext;
use App\Services\IntegrasiGateway;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class IntegrasiApiTest extends IntegrasiTestCase
{
    private const FORBIDDEN = [
        'run_sql', 'list_tables', 'describe_table', 'read_code_file',
        'list_code_files', 'search_code', 'olt_send_cli', 'olt_register_ont',
        // membaca data seluruh perusahaan → tidak boleh untuk pelanggan
        'search_customers', 'search_invoices', 'unpaid_aging', 'outstanding_summary',
        'mikrotik_status', 'stats_tickets', 'stats_customers',
    ];

    // ── Autentikasi ─────────────────────────────────────────────────────────

    public function test_kunci_salah_ditolak_401(): void
    {
        $this->setServiceKey('msk_kunci_benar');

        $this->getJson('/api/integrasi/ping', $this->headers('msk_kunci_salah'))
            ->assertStatus(401)
            ->assertExactJson(['ok' => false, 'message' => 'Kunci layanan tidak valid.']);

        $this->getJson('/api/integrasi/ping', ['Accept' => 'application/json'])
            ->assertStatus(401);

        $this->getJson('/api/integrasi/ping', $this->headers('msk_kunci_benar'))
            ->assertOk()
            ->assertJson(['ok' => true, 'app' => 'MyPandawa']);

        // Penolakan tercatat di system_logs (DB A), tanpa menyimpan kunci yang dikirim.
        $logs = DB::connection('mysql')->table('system_logs')->where('type', IntegrasiGateway::LOG_TYPE)->get();
        $this->assertSame(2, $logs->where('level', 'warning')->count());
        $this->assertSame(1, $logs->where('level', 'info')->count());
        $this->assertStringNotContainsString('msk_kunci_salah', $logs->toJson());
    }

    public function test_banjir_kunci_salah_dibatasi_dan_tidak_membanjiri_log(): void
    {
        $key = $this->setServiceKey();

        // IP dipalsukan berganti-ganti → kuota global tetap menahan.
        $codes = [];
        for ($i = 0; $i < 65; $i++) {
            $codes[] = $this->withServerVariables(['REMOTE_ADDR' => '10.0.' . intdiv($i, 250) . '.' . ($i % 250 + 1)])
                ->getJson('/api/integrasi/ping', $this->headers('salah_' . $i))->status();
        }
        $this->assertContains(429, $codes);
        $this->assertLessThanOrEqual(10, DB::connection('mysql')->table('system_logs')
            ->where('type', IntegrasiGateway::LOG_TYPE)->where('level', 'warning')->count());

        // Bot dengan kunci benar tidak ikut terblokir.
        $this->getJson('/api/integrasi/ping', $this->headers($key))->assertOk();
    }

    public function test_tanpa_kunci_terkonfigurasi_ditolak_503(): void
    {
        $this->getJson('/api/integrasi/ping', $this->headers('apa_saja'))
            ->assertStatus(503)
            ->assertJson(['ok' => false]);
    }

    public function test_x_company_tidak_valid_ditolak_422(): void
    {
        $key = $this->setServiceKey();
        $this->getJson('/api/integrasi/ping', $this->headers($key, 'c'))
            ->assertStatus(422)
            ->assertJson(['message' => "Header X-Company harus 'a' atau 'b'."]);
    }

    // ── Daftar izin alat ────────────────────────────────────────────────────

    public function test_alat_di_luar_daftar_izin_ditolak_403(): void
    {
        $key = $this->setServiceKey();
        $this->insertCustomer('mysql', ['customer_id' => 'ZZFB001', 'whatsapp' => '081299990010']);

        foreach ([...self::FORBIDDEN, 'alat_karangan'] as $name) {
            $this->postJson('/api/integrasi/tools/execute', ['name' => $name, 'arguments' => ['sql' => 'SELECT 1']],
                $this->headers($key, null, '081299990010'))
                ->assertStatus(403)
                ->assertExactJson(['ok' => false, 'message' => "Alat '{$name}' tidak diizinkan untuk integrasi."]);
        }
    }

    public function test_tools_tidak_pernah_memuat_alat_terlarang(): void
    {
        $key  = $this->setServiceKey();
        $resp = $this->getJson('/api/integrasi/tools', $this->headers($key))->assertOk();

        $names = array_map(fn ($d) => $d['function']['name'], $resp->json());
        sort($names);
        // ALLOWED_TOOLS + alat fitur opsional (pendaftaran, kontrak) yang sedang aktif.
        $allowed = IntegrasiGateway::customerToolNames();
        $this->assertEmpty(array_diff(IntegrasiGateway::ALLOWED_TOOLS, $allowed), 'alat pelanggan inti tidak boleh hilang');
        sort($allowed);
        $this->assertSame($allowed, $names);
        $this->assertEmpty(array_intersect(self::FORBIDDEN, $names));

        // Format sama dengan definitions() asli; list_packages identik.
        $orig = collect(app(AiAssistantTools::class)->definitions())->keyBy(fn ($d) => $d['function']['name']);
        $got  = collect($resp->json())->keyBy(fn ($d) => $d['function']['name']);
        $raw  = collect(json_decode($resp->getContent()))->keyBy(fn ($d) => $d->function->name);
        $this->assertSame(json_encode($orig['list_packages']), json_encode($raw['list_packages']));
        $this->assertSame(array_keys($orig['get_customer']), array_keys($got['get_customer']));

        // get_customer TIDAK boleh membuat model meminta ID: tanpa parameter wajib.
        $this->assertSame([], $got['get_customer']['function']['parameters']['required']);
        $this->assertStringContainsString('JANGAN minta ID pelanggan', $got['get_customer']['function']['description']);
    }

    public function test_nomor_terdaftar_langsung_dikenali_tanpa_id(): void
    {
        $key = $this->setServiceKey();
        $this->insertCustomer('mysql', ['name' => 'Langsung Tes', 'customer_id' => 'ZZAUTO1', 'whatsapp' => '081299990050']);
        $this->insertCustomer('mysql_b', ['name' => 'Via HP Tes', 'customer_id' => 'ZZAUTO2', 'whatsapp' => '081299990099', 'phone' => '081299990051']);

        // Berbagai bentuk nomor pengirim, termasuk JID WhatsApp + sufiks perangkat.
        foreach (['081299990050', '6281299990050@s.whatsapp.net', '6281299990050:12@s.whatsapp.net'] as $sender) {
            $this->postJson('/api/integrasi/tools/execute', ['name' => 'get_customer', 'arguments' => '{}'], $this->headers($key, null, $sender))
                ->assertOk()->assertJsonPath('customer_id', 'ZZAUTO1')->assertJsonPath('result.name', 'Langsung Tes');
        }

        // Nomor yang terdaftar di kolom No. HP juga dikenali.
        $this->postJson('/api/integrasi/tools/execute', ['name' => 'get_customer'], $this->headers($key, null, '6281299990051'))
            ->assertOk()->assertJsonPath('company', 'b')->assertJsonPath('result.name', 'Via HP Tes');
    }

    // ── Pengirim wajib pelanggan ────────────────────────────────────────────

    public function test_execute_wajib_pengirim_terdaftar(): void
    {
        $key = $this->setServiceKey();
        $this->insertCustomer('mysql', ['customer_id' => 'ZZPG001', 'whatsapp' => '081299990020']);
        $body = ['name' => 'list_packages', 'arguments' => []];

        $this->postJson('/api/integrasi/tools/execute', $body, $this->headers($key))
            ->assertStatus(422)->assertJson(['message' => 'Header X-Pengirim (nomor WhatsApp pengirim) wajib diisi.']);

        $this->postJson('/api/integrasi/tools/execute', $body, $this->headers($key, null, '081299999998'))
            ->assertStatus(403)->assertJson(['ok' => false, 'kode' => 'belum_terverifikasi']);

        $this->postJson('/api/integrasi/tools/execute', $body, $this->headers($key, null, '+62 812-9999-0020'))
            ->assertOk()->assertJsonPath('ok', true);
    }

    public function test_get_customer_hanya_untuk_pelanggan_milik_pengirim(): void
    {
        $key = $this->setServiceKey();
        $this->insertCustomer('mysql', ['name' => 'Pemilik Tes',  'customer_id' => 'ZZOWN01', 'whatsapp' => '081299990030']);
        $this->insertCustomer('mysql', ['name' => 'Tetangga Tes', 'customer_id' => 'ZZOTH01', 'whatsapp' => '081299990031']);
        $h = $this->headers($key, null, '081299990030');

        // Milik sendiri: boleh (argumen boleh string JSON seperti tool_call model).
        $this->postJson('/api/integrasi/tools/execute', ['name' => 'get_customer', 'arguments' => '{"customer_id":"ZZOWN01"}'], $h)
            ->assertOk()->assertJsonPath('customer_id', 'ZZOWN01')->assertJsonPath('result.name', 'Pemilik Tes');

        // Satu layanan saja → customer_id boleh kosong.
        $this->postJson('/api/integrasi/tools/execute', ['name' => 'get_customer'], $h)
            ->assertOk()->assertJsonPath('result.customer_id', 'ZZOWN01');

        // Pelanggan lain, lewat ID maupun nama: ditolak dan datanya tidak bocor.
        foreach (['ZZOTH01', 'Tetangga Tes'] as $other) {
            $resp = $this->postJson('/api/integrasi/tools/execute', ['name' => 'get_customer', 'arguments' => ['customer_id' => $other]], $h)
                ->assertStatus(403)->assertJson(['ok' => false, 'kode' => 'bukan_milik_pengirim']);
            $this->assertStringNotContainsString('081299990031', $resp->getContent());
        }

        $this->postJson('/api/integrasi/tools/execute', ['name' => 'get_customer', 'arguments' => '{rusak'], $h)
            ->assertStatus(422);
    }

    // ── Tagihan, riwayat bayar, link pembayaran ─────────────────────────────

    public function test_tagihan_riwayat_dan_link_pembayaran_milik_pengirim(): void
    {
        $key = $this->setServiceKey();
        $me    = $this->insertCustomer('mysql', ['name' => 'Bayar Tes', 'customer_id' => 'ZZPAY01', 'whatsapp' => '081299990060']);
        $other = $this->insertCustomer('mysql', ['name' => 'Orang Lain', 'customer_id' => 'ZZPAY02', 'whatsapp' => '081299990061']);
        $this->insertInvoice('mysql', $me, ['invoice_number' => 'INV-ZZ-AGU', 'period_start' => '2026-08-01', 'period_end' => '2026-08-31', 'due_date' => '2026-08-10', 'status' => 'overdue']);
        $this->insertInvoice('mysql', $me, ['invoice_number' => 'INV-ZZ-SEP', 'period_start' => '2026-09-01', 'period_end' => '2026-09-30', 'status' => 'partial', 'paid_amount' => 50000]);
        $this->insertInvoice('mysql', $me, ['invoice_number' => 'INV-ZZ-JUL', 'period_start' => '2026-07-01', 'period_end' => '2026-07-31', 'status' => 'paid', 'paid_amount' => 150000, 'paid_at' => '2026-07-05 10:00:00', 'payment_method' => 'transfer']);
        $this->insertInvoice('mysql', $me, ['invoice_number' => 'INV-ZZ-BTL', 'status' => 'cancelled']);
        $this->insertInvoice('mysql', $other, ['invoice_number' => 'INV-ZZ-LAIN', 'status' => 'unpaid']);
        $h = $this->headers($key, null, '081299990060');
        $exec = fn (string $name, array $args = []) => $this->postJson('/api/integrasi/tools/execute', ['name' => $name, 'arguments' => $args], $h);

        // Tunggakan: 150.000 + (150.000 - 50.000), terlama dulu, tiap invoice punya link bayar.
        $t = $exec('tagihan_saya')->assertOk()
            ->assertJsonPath('result.total_tunggakan', 250000)
            ->assertJsonPath('result.total_tunggakan_text', 'Rp 250.000')
            ->assertJsonPath('result.jumlah_belum_lunas', 2)
            ->assertJsonPath('result.invoices.0.nomor_invoice', 'INV-ZZ-AGU')
            ->assertJsonPath('result.invoices.1.sisa', 100000);
        $token = DB::connection('mysql')->table('invoices')->where('invoice_number', 'INV-ZZ-AGU')->value('public_token');
        $this->assertNotEmpty($token);
        $this->assertSame(route('invoices.public.pay', $token), $t->json('result.invoices.0.link_pembayaran'));
        $this->assertStringNotContainsString('INV-ZZ-LAIN', $t->getContent());

        // Riwayat: hanya yang lunas.
        $r = $exec('riwayat_pembayaran')->assertOk()->assertJsonPath('result.jumlah', 1)
            ->assertJsonPath('result.invoices.0.nomor_invoice', 'INV-ZZ-JUL')
            ->assertJsonPath('result.invoices.0.tanggal_bayar', '05/07/2026 10:00')
            ->assertJsonPath('result.invoices.0.metode_bayar', 'transfer');
        $this->assertStringContainsString('/inv/', $r->json('result.invoices.0.link_invoice'));

        // Link pembayaran: default invoice belum lunas terlama; bisa pilih nomor.
        $exec('link_pembayaran')->assertOk()
            ->assertJsonPath('result.nomor_invoice', 'INV-ZZ-AGU')
            ->assertJsonPath('result.link_pembayaran', route('invoices.public.pay', $token))
            ->assertJsonPath('result.tagihan_lain_belum_lunas', 1);
        $exec('link_pembayaran', ['invoice_number' => 'INV-ZZ-SEP'])->assertOk()->assertJsonPath('result.sisa', 100000);
        $exec('link_pembayaran', ['invoice_number' => 'INV-ZZ-JUL'])->assertOk()->assertJsonPath('ok', false)
            ->assertJsonPath('result.error', 'Invoice INV-ZZ-JUL sudah lunas.');

        // Invoice milik pelanggan lain tidak bisa diambil linknya.
        $lain = $exec('link_pembayaran', ['invoice_number' => 'INV-ZZ-LAIN'])->assertOk()->assertJsonPath('ok', false);
        $this->assertStringNotContainsString('/inv/', $lain->getContent());
        $this->assertNull(DB::connection('mysql')->table('invoices')->where('invoice_number', 'INV-ZZ-LAIN')->value('public_token'));
        $exec('tagihan_saya', ['customer_id' => 'ZZPAY02'])->assertStatus(403);
    }

    public function test_tagihan_banyak_layanan_lintas_perusahaan(): void
    {
        $key = $this->setServiceKey();
        $a = $this->insertCustomer('mysql',   ['customer_id' => 'ZZPAYA1', 'name' => 'Rumah', 'whatsapp' => '081299990070']);
        $b = $this->insertCustomer('mysql_b', ['customer_id' => 'ZZPAYB1', 'name' => 'Toko',  'whatsapp' => '081299990070']);
        $this->insertInvoice('mysql',   $a, ['total_amount' => 100000]);
        $this->insertInvoice('mysql_b', $b, ['total_amount' => 200000]);

        $resp = $this->postJson('/api/integrasi/tools/execute', ['name' => 'tagihan_saya'], $this->headers($key, null, '081299990070'))
            ->assertOk()->assertJsonPath('result.jumlah_layanan', 2);
        $this->assertSame(['ZZPAYA1', 'ZZPAYB1'], array_column($resp->json('result.layanan'), 'customer_id'));
        $this->assertSame([100000, 200000], array_column($resp->json('result.layanan'), 'total_tunggakan'));
        $this->assertNotNull(DB::connection('mysql_b')->table('invoices')->where('customer_id', $b)->value('public_token'));

        // Tanpa tunggakan.
        $this->insertCustomer('mysql', ['customer_id' => 'ZZPAYC1', 'whatsapp' => '081299990071']);
        $this->postJson('/api/integrasi/tools/execute', ['name' => 'link_pembayaran'], $this->headers($key, null, '081299990071'))
            ->assertOk()->assertJsonPath('result.ada_tagihan', false);
    }

    // ── Tiket gangguan / keluhan ───────────────────────────────────────────

    public function test_tiket_saya_hanya_tiket_milik_pengirim(): void
    {
        $key   = $this->setServiceKey();
        $jenis = $this->insertComplaintType('Gangguan Koneksi');
        $me    = $this->insertCustomer('mysql', ['name' => 'Tiket Tes', 'customer_id' => 'ZZTKT01', 'whatsapp' => '081299990080']);
        $other = $this->insertCustomer('mysql', ['name' => 'Orang Lain', 'customer_id' => 'ZZTKT02', 'whatsapp' => '081299990081']);

        $baru = $this->insertTicket('mysql', $me, [
            'ticket_number' => 'TKT-ZZ-0001', 'title' => 'Internet mati total', 'complaint_type_id' => $jenis,
            'priority' => 'high', 'status' => 'in_progress', 'technician_notes' => 'ZZ catatan internal teknisi',
            'created_at' => '2026-10-21 08:00:00', 'updated_at' => '2026-10-21 08:00:00',
        ]);
        $this->insertTicket('mysql', $me, [
            'ticket_number' => 'TKT-ZZ-0002', 'title' => 'Wifi lemot', 'status' => 'resolved',
            'created_at' => '2026-10-10 08:00:00', 'updated_at' => '2026-10-10 08:00:00',
        ]);
        $this->insertTicket('mysql', $me, [
            'ticket_number' => 'TKT-ZZ-0003', 'title' => 'Kabel putus', 'status' => 'closed',
            'closed_at' => '2026-09-15 16:00:00',
            'created_at' => '2026-09-12 08:00:00', 'updated_at' => '2026-09-15 16:00:00',
        ]);
        $this->insertProgress('mysql', $baru, ['actor_name' => 'Admin Rina', 'actor_type' => 'admin',
            'message' => 'Laporan diterima', 'created_at' => '2026-10-21 09:00:00', 'updated_at' => '2026-10-21 09:00:00']);
        $this->insertProgress('mysql', $baru, ['actor_name' => 'Teknisi Andi', 'actor_type' => 'technician',
            'message' => 'Teknisi dijadwalkan besok', 'created_at' => '2026-10-22 14:10:00', 'updated_at' => '2026-10-22 14:10:00']);

        // Tiket pelanggan lain, lengkap dengan catatan internal → tidak boleh muncul.
        $lain = $this->insertTicket('mysql', $other, ['ticket_number' => 'TKT-ZZ-LAIN', 'title' => 'ZZ Tiket Tetangga',
            'technician_notes' => 'ZZ rahasia tetangga']);
        $this->insertProgress('mysql', $lain, ['actor_name' => 'Teknisi Tetangga', 'message' => 'ZZ progres tetangga']);

        $resp = $this->postJson('/api/integrasi/tools/execute', ['name' => 'tiket_saya'],
            $this->headers($key, null, '081299990080'))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('customer_id', 'ZZTKT01')
            ->assertJsonPath('result.jumlah_terbuka', 1)
            ->assertJsonPath('result.jumlah_selesai', 2)
            ->assertJsonPath('result.catatan', null)
            // Terbaru dulu.
            ->assertJsonPath('result.tiket.0.nomor_tiket', 'TKT-ZZ-0001')
            ->assertJsonPath('result.tiket.0.judul', 'Internet mati total')
            ->assertJsonPath('result.tiket.0.jenis', 'Gangguan Koneksi')
            ->assertJsonPath('result.tiket.0.prioritas', 'high')
            ->assertJsonPath('result.tiket.0.status', 'in_progress')
            ->assertJsonPath('result.tiket.0.status_text', 'Sedang dikerjakan')
            ->assertJsonPath('result.tiket.0.dibuat', '21/10/2026')
            ->assertJsonPath('result.tiket.0.selesai', null)
            // Perkembangan terakhir = yang paling baru.
            ->assertJsonPath('result.tiket.0.perkembangan_terakhir.dari', 'Teknisi Andi')
            ->assertJsonPath('result.tiket.0.perkembangan_terakhir.pesan', 'Teknisi dijadwalkan besok')
            ->assertJsonPath('result.tiket.0.perkembangan_terakhir.waktu', '22/10/2026 14:10')
            ->assertJsonPath('result.tiket.1.nomor_tiket', 'TKT-ZZ-0002')
            ->assertJsonPath('result.tiket.1.status_text', 'Selesai, menunggu konfirmasi')
            // Tanpa kategori keluhan, jenis jatuh ke jenis tiketnya sendiri —
            // supaya tiket pemasangan/survei tidak muncul tanpa keterangan.
            ->assertJsonPath('result.tiket.1.jenis', 'Gangguan')
            ->assertJsonPath('result.tiket.1.perkembangan_terakhir', null)
            ->assertJsonPath('result.tiket.2.nomor_tiket', 'TKT-ZZ-0003')
            ->assertJsonPath('result.tiket.2.status_text', 'Ditutup')
            ->assertJsonPath('result.tiket.2.selesai', '15/09/2026');

        $this->assertCount(3, $resp->json('result.tiket'));

        // Data pelanggan lain & catatan internal teknisi tidak pernah ikut keluar.
        $body = $resp->getContent();
        foreach (['TKT-ZZ-LAIN', 'ZZ Tiket Tetangga', 'ZZ progres tetangga', 'ZZ rahasia tetangga',
                  'technician_notes', 'ZZ catatan internal teknisi'] as $rahasia) {
            $this->assertStringNotContainsString($rahasia, $body);
        }

        // Tiket pelanggan lain tidak bisa diminta lewat customer_id.
        $this->postJson('/api/integrasi/tools/execute', ['name' => 'tiket_saya', 'arguments' => ['customer_id' => 'ZZTKT02']],
            $this->headers($key, null, '081299990080'))
            ->assertStatus(403)->assertJson(['ok' => false, 'kode' => 'bukan_milik_pengirim']);
    }

    public function test_tiket_saya_maksimal_10_tetapi_hitungan_atas_semua_tiket(): void
    {
        $key = $this->setServiceKey();
        $me  = $this->insertCustomer('mysql', ['customer_id' => 'ZZTKT03', 'whatsapp' => '081299990082']);
        for ($i = 1; $i <= 12; $i++) {
            $this->insertTicket('mysql', $me, [
                'ticket_number' => sprintf('TKT-ZZ-1%03d', $i),
                'status'        => $i <= 9 ? 'open' : 'closed',
                'created_at'    => '2026-10-' . sprintf('%02d', $i) . ' 08:00:00',
                'updated_at'    => '2026-10-' . sprintf('%02d', $i) . ' 08:00:00',
            ]);
        }

        $resp = $this->postJson('/api/integrasi/tools/execute', ['name' => 'tiket_saya'],
            $this->headers($key, null, '081299990082'))
            ->assertOk()
            ->assertJsonPath('result.jumlah_terbuka', 9)
            ->assertJsonPath('result.jumlah_selesai', 3)
            ->assertJsonPath('result.tiket.0.nomor_tiket', 'TKT-ZZ-1012');
        $this->assertCount(10, $resp->json('result.tiket'));
    }

    public function test_tiket_saya_tanpa_tiket_bukan_error(): void
    {
        $key = $this->setServiceKey();
        $this->insertCustomer('mysql', ['customer_id' => 'ZZTKT04', 'whatsapp' => '081299990083']);

        $this->postJson('/api/integrasi/tools/execute', ['name' => 'tiket_saya'],
            $this->headers($key, null, '081299990083'))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('result.jumlah_terbuka', 0)
            ->assertJsonPath('result.jumlah_selesai', 0)
            ->assertJsonPath('result.tiket', [])
            ->assertJsonPath('result.catatan', 'Belum ada tiket atau laporan gangguan atas nama pelanggan ini.')
            ->assertJsonMissingPath('result.error');
    }

    public function test_tiket_saya_pengirim_bukan_pelanggan_ditolak_403(): void
    {
        $key = $this->setServiceKey();
        $this->insertCustomer('mysql', ['customer_id' => 'ZZTKT05', 'whatsapp' => '081299990084']);

        $this->postJson('/api/integrasi/tools/execute', ['name' => 'tiket_saya'],
            $this->headers($key, null, '081288880000'))
            ->assertStatus(403)
            ->assertJson(['ok' => false, 'kode' => 'belum_terverifikasi']);
    }

    public function test_tools_memuat_tiket_saya_tetapi_tidak_stats_tickets(): void
    {
        $key  = $this->setServiceKey();
        $resp = $this->getJson('/api/integrasi/tools', $this->headers($key))->assertOk();

        $defs  = collect($resp->json())->keyBy(fn ($d) => $d['function']['name']);
        $this->assertTrue($defs->has('tiket_saya'));
        $this->assertFalse($defs->has('stats_tickets'));

        // Tanpa parameter wajib & melarang model meminta ID pelanggan.
        $fn = $defs['tiket_saya']['function'];
        $this->assertSame([], $fn['parameters']['required']);
        $this->assertSame(['customer_id'], array_keys($fn['parameters']['properties']));
        $this->assertStringContainsString('JANGAN minta ID pelanggan', $fn['description']);
    }

    // ── Status koneksi (RADIUS + ONU) ───────────────────────────────────────

    public function test_status_koneksi_sesi_aktif_terbaca_online(): void
    {
        $key = $this->setServiceKey();
        $this->insertCustomer('mysql', ['customer_id' => 'ZZKON01', 'whatsapp' => '081299990090',
            'pppoe_username' => 'zzkon01@pdw']);
        $this->fakeRadius(true, $this->snapshotOnline('2026-10-22 19:04:00', '10.20.30.41', '2026-10-23 11:02:00'));

        $resp = $this->postJson('/api/integrasi/tools/execute', ['name' => 'status_koneksi_saya'],
            $this->headers($key, null, '081299990090'))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('customer_id', 'ZZKON01')
            ->assertJsonPath('result.radius.status', 'online')
            ->assertJsonPath('result.radius.bisa_dicek', true)
            ->assertJsonPath('result.radius.sejak', '22/10/2026 19:04')
            ->assertJsonPath('result.radius.ip', '10.20.30.41')
            ->assertJsonPath('result.radius.terakhir_terlihat', '23/10/2026 11:02')
            ->assertJsonPath('result.radius.penyebab_putus', null)
            ->assertJsonPath('result.radius.alasan', null)
            ->assertJsonPath('result.layanan.status', 'active')
            ->assertJsonPath('result.catatan', null);

        $this->assertStringContainsString('Sambungan sedang aktif sejak 22/10/2026 19:04.',
            $resp->json('result.ringkasan'));
    }

    public function test_status_koneksi_sesi_tertutup_terbaca_offline(): void
    {
        $key = $this->setServiceKey();
        $this->insertCustomer('mysql', ['customer_id' => 'ZZKON02', 'whatsapp' => '081299990091',
            'pppoe_username' => 'zzkon02@pdw']);
        $this->fakeRadius(true, $this->snapshotOffline('2026-10-23 06:15:00', 'Lost-Carrier'));

        $resp = $this->postJson('/api/integrasi/tools/execute', ['name' => 'status_koneksi_saya'],
            $this->headers($key, null, '081299990091'))
            ->assertOk()
            ->assertJsonPath('result.radius.status', 'offline')
            ->assertJsonPath('result.radius.bisa_dicek', true)
            ->assertJsonPath('result.radius.sejak', null)
            ->assertJsonPath('result.radius.terakhir_terlihat', '23/10/2026 06:15')
            ->assertJsonPath('result.radius.penyebab_putus', 'jalur ke perangkat pelanggan terputus (kabel/sinyal hilang)');

        $this->assertStringContainsString('Sambungan sedang tidak tersambung, terakhir terlihat 23/10/2026 06:15.',
            $resp->json('result.ringkasan'));
    }

    /**
     * ATURAN TERPENTING alat ini: server RADIUS tak terjangkau / integrasinya
     * dimatikan BUKAN berarti pelanggan offline. Harus "belum bisa dicek".
     */
    public function test_status_koneksi_radius_tak_terjangkau_atau_mati_tidak_pernah_offline(): void
    {
        $key = $this->setServiceKey();
        $this->insertCustomer('mysql', ['customer_id' => 'ZZKON03', 'whatsapp' => '081299990092',
            'pppoe_username' => 'zzkon03@pdw']);
        $exec = fn () => $this->postJson('/api/integrasi/tools/execute', ['name' => 'status_koneksi_saya'],
            $this->headers($key, null, '081299990092'))->assertOk();

        // (1) Server RADIUS tak terjangkau (timeout 3 detik di koneksi "radius").
        $this->fakeRadius(true, ['ok' => false, 'enabled' => true, 'message' => 'Tidak bisa menjangkau server.']);
        $r = $exec()->assertJsonPath('ok', true)
            ->assertJsonPath('result.radius.bisa_dicek', false)
            ->assertJsonPath('result.radius.status', 'tidak_diketahui');
        $this->assertStringContainsString('server RADIUS sedang tidak bisa dihubungi', $r->json('result.radius.alasan'));
        $this->assertStringContainsString('belum bisa kami cek dari sistem', $r->json('result.ringkasan'));
        $this->assertStringNotContainsString('tidak tersambung', $r->json('result.ringkasan'));

        // (2) Integrasi RADIUS dimatikan admin.
        $this->fakeRadius(false, $this->snapshotOnline('2026-10-22 19:04:00', '10.20.30.41', '2026-10-23 11:02:00'));
        $r = $exec()->assertJsonPath('result.radius.bisa_dicek', false)
            ->assertJsonPath('result.radius.status', 'tidak_diketahui');
        $this->assertStringContainsString('belum diaktifkan', $r->json('result.radius.alasan'));

        // (3) RadiusService melempar exception → tetap HTTP 200 & bukan "offline".
        $this->fakeRadius(true, null, true);
        $r = $exec()->assertJsonPath('ok', true)
            ->assertJsonPath('result.radius.bisa_dicek', false)
            ->assertJsonPath('result.radius.status', 'tidak_diketahui');
        $this->assertStringNotContainsString('"status":"offline"', $r->getContent());

        // (4) Username ada di billing tapi tak ada jejaknya sama sekali di RADIUS.
        $this->fakeRadius(true, ['ok' => true, 'enabled' => true, 'message' => '', 'check' => [], 'reply' => [],
            'groups' => [], 'groupreplies' => [], 'online' => false, 'session' => null, 'history' => []]);
        $r = $exec()->assertJsonPath('result.radius.bisa_dicek', false)
            ->assertJsonPath('result.radius.status', 'tidak_diketahui');
        $this->assertStringContainsString('belum terdaftar di server RADIUS', $r->json('result.radius.alasan'));
    }

    public function test_status_koneksi_tanpa_pppoe_username_belum_bisa_dicek(): void
    {
        $key = $this->setServiceKey();
        $this->insertCustomer('mysql', ['customer_id' => 'ZZKON04', 'whatsapp' => '081299990093']);
        $this->fakeRadius(true, $this->snapshotOnline('2026-10-22 19:04:00', '10.20.30.41', '2026-10-23 11:02:00'));

        $r = $this->postJson('/api/integrasi/tools/execute', ['name' => 'status_koneksi_saya'],
            $this->headers($key, null, '081299990093'))
            ->assertOk()
            ->assertJsonPath('result.radius.bisa_dicek', false)
            ->assertJsonPath('result.radius.status', 'tidak_diketahui')
            ->assertJsonPath('result.radius.ip', null);
        $this->assertStringContainsString('tidak memakai login PPPoE', $r->json('result.radius.alasan'));
    }

    /**
     * ONU ketemu lewat SERIAL NUMBER walau kolom port/ONU ID pelanggan kosong —
     * kasus yang dulu selalu jadi "ONU tidak terdeteksi".
     */
    public function test_status_koneksi_onu_ketemu_lewat_serial_number(): void
    {
        $key = $this->setServiceKey();
        $olt = $this->insertOltDevice();
        $this->insertOnu($olt, ['port' => '1/2/2', 'onu_id' => '7', 'serial_number' => 'ZTEG-CB14ZZ01',
            'status' => 'online', 'rx_power' => -21.40, 'last_synced_at' => now()->subMinutes(5)]);
        // Kolom komposit SENGAJA kosong; serial ditulis huruf kecil tanpa pemisah.
        $this->insertCustomer('mysql', ['customer_id' => 'ZZKON05', 'whatsapp' => '081299990094',
            'olt_device_id' => null, 'olt_port' => null, 'olt_ont_id' => null, 'olt_sn' => 'ztegcb14zz01']);
        $this->fakeRadius(false);

        $r = $this->postJson('/api/integrasi/tools/execute', ['name' => 'status_koneksi_saya'],
            $this->headers($key, null, '081299990094'))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('result.onu.status', 'online')
            ->assertJsonPath('result.onu.bisa_dicek', true)
            ->assertJsonPath('result.onu.redaman_rx', -21.4)
            ->assertJsonPath('result.onu.redaman_text', '-21.4 dBm (normal)')
            ->assertJsonPath('result.onu.alasan', null);
        $this->assertNotNull($r->json('result.onu.terakhir_sinkron'));
        $this->assertStringContainsString('ONU di lokasi pelanggan terpantau hidup', $r->json('result.ringkasan'));

        // Pencarian yang sama juga masih menemukan ONU lewat kombinasi port + ONU ID.
        $this->insertCustomer('mysql', ['customer_id' => 'ZZKON06', 'whatsapp' => '081299990095',
            'olt_device_id' => $olt, 'olt_port' => ' 1/2/2 ', 'olt_ont_id' => '7', 'olt_sn' => null]);
        $this->postJson('/api/integrasi/tools/execute', ['name' => 'status_koneksi_saya'],
            $this->headers($key, null, '081299990095'))
            ->assertOk()->assertJsonPath('result.onu.status', 'online')->assertJsonPath('result.onu.bisa_dicek', true);
    }

    public function test_status_koneksi_tanpa_tautan_onu_belum_bisa_dicek_bukan_offline(): void
    {
        $key = $this->setServiceKey();
        $this->insertCustomer('mysql', ['customer_id' => 'ZZKON07', 'whatsapp' => '081299990096']);
        $this->fakeRadius(false);

        $r = $this->postJson('/api/integrasi/tools/execute', ['name' => 'status_koneksi_saya'],
            $this->headers($key, null, '081299990096'))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('result.onu.status', 'tidak_diketahui')
            ->assertJsonPath('result.onu.bisa_dicek', false)
            ->assertJsonPath('result.onu.redaman_rx', null);
        $this->assertStringContainsString('belum ditautkan di sistem', $r->json('result.onu.alasan'));
        $this->assertStringNotContainsString('"status":"offline"', $r->getContent());

        // Penanda ONU terisi tetapi tidak ada barisnya di data OLT → tetap "belum bisa dicek".
        $this->insertCustomer('mysql', ['customer_id' => 'ZZKON08', 'whatsapp' => '081299990097',
            'olt_sn' => 'ZZSNTIDAKADA123']);
        $r = $this->postJson('/api/integrasi/tools/execute', ['name' => 'status_koneksi_saya'],
            $this->headers($key, null, '081299990097'))
            ->assertOk()->assertJsonPath('result.onu.bisa_dicek', false)
            ->assertJsonPath('result.onu.status', 'tidak_diketahui');
        $this->assertStringContainsString('belum ditemukan di data OLT', $r->json('result.onu.alasan'));
    }

    /** Data ONU basi = keadaan lama; jangan dilaporkan sebagai "ONU mati" sekarang. */
    /** Redaman dibaca langsung dari OLT saat ditanya; hasilnya ditulis balik ke onu_data. */
    public function test_status_koneksi_redaman_dibaca_langsung_dari_olt_dan_disimpan(): void
    {
        $key = $this->setServiceKey();
        $olt = $this->insertOltDevice(['connection_type' => 'snmp', 'brand' => 'ZTE']);
        $onuId = $this->insertOnu($olt, ['port' => '1/4/1', 'onu_id' => '3', 'serial_number' => 'ZZLIVE000001',
            'status' => 'offline', 'rx_power' => -29.00, 'last_synced_at' => now()->subHours(20)]);
        $this->insertCustomer('mysql', ['customer_id' => 'ZZLIVE1', 'whatsapp' => '081299990201',
            'olt_device_id' => $olt, 'olt_port' => '1/4/1', 'olt_ont_id' => '3', 'olt_sn' => 'ZZLIVE000001']);
        $this->fakeRadius(false);
        $fake = $this->fakeOltPower([
            'success' => true,
            'up'   => ['olt_rx' => -22.1, 'onu_tx' => 2.4, 'attenuation' => 24.5],
            'down' => ['olt_tx' => 3.0, 'onu_rx' => -20.37, 'attenuation' => 23.37],
        ]);

        $r = $this->postJson('/api/integrasi/tools/execute', ['name' => 'status_koneksi_saya'],
            $this->headers($key, null, '081299990201'))
            ->assertOk()
            ->assertJsonPath('result.onu.status', 'online')
            ->assertJsonPath('result.onu.bisa_dicek', true)
            ->assertJsonPath('result.onu.redaman_rx', -20.37)
            ->assertJsonPath('result.onu.redaman_tx', 2.4)
            ->assertJsonPath('result.onu.redaman_text', '-20.37 dBm (normal)')
            ->assertJsonPath('result.onu.sumber', 'olt_langsung')
            ->assertJsonPath('result.onu.alasan', null);
        $this->assertNotNull($r->json('result.onu.terakhir_sinkron'));

        // Perintah power hanya ada di CLI → perangkat dihubungi lewat telnet walau tercatat SNMP.
        $this->assertSame('telnet', $fake->connected[0]['connection_type']);
        $this->assertSame([['zte', '1/4/1', '3']], $fake->asked);
        $this->assertSame(1, $fake->disconnects);

        // Data sinkronisasi yang basi (offline, -29) ikut diperbarui.
        $row = DB::connection('mysql')->table('onu_data')->find($onuId);
        $this->assertSame('online', $row->status);
        $this->assertEquals(-20.37, (float) $row->rx_power);
        $this->assertEquals(2.4, (float) $row->tx_power);
        $this->assertEquals(-22.1, (float) $row->olt_rx);
        $this->assertTrue(\Carbon\Carbon::parse($row->last_synced_at)->gt(now()->subMinute()));

        // Pertanyaan kedua dalam satu menit memakai hasil tadi, bukan sesi telnet baru.
        $this->postJson('/api/integrasi/tools/execute', ['name' => 'status_koneksi_saya'],
            $this->headers($key, null, '081299990201'))->assertOk()->assertJsonPath('result.onu.sumber', 'olt_langsung');
        $this->assertCount(1, $fake->connected);
    }

    public function test_status_koneksi_olt_hsgq_dibaca_lewat_jalurnya_sendiri(): void
    {
        $key = $this->setServiceKey();
        $olt = $this->insertOltDevice(['connection_type' => 'telnet', 'brand' => 'HSGQ']);
        $this->insertOnu($olt, ['port' => '2', 'onu_id' => '5', 'serial_number' => 'ZZHSGQ000001', 'rx_power' => -30]);
        $this->insertCustomer('mysql', ['customer_id' => 'ZZHSGQ1', 'whatsapp' => '081299990202',
            'olt_device_id' => $olt, 'olt_port' => '2', 'olt_ont_id' => '5', 'olt_sn' => null]);
        $this->fakeRadius(false);
        $fake = $this->fakeOltPower(null, ['ok' => true, 'name' => 'x', 'mac' => 'aa', 'rx' => -25.5, 'tx' => 2.1, 'status' => 'online']);

        $this->postJson('/api/integrasi/tools/execute', ['name' => 'status_koneksi_saya'],
            $this->headers($key, null, '081299990202'))
            ->assertOk()
            ->assertJsonPath('result.onu.redaman_rx', -25.5)
            ->assertJsonPath('result.onu.redaman_text', '-25.5 dBm (masih wajar)')
            ->assertJsonPath('result.onu.sumber', 'olt_langsung');
        $this->assertSame([['hsgq', '2', '5']], $fake->asked);
        $this->assertSame([], $fake->connected, 'HSGQ tidak lewat connect() biasa');
    }

    /** OLT tidak bisa dihubungi → kembali ke hasil sinkronisasi, dengan alasannya disebut. */
    public function test_status_koneksi_olt_tak_terjangkau_pakai_data_sinkronisasi(): void
    {
        $key = $this->setServiceKey();
        $olt = $this->insertOltDevice();
        $this->insertOnu($olt, ['port' => '1/5/1', 'onu_id' => '9', 'serial_number' => 'ZZFALL000001',
            'status' => 'online', 'rx_power' => -22.0, 'last_synced_at' => now()->subMinutes(3)]);
        $this->insertCustomer('mysql', ['customer_id' => 'ZZFALL1', 'whatsapp' => '081299990203',
            'olt_device_id' => $olt, 'olt_port' => '1/5/1', 'olt_ont_id' => '9', 'olt_sn' => null]);
        $this->fakeRadius(false);

        // Sinkronisasi masih segar → tetap bisa dicek, sumbernya ditandai.
        $this->postJson('/api/integrasi/tools/execute', ['name' => 'status_koneksi_saya'],
            $this->headers($key, null, '081299990203'))
            ->assertOk()
            ->assertJsonPath('result.onu.bisa_dicek', true)
            ->assertJsonPath('result.onu.redaman_rx', -22)
            ->assertJsonPath('result.onu.sumber', 'sinkronisasi');

        // Sinkronisasi basi → tidak bisa dicek, alasan memuat kegagalan OLT dan umur data.
        DB::connection('mysql')->table('onu_data')->where('serial_number', 'ZZFALL000001')
            ->update(['last_synced_at' => now()->subHours(10)]);
        Cache::flush();
        $r = $this->postJson('/api/integrasi/tools/execute', ['name' => 'status_koneksi_saya'],
            $this->headers($key, null, '081299990203'))
            ->assertOk()->assertJsonPath('result.onu.bisa_dicek', false)->assertJsonPath('result.onu.sumber', 'sinkronisasi');
        $this->assertStringContainsString('pembacaan langsung dari OLT tidak berhasil', $r->json('result.onu.alasan'));
        $this->assertStringContainsString('sengaja tidak dihubungi', $r->json('result.onu.alasan'));
        $this->assertStringContainsString('terakhir disinkronkan', $r->json('result.onu.alasan'));
    }

    // ── putus_sesi_saya ─────────────────────────────────────────────────────

    public function test_putus_sesi_butuh_konfirmasi_lalu_memutus_dan_menahan_jeda(): void
    {
        $key = $this->setServiceKey();
        $this->insertCustomer('mysql', ['customer_id' => 'ZZKICK1', 'whatsapp' => '081299990301', 'pppoe_username' => 'zzkick1@isp']);
        $fake = $this->fakeRadiusKick(1);
        $exec = fn (array $args) => $this->postJson('/api/integrasi/tools/execute',
            ['name' => 'putus_sesi_saya', 'arguments' => $args], $this->headers($key, null, '081299990301'));

        // Tanpa konfirmasi: tidak dijalankan, bot diminta meminta persetujuan dulu.
        $exec([])->assertOk()->assertJsonPath('result.ok', false)->assertJsonPath('result.perlu_konfirmasi', true);
        $this->assertSame([], $fake->kicked);

        $r = $exec(['konfirmasi' => true])->assertOk()
            ->assertJsonPath('result.ok', true)->assertJsonPath('result.sesi_diputus', 1);
        $this->assertSame(['zzkick1@isp'], $fake->kicked);
        $this->assertStringContainsString('1-2 menit', $r->json('result.langkah_pelanggan'));

        // Dalam jeda: ditolak dengan sisa waktu, RADIUS tidak dipanggil lagi.
        $r = $exec(['konfirmasi' => true])->assertOk()->assertJsonPath('result.ok', false);
        $this->assertStringContainsString('baru diputus', $r->json('result.error'));
        $this->assertCount(1, $fake->kicked);

        // Lewat jeda: boleh lagi.
        Cache::flush();
        $exec(['konfirmasi' => 'true'])->assertOk()->assertJsonPath('result.ok', true);
        $this->assertCount(2, $fake->kicked);
    }

    public function test_putus_sesi_tanpa_sesi_aktif_dan_tanpa_pppoe(): void
    {
        $key = $this->setServiceKey();
        $this->insertCustomer('mysql', ['customer_id' => 'ZZKICK2', 'whatsapp' => '081299990302', 'pppoe_username' => 'zzkick2@isp']);
        $this->insertCustomer('mysql', ['customer_id' => 'ZZKICK3', 'whatsapp' => '081299990303', 'pppoe_username' => null]);
        $this->fakeRadiusKick(0);

        $r = $this->postJson('/api/integrasi/tools/execute', ['name' => 'putus_sesi_saya', 'arguments' => ['konfirmasi' => true]],
            $this->headers($key, null, '081299990302'))->assertOk()
            ->assertJsonPath('result.ok', true)->assertJsonPath('result.sesi_diputus', 0);
        $this->assertStringContainsString('Tidak ada sesi PPPoE aktif', $r->json('result.pesan'));

        $r = $this->postJson('/api/integrasi/tools/execute', ['name' => 'putus_sesi_saya', 'arguments' => ['konfirmasi' => true]],
            $this->headers($key, null, '081299990303'))->assertOk()->assertJsonPath('result.ok', false);
        $this->assertStringContainsString('tidak memakai login PPPoE', $r->json('result.error'));
    }

    public function test_putus_sesi_beberapa_layanan_harus_pilih_satu(): void
    {
        $key = $this->setServiceKey();
        $this->insertCustomer('mysql', ['customer_id' => 'ZZKICK4', 'whatsapp' => '081299990304', 'pppoe_username' => 'zzkick4a']);
        $this->insertCustomer('mysql', ['customer_id' => 'ZZKICK5', 'whatsapp' => '081299990304', 'pppoe_username' => 'zzkick4b']);
        $fake = $this->fakeRadiusKick(1);
        $exec = fn (array $args) => $this->postJson('/api/integrasi/tools/execute',
            ['name' => 'putus_sesi_saya', 'arguments' => $args], $this->headers($key, null, '081299990304'));

        $r = $exec(['konfirmasi' => true])->assertOk();
        $this->assertStringContainsString('beberapa layanan', $r->json('result.error'));
        $this->assertSame([], $fake->kicked);

        $exec(['konfirmasi' => true, 'customer_id' => 'ZZKICK5'])->assertOk()->assertJsonPath('result.ok', true);
        $this->assertSame(['zzkick4b'], $fake->kicked);
    }

    public function test_putus_sesi_hilang_dari_katalog_dan_ditolak_saat_saklar_mati(): void
    {
        $key = $this->setServiceKey();
        $this->insertCustomer('mysql', ['customer_id' => 'ZZKICK6', 'whatsapp' => '081299990306', 'pppoe_username' => 'zzkick6']);
        $this->fakeRadiusKick(1);
        $names = array_map(fn ($d) => $d['function']['name'], $this->getJson('/api/integrasi/tools', $this->headers($key))->json());
        $this->assertContains('putus_sesi_saya', $names);

        IntegrasiGateway::saveSettings(['putus_sesi' => '0']);
        $names = array_map(fn ($d) => $d['function']['name'], $this->getJson('/api/integrasi/tools', $this->headers($key))->json());
        $this->assertNotContains('putus_sesi_saya', $names);
        $this->postJson('/api/integrasi/tools/execute', ['name' => 'putus_sesi_saya', 'arguments' => ['konfirmasi' => true]],
            $this->headers($key, null, '081299990306'))->assertStatus(403);
    }

    public function test_status_koneksi_data_onu_basi_belum_bisa_dicek(): void
    {
        $key = $this->setServiceKey();
        $olt = $this->insertOltDevice();
        $this->insertOnu($olt, ['port' => '1/3/1', 'onu_id' => '2', 'serial_number' => 'ZZSNBASI0001',
            'status' => 'offline', 'rx_power' => -27.00, 'last_synced_at' => now()->subDays(3)]);
        $this->insertCustomer('mysql', ['customer_id' => 'ZZKON09', 'whatsapp' => '081299990098',
            'olt_sn' => 'ZZSNBASI0001']);
        $this->fakeRadius(false);

        $r = $this->postJson('/api/integrasi/tools/execute', ['name' => 'status_koneksi_saya'],
            $this->headers($key, null, '081299990098'))
            ->assertOk()
            ->assertJsonPath('result.onu.status', 'tidak_diketahui')
            ->assertJsonPath('result.onu.bisa_dicek', false)
            // Nilai terakhir yang diketahui tetap diberikan sebagai informasi.
            ->assertJsonPath('result.onu.redaman_rx', -27)
            ->assertJsonPath('result.onu.redaman_text', '-27 dBm (lemah)');
        $this->assertStringContainsString('terakhir disinkronkan', $r->json('result.onu.alasan'));
    }

    public function test_status_koneksi_pelanggan_lain_ditolak_403(): void
    {
        $key = $this->setServiceKey();
        $this->insertCustomer('mysql', ['customer_id' => 'ZZKON10', 'whatsapp' => '081299990099']);
        $this->insertCustomer('mysql', ['customer_id' => 'ZZKON11', 'whatsapp' => '081299990100']);
        $this->fakeRadius(false);

        $this->postJson('/api/integrasi/tools/execute',
            ['name' => 'status_koneksi_saya', 'arguments' => ['customer_id' => 'ZZKON11']],
            $this->headers($key, null, '081299990099'))
            ->assertStatus(403)->assertJson(['ok' => false, 'kode' => 'bukan_milik_pengirim']);

        // Pengirim yang bukan pelanggan sama sekali.
        $this->postJson('/api/integrasi/tools/execute', ['name' => 'status_koneksi_saya'],
            $this->headers($key, null, '081288880001'))
            ->assertStatus(403)->assertJson(['ok' => false, 'kode' => 'belum_terverifikasi']);
    }

    public function test_tools_memuat_status_koneksi_saya(): void
    {
        $key  = $this->setServiceKey();
        $resp = $this->getJson('/api/integrasi/tools', $this->headers($key))->assertOk();

        $defs = collect($resp->json())->keyBy(fn ($d) => $d['function']['name']);
        $this->assertTrue($defs->has('status_koneksi_saya'));

        $fn = $defs['status_koneksi_saya']['function'];
        $this->assertSame([], $fn['parameters']['required']);
        $this->assertSame(['customer_id'], array_keys($fn['parameters']['properties']));
        $this->assertStringContainsString('JANGAN minta ID pelanggan', $fn['description']);
        $this->assertStringContainsString('bisa_dicek', $fn['description']);
    }

    // ── Fixture status koneksi ──────────────────────────────────────────────

    /**
     * RadiusService tiruan: server RADIUS asli ada di mesin lain dan tes tidak
     * boleh bergantung padanya. Hanya enabled()/customerSnapshot() yang ditimpa —
     * sisanya tetap perilaku asli.
     */
    private function fakeRadius(bool $enabled, ?array $snapshot = null, bool $throw = false): void
    {
        $fake = new class extends \App\Services\RadiusService {
            public bool $on = true;
            public ?array $snap = null;
            public bool $boom = false;

            public function enabled(): bool { return $this->on; }

            public function customerSnapshot(?string $username): array
            {
                if ($this->boom) throw new \RuntimeException('server radius mati');
                return $this->snap ?? ['ok' => false, 'enabled' => true, 'message' => 'Tidak bisa menjangkau server.'];
            }
        };
        $fake->on   = $enabled;
        $fake->snap = $snapshot;
        $fake->boom = $throw;
        $this->instance(\App\Services\RadiusService::class, $fake);
    }

    private function snapshotOnline(string $start, string $ip, string $update): array
    {
        return [
            'ok' => true, 'enabled' => true, 'message' => '', 'check' => [], 'reply' => [],
            'groups' => [], 'groupreplies' => [], 'online' => true, 'history' => [], 'monthly' => [],
            'session' => (object) ['acctstarttime' => $start, 'framedipaddress' => $ip,
                                   'acctupdatetime' => $update, 'acctstoptime' => null],
        ];
    }

    private function snapshotOffline(string $stop, string $cause): array
    {
        return [
            'ok' => true, 'enabled' => true, 'message' => '', 'reply' => [],
            'check' => [(object) ['attribute' => 'Cleartext-Password', 'op' => ':=', 'value' => 'x']],
            'groups' => [], 'groupreplies' => [], 'online' => false, 'session' => null, 'monthly' => [],
            'history' => [(object) ['acctstarttime' => '2026-10-20 08:00:00', 'acctstoptime' => $stop,
                                    'acctterminatecause' => $cause, 'framedipaddress' => '10.20.30.9']],
        ];
    }

    /** OLT & ONU bersifat lintas perusahaan → selalu di koneksi mysql (DB A). */
    private function insertOltDevice(array $attrs = []): int
    {
        return DB::connection('mysql')->table('olt_devices')->insertGetId(array_merge([
            'name' => 'OLT Tes ZZ ' . random_int(1000, 9999), 'host' => '10.255.255.' . random_int(2, 250),
            'created_at' => now(), 'updated_at' => now(),
        ], $attrs));
    }

    private function insertOnu(int $oltDeviceId, array $attrs = []): int
    {
        return DB::connection('mysql')->table('onu_data')->insertGetId(array_merge([
            'olt_device_id' => $oltDeviceId, 'port' => '1/1/1', 'onu_id' => '1',
            'status' => 'online', 'last_synced_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ], $attrs));
    }

    // ── Verifikasi ID pelanggan ─────────────────────────────────────────────

    public function test_nomor_tidak_terdaftar_cukup_salah_satu_id_atau_nomor(): void
    {
        $key = $this->setServiceKey();
        $this->insertCustomer('mysql_b', ['name' => 'Ibu Tes', 'customer_id' => 'ZZVER01', 'whatsapp' => '081299991234']);
        $anak = '081277770000';
        $exec = fn (string $sender) => $this->postJson('/api/integrasi/tools/execute',
            ['name' => 'get_customer'], $this->headers($key, null, $sender));
        $verif = fn (array $body) => $this->postJson('/api/integrasi/pelanggan/verifikasi', ['whatsapp' => $anak] + $body, $this->headers($key));

        $exec($anak)->assertStatus(403)->assertJson(['kode' => 'belum_terverifikasi']);
        $this->postJson('/api/integrasi/pelanggan/cari', ['whatsapp' => $anak], $this->headers($key))
            ->assertOk()->assertJsonPath('count', 0)->assertJsonPath('terverifikasi', false);

        // Tanpa ID maupun nomor → 422. Salah → pesan sama untuk ID dan nomor.
        $verif([])->assertStatus(422);
        $verif(['customer_id' => 'ZZTIDAKADA'])->assertStatus(422)
            ->assertJson(['kode' => 'tidak_cocok', 'message' => 'ID pelanggan atau nomor tersebut tidak terdaftar.']);
        $verif(['nomor' => '081200000000'])->assertStatus(422)->assertJson(['kode' => 'tidak_cocok']);

        // Cukup ID pelanggan saja (tanpa kode).
        $verif(['customer_id' => 'ZZVER01'])->assertOk()
            ->assertJsonPath('pelanggan.0.customer_id', 'ZZVER01')->assertJsonPath('pelanggan.0.company', 'b')
            ->assertJsonPath('pelanggan.0.verifikasi', 'id_pelanggan');
        $exec($anak)->assertOk()->assertJsonPath('company', 'b')->assertJsonPath('result.name', 'Ibu Tes');

        // Dicabut → kembali ditolak.
        $this->deleteJson('/api/integrasi/pelanggan/verifikasi', ['whatsapp' => $anak], $this->headers($key))->assertOk();
        $exec($anak)->assertStatus(403);

        // Atau cukup nomor HP terdaftar saja (format bebas).
        $verif(['nomor' => '+62 812-9999-1234'])->assertOk()->assertJsonPath('pelanggan.0.verifikasi', 'nomor_hp');
        $exec($anak)->assertOk()->assertJsonPath('result.customer_id', 'ZZVER01');
        $this->postJson('/api/integrasi/pelanggan/cari', ['whatsapp' => $anak], $this->headers($key))
            ->assertOk()->assertJsonPath('count', 1)->assertJsonPath('pelanggan.0.verifikasi', 'nomor_hp');
    }

    public function test_verifikasi_lewat_nomor_memberi_semua_layanan_nomor_itu(): void
    {
        $key = $this->setServiceKey();
        $this->insertCustomer('mysql',   ['customer_id' => 'ZZVN001', 'whatsapp' => '081299992000']);
        $this->insertCustomer('mysql_b', ['customer_id' => 'ZZVN002', 'whatsapp' => '6281299992000']);

        $this->postJson('/api/integrasi/pelanggan/verifikasi', ['whatsapp' => '081266661111', 'nomor' => '081299992000'], $this->headers($key))
            ->assertOk()->assertJsonPath('count', 2);
        $this->postJson('/api/integrasi/tools/execute', ['name' => 'get_customer'], $this->headers($key, null, '081266661111'))
            ->assertOk()->assertJsonPath('result.jumlah_layanan', 2);
    }

    /**
     * Satu orang sering punya beberapa langganan atas nomor yang berbeda —
     * rumah dan toko. Nomor yang SUDAH terdaftar harus tetap bisa membuktikan
     * langganan keduanya; kalau tidak, pelanggan yang dikenal justru lebih
     * terbatas daripada orang asing, yang memang boleh verifikasi lewat ID.
     */
    public function test_nomor_terdaftar_tetap_bisa_menambah_langganan_lain(): void
    {
        $key = $this->setServiceKey();
        // Nomor pengirim sudah terdaftar di langganan rumah.
        $this->insertCustomer('mysql', ['customer_id' => 'ZZDUA001', 'name' => 'Budi Rumah', 'whatsapp' => '081277001100']);
        // Langganan toko atas nomor lain — tidak otomatis terlihat.
        $this->insertCustomer('mysql', ['customer_id' => 'ZZDUA002', 'name' => 'Budi Toko', 'whatsapp' => '081299887766']);

        $pengirim = $this->headers($key, null, '081277001100');

        // Sebelum verifikasi: hanya langganan rumah.
        $this->postJson('/api/integrasi/pelanggan/cari', ['whatsapp' => '081277001100'], $this->headers($key))
            ->assertOk()->assertJsonPath('count', 1)
            ->assertJsonPath('pelanggan.0.customer_id', 'ZZDUA001')
            ->assertJsonPath('pelanggan.0.verifikasi', 'nomor_terdaftar');

        // Alat untuk langganan toko ditolak dulu, dengan kode yang bisa
        // ditindaklanjuti bot.
        $this->postJson('/api/integrasi/tools/execute',
            ['name' => 'get_customer', 'arguments' => ['customer_id' => 'ZZDUA002']], $pengirim)
            ->assertStatus(403)->assertJsonPath('kode', 'bukan_milik_pengirim');

        // Pelanggan menyebut ID langganan tokonya — verifikasi diterima
        // walaupun nomornya sudah terdaftar di langganan lain.
        $this->postJson('/api/integrasi/pelanggan/verifikasi',
            ['whatsapp' => '081277001100', 'customer_id' => 'ZZDUA002'], $this->headers($key))
            ->assertOk();

        // Sesudahnya: kedua langganan terlihat, dengan asal pengenalan
        // masing-masing, dan alatnya bisa dipakai untuk yang kedua.
        $resp = $this->postJson('/api/integrasi/pelanggan/cari', ['whatsapp' => '081277001100'], $this->headers($key))
            ->assertOk()->assertJsonPath('count', 2);
        $this->assertSame(['ZZDUA001', 'ZZDUA002'], array_column($resp->json('pelanggan'), 'customer_id'));
        $this->assertSame(['nomor_terdaftar', 'id_pelanggan'], array_column($resp->json('pelanggan'), 'verifikasi'));

        $this->postJson('/api/integrasi/tools/execute',
            ['name' => 'get_customer', 'arguments' => ['customer_id' => 'ZZDUA002']], $pengirim)
            ->assertOk()->assertJsonPath('customer_id', 'ZZDUA002');
    }

    public function test_mode_ketat_wajib_id_dan_kode(): void
    {
        $key = $this->setServiceKey();
        \App\Services\IntegrasiGateway::saveSettings(['verif_mode' => 'id_kode']);
        $this->insertCustomer('mysql', ['customer_id' => 'ZZKTT01', 'whatsapp' => '081299993456']);
        $verif = fn (array $body) => $this->postJson('/api/integrasi/pelanggan/verifikasi', ['whatsapp' => '081266662222'] + $body, $this->headers($key));

        $verif(['nomor' => '081299993456'])->assertStatus(422);
        $verif(['customer_id' => 'ZZKTT01'])->assertStatus(422);
        $verif(['customer_id' => 'ZZKTT01', 'kode' => '0000'])->assertStatus(422)
            ->assertJson(['message' => 'ID pelanggan atau kode verifikasi tidak cocok.']);
        $verif(['customer_id' => 'ZZKTT01', 'kode' => '3456'])->assertOk()->assertJsonPath('count', 1);
    }

    /**
     * Nomor pelanggan boleh tersimpan di kolom `phone` saja. Pencarian lewat
     * nomor memang menerima keduanya, jadi mode ketat harus menerima keduanya
     * juga — kalau tidak, pelanggan itu tidak akan pernah bisa lolos verifikasi
     * meski menyebut 4 digit yang benar.
     */
    public function test_mode_ketat_menerima_4_digit_dari_kolom_phone(): void
    {
        $key = $this->setServiceKey();
        \App\Services\IntegrasiGateway::saveSettings(['verif_mode' => 'id_kode']);
        $this->insertCustomer('mysql', ['customer_id' => 'ZZPHN01', 'whatsapp' => null, 'phone' => '081277778888']);
        $verif = fn (array $body) => $this->postJson('/api/integrasi/pelanggan/verifikasi', ['whatsapp' => '081266663333'] + $body, $this->headers($key));

        $verif(['customer_id' => 'ZZPHN01', 'kode' => '1111'])->assertStatus(422);
        $verif(['customer_id' => 'ZZPHN01', 'kode' => '8888'])->assertOk()->assertJsonPath('count', 1);
    }

    public function test_verifikasi_terkunci_setelah_5_kali_salah(): void
    {
        $key = $this->setServiceKey();
        $this->insertCustomer('mysql', ['customer_id' => 'ZZLOCK1', 'whatsapp' => '081299995678']);
        $body = fn ($id) => ['whatsapp' => '081266660000', 'customer_id' => $id];

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/integrasi/pelanggan/verifikasi', $body('ZZSALAH' . $i), $this->headers($key))->assertStatus(422);
        }
        // ID benar pun ditolak selama terkunci.
        $this->postJson('/api/integrasi/pelanggan/verifikasi', $body('ZZLOCK1'), $this->headers($key))
            ->assertStatus(429)->assertJson(['kode' => 'terkunci']);
    }

    // ── Masa berlaku sesi (berlaku_sampai) ─────────────────────────────────

    /** Nomor yang terdaftar dikenali tanpa verifikasi → tidak pernah kedaluwarsa. */
    public function test_cari_nomor_terdaftar_tanpa_masa_berlaku(): void
    {
        $key = $this->setServiceKey();
        $this->insertCustomer('mysql', ['customer_id' => 'ZZEXP01', 'whatsapp' => '081299996001']);

        $this->postJson('/api/integrasi/pelanggan/cari', ['whatsapp' => '081299996001'], $this->headers($key))
            ->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('pelanggan.0.verifikasi', 'nomor_terdaftar')
            ->assertJsonPath('berlaku_sampai', null)
            ->assertJsonPath('berlaku_sampai_iso', null);
    }

    /** Verifikasi lewat ID: default 1 jam, dilaporkan di cari & verifikasi (lengkap dengan offset). */
    public function test_cari_setelah_verifikasi_melaporkan_masa_berlaku_satu_jam(): void
    {
        $key = $this->setServiceKey();
        $this->insertCustomer('mysql', ['customer_id' => 'ZZEXP02', 'whatsapp' => '081299996002']);
        $anak = '081277776002';

        $habis = now()->addHour();
        $verif = $this->postJson('/api/integrasi/pelanggan/verifikasi',
            ['whatsapp' => $anak, 'customer_id' => 'ZZEXP02'], $this->headers($key))->assertOk();

        $cari = $this->postJson('/api/integrasi/pelanggan/cari', ['whatsapp' => $anak], $this->headers($key))
            ->assertOk()
            ->assertJsonPath('pelanggan.0.verifikasi', 'id_pelanggan')
            ->assertJsonPath('berlaku_sampai', $verif->json('berlaku_sampai'))
            ->assertJsonPath('berlaku_sampai_iso', $verif->json('berlaku_sampai_iso'));

        // ± 1 jam dari sekarang (bukan 24 jam).
        $sampai = \Illuminate\Support\Carbon::parse($cari->json('berlaku_sampai'));
        $this->assertLessThanOrEqual(5, abs($sampai->diffInSeconds($habis)));
        $this->assertEqualsWithDelta(60, now()->diffInMinutes($sampai, false), 1);

        // Bentuk ISO memuat offset zona waktu supaya klien bahasa lain tidak salah baca.
        $iso = $cari->json('berlaku_sampai_iso');
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(Z|[+-]\d{2}:\d{2})$/', $iso);
        $this->assertSame($sampai->getTimestamp(), \Illuminate\Support\Carbon::parse($iso)->getTimestamp());

        // Baris pelanggan tidak berubah bentuknya.
        $this->assertSame(
            ['company', 'id', 'customer_id', 'name', 'whatsapp', 'status', 'service_status', 'package', 'address', 'zone', 'zone_id', 'odp', 'odp_id', 'olt', 'olt_id', 'verifikasi'],
            array_keys($cari->json('pelanggan.0'))
        );
    }

    /** Sesi yang sudah berjalan 40 menit menyisakan 20 menit — tidak di-reset tiap kali dicari. */
    public function test_masa_berlaku_menyusut_dan_tidak_diperpanjang_oleh_pencarian(): void
    {
        $key = $this->setServiceKey();
        $this->insertCustomer('mysql', ['customer_id' => 'ZZEXP03', 'whatsapp' => '081299996003']);
        $anak = '081277776003';

        $awal = $this->postJson('/api/integrasi/pelanggan/verifikasi',
            ['whatsapp' => $anak, 'customer_id' => 'ZZEXP03'], $this->headers($key))
            ->assertOk()->json('berlaku_sampai');

        $this->travel(40)->minutes();
        $lagi = $this->postJson('/api/integrasi/pelanggan/cari', ['whatsapp' => $anak], $this->headers($key))
            ->assertOk()->assertJsonPath('count', 1);

        // Waktu habis tetap sama, sisanya tinggal ±20 menit.
        $this->assertSame($awal, $lagi->json('berlaku_sampai'));
        $this->assertEqualsWithDelta(20, now()->diffInMinutes(\Illuminate\Support\Carbon::parse($lagi->json('berlaku_sampai')), false), 1);

        // Lewat 1 jam → verifikasi habis, pengirim tidak dikenali lagi.
        $this->travel(25)->minutes();
        $this->postJson('/api/integrasi/pelanggan/cari', ['whatsapp' => $anak], $this->headers($key))
            ->assertOk()
            ->assertJsonPath('count', 0)
            ->assertJsonPath('terverifikasi', false)
            ->assertJsonPath('berlaku_sampai', null)
            ->assertJsonPath('berlaku_sampai_iso', null);
        $this->travelBack();
    }

    /** Admin boleh menaikkan jendela verifikasi; yang berubah hanya defaultnya. */
    public function test_jendela_verifikasi_pilihan_admin_tetap_dipakai(): void
    {
        $key = $this->setServiceKey();
        IntegrasiGateway::saveSettings(['verifikasi_jam' => '6']);
        $this->insertCustomer('mysql', ['customer_id' => 'ZZEXP04', 'whatsapp' => '081299996004']);
        $anak = '081277776004';

        $this->assertSame(6, IntegrasiGateway::verifyHours());
        $this->postJson('/api/integrasi/pelanggan/verifikasi',
            ['whatsapp' => $anak, 'customer_id' => 'ZZEXP04'], $this->headers($key))->assertOk();

        $sampai = \Illuminate\Support\Carbon::parse(
            $this->postJson('/api/integrasi/pelanggan/cari', ['whatsapp' => $anak], $this->headers($key))
                ->assertOk()->json('berlaku_sampai'));
        $this->assertEqualsWithDelta(360, now()->diffInMinutes($sampai, false), 1);
    }

    /** Entri cache lama (sebelum ada `until`) tetap jalan: dilaporkan null, bukan error. */
    public function test_entri_verifikasi_lama_tanpa_waktu_habis_tidak_merusak(): void
    {
        $key = $this->setServiceKey();
        $this->insertCustomer('mysql', ['customer_id' => 'ZZEXP05', 'whatsapp' => '081299996005']);
        $anak = '6281277776005';

        \Illuminate\Support\Facades\Cache::put('integrasi:verifikasi:' . $anak,
            [['company' => 'a', 'customer_id' => 'ZZEXP05', 'via' => 'id_pelanggan']], now()->addHour());

        $this->postJson('/api/integrasi/pelanggan/cari', ['whatsapp' => $anak], $this->headers($key))
            ->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('pelanggan.0.customer_id', 'ZZEXP05')
            ->assertJsonPath('berlaku_sampai', null)
            ->assertJsonPath('berlaku_sampai_iso', null);
    }

    // ── Pencarian pelanggan per WhatsApp ────────────────────────────────────

    public function test_cari_pelanggan_dari_format_08_maupun_628(): void
    {
        $key = $this->setServiceKey();
        $id  = $this->insertCustomer('mysql', [
            'name' => 'Budi Tes', 'customer_id' => 'ZZWA001', 'whatsapp' => '081299990001',
            'portal_password' => bcrypt('rahasia'), 'portal_password_plain' => 'rahasia',
            'id_card' => '3201000000000001', 'ktp_photo' => 'ktp/budi.jpg', 'photo_house' => 'rumah/budi.jpg',
        ]);

        foreach (['081299990001', '6281299990001', '+62 812-9999-0001'] as $input) {
            $resp = $this->postJson('/api/integrasi/pelanggan/cari', ['whatsapp' => $input], $this->headers($key))
                ->assertOk()
                ->assertJsonPath('whatsapp', '6281299990001')
                ->assertJsonPath('count', 1)
                ->assertJsonPath('pelanggan.0.id', $id)
                ->assertJsonPath('pelanggan.0.company', 'a');

            $row = $resp->json('pelanggan.0');
            $this->assertSame(
                ['company', 'id', 'customer_id', 'name', 'whatsapp', 'status', 'service_status', 'package', 'address', 'zone', 'zone_id', 'odp', 'odp_id', 'olt', 'olt_id', 'verifikasi'],
                array_keys($row)
            );
            $this->assertSame('nomor_terdaftar', $row['verifikasi']);
            $body = $resp->getContent();
            foreach (['rahasia', '3201000000000001', 'ktp/budi.jpg', 'rumah/budi.jpg', 'portal_password'] as $secret) {
                $this->assertStringNotContainsString($secret, $body);
            }
        }

        // Pelanggan tersimpan format 628 juga ditemukan dari input 08.
        $this->insertCustomer('mysql', ['name' => 'Sari Tes', 'customer_id' => 'ZZWA002', 'whatsapp' => '6281299990002']);
        $this->postJson('/api/integrasi/pelanggan/cari', ['whatsapp' => '081299990002'], $this->headers($key))
            ->assertOk()->assertJsonPath('count', 1)->assertJsonPath('pelanggan.0.customer_id', 'ZZWA002');
    }

    public function test_cari_pelanggan_banyak_layanan_lintas_perusahaan(): void
    {
        $key = $this->setServiceKey();
        $this->insertCustomer('mysql',   ['customer_id' => 'ZZML001', 'whatsapp' => '081299990003']);
        $this->insertCustomer('mysql',   ['customer_id' => 'ZZML002', 'whatsapp' => '6281299990003']);
        $this->insertCustomer('mysql_b', ['customer_id' => 'ZZML003', 'whatsapp' => '081299990003']);

        $resp = $this->postJson('/api/integrasi/pelanggan/cari', ['whatsapp' => '6281299990003'], $this->headers($key))
            ->assertOk()->assertJsonPath('count', 3);
        $this->assertSame(['a', 'a', 'b'], array_column($resp->json('pelanggan'), 'company'));

        // Beberapa layanan → get_customer tanpa ID mengembalikan SEMUA layanan pengirim.
        $all = $this->postJson('/api/integrasi/tools/execute', ['name' => 'get_customer'], $this->headers($key, null, '081299990003'))
            ->assertOk()->assertJsonPath('result.jumlah_layanan', 3);
        $this->assertSame(['ZZML001', 'ZZML002', 'ZZML003'], array_column($all->json('result.layanan'), 'customer_id'));
        $this->assertSame(['a', 'a', 'b'], array_column($all->json('result.layanan'), 'company'));

        // Memilih satu layanan tetap bisa.
        $this->postJson('/api/integrasi/tools/execute', ['name' => 'get_customer', 'arguments' => ['customer_id' => 'ZZML003']], $this->headers($key, null, '081299990003'))
            ->assertOk()->assertJsonPath('company', 'b')->assertJsonPath('customer_id', 'ZZML003');

        $this->postJson('/api/integrasi/pelanggan/cari', ['whatsapp' => '081299999999'], $this->headers($key))
            ->assertOk()->assertJsonPath('count', 0)->assertJsonPath('pelanggan', []);

        $this->postJson('/api/integrasi/pelanggan/cari', ['whatsapp' => '12'], $this->headers($key))
            ->assertStatus(422)->assertJson(['message' => 'Nomor WhatsApp tidak valid.']);
    }

    // ── Konteks perusahaan ──────────────────────────────────────────────────

    public function test_konteks_perusahaan_sama_dengan_yang_dilihat_admin(): void
    {
        $key = $this->setServiceKey();
        $this->insertCustomer('mysql',   ['name' => 'Zz Konteks Alpha', 'customer_id' => 'ZZCTXA1', 'whatsapp' => '081299990040']);
        $this->insertCustomer('mysql_b', ['name' => 'Zz Konteks Beta',  'customer_id' => 'ZZCTXB1', 'whatsapp' => '081299990041']);

        $viaApi = fn (string $pengirim, ?string $company) => $this->postJson('/api/integrasi/tools/execute',
            ['name' => 'get_customer', 'arguments' => []], $this->headers($key, $company, $pengirim)
        )->assertOk()->json();

        // Perusahaan mengikuti pelanggan pengirim, bukan X-Company yang (salah) dikirim.
        $b = $viaApi('081299990041', 'a');
        $a = $viaApi('081299990040', 'b');
        $this->assertSame('b', $b['company']);
        $this->assertSame('a', $a['company']);

        // Sama persis dengan yang dilihat admin perusahaan itu (SetCompanyContext dari user login).
        $this->assertSame($this->asAdminOf(CompanyContext::COMPANY_B, 'get_customer', ['customer_id' => 'ZZCTXB1']), $b['result']);
        $this->assertSame($this->asAdminOf(CompanyContext::COMPANY_A, 'get_customer', ['customer_id' => 'ZZCTXA1']), $a['result']);
    }

    /** Jalankan alat sebagaimana admin perusahaan $companyId melihatnya. */
    private function asAdminOf(int $companyId, string $tool, array $args): array
    {
        $userId = DB::connection('mysql')->table('users')->insertGetId([
            'name' => 'Admin Tes ' . $companyId, 'email' => 'admin' . $companyId . '_' . uniqid() . '@tes.local',
            'password' => bcrypt('x'), 'company_id' => $companyId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs(User::on('mysql')->findOrFail($userId));

        // Mulai dari keadaan netral seperti request baru.
        DB::setDefaultConnection('mysql');
        config(['database.default' => 'mysql']);
        app(CompanyContext::class)->set(null);

        $result = null;
        app(SetCompanyContext::class)->handle(Request::create('/ai-assistant/chat', 'POST'), function () use (&$result, $tool, $args) {
            $result = json_decode(json_encode(app(AiAssistantTools::class)->execute($tool, $args)), true);
            return response('ok');
        });

        auth()->logout();
        DB::setDefaultConnection('mysql');
        config(['database.default' => 'mysql']);
        return $result;
    }

    // ── Fixture tiket (insert mentah, seperti helper di IntegrasiTestCase) ───

    private function insertTicket(string $conn, int $customerId, array $attrs = []): int
    {
        return DB::connection($conn)->table('tickets')->insertGetId(array_merge([
            'ticket_number' => 'TKT-ZZ-' . random_int(100000, 999999),
            'type'          => 'gangguan',
            'customer_id'   => $customerId,
            'title'         => 'Gangguan Tes',
            'priority'      => 'medium',
            'status'        => 'open',
            'created_at'    => now(),
            'updated_at'    => now(),
        ], $attrs));
    }

    private function insertProgress(string $conn, int $ticketId, array $attrs = []): int
    {
        return DB::connection($conn)->table('ticket_progresses')->insertGetId(array_merge([
            'ticket_id'  => $ticketId,
            'actor_type' => 'technician',
            'actor_name' => 'Teknisi Tes',
            'message'    => 'Sedang dicek',
            'created_at' => now(),
            'updated_at' => now(),
        ], $attrs));
    }

    /** Kategori gangguan bersifat global → selalu di koneksi mysql (DB A). */
    private function insertComplaintType(string $name): int
    {
        return DB::connection('mysql')->table('complaint_types')->insertGetId([
            'name' => $name, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
