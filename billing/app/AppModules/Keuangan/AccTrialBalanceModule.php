<?php

namespace App\AppModules\Keuangan;

use App\AppModules\Field;
use App\AppModules\Keuangan\Support\Opsi;
use App\AppModules\Keuangan\Support\ReportModule;
use App\Http\Controllers\AccountingController;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Akuntansi → Neraca Saldo (AccountingController::trialBalance): saldo akhir debit/kredit per akun
 * periode terpilih (default bulan berjalan), plus total & status seimbang.
 */
class AccTrialBalanceModule extends ReportModule
{
    public function key(): string { return 'finance-acc-trial-balance'; }
    public function menuRoutes(): array { return ['finance.accounting.trial-balance']; }
    public function title(): string { return 'Neraca Saldo'; }
    public function icon(): string { return 'fa-table-list'; }

    public function filters(): array
    {
        return [
            self::filter('from', 'Dari Tanggal (default awal bulan)', 'date'),
            self::filter('to', 'Sampai Tanggal (default akhir bulan)', 'date'),
        ];
    }

    protected function build(User $user, Request $request): array
    {
        $d = $this->webData(AccountingController::class, 'trialBalance', [
            'from' => Opsi::dateOrNull($this->f('from')),
            'to'   => Opsi::dateOrNull($this->f('to')),
        ]);
        $tb = $d['tb'] ?? ['rows' => collect(), 'totals' => [], 'balanced' => true];
        $t  = $tb['totals'];
        $p  = isset($d['from'], $d['to']) ? Field::formatDate($d['from'], 'date') . ' — ' . Field::formatDate($d['to'], 'date') : '';

        $rows = [
            self::sum('status', $tb['balanced'] ? 'SEIMBANG' : 'TIDAK SEIMBANG', abs(($t['close_d'] ?? 0) - ($t['close_c'] ?? 0)), 'Ringkasan',
                trim($p . ' · selisih debit − kredit', ' ·'), $tb['balanced'] ? 'success' : 'danger'),
            self::sum('total-debit', 'Total Saldo Akhir Debit', $t['close_d'] ?? 0, 'Ringkasan', 'Mutasi debit ' . Field::formatMoney($t['mov_d'] ?? 0), 'info'),
            self::sum('total-kredit', 'Total Saldo Akhir Kredit', $t['close_c'] ?? 0, 'Ringkasan', 'Mutasi kredit ' . Field::formatMoney($t['mov_c'] ?? 0), 'info'),
        ];
        foreach ($tb['rows'] as $r) {
            $a = $r->account;
            $debitSide = $r->close_d > 0;
            $rows[] = self::sum('akun-' . $a->id, $a->code . ' ' . $a->name, $debitSide ? $r->close_d : $r->close_c,
                $a->type_label,
                ($debitSide ? 'Saldo debit' : 'Saldo kredit') . ' · mutasi Dr ' . Field::formatMoney($r->mov_d) . ' / Cr ' . Field::formatMoney($r->mov_c),
                $debitSide ? 'info' : 'warning');
        }

        return [$rows];
    }
}
