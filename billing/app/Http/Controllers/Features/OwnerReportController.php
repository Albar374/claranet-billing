<?php

namespace App\Http\Controllers\Features;

use App\Exports\Generic\RowsExport;
use App\Http\Controllers\Controller;
use App\Models\OwnerReport as OwnerReportModel;
use App\Models\Setting;
use App\Services\CompanyContext;
use App\Services\DeveloperRoleContextService;
use App\Support\Features\OwnerReport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Admin: Laporan Owner Otomatis — pengaturan jadwal & penerima, buat/kirim manual, pratinjau, unduh PDF,
 * plus link unduh publik bertanda tangan (file). Permission: owner-report.index (lihat, via menu.access),
 * aksi tulis owner-report.index.edit. Konteks perusahaan = koneksi default request.
 */
class OwnerReportController extends Controller
{
    private function canManage(): bool
    {
        $u = auth()->user();
        if (!$u) return false;
        $ctx = app(DeveloperRoleContextService::class);
        if ($ctx->canUseDeveloperBypass($u) || $u->hasRole('Administrator')) return true;
        return $ctx->canAccessPermission($u, 'owner-report.index.edit');
    }

    private function authorizeManage(): void
    {
        abort_unless($this->canManage(), 403, 'Anda tidak memiliki akses mengelola Laporan Owner.');
    }

    private function notReady()
    {
        return redirect()->route('dashboard')->with('error', 'Tabel Laporan Owner belum ada. Jalankan php artisan migrate.');
    }

    public function index()
    {
        if (!OwnerReport::ready()) return $this->notReady();
        return view('features.owner-report.index', [
            'settings'  => OwnerReport::settings(),
            'reports'   => OwnerReportModel::query()->latest('id')->paginate(15),
            'waReady'   => OwnerReport::waReady(),
            'mailReady' => OwnerReport::mailReady(),
            'canManage' => $this->canManage(),
        ]);
    }

    public function updateSettings(Request $request)
    {
        $this->authorizeManage();
        $data = $request->validate([
            'weekly_day'  => 'required|integer|between:1,7',
            'monthly_day' => 'required|integer|between:1,28',
            'send_time'   => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'wa_numbers'  => 'nullable|string|max:1000',
            'emails'      => 'nullable|string|max:1000',
        ], [
            'send_time.regex' => 'Format jam kirim harus HH:MM (mis. 07:00).',
        ]);

        // Validasi tiap nomor / email: tolak bila ada entri yang tidak valid.
        $badWa = [];
        foreach (preg_split('/[,;\r\n]+/', (string) ($data['wa_numbers'] ?? '')) ?: [] as $raw) {
            if (trim($raw) !== '' && !OwnerReport::parseNumbers($raw)) $badWa[] = $raw;
        }
        $badMail = [];
        foreach (preg_split('/[\s,;]+/', (string) ($data['emails'] ?? '')) ?: [] as $raw) {
            if (trim($raw) !== '' && !OwnerReport::parseEmails($raw)) $badMail[] = $raw;
        }
        $errors = [];
        if ($badWa) $errors['wa_numbers'] = 'Nomor WhatsApp tidak valid: ' . implode(', ', array_slice($badWa, 0, 5));
        if ($badMail) $errors['emails'] = 'Email tidak valid: ' . implode(', ', array_slice($badMail, 0, 5));
        if ($errors) return back()->withErrors($errors)->withInput();

        $wa = implode(', ', OwnerReport::parseNumbers($data['wa_numbers'] ?? ''));
        $emails = implode(', ', OwnerReport::parseEmails($data['emails'] ?? ''));
        $b = fn (string $f) => $request->boolean($f) ? '1' : '0';

        $g = 'owner_report';
        Setting::set('owner_report_enabled', $b('enabled'), 'Laporan Owner otomatis aktif', 'boolean', $g);
        Setting::set('owner_report_weekly_enabled', $b('weekly_enabled'), 'Laporan Owner mingguan aktif', 'boolean', $g);
        Setting::set('owner_report_weekly_day', (string) (int) $data['weekly_day'], 'Hari kirim laporan mingguan (1=Senin … 7=Minggu)', 'number', $g);
        Setting::set('owner_report_monthly_enabled', $b('monthly_enabled'), 'Laporan Owner bulanan aktif', 'boolean', $g);
        Setting::set('owner_report_monthly_day', (string) (int) $data['monthly_day'], 'Tanggal kirim laporan bulanan (1-28)', 'number', $g);
        Setting::set('owner_report_send_time', $data['send_time'], 'Jam kirim Laporan Owner (HH:MM)', 'text', $g);
        Setting::set('owner_report_wa_numbers', $wa, 'Nomor WhatsApp penerima Laporan Owner (pisah koma)', 'text', $g);
        Setting::set('owner_report_emails', $emails, 'Email penerima Laporan Owner (pisah koma)', 'text', $g);
        Setting::set('owner_report_send_wa', $b('send_wa'), 'Kirim Laporan Owner via WhatsApp', 'boolean', $g);
        Setting::set('owner_report_send_email', $b('send_email'), 'Kirim Laporan Owner via email', 'boolean', $g);

        return back()->with('success', 'Pengaturan Laporan Owner disimpan.');
    }

