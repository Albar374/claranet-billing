<?php

namespace App\AppModules\Keuangan;

use App\AppModules\Keuangan\Support\FinanceReport;
use App\Models\User;
use Illuminate\Http\Request;

/** Laporan Finance → Laporan Pengeluaran (FinanceReportController::pengeluaran): per kategori, per akun, rincian. */
class PengeluaranModule extends FinanceReport
{
    public function key(): string { return 'finance-pengeluaran'; }
    public function menuRoutes(): array { return ['finance.reports.pengeluaran']; }
    public function title(): string { return 'Laporan Pengeluaran'; }
    public function icon(): string { return 'fa-arrow-up'; }

    protected function build(User $user, Request $request): array
    {
        $d = $this->report('pengeluaran');
        $rows = [self::sum('total', 'TOTAL PENGELUARAN', $d['total'] ?? 0, 'Ringkasan', self::periode($d), 'danger')];
        foreach ($d['byCategory'] ?? [] as $i => $r) {
            $rows[] = self::sum('kat-' . $i, $r->name, $r->total, 'Per Kategori', $r->cnt . 'x transaksi', 'danger', $r->cnt);
        }
        foreach ($d['byAccount'] ?? [] as $i => $r) {
            $rows[] = self::sum('akun-' . $i, $r->name, $r->total, 'Per Akun', null, 'danger');
        }
        foreach ($d['entries'] ?? [] as $t) {
            $rows[] = self::entryRow($t, 'Rincian', 'danger');
        }
        return [$rows];
    }
}
