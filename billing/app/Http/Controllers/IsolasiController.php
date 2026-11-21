<?php
namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Invoice;
use Illuminate\Http\Request;

class IsolasiController extends Controller
{
    public function index(Request $request, ?string $customerId = null)
    {
        $customerId = $customerId ?? $request->query('id');

        $customer = null;
        $invoices = collect();

        if ($customerId) {
            $customer = Customer::with(['package', 'zone', 'reseller'])
                ->where('customer_id', $customerId)
                ->first();

            if ($customer) {
                $invoices = Invoice::where('customer_id', $customer->id)
                    ->whereIn('status', ['unpaid', 'overdue', 'partial'])
                    ->orderBy('due_date')
                    ->get();

                foreach ($invoices as $inv) {
                    $inv->ensurePublicToken();
                }
            }
        }

        $companyName    = setting('company_name', config('app.name'));
        $companyLogo    = setting('company_logo') ? asset('storage/' . setting('company_logo')) : null;
        $csWhatsapp     = setting('contact_cs_whatsapp', setting('company_phone', ''));
        $csName         = setting('contact_cs_name', 'Customer Service');
        $companyPhone   = setting('company_phone', '');
        $companyAddress = setting('company_address', '');

        // Template isolir (editable via Mikrotik → Template Isolir)
        $isolirTitle      = setting('isolir_header_title', 'Layanan Internet Diisolir');
        $isolirSubtitle   = setting('isolir_header_subtitle', 'Akses internet Anda dibatasi sementara. Selesaikan tagihan untuk memulihkan layanan.');
        $isolirColorFrom  = setting('isolir_color_from', '#dc2626');
        $isolirColorTo    = setting('isolir_color_to', '#991b1b');
        $isolirBanner     = setting('isolir_banner_image') ? storage_url(setting('isolir_banner_image')) : null;
        $isolirStep1      = setting('isolir_step1', '<strong>Bayar tagihan</strong> yang tertunggak melalui tombol <em>Bayar Sekarang</em> di atas, atau konfirmasi langsung ke CS.');
        $isolirStep2      = setting('isolir_step2', '<strong>Kirim bukti pembayaran</strong> ke nomor WhatsApp CS di bawah agar dapat diproses lebih cepat.');
        $isolirStep3      = setting('isolir_step3', 'Layanan internet Anda akan <strong>dipulihkan otomatis</strong> setelah pembayaran dikonfirmasi oleh tim kami.');
        $isolirFooterText = setting('isolir_footer_text', '');

        return view('isolasi.index', compact(
            'customer', 'invoices',
            'companyName', 'companyLogo',
            'csWhatsapp', 'csName',
            'companyPhone', 'companyAddress',
            'isolirTitle', 'isolirSubtitle',
            'isolirColorFrom', 'isolirColorTo', 'isolirBanner',
            'isolirStep1', 'isolirStep2', 'isolirStep3', 'isolirFooterText'
        ));
    }
}
