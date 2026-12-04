<?php

namespace App\Http\Controllers\Features;

use App\Exports\Generic\RowsExport;
use App\Exports\Operasional\SheetsExport;
use App\Http\Controllers\Controller;
use App\Support\Features\DeviceRetrieval\DeviceRetrieval;
use App\Support\Features\DeviceRetrieval\DeviceRetrievalItem;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Ekspor Excel Penarikan Perangkat (route device-retrieval.export → izin device-retrieval.index lewat menu.access; nama
 * *.export → GuardNominalExport memblokir akun bersensor nominal karena memuat nilai perangkat).
 * Sheet: Belum Kembali (dengan umur hari), Hilang (nilai + status tagih), Semua Hasil. Koneksi = perusahaan aktif.
 */
class DeviceRetrievalExportController extends Controller
{
    public const MAX_ROWS = 50000;

    public function __invoke()
    {
        @set_time_limit(300);
        if (!DeviceRetrieval::ready()) {
            return redirect()->route('dashboard')->with('error', 'Tabel Penarikan Perangkat belum ada.');
        }
        $with = ['customer:id,name,customer_id,whatsapp,address', 'ticket:id,ticket_number,status,technician_id', 'ticket.technician:id,name', 'processor:id,name'];
        $base = fn (DeviceRetrievalItem $i) => [
            $i->ticket?->ticket_number, $i->customer?->customer_id, $i->customer?->name, $i->customer?->whatsapp,
            $i->name, $i->sn, (int) $i->qty, (float) $i->unit_value, $i->totalValue(), $i->sourceLabel(),
        ];

        $outstanding = DeviceRetrieval::outstandingQuery()->with($with)->orderBy('created_at')->limit(self::MAX_ROWS)->get()
            ->map(fn ($i) => array_merge($base($i), [
                $i->ticket?->technician?->name, $i->created_at?->format('Y-m-d'), $i->ageDays(), (int) $i->reminder_count,
                $i->reminded_at?->format('Y-m-d H:i'),
            ]));

        $lost = DeviceRetrievalItem::with($with)->where('outcome', 'lost')->orderByDesc('processed_at')->limit(self::MAX_ROWS)->get()
            ->map(fn ($i) => array_merge($base($i), [
                $i->processed_at?->format('Y-m-d H:i'), $i->processor?->name, $i->notes,
                $i->charged_at ? 'Sudah ditagih' : ($i->charge_flag ? 'Perlu ditagih' : 'Tidak ditagih'), $i->charge_note,
            ]));

        $all = DeviceRetrievalItem::with($with)->orderByDesc('id')->limit(self::MAX_ROWS)->get()
            ->map(fn ($i) => array_merge($base($i), [
                $i->outcomeLabel(), $i->created_at?->format('Y-m-d H:i'), $i->processed_at?->format('Y-m-d H:i'), $i->processor?->name,
                $i->notes, $i->stock_note,
            ]));

        $head = ['No. Tiket', 'ID Pelanggan', 'Pelanggan', 'WhatsApp', 'Perangkat', 'SN', 'Qty', 'Nilai/Unit', 'Total Nilai', 'Sumber'];

        return Excel::download(new SheetsExport([
            new RowsExport('Belum Kembali', array_merge($head, ['Teknisi', 'Tanggal Tugas', 'Umur (hari)', 'Pengingat WA', 'Pengingat Terakhir']), $outstanding),
            new RowsExport('Hilang', array_merge($head, ['Dicatat', 'Dicatat Oleh', 'Catatan', 'Status Tagih', 'Catatan Tagih']), $lost),
            new RowsExport('Semua Hasil', array_merge($head, ['Hasil', 'Tanggal Tugas', 'Dicatat', 'Dicatat Oleh', 'Catatan', 'Stok']), $all),
        ]), 'penarikan-perangkat-' . now()->format('Ymd-His') . '.xlsx');
    }
}
