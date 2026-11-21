<?php

namespace App\AppModules\Portal;

/** Gudang → Laporan Barang → Barang di Pelanggan (GudangPortalController::trxReport, type=out). Hanya baca. */
class GdReportCustomerModule extends GdTrxReportBase
{
    public function key(): string { return 'gd-report-customer'; }
    public function menuRoutes(): array { return ['gudang.reports.customer']; }
    public function title(): string { return 'Barang di Pelanggan'; }
    public function icon(): string { return 'fa-users'; }
    protected function trxType(): string { return 'out'; }
    protected function customerOnly(): bool { return true; }
}
