<?php

namespace App\AppModules\Keuangan;

use App\AppModules\Field;
use App\AppModules\Keuangan\Support\FinanceReport;
use App\Models\User;
use Illuminate\Http\Request;

/** Laporan Finance → Arus Kas (FinanceReportController::arusKas): saldo awal, masuk, keluar, akhir per akun. */
class ArusKasModule extends FinanceReport
{
    public function key(): string { return 'finance-arus-kas'; }
    public function menuRoutes(): array { return ['finance.reports.arus-kas']; }
    public function title(): string { return 'Arus Kas'; }
    public function icon(): string { return 'fa-money-bill-trend-up'; }

    private static function line(string $id, string $title, $o, $in, $out, $close, string $group, string $tone): array
    {
        return [
            'id' => $id, 'title' => $title, 'amount' => $close, 'badge' => $group, 'tone' => $tone,
            'subtitle' => 'Awal ' . Field::formatMoney($o) . ' · Masuk ' . Field::formatMoney($in) . ' · Keluar ' . Field::formatMoney($out),
            'v1' => $o, 'v2' => $in, 'v3' => $out, 'v4' => $close,
        ];
    }

    protected function build(User $user, Request $request): array
    {
        $d = $this->report('arusKas');
        $rows = [self::line('total', 'TOTAL', $d['totalOpening'] ?? 0, $d['totalIn'] ?? 0, $d['totalOut'] ?? 0, $d['totalClosing'] ?? 0, 'Total ' . self::periode($d), 'info')];
        foreach ($d['accounts'] ?? [] as $r) {
            $rows[] = self::line('akun-' . $r->account->id, $r->account->name, $r->opening, $r->in, $r->out, $r->closing, 'Akun', $r->account->is_active ? 'success' : 'neutral');
        }
        return [$rows];
    }

    public function detailFields(): array
    {
        return [
            Field::make('title', 'Akun'),
            Field::make('v1', 'Saldo Awal')->type('money'),
            Field::make('v2', 'Kas Masuk')->type('money'),
            Field::make('v3', 'Kas Keluar')->type('money'),
            Field::make('v4', 'Saldo Akhir')->type('money'),
        ];
    }
}
