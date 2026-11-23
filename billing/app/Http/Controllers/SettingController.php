<?php
namespace App\Http\Controllers;

use App\Models\Setting;
use App\Models\Zone;
use App\Models\Invoice;
use App\Services\InvoiceTemplateService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use App\Http\Controllers\Concerns\CompressesImageUpload;

class SettingController extends Controller
{
    use CompressesImageUpload;

    public function index()
    {
        Setting::firstOrCreate(
            ['key' => 'default_use_admin_fee'],
            ['value' => '1', 'type' => 'boolean', 'group' => 'general', 'label' => 'Gunakan Biaya Admin di Invoice']
        );

        // Wajib izin lokasi untuk membuka aplikasi lewat web (geo-gate). Default aktif.
        Setting::firstOrCreate(
            ['key' => 'require_location'],
            ['value' => '1', 'type' => 'boolean', 'group' => 'general', 'label' => 'Wajib Izin Lokasi (akses web)']
        );

        // Waktu idle sebelum layar terkunci (lock screen admin), dalam DETIK. Default 60 dtk.
        Setting::firstOrCreate(
            ['key' => 'lock_screen_timeout'],
            ['value' => '60', 'type' => 'number', 'group' => 'general', 'label' => 'Waktu Kunci Layar Otomatis (detik)']
        );

        // Nama dua perusahaan (multi-company) — auto-create kalau belum ada.
        Setting::firstOrCreate(
            ['key' => 'company_a_name'],
            ['value' => \App\Services\CompanyContext::COMPANIES[\App\Services\CompanyContext::COMPANY_A]['name'],
             'type' => 'text', 'group' => 'multi_company', 'label' => 'Nama Perusahaan A']
        );
        Setting::firstOrCreate(
            ['key' => 'company_b_name'],
            ['value' => \App\Services\CompanyContext::COMPANIES[\App\Services\CompanyContext::COMPANY_B]['name'],
             'type' => 'text', 'group' => 'multi_company', 'label' => 'Nama Perusahaan B']
        );

        $groups = Setting::orderBy('group')
            ->whereNotIn('group', ['genieacs', 'payment_gateway', 'whatsapp_settings', 'invoice_template'])
            ->whereNotIn('key', [
                'company_favicon',
                'test',
                'update_github_repo',
                'update_github_branch',
                'update_github_token',
                'invoice_logo',
                'invoice_header_text',
                'invoice_theme_color',
                'invoice_footer_text',
                'invoice_signature_name',
                'invoice_show_logo',
                'invoice_show_signature',
                'invoice_template_html',
                'invoice_signature',
                'invoice_stempel',
                'invoice_stempel_lunas',
                'invoice_show_stempel',
                // AI — ditampilkan di seksi khusus, bukan tabel umum
                'ai_provider', 'ai_api_key', 'ai_model',
                // Tema — ditampilkan di seksi khusus
                'admin_theme',
                // Turnstile — ditampilkan di seksi khusus
                'turnstile_site_key', 'turnstile_secret_key',
            ])
            ->get()
            ->groupBy('group');
        return view('settings.index', compact('groups'));
    }

    public function aiSettings()
    {
        return view('settings.ai');
    }

    public function update(Request $request)
    {
        // Kunci sensitif ini dikelola melalui halaman/controller khusus masing-masing,
        // bukan melalui form pengaturan umum — tolak jika dikirim ke sini.
        $protectedKeys = [
            'midtrans_server_key', 'midtrans_client_key',
            'xendit_server_key', 'xendit_api_key', 'xendit_webhook_token',
            'doku_client_id', 'doku_secret_key', 'doku_shared_key',
            'update_github_token', 'update_github_repo', 'update_github_branch',
            'ai_api_key',
        ];

        foreach ($request->except(['_token']) as $key => $value) {
            if (in_array($key, $protectedKeys, true)) {
                continue;
            }
            $v       = is_array($value) ? implode(',', $value) : $value;
            $updated = Setting::where('key', $key)->update(['value' => $v]);
            if (!$updated) {
                Setting::set($key, $v);
            }
            \Illuminate\Support\Facades\Cache::forget("setting.$key");
        }

        if ($request->has('app_name')) {
            $this->updateEnv('APP_NAME', $request->input('app_name'));
        }

        return back()->with('success', 'Pengaturan berhasil disimpan.');
    }

