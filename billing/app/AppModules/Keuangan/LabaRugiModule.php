<?php

namespace App\AppModules\Keuangan;

use App\AppModules\Keuangan\Support\FinanceReport;
use App\Models\User;
use Illuminate\Http\Request;

/** Laporan Finance → Laba Rugi (FinanceReportController::labaRugi), urutan baris sama dengan export web. */
class LabaRugiModule extends FinanceReport
{
    public function key(): string { return 'finance-laba-rugi'; }
    public function menuRoutes(): array { return ['finance.reports.laba-rugi']; }
    public function title(): string { return 'Laba Rugi'; }
    public function icon(): string { return 'fa-scale-balanced'; }

    protected function build(User $user, Request $request): array
    {
        $d = $this->report('labaRugi');
        $p = self::periode($d);
        $rows = [self::sum('pendapatan-usaha', 'Pendapatan Usaha (pembayaran invoice)', $d['invoiceIncome'] ?? 0, 'Pendapatan', $p, 'success')];
        foreach ($d['invoiceByMethod'] ?? [] as $m => $v) {
            $rows[] = self::sum('metode-' . ($m ?: 'lain'), '· ' . self::method($m), $v, 'Pendapatan', 'Pembayaran invoice', 'success');
        }
        foreach ($d['otherIncome'] ?? [] as $i => $r) {
            $rows[] = self::sum('lain-' . $i, $r['name'], $r['total'], 'Pendapatan', 'Pemasukan lain', 'success');
        }
        $rows[] = self::sum('total-pendapatan', 'Total Pendapatan', $d['totalIncome'] ?? 0, 'Pendapatan', $p, 'success');
        foreach ($d['expenses'] ?? [] as $i => $r) {
            $rows[] = self::sum('beban-' . $i, $r['name'], $r['total'], 'Beban', null, 'danger');
        }
        $rows[] = self::sum('total-beban', 'Total Beban', $d['expenseTotal'] ?? 0, 'Beban', $p, 'danger');
        $net = (float) ($d['net'] ?? 0);
        $rows[] = self::sum('laba-rugi', $net >= 0 ? 'LABA BERSIH' : 'RUGI BERSIH', $net, 'Laba / Rugi', $p, $net >= 0 ? 'success' : 'danger');

        return [$rows];
    }
}
