<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Setting;
use App\Models\WhatsappTemplate;
use App\Support\Features\Branch\BranchProfile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * Identitas Cabang di Tagihan & Portal: saklar mati → partial kosong (byte-identik) & placeholder WA
 * kosong; saklar hidup → nama/alamat/WA/rekening/catatan cabang tampil di cetak, PDF, invoice publik,
 * portal & placeholder WA; cabang nonaktif / tanpa data profil / fitur cabang mati → tidak tampil.
 */
class BranchProfileTest extends IntegrasiTestCase
{
    private const CONN = 'mysql';
    private const PARTIALS = [
        'features.branch.profile.invoice-print',
        'features.branch.profile.invoice-pdf',
        'features.branch.profile.invoice-public',
        'features.branch.profile.portal-invoices',
    ];
    private static bool $tablesReady = false;

    /** Tabel cabang dibuat SEBELUM transaksi tes dimulai (DDL MySQL = implicit commit). */
    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$tablesReady) {
            $files = [
                $app->databasePath('migrations/2026_12_07_100000_create_branches_tables.php'),
                $app->databasePath('migrations/2026_12_07_100100_add_branch_id_columns.php'),
            ];
            $original = DB::getDefaultConnection();
            foreach (['mysql', 'mysql_b'] as $conn) {
                DB::setDefaultConnection($conn);
                foreach ($files as $f) {
                    try { if (is_file($f)) (require $f)->up(); } catch (\Throwable) { /* tes terkait di-skip */ }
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
        if (!Schema::connection(self::CONN)->hasTable('branches')
            || !Schema::connection(self::CONN)->hasColumn('customers', 'branch_id')) {
            $this->markTestSkipped('Migration Multi Cabang belum dijalankan.');
        }
        Http::preventStrayRequests();
        Setting::set('branch_enabled', '0');
        Setting::set('branch_invoice_profile', '0');
    }

    // ── Fixture ──────────────────────────────────────────────────────────────

    private function enable(): void
    {
        Setting::set('branch_enabled', '1');
        Setting::set('branch_invoice_profile', '1');
    }

    private function branch(array $attrs = []): Branch
    {
        return Branch::on(self::CONN)->create(array_merge([
            'code'          => 'CB' . random_int(10000, 99999),
            'name'          => 'Cabang Sukamaju',
            'is_active'     => true,
            'address'       => 'Jl. Cabang No. 7, Sukamaju',
            'phone'         => '0266-123456',
            'whatsapp'      => '081234567890',
            'email'         => 'sukamaju@isp.test',
            'bank_accounts' => [
                ['bank' => 'BCA', 'number' => '7770001111', 'holder' => 'PT Cabang Sukamaju'],
                ['bank' => '', 'number' => '', 'holder' => 'baris kosong diabaikan'],
            ],
            'invoice_note'  => 'Bayar di loket cabang jam 08-16.',
        ], $attrs));
    }

    private function customer(?int $branchId): Customer
    {
        $id = $this->insertCustomer(self::CONN, ['branch_id' => $branchId, 'phone' => '081200000001']);
        return Customer::on(self::CONN)->findOrFail($id);
    }

    private function invoice(Customer $c): Invoice
    {
        $id = $this->insertInvoice(self::CONN, $c->id, [
            'invoice_number' => 'INV-CB-' . random_int(100000, 999999),
            'period_start'   => now()->startOfMonth()->subMonths(random_int(1, 500))->toDateString(),
            'public_token'   => \Illuminate\Support\Str::random(48),
            'subtotal'       => 150000,
        ]);
        return Invoice::on(self::CONN)->with('customer')->findOrFail($id);
    }

    private function renderPartial(string $view, Invoice $inv): string
    {
        return view($view, [
            'invoice' => $inv, 'customer' => $inv->customer, 'tc' => '#1e40af', 'themeColor' => '#1e40af',
        ])->render();
    }

    // ── Saklar mati ──────────────────────────────────────────────────────────

    public function test_saklar_mati_partial_kosong_dan_placeholder_wa_kosong(): void
    {
        $inv = $this->invoice($this->customer($this->branch()->id));

        $this->assertNull(BranchProfile::forCustomer($inv->customer));
        foreach (self::PARTIALS as $view) {
            $this->assertSame('', $this->renderPartial($view, $inv), "Partial {$view} harus kosong saat saklar mati.");
        }
        $this->assertSame(
            ['cabang' => '', 'cabang_alamat' => '', 'cabang_wa' => '', 'cabang_rekening' => ''],
            BranchProfile::waVars($inv->customer)
        );
    }

    public function test_fitur_cabang_mati_walau_profil_tagihan_hidup_tidak_tampil(): void
    {
        $inv = $this->invoice($this->customer($this->branch()->id));
        Setting::set('branch_invoice_profile', '1'); // branch_enabled tetap 0

        $this->assertFalse(BranchProfile::enabled());
        $this->assertNull(BranchProfile::forInvoice($inv));
        $this->assertSame('', $this->renderPartial(self::PARTIALS[0], $inv));
    }

    public function test_pelanggan_tanpa_cabang_cabang_nonaktif_atau_tanpa_profil_tidak_tampil(): void
    {
        $this->enable();

        $tanpa = $this->invoice($this->customer(null));
        $nonaktif = $this->invoice($this->customer($this->branch(['is_active' => false])->id));
        $kosong = $this->invoice($this->customer($this->branch([
            'address' => null, 'phone' => null, 'whatsapp' => null, 'email' => null,
            'bank_accounts' => null, 'invoice_note' => null, 'logo_path' => null,
        ])->id));

        foreach ([$tanpa, $nonaktif, $kosong] as $inv) {
            $this->assertNull(BranchProfile::forInvoice($inv));
            foreach (self::PARTIALS as $view) {
                $this->assertSame('', $this->renderPartial($view, $inv));
            }
            $this->assertSame('', BranchProfile::waVars($inv->customer)['cabang']);
        }
    }

    // ── Saklar hidup ─────────────────────────────────────────────────────────

    public function test_profil_cabang_dan_placeholder_wa(): void
    {
        $this->enable();
        $b = $this->branch();
        $c = $this->customer($b->id);

        $p = BranchProfile::forCustomer($c);
        $this->assertNotNull($p);
        $this->assertSame($b->id, $p['id']);
        $this->assertSame('Cabang Sukamaju', $p['name']);
        $this->assertCount(1, $p['bank_accounts'], 'Baris rekening kosong diabaikan.');

        $vars = BranchProfile::waVars($c);
        $this->assertSame('Cabang Sukamaju', $vars['cabang']);
        $this->assertSame('Jl. Cabang No. 7, Sukamaju', $vars['cabang_alamat']);
        $this->assertSame('6281234567890', $vars['cabang_wa']);
        $this->assertSame('BCA 7770001111 a.n. PT Cabang Sukamaju', $vars['cabang_rekening']);

        // Tanpa WA → pakai nomor telepon cabang.
        $c2 = $this->customer($this->branch(['whatsapp' => null, 'phone' => '0812-9999-0000'])->id);
        $this->assertSame('6281299990000', BranchProfile::waVars($c2)['cabang_wa']);

        // Render template WA memakai placeholder baru; placeholder lama tetap jalan.
        $tpl = new WhatsappTemplate(['body' => 'Halo {nama_pelanggan}, hubungi {cabang} di wa.me/{cabang_wa}. Rekening: {cabang_rekening}']);
        $out = $tpl->render(['nama_pelanggan' => 'Budi'] + $vars);
        $this->assertSame('Halo Budi, hubungi Cabang Sukamaju di wa.me/6281234567890. Rekening: BCA 7770001111 a.n. PT Cabang Sukamaju', $out);
    }

    public function test_partial_tagihan_menampilkan_identitas_cabang(): void
    {
        $this->enable();
        $inv = $this->invoice($this->customer($this->branch()->id));

        foreach (self::PARTIALS as $view) {
            $html = $this->renderPartial($view, $inv);
            $this->assertStringContainsString('Cabang Sukamaju', $html, $view);
            $this->assertStringContainsString('Jl. Cabang No. 7, Sukamaju', $html, $view);
            $this->assertStringContainsString('7770001111', $html, $view);
            $this->assertStringContainsString('PT Cabang Sukamaju', $html, $view);
            $this->assertStringContainsString('Bayar di loket cabang jam 08-16.', $html, $view);
            $this->assertStringNotContainsString('baris kosong diabaikan', $html, $view);
        }
    }

    public function test_halaman_invoice_publik_menampilkan_cabang_hanya_saat_hidup(): void
    {
        $inv = $this->invoice($this->customer($this->branch()->id));

        $this->get(route('invoices.public', $inv->public_token))
            ->assertOk()
            ->assertDontSee('Kantor Cabang')
            ->assertDontSee('7770001111');

        $this->enable();
        $this->get(route('invoices.public', $inv->public_token))
            ->assertOk()
            ->assertSee('Kantor Cabang')
            ->assertSee('Cabang Sukamaju')
            ->assertSee('7770001111');
    }

    public function test_html_escape_data_cabang(): void
    {
        $this->enable();
        $inv = $this->invoice($this->customer($this->branch([
            'name' => 'Cabang <b>X</b>', 'invoice_note' => "<script>alert(1)</script>\nBaris 2",
        ])->id));

        foreach (self::PARTIALS as $view) {
            $html = $this->renderPartial($view, $inv);
            $this->assertStringNotContainsString('<script>alert(1)</script>', $html, $view);
            $this->assertStringNotContainsString('<b>X</b>', $html, $view);
        }
    }
}