    /**
     * Simpan tema portal admin KHUSUS user yang login (users.admin_theme).
     * Tidak memengaruhi user lain — tiap user punya preferensi tema sendiri.
     */
    public function updateTheme(Request $request)
    {
        $data = $request->validate([
            'admin_theme' => 'required|in:tailwind,nextadmin,softui,materio,modernize,sneat',
        ]);

        $user = $request->user();
        if ($user) {
            $user->update(['admin_theme' => $data['admin_theme']]);
        }

        return back()->with('success', 'Tema tampilan Anda berhasil diterapkan.');
    }

    private function updateEnv(string $key, string $value): void
    {
        $envPath = base_path('.env');
        $content = file_get_contents($envPath);
        $escaped = preg_quote($key, '/');
        $newLine = $key . '="' . addslashes($value) . '"';

        if (preg_match("/^{$escaped}=.*/m", $content)) {
            $content = preg_replace("/^{$escaped}=.*/m", $newLine, $content);
        } else {
            $content .= PHP_EOL . $newLine;
        }

        file_put_contents($envPath, $content);
        \Illuminate\Support\Facades\Artisan::call('config:clear');
    }

    public function uploadLogo(Request $request)
    {
        $request->validate([
            'company_logo' => 'required|image|mimes:png,jpg,jpeg,svg,webp|max:2048',
        ]);

        // Hapus logo lama
        $old = Setting::where('key', 'company_logo')->value('value');
        if ($old && Storage::disk('public')->exists($old)) {
            Storage::disk('public')->delete($old);
        }

        $path = $this->storeUpload($request->file('company_logo'), 'logos');
        Setting::set('company_logo', $path, 'Logo Perusahaan', 'text', 'general');
        Cache::forget('setting.company_logo');

        return back()->with('success', 'Logo berhasil diperbarui.');
    }

    public function deleteLogo()
    {
        $old = Setting::where('key', 'company_logo')->value('value');
        if ($old && Storage::disk('public')->exists($old)) {
            Storage::disk('public')->delete($old);
        }
        Setting::where('key', 'company_logo')->update(['value' => null]);
        Cache::forget('setting.company_logo');

        return back()->with('success', 'Logo berhasil dihapus.');
    }

    public function uploadNotifSound(Request $request)
    {
        $request->validate([
            'notif_sound' => 'required|file|mimetypes:audio/mpeg,audio/mp3,audio/wav,audio/ogg|max:1024',
        ], [
            'notif_sound.required'   => 'Pilih file audio terlebih dahulu.',
            'notif_sound.mimetypes'  => 'File harus berupa MP3/WAV/OGG.',
            'notif_sound.max'        => 'Ukuran file maksimal 1 MB.',
        ]);

        $old = Setting::where('key', 'notif_sound')->value('value');
        if ($old && Storage::disk('public')->exists($old)) {
            Storage::disk('public')->delete($old);
        }

        $path = $this->storeUpload($request->file('notif_sound'), 'notif-sounds');
        Setting::set('notif_sound', $path, 'Suara Notifikasi', 'text', 'notification');
        Cache::forget('setting.notif_sound');

        return back()->with('success', 'Suara notifikasi berhasil diunggah.');
    }

    public function deleteNotifSound()
    {
        $old = Setting::where('key', 'notif_sound')->value('value');
        if ($old && Storage::disk('public')->exists($old)) {
            Storage::disk('public')->delete($old);
        }
        Setting::where('key', 'notif_sound')->update(['value' => null]);
        Cache::forget('setting.notif_sound');

        return back()->with('success', 'Suara notifikasi dihapus, kembali ke nada default.');
    }

    public function uploadFavicon(Request $request)
    {
        $request->validate([
            'company_favicon' => 'required|image|mimes:png,jpg,jpeg,ico,webp|max:512',
        ]);

        $old = Setting::where('key', 'company_favicon')->value('value');
        if ($old && Storage::disk('public')->exists($old)) {
            Storage::disk('public')->delete($old);
        }

        $path = $this->storeUpload($request->file('company_favicon'), 'favicons');
        Setting::set('company_favicon', $path, 'Favicon', 'text', 'general');
        Cache::forget('setting.company_favicon');

        return back()->with('success', 'Favicon berhasil diperbarui.');
    }

