<?php

namespace App\Http\Controllers\Features;

use App\Exports\Generic\RowsExport;
use App\Http\Controllers\Controller;
use App\Models\QualityAlert;
use App\Support\Features\Quality\ConnectionQuality;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

/** Halaman admin "Kualitas Koneksi" (MONITORING). Permission: quality.index (+ .edit untuk aksi). */
class QualityController extends Controller
{
    private const MENU = 'quality.index';

    private function canEdit(): bool
    {
        return (bool) auth()->user()?->canEditMenu(self::MENU);
    }

    public function index(Request $request)
    {
        $ready = ConnectionQuality::ready();
        $status = in_array($request->input('status'), array_keys(QualityAlert::STATUSES), true) ? $request->input('status') : 'open';

        $alerts = null;
        $counts = [];
        if ($ready) {
            $alerts = QualityAlert::query()->where('status', $status)
                ->with(['customer:id,name,customer_id,pppoe_username', 'ticket:id,ticket_number,status'])
                ->latest('id')->paginate(20)->withQueryString();
            $counts = QualityAlert::query()->selectRaw('status, COUNT(*) c')->groupBy('status')->pluck('c', 'status')->all();
        }

        return view('features.quality.index', [
            'ready'     => $ready,
            'enabled'   => ConnectionQuality::enabled(),
            'available' => ConnectionQuality::source()->available(),
            'alerts'    => $alerts,
            'counts'    => $counts,
            'status'    => $status,
            'worst'     => ConnectionQuality::worst(15),
            'settings'  => ConnectionQuality::settings(),
            'canEdit'   => $this->canEdit(),
        ]);
    }

    /**
     * Ekspor Excel peringatan kualitas pada status yang sedang dibuka (sama dengan tab halaman), terbaru dulu, maks 50.000.
     * Route quality.export → permission quality.index; diblokir GuardNominalExport untuk user bersensor.
     */
    public function export(Request $request)
    {
        if (!ConnectionQuality::ready()) return back()->with('error', 'Tabel peringatan kualitas belum tersedia. Jalankan migrasi terlebih dahulu.');
        $status = in_array($request->input('status'), array_keys(QualityAlert::STATUSES), true) ? $request->input('status') : 'open';

        $rows = [];
        QualityAlert::query()->where('status', $status)
            ->with(['customer:id,name,customer_id,pppoe_username', 'ticket:id,ticket_number,status'])
            ->chunkByIdDesc(1000, function ($alerts) use (&$rows) {
                foreach ($alerts as $a) {
                    if (count($rows) >= 50000) return false;
                    $d = (array) ($a->detail ?? []);
                    $rows[] = [
                        $a->created_at, $a->customer?->customer_id, $a->customer?->name, $a->customer?->pppoe_username,
                        $a->typeLabel(), $a->summary(),
                        $a->type === 'flapping' ? (int) ($d['disconnects'] ?? 0) : null,
                        $a->statusLabel(), $a->ticket?->ticket_number, $a->ticket?->status, $a->updated_at,
                    ];
                }
            });
        $headings = ['Terdeteksi', 'ID Pelanggan', 'Nama', 'Username PPPoE', 'Jenis', 'Rincian', 'Jumlah Putus',
            'Status', 'No. Tiket', 'Status Tiket', 'Diperbarui'];
        return Excel::download(new RowsExport('Peringatan Kualitas', $headings, $rows),
            'kualitas-koneksi-' . $status . '-' . now()->format('Ymd-His') . '.xlsx');
    }

    /**
     * Ekspor Excel skor kualitas pelanggan terburuk 7 hari (kandidat = putus ≥ 3× dari RADIUS), maks 100 pelanggan.
     * Route quality.export-skor → permission quality.index; diblokir GuardNominalExport untuk user bersensor.
     */
    public function exportScores()
    {
        if (!ConnectionQuality::enabled()) return back()->with('error', 'Kualitas Koneksi sedang nonaktif.');
        @set_time_limit(300);
        $statuses = ['online' => 'Online', 'offline' => 'Offline'];
        $rows = [];
        foreach (ConnectionQuality::worst(100) as $w) {
            $q = $w['quality'];
            $c = $w['customer'];
            $rows[] = [
                $c->customer_id, $c->name, $c->pppoe_username, $q['score'] ?? null, $q['label'] ?? null,
                $statuses[$q['status'] ?? ''] ?? 'Tidak diketahui',
                (int) ($q['disconnects_1d'] ?? 0), (int) ($q['disconnects_7d'] ?? 0),
                isset($q['uptime_pct_7d']) && $q['uptime_pct_7d'] !== null ? (float) $q['uptime_pct_7d'] : null,
                $q['reason'] ?? null,
            ];
        }
        $headings = ['ID Pelanggan', 'Nama', 'Username PPPoE', 'Skor', 'Kategori', 'Status', 'Putus 24 Jam', 'Putus 7 Hari',
            'Uptime 7 Hari (%)', 'Keterangan'];
        return Excel::download(new RowsExport('Skor Kualitas Terburuk', $headings, $rows),
            'kualitas-koneksi-skor-' . now()->format('Ymd-His') . '.xlsx');
    }

    public function ticket(QualityAlert $alert)
    {
        abort_unless($this->canEdit(), 403, 'Anda hanya memiliki akses lihat.');
        if ($alert->ticket_id) {
            return back()->with('error', 'Tiket untuk peringatan ini sudah dibuat.');
        }
        try {
            $t = ConnectionQuality::createTicket($alert, auth()->id(), false);
        } catch (\Throwable $e) {
            report($e);
            return back()->with('error', 'Gagal membuat tiket: ' . $e->getMessage());
        }
        return back()->with('success', "Tiket gangguan {$t->ticket_number} berhasil dibuat.");
    }

    public function dismiss(QualityAlert $alert)
    {
        abort_unless($this->canEdit(), 403, 'Anda hanya memiliki akses lihat.');
        ConnectionQuality::dismiss($alert, auth()->id());
        return back()->with('success', 'Peringatan diabaikan.');
    }

    public function scan()
    {
        abort_unless($this->canEdit(), 403, 'Anda hanya memiliki akses lihat.');
        $r = ConnectionQuality::scan();
        if ($r['unavailable']) return back()->with('error', 'Sumber data RADIUS tidak tersedia.');
        return back()->with('success', sprintf('Pindai selesai: %d peringatan flapping, %d offline lama, %d tiket otomatis.',
            $r['flapping'], $r['long_offline'], $r['tickets']));
    }

    public function updateSettings(Request $request)
    {
        abort_unless($this->canEdit(), 403, 'Anda hanya memiliki akses lihat.');
        $data = $request->validate([
            'quality_enabled'            => 'nullable|boolean',
            'quality_flap_threshold'     => 'required|integer|min:2|max:100',
            'quality_flap_window_hours'  => 'required|integer|min:1|max:72',
            'quality_auto_ticket'        => 'nullable|boolean',
            'quality_notify_customer'    => 'nullable|boolean',
            'quality_long_offline_hours' => 'required|integer|min:0|max:720',
        ]);
        ConnectionQuality::saveSettings($data);
        return back()->with('success', 'Pengaturan Kualitas Koneksi disimpan.');
    }
}
