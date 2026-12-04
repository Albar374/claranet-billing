<?php

namespace App\Http\Controllers\Features;

use App\Exports\Generic\RowsExport;
use App\Http\Controllers\Controller;
use App\Support\Features\IntegrationHealth\IntegrationHealth;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Halaman admin "Kesehatan Integrasi" (MONITORING): status terakhir + riwayat pemeriksaan
 * payment gateway, WhatsApp, RADIUS, MikroTik, OLT, GenieACS. Permission integration-health.index
 * (+ .edit untuk "Periksa sekarang" & pengaturan).
 */
class IntegrationHealthController extends Controller
{
    private const MENU = 'integration-health.index';

    private function canEdit(): bool
    {
        return (bool) auth()->user()?->canEditMenu(self::MENU);
    }

    public function index(Request $request)
    {
        $enabled = IntegrationHealth::enabled();
        $ready = IntegrationHealth::ready();
        $key = (string) $request->input('key', '');
        $latest = $enabled && $ready ? IntegrationHealth::latest() : [];

        return view('features.integration-health.index', [
            'enabled'  => $enabled,
            'ready'    => $ready,
            'settings' => IntegrationHealth::settings(),
            'canEdit'  => $this->canEdit(),
            'latest'   => $latest,
            'changes'  => $enabled && $ready ? IntegrationHealth::recentChanges(15) : [],
            'key'      => $key,
            'history'  => $enabled && $ready && $key !== '' ? IntegrationHealth::history($key) : [],
            'counts'   => [
                'ok'   => count(array_filter($latest, fn ($r) => $r->status === 'ok')),
                'fail' => count(array_filter($latest, fn ($r) => $r->status === 'fail')),
                'skip' => count(array_filter($latest, fn ($r) => $r->status === 'skip')),
            ],
        ]);
    }

    /**
     * Ekspor Excel riwayat pemeriksaan (masa simpan health_retention_days). ?key=… = riwayat satu
     * integrasi (sama dengan panel Riwayat di halaman); tanpa key = seluruh riwayat. Terbaru dulu, maks 50.000 baris.
     * Route integration-health.export → permission integration-health.index; diblokir GuardNominalExport untuk user bersensor.
     */
    public function export(Request $request)
    {
        if (!IntegrationHealth::enabled()) return back()->with('error', 'Kesehatan Integrasi sedang nonaktif.');
        if (!IntegrationHealth::ready()) return back()->with('error', 'Tabel riwayat belum ada. Jalankan migrasi terlebih dahulu.');
        $key = trim((string) $request->input('key', ''));
        $st = IntegrationHealth::STATUSES;
        $cp = IntegrationHealth::COMPONENTS;

        $q = DB::connection(IntegrationHealth::CONN)->table(IntegrationHealth::TABLE)
            ->when($key !== '', fn ($w) => $w->where('check_key', $key))
            ->orderByDesc('id')->limit(50000);
        $rows = [];
        foreach ($q->cursor() as $r) {
            $rows[] = [
                $r->checked_at ? Carbon::parse($r->checked_at)->timezone('Asia/Jakarta')->format('Y-m-d H:i:s') : null,
                $cp[$r->component]['label'] ?? $r->component, $r->label, $r->company, $r->check_key,
                $st[$r->status]['label'] ?? $r->status, $r->message,
                $r->latency_ms !== null ? (int) $r->latency_ms : null,
                $r->source === 'manual' ? 'Manual' : 'Terjadwal', (bool) $r->changed,
            ];
        }
        $headings = ['Waktu (WIB)', 'Komponen', 'Integrasi', 'Perusahaan', 'Kode Cek', 'Status', 'Pesan', 'Durasi (ms)', 'Sumber', 'Status Berubah'];
        $slug = $key !== '' ? '-' . (preg_replace('/[^a-z0-9]+/i', '-', $key) ?: 'cek') : '';
        return Excel::download(new RowsExport('Riwayat Cek Integrasi', $headings, $rows),
            'kesehatan-integrasi' . strtolower($slug) . '-' . now()->format('Ymd-His') . '.xlsx');
    }

    public function run()
    {
        abort_unless($this->canEdit(), 403, 'Anda hanya memiliki akses lihat.');
        if (!IntegrationHealth::enabled()) return back()->with('error', 'Kesehatan Integrasi sedang nonaktif.');
        if (!IntegrationHealth::ready()) return back()->with('error', 'Tabel riwayat belum ada. Jalankan migrasi terlebih dahulu.');
        @set_time_limit(300);
        $r = IntegrationHealth::run('manual');
        $fail = count(array_filter($r['results'], fn ($x) => $x['status'] === 'fail'));
        $msg = sprintf('Pemeriksaan selesai: %d diperiksa, %d gagal, %d berubah status.', count($r['results']), $fail, count($r['changed']));
        return back()->with($fail ? 'error' : 'success', $msg);
    }

    public function updateSettings(Request $request)
    {
        abort_unless($this->canEdit(), 403, 'Anda hanya memiliki akses lihat.');
        $data = $request->validate([
            'health_enabled'        => 'nullable|boolean',
            'health_daily_time'     => ['required', 'regex:/^\d{2}:\d{2}$/'],
            'health_retention_days' => 'required|integer|min:1|max:365',
            'health_max_devices'    => 'required|integer|min:1|max:200',
        ]);
        IntegrationHealth::saveSettings($data);
        return back()->with('success', 'Pengaturan Kesehatan Integrasi disimpan.');
    }
}
