<?php

namespace App\AppModules\Keuangan;

use App\AppModules\Field;
use App\AppModules\Keuangan\Support\FinanceReport;
use App\AppModules\Keuangan\Support\Opsi;
use App\Http\Controllers\FinancePiutangController;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Laporan Finance → Posisi Keuangan (FinancePiutangController::posisi):
 * saldo per akun kas/bank + piutang (aset lancar) − hutang vendor (kewajiban) = posisi bersih.
 */
class PosisiKeuanganModule extends FinanceReport
{
    public function key(): string { return 'finance-posisi'; }
    public function menuRoutes(): array { return ['finance.reports.posisi']; }
    public function title(): string { return 'Posisi Keuangan'; }
    public function icon(): string { return 'fa-building-columns'; }

    public function filters(): array
    {
        return [self::filter('date', 'Per Tanggal (default hari ini)', 'date')];
    }

    protected function build(User $user, Request $request): array
    {
        $d = $this->webData(FinancePiutangController::class, 'posisi', [
            'date' => Opsi::dateOrNull($this->f('date')),
        ]);
        $per     = isset($d['asOf']) ? 'Per ' . Field::formatDate($d['asOf'], 'date') : '';
        $net     = (float) ($d['net'] ?? 0);
        $hutang  = $d['hutang'] ?? null;
        $piutang = $d['piutang'] ?? [];

        $rows = [
            self::sum('posisi-bersih', $net >= 0 ? 'POSISI BERSIH' : 'POSISI BERSIH (MINUS)', $net, 'Posisi Bersih',
                trim($per . ' · Aset lancar − kewajiban', ' ·'), $net >= 0 ? 'success' : 'danger'),
            self::sum('aset-lancar', 'Total Aset Lancar', $d['asetLancar'] ?? 0, 'Aset Lancar', $per, 'success'),
        ];
        foreach ($d['accounts'] ?? [] as $r) {
            $rows[] = self::sum('akun-' . $r->account->id, $r->account->name, $r->balance, 'Aset Lancar',
                $r->account->type_label . ($r->account->is_active ? '' : ' · nonaktif'), $r->balance < 0 ? 'danger' : 'neutral');
        }
        $rows[] = self::sum('kas', 'Total Kas & Setara Kas', $d['cashTotal'] ?? 0, 'Aset Lancar', null, 'info');
        $rows[] = self::sum('bank', 'Total Bank', $d['bankTotal'] ?? 0, 'Aset Lancar', null, 'info');
        $rows[] = self::sum('piutang', 'Piutang Usaha', $d['piutangTotal'] ?? 0, 'Aset Lancar',
            (int) ($piutang['cnt'] ?? 0) . ' invoice · ' . (int) ($piutang['customers'] ?? 0) . ' pelanggan', 'info');
        // Piutang karyawan (kasbon dicairkan, sisa belum dipotong gaji/dilunasi) — hanya bila modul kasbon ada.
        if (($d['kasbon'] ?? null) !== null) {
            $rows[] = self::sum('piutang-kasbon', 'Piutang Karyawan (Kasbon)', $d['kasbonTotal'] ?? 0, 'Aset Lancar',
                (int) ($d['kasbon']['cnt'] ?? 0) . ' kasbon berjalan', 'info');
        }

        $hutangSub = $hutang === null
            ? 'Fitur hutang vendor belum tersedia'
            : (int) $hutang['cnt'] . ' tagihan' . ($hutang['overdue'] > 0 ? ' · lewat jatuh tempo ' . Field::formatMoney($hutang['overdue']) : '');
        $rows[] = self::sum('hutang', 'Hutang Vendor', $d['hutangTotal'] ?? 0, 'Kewajiban', $hutangSub, 'danger');
        // Gaji terutang (periode gaji disetujui HR, belum dibayar) — hanya bila modul penggajian ada.
        if (!empty($d['gaji'])) {
            $rows[] = self::sum('gaji', 'Gaji Terutang', $d['gajiTotal'] ?? 0, 'Kewajiban',
                (int) ($d['gaji']['cnt'] ?? 0) . ' periode disetujui, belum dibayar', 'danger');
        }
        $rows[] = self::sum('total-kewajiban', 'Total Kewajiban', $d['kewajibanTotal'] ?? ($d['hutangTotal'] ?? 0), 'Kewajiban', $per, 'danger');

        return [$rows];
    }
}
