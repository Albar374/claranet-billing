<?php

namespace App\AppModules\Portal;

/** Gudang → Laporan Barang → Laporan Barang Rusak (GudangPortalController::trxReport, type=damaged). Hanya baca. */
class GdReportDamagedModule extends GdTrxReportBase
{
    public function key(): string { return 'gd-report-damaged'; }
    public function menuRoutes(): array { return ['gudang.reports.damaged']; }
    public function title(): string { return 'Laporan Barang Rusak'; }
    public function icon(): string { return 'fa-triangle-exclamation'; }
    protected function trxType(): string { return 'damaged'; }
    protected function activeOnly(): bool { return true; }
}
