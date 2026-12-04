<?php

namespace App\Http\Controllers\Features;

use App\Exports\Generic\RowsExport;
use App\Exports\Operasional\SheetsExport;
use App\Http\Controllers\Controller;
use App\Support\Features\Inventory\LowStock;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Ekspor Excel Stok Menipis (route inventory.low-stock.export → izin inventory.low-stock lewat menu.access; nama *.export →
 * GuardNominalExport memblokir akun bersensor nominal karena memuat harga beli). Isi = daftar di halaman (barang ISP aktif
 * dengan stok ≤ minimum, LowStock::items()) + sheet seluruh draft pembelian beserta barangnya. Koneksi = LowStock::CONN.
 */
class LowStockExportController extends Controller
{
    public const MAX_ROWS = 50000;

    public function __invoke()
    {
        @set_time_limit(300);
        $items = LowStock::enabled() ? LowStock::items() : collect();
        $rows = $items->take(self::MAX_ROWS)->map(fn ($i) => [
            $i->code, $i->name, $i->category?->name, $i->unit, (int) $i->stock_current, (int) $i->stock_minimum,
            max(0, (int) $i->stock_minimum - (int) $i->stock_current), (int) $i->suggested_qty, (float) $i->cost_price,
            round((int) $i->suggested_qty * (float) $i->cost_price, 2), $i->location,
        ]);

        $drafts = [];
        if (LowStock::ready()) {
            $labels = ['draft' => 'Draft', 'ordered' => 'Dipesan', 'received' => 'Diterima', 'cancelled' => 'Dibatalkan'];
            DB::connection(LowStock::CONN)->table('purchase_draft_items as i')
                ->join('purchase_drafts as d', 'd.id', '=', 'i.purchase_draft_id')
                ->orderByDesc('d.id')->orderBy('i.id')->limit(self::MAX_ROWS)
                ->get(['d.number', 'd.status', 'd.supplier_name', 'd.created_at', 'd.ordered_at', 'd.received_at', 'i.item_code',
                    'i.item_name', 'i.unit', 'i.stock_current', 'i.stock_minimum', 'i.qty', 'i.unit_price', 'i.received_qty',
                    'i.stock_added', 'i.receive_note'])
                ->each(function ($r) use (&$drafts, $labels) {
                    $drafts[] = [
                        $r->number, $labels[$r->status] ?? $r->status, $r->supplier_name, $r->created_at, $r->ordered_at, $r->received_at,
                        $r->item_code, $r->item_name, $r->unit, (int) $r->stock_current, (int) $r->stock_minimum, (int) $r->qty,
                        (float) $r->unit_price, round((int) $r->qty * (float) $r->unit_price, 2), (int) $r->received_qty,
                        (bool) $r->stock_added, $r->receive_note,
                    ];
                });
        }

        return Excel::download(new SheetsExport([
            new RowsExport('Stok Menipis', [
                'Kode', 'Barang', 'Kategori', 'Satuan', 'Stok', 'Minimum', 'Kekurangan', 'Saran Pesan', 'Harga Beli', 'Perkiraan Biaya',
                'Lokasi',
            ], $rows),
            new RowsExport('Draft Pembelian', [
                'Nomor Draft', 'Status', 'Pemasok', 'Dibuat', 'Dipesan', 'Diterima', 'Kode Barang', 'Barang', 'Satuan', 'Stok Saat Draft',
                'Minimum', 'Qty Pesan', 'Harga Satuan', 'Subtotal', 'Qty Diterima', 'Stok Ditambah Otomatis', 'Catatan Penerimaan',
            ], $drafts),
        ]), 'stok-menipis-' . now()->format('Ymd-His') . '.xlsx');
    }
}
