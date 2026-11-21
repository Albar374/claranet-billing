<?php

namespace App\AppModules\Kemitraan;

use App\AppModules\Field;
use App\Models\ResellerWithdrawal;
use Illuminate\Database\Eloquent\Model;

/**
 * Kemitraan → Laporan → Laporan Bagi Hasil (KemitraanController::commissionReport). Per reseller:
 * pendapatan, PPN, beban pemerintah, beban reseller, komisi bersih, PPh 21, diterima & pencairan
 * selesai di periode. Urut nama reseller seperti web. Hanya lihat (export tetap di web).
 */
class CommissionReportModule extends RevenueReportBase
{
    public function key(): string { return 'kemitraan-commission-report'; }
    public function menuRoutes(): array { return ['kemitraan.commission-report']; }
    public function title(): string { return 'Laporan Bagi Hasil'; }
    public function icon(): string { return 'fa-percent'; }

    public function defaultSort(): array { return ['name', 'asc']; }
    public function sortable(): array { return ['name' => 'Nama reseller']; }

    public function row(Model $m): array
    {
        if (!$this->seesMitraRevenue()) {
            return [
                'id'       => $m->id,
                'title'    => $m->name,
                'subtitle' => 'Pendapatan ' . self::HIDDEN_REVENUE,
                'badge'    => self::activeBadge((bool) $m->is_active),
                'meta'     => (int) $m->rev_invoices . ' invoice lunas',
            ];
        }
        $c = $this->calc($m);
        return [
            'id'       => $m->id,
            'title'    => $m->name,
            'subtitle' => 'Pendapatan ' . Field::formatMoney($c['revenue']) . ' · diterima ' . Field::formatMoney($c['final_net']),
            'badge'    => self::activeBadge((bool) $m->is_active),
            'meta'     => (int) $m->rev_invoices . ' invoice lunas · PPh 21 ' . Field::formatMoney($c['pph21']),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('name', 'Reseller'),
            Field::make('rev_invoices', 'Invoice Lunas')->type('number'),
            $this->revenueField('revenue', 'Pendapatan', fn ($m) => $this->calc($m)['revenue']),
            $this->revenueField('final_net', 'Diterima Reseller', fn ($m) => $this->calc($m)['final_net']),
        ];
    }

    public function detailFields(): array
    {
        $v = fn (string $k) => fn ($m) => $this->calc($m)[$k];
        return [
            Field::make('name', 'Reseller'),
            Field::make('period', 'Periode')->value(fn () => $this->periodLabel()),
            Field::make('rev_invoices', 'Invoice Lunas')->type('number'),
            $this->revenueField('revenue', 'Pendapatan', $v('revenue')),
            $this->revenueField('ppn', 'PPN', $v('ppn')),
            $this->revenueField('after_ppn', 'Setelah PPN', $v('after_ppn')),
            $this->revenueField('gov_total', 'Beban Pemerintah', $v('gov_total')),
            $this->revenueField('after_gov', 'Setelah Beban Pemerintah', $v('after_gov')),
            $this->revenueField('beban_total', 'Beban Reseller', $v('beban_total')),
            $this->revenueField('net', 'Komisi Bersih', $v('net')),
            $this->revenueField('pph21', 'PPh 21', $v('pph21')),
            $this->revenueField('final_net', 'Diterima Reseller', $v('final_net')),
        ];
    }

    public function detail(Model $m): array
    {
        [$start, $end] = $this->period();
        if (!$this->seesMitraRevenue()) {
            // Rincian beban & pencairan diturunkan dari pendapatan mitra — hanya Developer.
            return ['fields' => $this->resolveFields($this->detailFields(), $m), 'sections' => [
                ['title' => 'Rincian Bagi Hasil', 'fields' => [self::line('Pemasukan mitra hanya dapat dilihat oleh Developer', null, self::HIDDEN_REVENUE)]],
            ]];
        }
        $c = $this->calc($m);
        $wd = ResellerWithdrawal::where('reseller_id', $m->id)->where('status', 'completed')
            ->whereBetween('approved_at', [$start, $end])->orderBy('approved_at')->get(['id', 'amount', 'approved_at', 'notes']);

        return ['fields' => $this->resolveFields($this->detailFields(), $m), 'sections' => [
            ['title' => 'Beban Pemerintah', 'fields' => collect($c['gov_lines'])->map(fn ($l) => self::line(
                $l['name'] . ' (' . Field::formatNumber($l['percent']) . '%)', (float) $l['amount'], Field::formatMoney($l['amount'])))->values()->all()],
            ['title' => 'Beban Reseller', 'fields' => collect($c['beban_lines'])->map(fn ($l) => self::line(
                $l['name'] ?? '-', (float) ($l['amount'] ?? 0), Field::formatMoney($l['amount'] ?? 0)))->values()->all()],
            ['title' => 'Pencairan Selesai', 'fields' => array_merge($wd->map(fn ($w) => self::line(
                Field::formatDate($w->approved_at) . ($w->notes ? ' · ' . $w->notes : ''), (float) $w->amount, Field::formatMoney($w->amount)))->values()->all(),
                [self::money('Total dicairkan', $wd->sum('amount'))])],
        ]];
    }
}
