<?php

namespace App\AppModules\Boost;

use App\AppModules\Field;
use App\Models\CustomerBoost;
use App\Models\User;
use App\Support\Features\BoostView;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Speed Boost → tab "Boost Pelanggan": boost aktif & riwayat (customer_boosts), dibatasi zona aman staf.
 * Terbaru di atas; chip Status untuk menyaring yang aktif / selesai / dihentikan / gagal.
 */
class BoostCustomerModule extends BoostBase
{
    public function key(): string { return 'speed-boost'; }
    public function title(): string { return 'Speed Boost'; }
    public function tabLabel(): ?string { return 'Boost Pelanggan'; }

    public function query(User $user, Request $request): Builder
    {
        $sz = safe_zone_ids();
        return CustomerBoost::with(['customer', 'boost'])
            ->whereHas('customer', fn ($c) => $c->when($sz !== null, fn ($q) => $q->whereIn('zone_id', $sz)));
    }

    public function defaultSort(): array { return ['created_at', 'desc']; }
    public function sortable(): array { return ['ends_at' => 'Berakhir', 'created_at' => 'Dibeli', 'price' => 'Harga']; }
    public function searchable(): array { return ['customer.name', 'customer.customer_id', 'boost.name']; }

    public function filters(): array
    {
        return [
            Field::make('status', 'Status')->type('select')
                ->options(BoostView::STATUS_LABEL),
            Field::make('source', 'Sumber')->type('select')
                ->options(['portal' => 'Portal', 'app' => 'Aplikasi', 'admin' => 'Admin']),
        ];
    }

    public function listSummary(Builder $q, User $user): array
    {
        $rows = (clone $q)->setEagerLoads([])->reorder()
            ->selectRaw("COUNT(*) as n, SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as aktif, COALESCE(SUM(price), 0) as total")->first();
        return [
            ['label' => 'Aktif', 'value' => (int) ($rows->aktif ?? 0), 'type' => 'number', 'tone' => 'warning'],
            ['label' => 'Jumlah', 'value' => (int) ($rows->n ?? 0), 'type' => 'number'],
            ['label' => 'Nilai', 'value' => (float) ($rows->total ?? 0), 'type' => 'money', 'tone' => 'success'],
        ];
    }

    private static function companyLabel(Model $m): string
    {
        return ($m->getConnectionName() ?: DB::getDefaultConnection()) === 'mysql_b' ? ' · Co. B' : '';
    }

    public function row(Model $m): array
    {
        $end = BoostView::date($m->ends_at);
        return [
            'id'       => $m->id,
            'title'    => $m->customer?->name ?? ('Pelanggan #' . $m->customer_id),
            'subtitle' => trim(($m->boost?->name ?? 'Speed Boost') . ' · ' . BoostView::speedLabel($m->boost)
                . ($m->customer?->customer_id ? ' · ' . $m->customer->customer_id : '')) . self::companyLabel($m),
            'badge'    => ['label' => BoostView::STATUS_LABEL[$m->status] ?? (string) $m->status, 'tone' => BoostView::STATUS_TONE[$m->status] ?? 'neutral'],
            'meta'     => Field::formatMoney($m->price)
                . ($m->status === 'active' ? ' · sisa ' . BoostView::remainingLabel($m) : ($end ? ' · s/d ' . Field::formatDate($end) : '')),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('customer', 'Pelanggan')->value(fn ($m) => $m->customer?->name),
            Field::make('boost', 'Boost')->value(fn ($m) => $m->boost?->name),
            Field::make('ends_at', 'Berakhir')->type('datetime'),
            Field::make('price', 'Harga')->type('money'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('customer', 'Pelanggan')->value(fn ($m) => $m->customer?->name),
            Field::make('customer_code', 'ID Pelanggan')->value(fn ($m) => $m->customer?->customer_id),
            Field::make('boost', 'Paket Boost')->value(fn ($m) => $m->boost?->name),
            Field::make('speed', 'Kecepatan')->value(fn ($m) => BoostView::speedLabel($m->boost)),
            Field::make('status', 'Status')->type('select')->options(BoostView::STATUS_LABEL)->badge(BoostView::STATUS_TONE),
            Field::make('starts_at', 'Mulai')->type('datetime'),
            Field::make('ends_at', 'Berakhir')->type('datetime'),
            Field::make('remaining', 'Sisa Waktu')->value(fn ($m) => $m->status === 'active' ? BoostView::remainingLabel($m) : '-'),
            Field::make('price', 'Harga')->type('money'),
            Field::make('source', 'Sumber')->type('select')->options(['portal' => 'Portal', 'app' => 'Aplikasi', 'admin' => 'Admin']),
            Field::make('reverted_at', 'Dikembalikan')->type('datetime'),
            Field::make('error', 'Catatan Error')->type('textarea'),
        ];
    }
}