    public function deleteFavicon()
    {
        $old = Setting::where('key', 'company_favicon')->value('value');
        if ($old && Storage::disk('public')->exists($old)) {
            Storage::disk('public')->delete($old);
        }
        Setting::where('key', 'company_favicon')->update(['value' => null]);
        Cache::forget('setting.company_favicon');

        return back()->with('success', 'Favicon berhasil dihapus.');
    }

    public function invoiceTemplate()
    {
        $s                   = Setting::getGroup('invoice_template');
        $service             = app(InvoiceTemplateService::class);
        $defaultTemplateHtml = $service->defaultTemplate();
        $invoiceStempel      = $s['invoice_stempel']->value ?? null;
        $invoiceStempelLunas = $s['invoice_stempel_lunas']->value ?? null;
        return view('settings.invoice-template', compact('s', 'defaultTemplateHtml', 'invoiceStempel', 'invoiceStempelLunas'));
    }

    public function updateInvoiceTemplate(Request $request)
    {
        $request->validate([
            'invoice_header_text'    => 'nullable|string|max:500',
            'invoice_theme_color'    => 'nullable|string|max:7',
            'invoice_footer_text'    => 'nullable|string|max:500',
            'invoice_signature_name' => 'nullable|string|max:100',
            'invoice_template_html'  => 'nullable|string',
        ]);

        $fields = [
            'invoice_header_text'    => ['Header Invoice', 'text'],
            'invoice_theme_color'    => ['Warna Tema Invoice', 'text'],
            'invoice_footer_text'    => ['Footer Invoice', 'text'],
            'invoice_signature_name' => ['Nama Penanda Tangan', 'text'],
            'invoice_show_logo'      => ['Tampilkan Logo di Invoice', 'text'],
            'invoice_show_signature' => ['Tampilkan Tanda Tangan', 'text'],
            'invoice_show_stempel'   => ['Tampilkan Stempel di Invoice', 'text'],
            'invoice_template_html'  => ['Template HTML Invoice', 'textarea'],
        ];

        foreach ($fields as $key => [$label, $type]) {
            $value = $request->input($key);
            if (in_array($key, ['invoice_show_logo', 'invoice_show_signature', 'invoice_show_stempel'])) {
                $value = $request->boolean($key) ? '1' : '0';
            }
            Setting::set($key, $value ?? '', $label, $type, 'invoice_template');
        }

        return back()->with('success', 'Template invoice berhasil disimpan.');
    }

    public function invoiceTemplatePreview()
    {
        $invoice = Invoice::with(['customer.package', 'items', 'payments'])
            ->latest()
            ->first();

        if (!$invoice) {
            return response('<p style="font-family:sans-serif;padding:40px;color:#666">Belum ada invoice untuk dipreview. Buat invoice terlebih dahulu.</p>', 200)
                ->header('Content-Type', 'text/html');
        }

        $html = app(InvoiceTemplateService::class)->render($invoice);
        $pdf  = Pdf::loadHTML($html)->setPaper('a4', 'portrait');

        return $pdf->stream('preview-invoice.pdf');
    }

    public function invoiceTemplateDefault()
    {
        $html = app(InvoiceTemplateService::class)->defaultTemplate();
        return response()->json(['html' => $html]);
    }

    public function uploadInvoiceLogo(Request $request)
    {
        $request->validate([
            'invoice_logo' => 'required|image|mimes:png,jpg,jpeg,svg,webp|max:2048',
        ]);

        $old = Setting::where('key', 'invoice_logo')->value('value');
        if ($old && Storage::disk('public')->exists($old)) {
            Storage::disk('public')->delete($old);
        }

        $path = $this->storeUpload($request->file('invoice_logo'), 'invoice-assets');
        Setting::set('invoice_logo', $path, 'Logo Invoice', 'text', 'invoice_template');
        Cache::forget('setting.invoice_logo');

        return back()->with('success', 'Logo invoice berhasil diperbarui.');
    }

