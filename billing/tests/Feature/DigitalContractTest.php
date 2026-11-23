<?php

namespace Tests\Feature;

use App\Models\ContractTemplate;
use App\Models\Customer;
use App\Models\CustomerContract;
use App\Models\Setting;
use App\Support\Features\Contract;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * Kontrak Digital: render template aman (XSS), auto-create saat pelanggan dibuat, halaman tanda tangan
 * publik, proses tanda tangan (PNG + hash + PDF), kontrak signed/void tidak bisa ditandatangani ulang,
 * fitur nonaktif tidak membuat apa pun.
 *
 * WA tidak pernah terkirim di unit test (Contract::sendWa melewati saat runningUnitTests) dan semua
 * request HTTP keluar dicegah. File tanda tangan/PDF ditulis ke Storage::fake('local').
 */
class DigitalContractTest extends IntegrasiTestCase
{
    private const CONN = 'mysql';

    /** PNG 20x12 valid (tanda tangan tiruan). */
    private const PNG_B64 = 'iVBORw0KGgoAAAANSUhEUgAAABQAAAAMCAYAAABiDJ37AAAAGElEQVR4nGNgYGD4T2U8auCogaMG0t9AAJAQ7xEWRMCzAAAAAElFTkSuQmCC';

    protected function setUp(): void
    {
        parent::setUp();
        if (!Contract::ready(self::CONN)) {
            $this->markTestSkipped('Migration Kontrak Digital belum dijalankan.');
        }
        Http::preventStrayRequests();
        Storage::fake(Contract::DISK);
        Setting::set('contract_enabled', '1');
        Setting::set('contract_auto_send', '1');

        ContractTemplate::on(self::CONN)->where('is_default', true)->update(['is_default' => false]);
        ContractTemplate::on(self::CONN)->create([
            'name'       => 'Template Tes',
            'body'       => "# PERJANJIAN\nNomor **{nomor_kontrak}**\n\n## Pasal 1\nPelanggan {nama_pelanggan} ({id_pelanggan}) di {alamat}.",
            'is_default' => true,
            'is_active'  => true,
        ]);
    }

    private function customer(array $attrs = []): Customer
    {
        $id = $this->insertCustomer(self::CONN, array_merge(['whatsapp' => '6281200000000'], $attrs));
        return Customer::on(self::CONN)->findOrFail($id);
    }

    private function contract(array $attrs = []): CustomerContract
    {
        $k = Contract::createAndSend($this->customer(), null, false);
        if ($attrs) $k->update($attrs);
        return $k->fresh();
    }

    private function dataUrl(): string
    {
        return 'data:image/png;base64,' . self::PNG_B64;
    }

    public function test_render_template_meng_escape_nilai(): void
    {
        $html = Contract::render("## Judul <b>x</b>\nHalo {nama_pelanggan}, **penting** {tidak_dikenal}", [
            'nama_pelanggan' => '<script>alert(1)</script> **tebal** {alamat}',
            'alamat'         => 'BOCOR',
        ]);

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        $this->assertStringNotContainsString('<b>x</b>', $html);
        $this->assertStringContainsString('&lt;b&gt;x&lt;/b&gt;', $html);
        $this->assertStringContainsString('<h3>', $html);
        $this->assertStringContainsString('<strong>penting</strong>', $html);
        // Format & placeholder di dalam NILAI tidak diproses.
        $this->assertStringContainsString('**tebal** {alamat}', $html);
        $this->assertStringNotContainsString('BOCOR', $html);
        $this->assertStringContainsString('{tidak_dikenal}', $html);
    }

    public function test_kontrak_dibuat_otomatis_saat_pelanggan_dibuat(): void
    {
        $c = $this->customer(['name' => 'Andi <Tes>']);

        Contract::onCustomerCreated($c);

        $k = CustomerContract::on(self::CONN)->where('customer_id', $c->id)->first();
        $this->assertNotNull($k);
        $this->assertSame('sent', $k->status);
        $this->assertMatchesRegularExpression('#^KTR/\d{4}/\d{2}/\d{6}$#', $k->number);
        $this->assertSame(40, strlen($k->token));
        $this->assertStringContainsString('Andi &lt;Tes&gt;', $k->body_snapshot);
        $this->assertStringContainsString($k->number, $k->body_snapshot);
        $this->assertSame($k->id, Contract::forCustomer($c)?->id);

        // Idempoten: panggilan kedua tidak membuat kontrak baru.
        $again = Contract::createAndSend($c, null, false);
        $this->assertSame($k->id, $again->id);
        $this->assertSame(1, CustomerContract::on(self::CONN)->where('customer_id', $c->id)->count());

        // Hook terdaftar pada event Customer::created.
        $this->assertTrue(Customer::getEventDispatcher()->hasListeners('eloquent.created: ' . Customer::class));
    }

    public function test_fitur_nonaktif_tidak_membuat_kontrak(): void
    {
        Setting::set('contract_enabled', '0');
        $c = $this->customer();
        Contract::onCustomerCreated($c);
        $this->assertFalse(CustomerContract::on(self::CONN)->where('customer_id', $c->id)->exists());

        Setting::set('contract_enabled', '1');
        Setting::set('contract_auto_send', '0');
        $c2 = $this->customer();
        Contract::onCustomerCreated($c2);
        $this->assertFalse(CustomerContract::on(self::CONN)->where('customer_id', $c2->id)->exists());
    }

