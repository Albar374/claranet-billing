<?php

namespace App\AppModules\Keuangan;

use App\AppModules\Keuangan\Support\Opsi;
use App\AppModules\Keuangan\Support\ReportModule;
use App\Http\Controllers\FinanceController;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Finance → Dashboard Finance (FinanceController::index) sebagai daftar ringkasan baca-saja:
 * kartu pemasukan/pengeluaran/laba, saldo tiap akun, pengeluaran per kategori, transaksi terbaru.
 * (Grafik tren 6 bulan hanya di web.)
 */
class FinanceDashboardModule extends ReportModule
{
    public function key(): string { return 'finance-dashboard'; }
    public function menuRoutes(): array { return ['finance.index']; }
    public function title(): string { return 'Dashboard Finance'; }
    public function icon(): string { return 'fa-chart-pie'; }

    public function filters(): array
    {
        return [self::filter('month', 'Bulan (default bulan ini)')->options(fn () => Opsi::months(24, 0))];
    }

    protected function build(User $user, Request $request): array
    {
        $d = $this->webData(FinanceController::class, 'index', ['month' => Opsi::ym($this->f('month')) ? $this->f('month') : null]);
        $label = Opsi::monthLabel($d['month'] ?? now());
        $g = 'Ringkasan ' . $label;

        $rows = [
            self::sum('pendapatan-invoice', 'Pendapatan Invoice', $d['invoiceIncome'] ?? 0, $g, 'Pembayaran invoice pelanggan', 'success'),
            self::sum('pemasukan-lain', 'Pemasukan Lain', $d['otherIncome'] ?? 0, $g, 'Buku transaksi kas (pemasukan)', 'success'),
            self::sum('total-pemasukan', 'Total Pemasukan', $d['totalIncome'] ?? 0, $g, null, 'success'),
            self::sum('pengeluaran', 'Pengeluaran', $d['expense'] ?? 0, $g, null, 'danger'),
            self::sum('laba-bersih', 'Laba / Rugi Bersih', $d['net'] ?? 0, $g, null, ($d['net'] ?? 0) >= 0 ? 'success' : 'danger'),
            self::sum('total-kas', 'Total Saldo Kas', $d['totalCash'] ?? 0, 'Saldo Akun', 'Semua akun aktif', 'info'),
        ];
        foreach ($d['accounts'] ?? [] as $acc) {
            $rows[] = self::sum('akun-' . $acc->id, $acc->name, $acc->current_balance, 'Saldo Akun', $acc->type_label, 'info');
        }
        if (!empty($d['billSummary']) && $d['billSummary']['open_count'] > 0) {
            $bs = $d['billSummary'];
            $rows[] = self::sum('hutang-lewat', 'Hutang Lewat Jatuh Tempo', $bs['overdue_total'], 'Hutang Vendor', $bs['overdue_count'] . ' tagihan', 'danger');
            $rows[] = self::sum('hutang-7hari', 'Hutang Jatuh Tempo ≤ 7 Hari', $bs['due_soon_total'], 'Hutang Vendor', $bs['due_soon_count'] . ' tagihan', 'warning');
        }
        foreach ($d['expenseByCat'] ?? [] as $i => $c) {
            $rows[] = self::sum('kat-' . $i, $c['name'], $c['total'], 'Pengeluaran per Kategori', null, 'danger');
        }
        foreach ($d['recent'] ?? [] as $t) {
            $rows[] = [
                'id' => 'trx-' . $t->id, 'title' => $t->description ?: $t->trx_number, 'amount' => $t->amount, 'badge' => 'Transaksi Terbaru',
                'tone' => $t->type === 'income' ? 'success' : ($t->type === 'expense' ? 'danger' : 'info'),
                'subtitle' => $t->trx_date?->format('d M Y') . ' · ' . $t->type_label . ' · ' . ($t->account->name ?? '-'),
            ];
        }

        return [$rows];
    }
}