    public function deleteInvoiceLogo()
    {
        $old = Setting::where('key', 'invoice_logo')->value('value');
        if ($old && Storage::disk('public')->exists($old)) {
            Storage::disk('public')->delete($old);
        }
        Setting::where('key', 'invoice_logo')->update(['value' => null]);
        Cache::forget('setting.invoice_logo');

        return back()->with('success', 'Logo invoice dihapus.');
    }

    public function uploadInvoiceSignature(Request $request)
    {
        $request->validate([
            'invoice_signature' => 'required|image|mimes:png,jpg,jpeg,webp|max:2048',
        ]);

        $old = Setting::where('key', 'invoice_signature')->value('value');
        if ($old && Storage::disk('public')->exists($old)) {
            Storage::disk('public')->delete($old);
        }

        $path = $this->storeUpload($request->file('invoice_signature'), 'invoice-assets');
        Setting::set('invoice_signature', $path, 'Tanda Tangan Invoice', 'text', 'invoice_template');
        Cache::forget('setting.invoice_signature');

        return back()->with('success', 'Tanda tangan berhasil diperbarui.');
    }

    public function deleteInvoiceSignature()
    {
        $old = Setting::where('key', 'invoice_signature')->value('value');
        if ($old && Storage::disk('public')->exists($old)) {
            Storage::disk('public')->delete($old);
        }
        Setting::where('key', 'invoice_signature')->update(['value' => null]);
        Cache::forget('setting.invoice_signature');

        return back()->with('success', 'Tanda tangan dihapus.');
    }

    public function uploadInvoiceStempel(Request $request)
    {
        $request->validate([
            'invoice_stempel' => 'required|image|mimes:png,jpg,jpeg,webp|max:2048',
        ]);

        $old = Setting::where('key', 'invoice_stempel')->value('value');
        if ($old && Storage::disk('public')->exists($old)) {
            Storage::disk('public')->delete($old);
        }

        $path = $this->storeUpload($request->file('invoice_stempel'), 'invoice-assets');
        Setting::set('invoice_stempel', $path, 'Stempel Invoice', 'text', 'invoice_template');
        Cache::forget('setting.invoice_stempel');

        return back()->with('success', 'Stempel berhasil diperbarui.');
    }

    public function deleteInvoiceStempel()
    {
        $old = Setting::where('key', 'invoice_stempel')->value('value');
        if ($old && Storage::disk('public')->exists($old)) {
            Storage::disk('public')->delete($old);
        }
        Setting::where('key', 'invoice_stempel')->update(['value' => null]);
        Cache::forget('setting.invoice_stempel');

        return back()->with('success', 'Stempel dihapus.');
    }

    public function uploadInvoiceStempelLunas(Request $request)
    {
        $request->validate([
            'invoice_stempel_lunas' => 'required|image|mimes:png,jpg,jpeg,webp|max:2048',
        ]);

        $old = Setting::where('key', 'invoice_stempel_lunas')->value('value');
        if ($old && Storage::disk('public')->exists($old)) {
            Storage::disk('public')->delete($old);
        }

        $path = $this->storeUpload($request->file('invoice_stempel_lunas'), 'invoice-assets');
        Setting::set('invoice_stempel_lunas', $path, 'Stempel Lunas Invoice', 'text', 'invoice_template');
        Cache::forget('setting.invoice_stempel_lunas');

        return back()->with('success', 'Stempel lunas berhasil diperbarui.');
    }

    public function deleteInvoiceStempelLunas()
    {
        $old = Setting::where('key', 'invoice_stempel_lunas')->value('value');
        if ($old && Storage::disk('public')->exists($old)) {
            Storage::disk('public')->delete($old);
        }
        Setting::where('key', 'invoice_stempel_lunas')->update(['value' => null]);
        Cache::forget('setting.invoice_stempel_lunas');

        return back()->with('success', 'Stempel lunas dihapus.');
    }

    public function uploadAppApk(Request $request)
    {
        $request->validate([
            'app_apk' => 'required|file|mimes:apk|max:102400', // max 100 MB
        ]);

        $old = Setting::where('key', 'app_apk_url')->value('value');
        if ($old && Storage::disk('public')->exists($old)) {
            Storage::disk('public')->delete($old);
        }

        $path = $request->file('app_apk')->storeAs('apk', 'mypandawa.apk', 'public');
        Setting::set('app_apk_url', $path, 'URL APK Aplikasi', 'text', 'app_update');

        if ($request->ajax()) {
            return response()->json(['success' => true, 'message' => 'File APK berhasil diunggah.']);
        }

        return back()->with('success', 'File APK berhasil diunggah.');
    }

