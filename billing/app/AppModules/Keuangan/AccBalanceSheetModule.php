<?php

namespace App\AppModules\Keuangan;

use App\AppModules\Field;
use App\AppModules\Keuangan\Support\Opsi;
use App\AppModules\Keuangan\Support\ReportModule;
use App\Http\Controllers\AccountingController;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Akuntansi → Neraca (AccountingController::balanceSheet): aset = kewajiban + ekuitas dari jurnal per tanggal,
 * plus informasi non-jurnal (piutang invoice, hutang vendor, gaji terutang) — basis kas.
 */
class AccBalanceSheetModule extends ReportModule
{
    public function key(): string { return 'finance-acc-balance-sheet'; }
    public function menuRoutes(): array { return ['finance.accounting.balance-sheet']; }
    public function title(): string { return 'Neraca'; }
    public function icon(): string { return 'fa-scale-balanced'; }

    public function filters(): array
    {
        return [self::filter('date', 'Per Tanggal (default hari ini)', 'date')];
    }

    /** Baris tree laporan → baris ringkasan. */
    private static function treeRows(array $tree, string $group, string $tone): array
    {
        $out = [];
        foreach ($tree['rows'] ?? [] as $r) {
            $a = $r['account'];
            $out[] = self::sum('akun-' . $a->id, str_repeat('· ', $r['depth']) . $a->code . ' ' . $a->name, $r['amount'], $group,
                $r['header'] ? 'Akun induk (termasuk sub-akun)' : $a->type_label, $r['amount'] < 0 ? 'danger' : $tone);
        }
        return $out;
    }

    protected function build(User $user, Request $request): array
    {
        $d = $this->webData(AccountingController::class, 'balanceSheet', [
            'date' => Opsi::dateOrNull($this->f('date')),
        ]);
        $bs = $d['bs'] ?? null;
        if (!$bs) {
            return [[]];
        }
        $per  = isset($d['asOf']) ? 'Per ' . Field::formatDate($d['asOf'], 'date') : '';
        $year = Carbon::parse($bs['year_start'])->year;

        $rows = [
            self::sum('status', $bs['balanced'] ? 'NERACA SEIMBANG' : 'NERACA TIDAK SEIMBANG', $bs['difference'], 'Ringkasan',
                trim($per . ' · selisih aset − (kewajiban + ekuitas)', ' ·'), $bs['balanced'] ? 'success' : 'danger'),
            self::sum('total-aset', 'Total Aset', $bs['total_assets'], 'Ringkasan', $per, 'info'),
            self::sum('total-le', 'Total Kewajiban + Ekuitas', $bs['total_le'], 'Ringkasan', $per, 'info'),
        ];
        $rows = array_merge($rows, self::treeRows($bs['assets'], 'Aset', 'info'));
        $rows[] = self::sum('sum-aset', 'Total Aset', $bs['total_assets'], 'Aset', null, 'info');
        $rows = array_merge($rows, self::treeRows($bs['liabilities'], 'Kewajiban', 'warning'));
        $rows[] = self::sum('sum-kewajiban', 'Total Kewajiban', $bs['total_liabilities'], 'Kewajiban', null, 'warning');
        $rows = array_merge($rows, self::treeRows($bs['equity'], 'Ekuitas', 'neutral'));
        $rows[] = self::sum('laba-ditahan', 'Laba Ditahan', $bs['prior_earnings'], 'Ekuitas', 'Akumulasi laba s/d akhir ' . ($year - 1) . ' (belum ditutup)', $bs['prior_earnings'] < 0 ? 'danger' : 'neutral');
        $rows[] = self::sum('laba-berjalan', 'Laba Tahun Berjalan', $bs['current_earnings'], 'Ekuitas', '1 Jan ' . $year . ' s/d tanggal acuan', $bs['current_earnings'] < 0 ? 'danger' : 'success');
        $rows[] = self::sum('sum-ekuitas', 'Total Ekuitas', $bs['total_equity'], 'Ekuitas', null, 'neutral');

        foreach ($d['info'] ?? [] as $i) {
            $rows[] = self::sum('info-' . $i['key'], $i['label'], $i['amount'], 'Informasi (non-jurnal)', $i['group'] . ' · ' . $i['sub'] . ' · tidak dijumlahkan', 'neutral');
        }

        return [$rows];
    }
}
