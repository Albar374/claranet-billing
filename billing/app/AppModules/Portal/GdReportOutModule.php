<?php

namespace App\AppModules\Portal;

/** Gudang → Laporan Barang → Barang Keluar (GudangPortalController::trxReport, type=out). Hanya baca. */
class GdReportOutModule extends GdTrxReportBase
{
    public function key(): string { return 'gd-report-out'; }
    public function menuRoutes(): array { return ['gudang.reports.out']; }
    public function title(): string { return 'Barang Keluar'; }
    public function icon(): string { return 'fa-circle-up'; }
    protected function trxType(): string { return 'out'; }
}