    public function deleteAppApk()
    {
        $old = Setting::where('key', 'app_apk_url')->value('value');

        // Hapus file fisik jika path relatif (bukan full URL)
        if ($old && !str_starts_with($old, 'http') && Storage::disk('public')->exists($old)) {
            Storage::disk('public')->delete($old);
        }

        // Kosongkan nilai dan bersihkan cache
        Setting::where('key', 'app_apk_url')->update(['value' => '']);
        \Illuminate\Support\Facades\Cache::forget('setting.app_apk_url');

        return back()->with('success', 'APK berhasil dihapus dari pengaturan.');
    }

    /**
     * APK aplikasi pelanggan BARU (native) — terpisah dari APK lama (app_apk → mypandawa.apk).
     * Disimpan sebagai storage/apk/pelanggan.apk; dibaca /api/pelanggan/app-version?app=pelanggan
     * dan diutamakan oleh /aplikasi/unduh.
     */
    public function uploadCustomerAppApk(Request $request)
    {
        $request->validate([
            'customer_app_apk' => 'required|file|mimes:apk|max:102400', // max 100 MB
        ]);

        $old = Setting::where('key', 'customer_app_apk_url')->value('value');
        if ($old && !str_starts_with($old, 'http') && $old !== 'apk/pelanggan.apk' && Storage::disk('public')->exists($old)) {
            Storage::disk('public')->delete($old);
        }

        $path = $request->file('customer_app_apk')->storeAs('apk', 'pelanggan.apk', 'public');
        Setting::set('customer_app_apk_url', $path, 'URL APK Aplikasi Pelanggan (baru)', 'text', 'app_update');
        Cache::forget('setting.customer_app_apk_url');

        if ($request->ajax()) {
            return response()->json(['success' => true, 'message' => 'File APK aplikasi pelanggan berhasil diunggah.']);
        }

        return back()->with('success', 'File APK aplikasi pelanggan berhasil diunggah.');
    }

    public function deleteCustomerAppApk()
    {
        $old = Setting::where('key', 'customer_app_apk_url')->value('value');
        if ($old && !str_starts_with($old, 'http') && Storage::disk('public')->exists($old)) {
            Storage::disk('public')->delete($old);
        }
        Setting::where('key', 'customer_app_apk_url')->update(['value' => '']);
        Cache::forget('setting.customer_app_apk_url');

        return back()->with('success', 'APK aplikasi pelanggan dihapus dari pengaturan.');
    }

    /** Halaman Syarat & Ketentuan: dokumentasi alur kerja billing. */
    public function terms()
    {
        $generateDay = (int) setting('sched_invoice_generate_day', 28); // tanggal invoice dibuat
        $invoiceDate = 1;                                               // tanggal invoice (awal periode)
        $dueDate     = 5;                                               // jatuh tempo
        $graceDays   = (int) setting('auto_suspend_days', 3);           // masa tenggang
        $isolirDate  = $dueDate + $graceDays;                           // tanggal isolir

        return view('settings.terms', compact('generateDay', 'invoiceDate', 'dueDate', 'graceDays', 'isolirDate'));
    }

