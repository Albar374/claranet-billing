<?php

namespace App\AppModules\Kemitraan;

use App\AppModules\Field;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use App\Models\User;

/**
 * Kemitraan → Laporan → Pendapatan (KemitraanController::revenueReport). Air terjun per reseller:
 * pendapatan − pajak (PPN + beban pemerintah) − PPh 21 − bagian reseller = hasil bersih ke Pandawa.
 * Hanya lihat. Urutan: pendapatan terbesar (web mengurutkan hasil ke Pandawa yang dihitung di PHP).
 */
class RevenueReportModule extends RevenueReportBase
{
    public function key(): string { return 'kemitraan-revenue-report'; }
    public function menuRoutes(): array { return ['kemitraan.revenue-report']; }
    public function title(): string { return 'Laporan Pendapatan'; }
    public function icon(): string { return 'fa-coins'; }

    public function query(User $user, Request $request): Builder
    {
        $q = parent::query($user, $request);
        // Non-Developer: urut nama (urutan pendapatan terbesar membocorkan peringkat pemasukan mitra).
        return $this->seesMitraRevenue() ? $q->orderByDesc('rev_amount')->orderBy('resellers.name') : $q->orderBy('resellers.name');
    }

    public function defaultSort(): array { return []; }
    public function sortable(): array { return ['name' => 'Nama reseller']; }

    public function row(Model $m): array
    {
        if (!$this->seesMitraRevenue()) {
            return [
                'id'       => $m->id,
                'title'    => $m->name,
                'subtitle' => 'Pendapatan ' . self::HIDDEN_REVENUE,
                'badge'    => self::activeBadge((bool) $m->is_active),
                'meta'     => (int) $m->rev_invoices . ' invoice',
            ];
        }
        $c = $this->calc($m);
        return [
            'id'       => $m->id,
            'title'    => $m->name,
            'subtitle' => 'Pendapatan ' . Field::formatMoney($c['revenue']) . ' · ke Pandawa ' . Field::formatMoney($c['pandawa_net']),
            'badge'    => self::activeBadge((bool) $m->is_active),
            'meta'     => (int) $m->rev_invoices . ' invoice · bagian reseller ' . Field::formatMoney($c['final_net']),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('name', 'Reseller'),
            $this->revenueField('revenue', 'Pendapatan', fn ($m) => $this->calc($m)['revenue']),
            $this->revenueField('pandawa_net', 'Hasil ke Pandawa', fn ($m) => $this->calc($m)['pandawa_net']),
        ];
    }

    public function detailFields(): array
    {
        $v = fn (string $k) => fn ($m) => $this->calc($m)[$k];
        return [
            Field::make('name', 'Reseller'),
            Field::make('period', 'Periode')->value(fn () => $this->periodLabel()),
            Field::make('rev_invoices', 'Invoice Lunas')->type('number'),
            $this->revenueField('revenue', 'Total Pendapatan', $v('revenue')),
            $this->revenueField('tax_total', 'Potongan Pajak (PPN + Pemerintah)', $v('tax_total')),
            $this->revenueField('pph21', 'PPh 21', $v('pph21')),
            $this->revenueField('final_net', 'Bagian Reseller', $v('final_net')),
            $this->revenueField('pandawa_net', 'Hasil Bersih ke Pandawa', $v('pandawa_net')),
        ];
    }
}