    public function test_halaman_tanda_tangan_publik_tampil(): void
    {
        $k = $this->contract();

        $this->get(route('contract.sign', $k->token))
            ->assertOk()
            ->assertSee($k->number)
            ->assertSee('Saya telah membaca dan menyetujui')
            ->assertSee('signature_pad@4.1.7', false);

        $this->get('/kontrak/' . str_repeat('x', 40))->assertNotFound();
    }

    public function test_tanda_tangan_menyimpan_png_hash_dan_pdf(): void
    {
        $k = $this->contract();

        $this->post(route('contract.sign.submit', $k->token), [
            'agree'       => '1',
            'signer_name' => 'Budi Penanda',
            'signature'   => $this->dataUrl(),
        ])->assertRedirect(route('contract.sign', $k->token))->assertSessionHas('success');

        $k->refresh();
        $this->assertSame('signed', $k->status);
        $this->assertSame('Budi Penanda', $k->signer_name);
        $this->assertNotNull($k->signed_at);
        $this->assertNotNull($k->signed_ip);
        $this->assertSame(64, strlen((string) $k->document_hash));
        Storage::disk(Contract::DISK)->assertExists($k->signature_path);
        $this->assertSame(base64_decode(self::PNG_B64), Storage::disk(Contract::DISK)->get($k->signature_path));
        $this->assertTrue(Contract::verify($k));
        $this->assertNotNull($k->pdf_path);
        Storage::disk(Contract::DISK)->assertExists($k->pdf_path);
        $this->assertStringStartsWith('%PDF', (string) Storage::disk(Contract::DISK)->get($k->pdf_path));

        $this->get(route('contract.sign', $k->token))->assertOk()->assertSee('Sudah Ditandatangani');
        $this->get(route('contract.pdf', $k->token))->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_kontrak_yang_sudah_ditandatangani_tidak_bisa_ditandatangani_ulang(): void
    {
        $k = $this->contract();
        Contract::sign($k, 'Pertama', $this->dataUrl(), '10.0.0.1', 'UA');
        $k->refresh();
        $hash = $k->document_hash;

        $this->post(route('contract.sign.submit', $k->token), [
            'agree' => '1', 'signer_name' => 'Kedua', 'signature' => $this->dataUrl(),
        ])->assertRedirect()->assertSessionHas('error');

        $k->refresh();
        $this->assertSame('Pertama', $k->signer_name);
        $this->assertSame($hash, $k->document_hash);

        $this->expectException(\RuntimeException::class);
        Contract::sign($k, 'Ketiga', $this->dataUrl());
    }

    public function test_kontrak_void_tidak_bisa_ditandatangani(): void
    {
        $k = $this->contract();
        Contract::void($k, 'Salah paket');
        $k->refresh();
        $this->assertSame('void', $k->status);
        $this->assertNull(Contract::forCustomer($k->customer));

        $this->get(route('contract.sign', $k->token))->assertOk()->assertSee('telah dibatalkan');
        $this->post(route('contract.sign.submit', $k->token), [
            'agree' => '1', 'signer_name' => 'X', 'signature' => $this->dataUrl(),
        ])->assertSessionHas('error');
        $this->assertSame('void', $k->fresh()->status);
        $this->assertNull($k->fresh()->signature_path);
    }

    public function test_kontrak_bertanda_tangan_tetap_ada_saat_pelanggan_dihapus(): void
    {
        $c = $this->customer(['name' => 'Siti Arsip', 'customer_id' => 'ZZARSIP01']);
        $k = Contract::createAndSend($c, null, false);
        Contract::sign($k, 'Siti Arsip', $this->dataUrl(), '10.0.0.2', 'UA');
        $this->assertSame('Siti Arsip', $k->fresh()->customer_name);
        $this->assertSame('ZZARSIP01', $k->fresh()->customer_code);

        DB::connection(self::CONN)->table('customers')->where('id', $c->id)->delete();

        $k = CustomerContract::on(self::CONN)->find($k->id);
        $this->assertNotNull($k, 'kontrak bertanda tangan tidak boleh ikut terhapus');
        $this->assertNull($k->customer_id);
        $this->assertSame('signed', $k->status);
        $this->assertSame('Siti Arsip', $k->customerName());
        $this->assertTrue(Contract::verify($k));
        $this->get(route('contract.sign', $k->token))->assertOk()->assertSee('Siti Arsip');
    }

    public function test_tanda_tangan_tidak_valid_ditolak(): void
    {
        $k = $this->contract();
        foreach (['data:image/svg+xml;base64,PHN2Zz4=', 'data:image/png;base64,' . base64_encode('bukan png sama sekali, hanya teks biasa yang cukup panjang untuk lolos panjang minimum'), 'javascript:alert(1)'] as $bad) {
            $this->post(route('contract.sign.submit', $k->token), [
                'agree' => '1', 'signer_name' => 'X', 'signature' => $bad,
            ])->assertSessionHas('error');
        }
        $this->post(route('contract.sign.submit', $k->token), [
            'signer_name' => 'X', 'signature' => $this->dataUrl(),
        ])->assertSessionHasErrors('agree');
        $this->assertSame('draft', $k->fresh()->status);
    }
}