    public function zones(Request $request)
    {
        $perPage = in_array((int) $request->per_page, [10, 25, 50, 100]) ? (int) $request->per_page : 10;

        $query = Zone::whereNull('reseller_id')->safeMode()->with('regional')->withCount('customers');

        if ($search = $request->input('q')) {
            $query->where(function ($w) use ($search) {
                $w->where('name', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%");
            });
        }
        if ($request->filled('regional_id')) {
            $query->where('regional_id', $request->regional_id);
        }
        if ($request->filled('status')) {
            $query->where('is_active', $request->status === 'active');
        }

        $zones     = $query->orderBy('name')->paginate($perPage)->withQueryString();
        $regionals = \App\Models\Regional::active()->orderBy('name')->get();

        return view('settings.zones', compact('zones', 'regionals'));
    }

    public function bulkActionZone(Request $request)
    {
        $ids    = $request->input('ids', []);
        $action = $request->input('action');
        if (empty($ids)) return back()->with('error', 'Tidak ada data dipilih.');
        switch ($action) {
            case 'delete':
                Zone::whereIn('id', $ids)->whereDoesntHave('customers')->delete();
                return back()->with('success', 'Zona terpilih dihapus (zona dengan pelanggan dilewati).');
            case 'disable':
                Zone::whereIn('id', $ids)->update(['is_active' => false]);
                return back()->with('success', count($ids) . ' zona dinonaktifkan.');
            case 'enable':
                Zone::whereIn('id', $ids)->update(['is_active' => true]);
                return back()->with('success', count($ids) . ' zona diaktifkan.');
        }
        return back()->with('error', 'Aksi tidak valid.');
    }

    public function createZone()
    {
        $regionals = \App\Models\Regional::active()->orderBy('name')->get();
        return view('settings.zones-create', compact('regionals'));
    }

    public function editZone(Zone $zone)
    {
        $regionals = \App\Models\Regional::active()->orderBy('name')->get();
        return view('settings.zones-edit', compact('zone', 'regionals'));
    }

    public function storeZone(Request $request)
    {
        $data = $request->validate([
            'name'        => 'required|string',
            'description' => 'nullable|string',
            'regional_id' => 'nullable|exists:regionals,id',
        ]);
        $data['is_active'] = true;
        Zone::create($data);
        return redirect()->route('settings.zones')->with('success', 'Zona berhasil ditambahkan.');
    }

    /** Import zona ISP dari Excel/CSV (nama unik case-insensitive, duplikat dilewati). */
    public function importZone(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:10240',
        ], [
            'file.required' => 'Pilih file terlebih dahulu.',
            'file.mimes'    => 'Format file harus xlsx, xls, atau csv.',
        ]);

        $importer = new \App\Imports\ZoneImport(null); // ISP → reseller_id NULL
        \Maatwebsite\Excel\Facades\Excel::import($importer, $request->file('file'));

        $msg = "{$importer->imported} zona ditambahkan";
        if ($importer->skipped) $msg .= ", {$importer->skipped} dilewati (nama sudah ada / kosong)";
        return redirect()->route('settings.zones')->with('success', $msg . '.');
    }

    /** Template Excel untuk import zona. */
    public function templateZone()
    {
        $rows = [
            ['nama' => 'Contoh Zona A', 'regional' => 'Regional 1', 'deskripsi' => 'Keterangan opsional', 'aktif' => 'ya'],
            ['nama' => 'Contoh Zona B', 'regional' => '',           'deskripsi' => '',                     'aktif' => 'ya'],
        ];
        return \Maatwebsite\Excel\Facades\Excel::download(
            new class($rows) implements \Maatwebsite\Excel\Concerns\FromCollection, \Maatwebsite\Excel\Concerns\WithHeadings {
                public function __construct(private array $rows) {}
                public function collection() { return collect($this->rows); }
                public function headings(): array { return ['nama', 'regional', 'deskripsi', 'aktif']; }
            },
            'template-import-zona.xlsx'
        );
    }

    public function updateZone(Request $request, Zone $zone)
    {
        $data = $request->validate([
            'name'        => 'required|string',
            'description' => 'nullable|string',
            'regional_id' => 'nullable|exists:regionals,id',
            'is_active'   => 'boolean',
        ]);
        $data['is_active'] = $request->boolean('is_active');
        $zone->update($data);

        // Kembali ke URL zona terfilter (dikirim dari modal edit) agar filter tak tereset.
        $base = route('settings.zones');
        $to   = trim((string) $request->input('redirect_to', ''));
        $target = ($to !== '' && str_starts_with($to, $base)) ? $to : $base;
        return redirect()->to($target)->with('success', 'Zona berhasil diperbarui.');
    }

    public function deleteZone(Zone $zone)
    {
        if ($zone->customers()->count()) {
            return back()->with('error', 'Zona masih memiliki pelanggan.');
        }
        $zone->delete();
        return back()->with('success', 'Zona dihapus.');
    }
}
