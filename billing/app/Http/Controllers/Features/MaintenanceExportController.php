<?php

namespace App\Http\Controllers\Features;

use App\Exports\Generic\RowsExport;
use App\Exports\Operasional\SheetsExport;
use App\Http\Controllers\Controller;
use App\Support\Features\Maintenance\Maintenance;
use App\Support\Features\Maintenance\MaintenanceTask;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Ekspor Excel Perawatan Berkala (izin maintenance.index lewat menu.access; nama route *.export / *.export-* →
 * diblokir GuardNominalExport untuk akun bersensor nominal):
 *  - maintenance.tasks.export          : daftar tugas (filter sama dengan halaman Tugas + bulan jatuh tempo) + hasil checklist
 *  - maintenance.export-compliance     : kepatuhan per bulan (sama dengan dasbor)
 *  - maintenance.history.export        : riwayat perawatan satu aset (tugas + hasil checklist)
 * Data = koneksi default (perusahaan aktif), sama dengan halaman.
 */
class MaintenanceExportController extends Controller
{
    public const MAX_ROWS = 50000;

    private const TASK_HEADINGS = [
        'ID Tugas', 'Judul', 'Tipe Aset', 'Aset', 'Jatuh Tempo', 'Status', 'Penanggung Jawab', 'Butir OK', 'Butir Tidak OK',
        'Selesai Pada', 'Diselesaikan Oleh', 'Tepat Waktu', 'Catatan',
    ];

    private const ITEM_HEADINGS = [
        'ID Tugas', 'Tugas', 'Aset', 'Jatuh Tempo', 'No', 'Butir Pemeriksaan', 'Wajib Foto', 'Wajib Nilai', 'Hasil', 'Nilai',
        'Satuan', 'Catatan', 'Ada Foto', 'No. Tiket', 'Dicek Oleh', 'Dicek Pada',
    ];

    private function notReady()
    {
        return redirect()->route('dashboard')->with('error', 'Tabel Perawatan Berkala belum ada. Jalankan php artisan migrate.');
    }

    /** Filter sama dengan MaintenanceAdminController::tasks() (status, tipe aset, teknisi, pencarian) + bulan opsional. */
    public static function taskQuery(Request $request): Builder
    {
        $q = MaintenanceTask::query();
        $status = (string) $request->input('status', '');
        $type = (string) $request->input('asset_type', '');
        $uid = (int) $request->input('user_id');
        $today = now()->toDateString();
        match ($status) {
            'overdue' => $q->whereIn('status', Maintenance::OPEN)->whereDate('due_date', '<', $today),
            'pending' => $q->where('status', 'pending')->whereDate('due_date', '>=', $today),
            'open'    => $q->whereIn('status', Maintenance::OPEN),
            'done', 'cancelled' => $q->where('status', $status),
            default   => null,
        };
        if (array_key_exists($type, Maintenance::ASSET_TYPES)) $q->where('asset_type', $type);
        if ($uid) $q->where('assigned_user_id', $uid);
        if ($s = trim((string) $request->input('search'))) {
            $like = '%' . addcslashes($s, '%_\\') . '%';
            $q->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('asset_label', 'like', $like));
        }
        // Bulan jatuh tempo: tampilan kalender selalu membawa ?month=; tampilan daftar hanya bila dipilih di form ekspor.
        $month = trim((string) $request->input('month', ''));
        if ($month !== '' && preg_match('/^\d{4}-\d{2}$/', $month)) {
            try {
                $m = Carbon::createFromFormat('Y-m', $month)->startOfMonth();
                $q->whereDate('due_date', '>=', $m->toDateString())->whereDate('due_date', '<=', $m->copy()->endOfMonth()->toDateString());
            } catch (\Throwable) {
                // bulan tidak valid → abaikan
            }
        }
        return $q;
    }

    /** @return array{0: array, 1: array} [baris tugas, baris checklist] */
    private function rows(Builder $q): array
    {
        $tasks = [];
        $items = [];
        $q->with(['assignee:id,name', 'completer:id,name', 'items.ticket:id,ticket_number', 'items.checker:id,name'])
            ->lazyById(500)
            ->take(self::MAX_ROWS)
            ->each(function (MaintenanceTask $t) use (&$tasks, &$items) {
                $tasks[] = [
                    $t->id, $t->title, $t->assetTypeLabel(), $t->asset_label, $t->due_date, $t->statusLabel(), $t->assigneeLabel(),
                    (int) $t->items_ok, (int) $t->items_not_ok, $t->completed_at, $t->completer?->name,
                    $t->status === 'done' ? $t->onTime() : null, $t->notes,
                ];
                foreach ($t->items as $i => $it) {
                    if (count($items) >= self::MAX_ROWS) break;
                    $items[] = [
                        $t->id, $t->title, $t->asset_label, $t->due_date, $i + 1, $it->label, (bool) $it->require_photo,
                        (bool) $it->require_value, $it->result ? $it->resultLabel() : null, $it->value, $it->value_unit, $it->note,
                        (bool) $it->photo, $it->ticket?->ticket_number, $it->checker?->name, $it->checked_at,
                    ];
                }
            });
        return [$tasks, $items];
    }

    private function download(string $base, array $sheets)
    {
        @set_time_limit(300);
        return Excel::download(new SheetsExport($sheets), $base . '-' . now()->format('Ymd-His') . '.xlsx');
    }

    public function tasks(Request $request)
    {
        if (!Maintenance::ready()) return $this->notReady();
        [$tasks, $items] = $this->rows(self::taskQuery($request));
        return $this->download('perawatan-tugas', [
            new RowsExport('Tugas', self::TASK_HEADINGS, $tasks),
            new RowsExport('Hasil Checklist', self::ITEM_HEADINGS, $items),
        ]);
    }

    public function compliance(Request $request)
    {
        if (!Maintenance::ready()) return $this->notReady();
        $months = max(1, min(36, (int) $request->input('months', 12)));
        $rows = [];
        foreach (Maintenance::compliance($months) as $c) {
            $rows[] = [$c['month'], $c['label'], $c['total'], $c['done'], $c['on_time'], $c['late_open'], $c['pct'], $c['done_pct']];
        }
        return $this->download('perawatan-kepatuhan', [
            new RowsExport('Kepatuhan per Bulan', [
                'Bulan', 'Nama Bulan', 'Total Tugas', 'Selesai', 'Selesai Tepat Waktu', 'Terlambat Belum Selesai',
                'Kepatuhan (%)', 'Selesai (%)',
            ], $rows),
        ]);
    }

    /** Riwayat satu aset — parameter sama dengan halaman Riwayat (asset_type, asset_id / asset_label). */
    public function history(Request $request)
    {
        if (!Maintenance::ready()) return $this->notReady();
        $type = (string) $request->input('asset_type', '');
        if (!array_key_exists($type, Maintenance::ASSET_TYPES)) {
            return redirect()->route('maintenance.plans')->with('error', 'Pilih aset untuk mengekspor riwayat.');
        }
        $id = (int) $request->input('asset_id') ?: null;
        $label = trim((string) $request->input('asset_label', ''));
        $q = MaintenanceTask::query()->where('asset_type', $type);
        if (isset(Maintenance::ASSET_MODELS[$type])) {
            $q->where('asset_id', $id);
        } else {
            $q->where('asset_label', $label);
        }
        [$tasks, $items] = $this->rows($q);
        return $this->download('perawatan-riwayat-' . $type, [
            new RowsExport('Riwayat Tugas', self::TASK_HEADINGS, $tasks),
            new RowsExport('Hasil Checklist', self::ITEM_HEADINGS, $items),
        ]);
    }
}
