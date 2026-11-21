<?php

namespace App\AppModules\Portal;

/** Gudang → Laporan Barang → Barang Masuk (GudangPortalController::trxReport, type=in). Hanya baca. */
class GdReportInModule extends GdTrxReportBase
{
    public function key(): string { return 'gd-report-in'; }
    public function menuRoutes(): array { return ['gudang.reports.in']; }
    public function title(): string { return 'Barang Masuk'; }
    public function icon(): string { return 'fa-circle-down'; }
    protected function trxType(): string { return 'in'; }
}
