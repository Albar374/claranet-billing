<?php

namespace App\AppModules\Portal;

/** Gudang → Laporan Barang → Laporan Barang Perlu Dicek (GudangPortalController::trxReport, type=check). Hanya baca. */
class GdReportCheckModule extends GdTrxReportBase
{
    public function key(): string { return 'gd-report-check'; }
    public function menuRoutes(): array { return ['gudang.reports.check']; }
    public function title(): string { return 'Laporan Barang Perlu Dicek'; }
    public function icon(): string { return 'fa-magnifying-glass'; }
    protected function trxType(): string { return 'check'; }
    protected function activeOnly(): bool { return true; }
}
