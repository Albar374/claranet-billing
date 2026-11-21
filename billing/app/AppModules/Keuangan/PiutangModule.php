<?php

namespace App\AppModules\Keuangan;

use App\AppModules\Field;
use App\AppModules\Keuangan\Support\FinanceReport;
use App\AppModules\Keuangan\Support\Opsi;
use App\Http\Controllers\FinancePiutangController;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Laporan Finance → Piutang & Umur Piutang (FinancePiutangController::piutang):
 * total per kelompok umur, lalu baris per pelanggan (urutan sama dengan web).
 */
class PiutangModule extends FinanceReport
{
    public function key(): string { return 'finance-piutang'; }
    public function menuRoutes(): array { return ['finance.reports.piutang']; }
    public function title(): string { return 'Piutang & Umur Piutang'; }
    public function icon(): string { return 'fa-hourglass-half'; }

    public function filters(): array
    {
        return [
            self::filter('date', 'Per Tanggal (default hari ini)', 'date'),
            self::filter('zone_id', 'Area')->options(fn () => Zone::safeMode()->orderBy('name')->pluck('name', 'id')->all()),
            self::filter('segment', 'Pelanggan')->options(FinancePiutangController::SEGMENTS),
            self::filter('sort', 'Urutan')->options(FinancePiutangController::SORTS),
        ];
    }

    protected function build(User $user, Request $request): array
    {
        $d = $this->webData(FinancePiutangController::class, 'piutang', [
            'date'    => Opsi::dateOrNull($this->f('date')),
            'zone_id' => $this->f('zone_id'),
            'segment' => $this->f('segment'),
            'sort'    => $this->f('sort'),
        ]);
        $t    = $d['totals'] ?? [];
        $per  = isset($d['asOf']) ? 'Per ' . Field::formatDate($d['asOf'], 'date') : '';
        $tone = ['b0' => 'success', 'b1' => 'info', 'b2' => 'warning', 'b3' => 'danger', 'b4' => 'danger'];

        $rows = [
            self::sum('total', 'TOTAL PIUTANG', $t['total'] ?? 0, 'Total',
                $per . ' · ' . (int) ($t['customers'] ?? 0) . ' pelanggan', 'info', (int) ($t['cnt'] ?? 0)),
        ];
        foreach (FinancePiutangController::BUCKETS as $k => $label) {
            $rows[] = self::sum('umur-' . $k, $label, $t[$k] ?? 0, 'Umur Piutang', null, $tone[$k]);
        }
        foreach ($d['rows'] ?? [] as $r) {
            $rows[] = [
                'id'       => 'cust-' . $r->customer_id,
                'ref_id'   => $r->customer_id,
                'title'    => $r->name,
                'amount'   => $r->total,
                'cnt'      => $r->cnt,
                'badge'    => 'Pelanggan',
                'tone'     => ($r->b3 + $r->b4) > 0 ? 'danger' : (($r->b1 + $r->b2) > 0 ? 'warning' : 'success'),
                'subtitle' => $r->code . ($r->zone ? ' · ' . $r->zone : '') . ' · ' . $r->cnt . ' invoice'
                    . ($r->days > 0 ? ' · tertua ' . $r->days . ' hari' : ' · belum jatuh tempo'),
                'dt'       => $r->oldest_due?->toDateString(),
                'v1'       => $r->b0,
                'v2'       => $r->b1,
                'v3'       => $r->b2,
                'v4'       => $r->b3,
                't1'       => Field::formatMoney($r->b4),
                't2'       => $r->code,
                't3'       => $r->zone,
            ];
        }
        return [$rows];
    }

    public function row(Model $m): array
    {
        $row = parent::row($m);
        if ($m->badge === 'Pelanggan') {
            $row['meta'] = Field::formatMoney($m->amount) . ' · ' . Field::formatNumber($m->cnt) . ' inv';
        }
        return $row;
    }

    public function detailFields(): array
    {
        return [
            Field::make('title', 'Pelanggan / Keterangan'),
            Field::make('t2', 'ID Pelanggan'),
            Field::make('t3', 'Area'),
            Field::make('subtitle', 'Rincian'),
            Field::make('cnt', 'Jumlah Invoice')->type('number'),
            Field::make('dt', 'Jatuh Tempo Tertua')->type('date'),
            Field::make('v1', 'Belum Jatuh Tempo')->type('money'),
            Field::make('v2', '1–30 Hari')->type('money'),
            Field::make('v3', '31–60 Hari')->type('money'),
            Field::make('v4', '61–90 Hari')->type('money'),
            Field::make('t1', '> 90 Hari'),
            Field::make('amount', 'Total Piutang')->type('money'),
        ];
    }
}
