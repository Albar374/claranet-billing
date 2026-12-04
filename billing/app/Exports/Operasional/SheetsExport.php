<?php

namespace App\Exports\Operasional;

use App\Exports\Generic\RowsExport;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * Ekspor beberapa sheet RowsExport dalam satu file (mis. Tugas + Hasil Checklist, Kontrak + Pembayaran).
 * Dipakai ekspor halaman modul Operasional Lapangan (Perawatan Berkala, Sewa Tiang & Izin, Stok Menipis, Booking).
 */
class SheetsExport implements WithMultipleSheets
{
    /** @param array<int, RowsExport> $sheets */
    public function __construct(private array $sheets) {}

    public function sheets(): array
    {
        return array_values($this->sheets);
    }
}
