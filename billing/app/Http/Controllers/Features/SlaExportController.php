<?php

namespace App\Http\Controllers\Features;

use App\Exports\Generic\RowsExport;
use App\Exports\Operasional\SheetsExport;
use App\Http\Controllers\Controller;
use App\Support\Features\Sla\Sla;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Ekspor Excel laporan SLA (izin sla.index lewat menu.access; nama route sla.report.export).
 * Sheet 1 = ringkasan kepatuhan per grup (teknisi/area/jenis), sheet 2 = detail per tiket. Bulan = ?month=Y-m.
 */
class SlaExportController extends Controller
{
    public function report(Request $request)
    {
        if (!Sla::ready()) {
            return redirect()->route('dashboard')->with('error', 'Tabel SLA Tiket belum ada. Jalankan php artisan migrate.');
        }
        $month = (string) $request->input('month', now()->format('Y-m'));
        if (!preg_match('/^\d{4}-\d{2}$/', $month)) $month = now()->format('Y-m');
        $group = (string) $request->input('group', 'technician');
        if (!isset(Sla::GROUPS[$group])) $group = 'technician';

        $rep = Sla::report($month, $group);
        $pct = fn ($v) => $v === null ? null : $v;
        $min = fn ($v) => $v === null ? null : round($v / 60, 2);

        $summary = [];
        foreach (array_merge($rep['rows'], [$rep['total']]) as $r) {
            $summary[] = [
                $r['label'], $r['total'], $r['open'],
                $r['resp_eval'], $r['resp_met'], $pct($r['resp_pct']), $min($r['resp_avg']),
                $r['res_eval'], $r['res_met'], $pct($r['res_pct']), $min($r['res_avg']),
            ];
        }
        $details = [];
        foreach ($rep['details'] as $d) {
            $details[] = [
                $d['ticket_number'], $d['title'], Sla::TICKET_TYPES[$d['type']] ?? $d['type'], Sla::PRIORITIES[$d['priority']] ?? $d['priority'],
                $d['status'], $d['zone'], implode(', ', $d['technicians']), $d['created_at'],
                $d['response_due'], $d['responded_at'], $d['resp_eval'] ? ($d['resp_met'] ? 'ya' : 'tidak') : '',
                $d['resolve_due'], $d['resolved_at'], $d['res_eval'] ? ($d['res_met'] ? 'ya' : 'tidak') : '',
                $min($d['resp_minutes']), $min($d['res_minutes']), $d['escalation'],
            ];
        }

        @set_time_limit(300);
        return Excel::download(new SheetsExport([
            new RowsExport('Ringkasan', [
                Sla::GROUPS[$group], 'Tiket', 'Belum Selesai', 'Respons Dinilai', 'Respons Tepat', 'Kepatuhan Respons (%)',
                'Rata-rata Respons (jam)', 'Selesai Dinilai', 'Selesai Tepat', 'Kepatuhan Selesai (%)', 'Rata-rata Selesai (jam)',
            ], $summary),
            new RowsExport('Detail Tiket', [
                'No. Tiket', 'Judul', 'Jenis', 'Prioritas', 'Status', 'Zona', 'Teknisi', 'Dibuat',
                'Target Respons', 'Direspons', 'Respons Tepat', 'Target Selesai', 'Selesai', 'Selesai Tepat',
                'Waktu Respons (jam)', 'Waktu Selesai (jam)', 'Level Eskalasi',
            ], $details),
        ]), 'sla-tiket-' . $month . '-' . $group . '-' . now()->format('Ymd-His') . '.xlsx');
    }
}
