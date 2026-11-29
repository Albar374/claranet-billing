<?php

namespace App\AppModules\Investor;

use App\AppModules\AppModule;
use App\AppModules\Field;
use App\Models\User;
use App\Support\Features\Investor\InvestorContract;
use App\Support\Features\Investor\InvestorService;
use App\Support\Features\Investor\InvestorStatement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Bagi Hasil Investor (menu web investor.index, grup FINANCE/Keuangan) — laporan bulanan baca-saja di aplikasi staf.
 * Setujui / bayar / kirim WA tetap lewat halaman web admin. Modul tersembunyi bila tabel belum ada.
 */
class InvestorStatementModule extends AppModule
{
    public function key(): string { return 'bagi-hasil-investor'; }
    public function menuRoutes(): array { return ['investor.index']; }
    public function permission(): string { return 'investor.index'; }
    public function title(): string { return 'Bagi Hasil Investor'; }
    public function icon(): string { return 'fa-handshake-angle'; }

    public function canView(User $user): bool
    {
        return InvestorService::ready() && parent::canView($user);
    }

    public function canWrite(User $user): bool
    {
        return false;
    }

    public function query(User $user, Request $request): Builder
    {
        return InvestorStatement::query()->with(['investor:id,name', 'contract:id,name']);
    }

    public function defaultSort(): array { return ['period', 'desc']; }
    public function sortable(): array { return ['period' => 'Periode', 'net_amount' => 'Bersih', 'created_at' => 'Dibuat']; }
    public function searchable(): array { return ['number', 'investor.name', 'contract.name']; }

    public function filters(): array
    {
        return [
            Field::make('status', 'Status')->type('select')->options(InvestorStatement::STATUSES),
            Field::make('basis', 'Dasar')->type('select')->options(InvestorContract::BASIS),
        ];
    }

    public function listSummary(Builder $q, User $user): array
    {
        $r = (clone $q)->setEagerLoads([])->reorder()
            ->selectRaw("COUNT(*) as n, COALESCE(SUM(net_amount), 0) as net, COALESCE(SUM(CASE WHEN status = 'approved' THEN net_amount ELSE 0 END), 0) as unpaid")
            ->first();
        return [
            ['label' => 'Laporan', 'value' => (int) ($r->n ?? 0), 'type' => 'number'],
            ['label' => 'Total Bersih', 'value' => (float) ($r->net ?? 0), 'type' => 'money', 'tone' => 'success'],
            ['label' => 'Belum Dibayar', 'value' => (float) ($r->unpaid ?? 0), 'type' => 'money', 'tone' => 'warning'],
        ];
    }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => ($m->investor?->name ?? 'Investor') . ' · ' . $m->periodLabel(),
            'subtitle' => trim(($m->contract?->name ?? '-') . ' · ' . $m->number),
            'badge'    => ['label' => InvestorStatement::STATUSES[$m->status] ?? (string) $m->status, 'tone' => InvestorStatement::STATUS_TONE[$m->status] ?? 'neutral'],
            'meta'     => 'Bersih ' . Field::formatMoney($m->net_amount) . ' · ' . (int) $m->customers_count . ' pelanggan',
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('investor', 'Investor')->value(fn ($m) => $m->investor?->name),
            Field::make('period', 'Periode')->value(fn ($m) => $m->periodLabel()),
            Field::make('net_amount', 'Bersih')->type('money'),
            Field::make('status', 'Status')->type('select')->options(InvestorStatement::STATUSES)->badge(InvestorStatement::STATUS_TONE),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('number', 'Nomor'),
            Field::make('investor', 'Investor')->value(fn ($m) => $m->investor?->name),
            Field::make('contract', 'Kontrak')->value(fn ($m) => $m->contract?->name),
            Field::make('period', 'Periode')->value(fn ($m) => $m->periodLabel()),
            Field::make('basis', 'Dasar')->type('select')->options(InvestorContract::BASIS),
            Field::make('status', 'Status')->type('select')->options(InvestorStatement::STATUSES)->badge(InvestorStatement::STATUS_TONE),
            Field::make('customers_count', 'Pelanggan')->type('number'),
            Field::make('gross_amount', 'Nominal')->type('money'),
            Field::make('tax_amount', 'PPN Dikeluarkan')->type('money'),
            Field::make('base_amount', 'Dasar Bagi Hasil')->type('money'),
            Field::make('share_percent', 'Persentase (%)')->type('number'),
            Field::make('share_amount', 'Bagi Hasil')->type('money'),
            Field::make('cost_amount', 'Potongan Biaya')->type('money'),
            Field::make('net_amount', 'Diterima Investor')->type('money'),
            Field::make('approved_at', 'Disetujui')->type('datetime'),
            Field::make('paid_at', 'Dibayar')->type('date'),
            Field::make('payout_method', 'Metode Bayar')->type('select')->options(InvestorStatement::PAYOUT_METHODS),
        ];
    }

    public function detail(Model $model): array
    {
        $out = parent::detail($model);
        $lines = $model->lines()->orderBy('customer_name')->orderBy('ref_date')->limit(100)->get();
        if ($lines->isNotEmpty()) {
            $out['sections'] = [[
                'title'  => 'Rincian (' . $lines->count() . ($model->items_count > $lines->count() ? ' dari ' . $model->items_count : '') . ')',
                'fields' => $lines->map(fn ($l) => [
                    'label'   => (string) ($l->customer_name ?? ('#' . $l->customer_id)) . ($l->area_name ? ' · ' . $l->area_name : ''),
                    'value'   => (float) $l->share_amount,
                    'display' => Field::formatMoney($l->base_amount) . ' → ' . Field::formatMoney($l->share_amount),
                ])->values()->all(),
            ]];
        }
        return $out;
    }
}
