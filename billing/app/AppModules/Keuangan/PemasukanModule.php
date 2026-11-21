<?php

namespace App\AppModules\Keuangan;

use App\AppModules\Keuangan\Support\FinanceReport;
use App\Models\User;
use Illuminate\Http\Request;

/** Laporan Finance → Laporan Pemasukan (FinanceReportController::pemasukan): ringkasan + rincian pemasukan lain. */
class PemasukanModule extends FinanceReport
{
    public function key(): string { return 'finance-pemasukan'; }
    public function menuRoutes(): array { return ['finance.reports.pemasukan']; }
    public function title(): string { return 'Laporan Pemasukan'; }
    public function icon(): string { return 'fa-arrow-down'; }

    protected function build(User $user, Request $request): array
    {
        $d = $this->report('pemasukan');
        $p = self::periode($d);
        $rows = [self::sum('total', 'TOTAL PEMASUKAN', $d['grandTotal'] ?? 0, 'Ringkasan', $p, 'success')];
        $rows[] = self::sum('invoice', 'Pendapatan Invoice', $d['invoiceTotal'] ?? 0, 'Ringkasan', null, 'success');
        foreach ($d['invoiceByMethod'] ?? [] as $r) {
            $rows[] = self::sum('metode-' . ($r->method ?: 'lain'), '· ' . self::method($r->method), $r->total, 'Pendapatan Invoice', $r->cnt . 'x pembayaran', 'success', (int) $r->cnt);
        }
        $rows[] = self::sum('lain', 'Pemasukan Lain', $d['otherTotal'] ?? 0, 'Ringkasan', null, 'success');
        foreach ($d['otherByCategory'] ?? [] as $i => $r) {
            $rows[] = self::sum('kat-' . $i, '· ' . $r->name, $r->total, 'Pemasukan Lain', $r->cnt . 'x transaksi', 'success', $r->cnt);
        }
        foreach ($d['entries'] ?? [] as $t) {
            $rows[] = self::entryRow($t, 'Rincian', 'success');
        }
        return [$rows];
    }
}