    public function generate(Request $request)
    {
        $this->authorizeManage();
        if (!OwnerReport::ready()) return $this->notReady();
        $data = $request->validate([
            'period' => 'required|in:weekly,monthly',
            'send'   => 'nullable|boolean',
        ]);
        $send = $request->boolean('send');

        try {
            $user = auth()->user();
            $r = OwnerReport::generate($data['period'], $send, $user instanceof \App\Models\User ? $user->id : null);
        } catch (\Throwable $e) {
            Log::error('[OwnerReport] generate manual gagal: ' . $e->getMessage());
            return back()->with('error', 'Laporan gagal dibuat: ' . $e->getMessage());
        }

        $label = $r->period_label;
        return match ($r->status) {
            'failed'  => back()->with('error', "Laporan {$label} gagal" . ($send ? ' dibuat/dikirim' : ' dibuat') . ': ' . ($r->error ?: 'kesalahan tidak diketahui')),
            'partial' => back()->with('success', "Laporan {$label} dibuat, tetapi hanya terkirim sebagian. " . ($r->error ?: '')),
            'sent'    => back()->with('success', "Laporan {$label} dibuat dan dikirim."),
            default   => back()->with('success', "Laporan {$label} berhasil dibuat."),
        };
    }

    /**
     * Ekspor Excel riwayat laporan owner: satu baris per laporan dengan KPI ringkasan yang tersimpan
     * (pendapatan, tagihan, tunggakan, pelanggan, tiket, gangguan) — untuk melihat tren antar periode.
     * Opsional ?period=weekly|monthly. Maks. 5.000 laporan.
     */
    public function export(Request $request)
    {
        if (!OwnerReport::ready()) return $this->notReady();
        $type = (string) $request->query('period', '');
        $headings = ['ID', 'Jenis', 'Periode', 'Mulai', 'Selesai', 'Status', 'Dibuat', 'Pendapatan', 'Pendapatan Periode Lalu',
            'Perubahan %', 'Tagihan Terbit', 'Nominal Tagihan', 'Tagihan Lunas', 'Nominal Lunas', 'Tingkat Koleksi %',
            'Total Tunggakan', 'Pelanggan Menunggak', 'Pelanggan Aktif', 'Pelanggan Baru', 'Pelanggan Berhenti', 'Isolir',
            'Perubahan Bersih', 'Tiket Masuk', 'Tiket Selesai', 'Tiket Terbuka', 'Gangguan', 'Terkirim ke', 'Error'];
        $rows = [];
        OwnerReportModel::query()
            ->when(array_key_exists($type, OwnerReportModel::PERIODS), fn ($q) => $q->where('period', $type))
            ->latest('id')->limit(5000)->get()
            ->each(function (OwnerReportModel $r) use (&$rows) {
                $s = is_array($r->summary) ? $r->summary : [];
                $g = fn (string $k) => data_get($s, $k);
                $sent = collect(is_array($r->sent_to) ? $r->sent_to : [])
                    ->map(fn ($x) => is_array($x) ? trim(($x['channel'] ?? '') . ' ' . ($x['to'] ?? '') . (isset($x['ok']) && !$x['ok'] ? ' (gagal)' : '')) : '')
                    ->filter()->implode(', ');
                $rows[] = [
                    $r->id, $r->period_type_label, $r->period_label, $r->period_start?->format('Y-m-d'), $r->period_end?->format('Y-m-d'),
                    $r->status_label, $r->created_at?->format('Y-m-d H:i'),
                    $g('revenue.total'), $g('revenue.prev'), $g('revenue.change_pct'),
                    $g('invoices.issued_count'), $g('invoices.issued_amount'), $g('invoices.paid_count'), $g('invoices.paid_amount'),
                    $g('invoices.collection_rate'),
                    $g('arrears.total_amount'), $g('arrears.customer_count'),
                    $g('customers.active'), $g('customers.new'), $g('customers.stopped'), $g('customers.isolir'), $g('customers.net_change'),
                    $g('tickets.opened'), $g('tickets.closed'), $g('tickets.open_now'), $g('incidents.count'),
                    $sent, $r->error,
                ];
            });
        return Excel::download(new RowsExport('Laporan Owner', $headings, $rows), 'laporan-owner-' . now()->format('Ymd-His') . '.xlsx');
    }

    public function preview(Request $request)
    {
        $period = OwnerReport::normalizePeriod((string) $request->query('period', 'weekly'));
        return view('features.owner-report.pdf', ['data' => OwnerReport::build($period), 'preview' => true]);
    }

    public function download(OwnerReportModel $report)
    {
        try {
            $path = OwnerReport::ensurePdf($report);
        } catch (\Throwable $e) {
            Log::error("[OwnerReport] unduh #{$report->id} gagal: " . $e->getMessage());
            return back()->with('error', 'PDF laporan gagal dibuat: ' . $e->getMessage());
        }
        return Storage::disk(OwnerReport::DISK)->download($path, OwnerReport::fileName($report), ['Content-Type' => 'application/pdf']);
    }

    /** Link publik bertanda tangan (middleware signed). ?c = perusahaan pemilik laporan. */
    public function file(Request $request, string $report)
    {
        $companyId = (int) $request->query('c', CompanyContext::COMPANY_A);
        $conn = CompanyContext::singleCompany()
            ? CompanyContext::CONNECTION_A
            : (CompanyContext::connectionFor($companyId) ?? CompanyContext::CONNECTION_A);
        abort_unless(config("database.connections.{$conn}") && OwnerReport::ready($conn), 404);

        $r = OwnerReportModel::on($conn)->find((int) $report);
        abort_unless($r, 404);

        try {
            $path = OwnerReport::ensurePdf($r);
        } catch (\Throwable $e) {
            Log::error("[OwnerReport] file publik #{$r->id} gagal: " . $e->getMessage());
            abort(404);
        }
        return response(Storage::disk(OwnerReport::DISK)->get($path), 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . OwnerReport::fileName($r) . '"',
            'Cache-Control'       => 'private, no-store',
            'X-Robots-Tag'        => 'noindex',
        ]);
    }
}
