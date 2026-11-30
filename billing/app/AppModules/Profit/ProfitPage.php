<?php

namespace App\AppModules\Profit;

use App\AppModules\AppPage;
use App\AppModules\Field;
use App\Models\User;
use App\Support\Features\Profit\Profit;
use App\Support\Features\Profit\ProfitException;
use Illuminate\Http\Request;

/**
 * Laba per POP/Area (menu web profit.index, grup FINANCE/Keuangan) — halaman native baca-saja di aplikasi staf:
 * ringkasan, tren 6 bulan, peringkat & tabel per POP/area; f[entity] = rincian satu POP/area.
 * Item biaya & pengaturan tetap lewat web. Tersembunyi bila fitur nonaktif (profit_enabled) / tabel belum ada.
 */
class ProfitPage extends AppPage
{
    public function key(): string { return 'laba-pop'; }
    public function menuRoutes(): array { return ['profit.index']; }
    public function permission(): string { return 'profit.index'; }
    public function title(): string { return 'Laba per POP/Area'; }
    public function icon(): string { return 'fa-chart-column'; }

    public function canView(User $user): bool
    {
        return Profit::enabled() && parent::canView($user);
    }

    public function canWrite(User $user): bool
    {
        return false;
    }

    public function filters(): array
    {
        return [
            Field::make('dimension', 'Per')->type('select')->options(Profit::DIMENSIONS)->default('pop'),
            Field::make('period', 'Periode')->type('select')->options(Profit::periodOptions())->default(Profit::periodOrDefault(null)),
        ];
    }

    private static function stat(string $label, mixed $value, string $display, string $icon, string $tone): array
    {
        return ['label' => $label, 'value' => $value, 'display' => $display, 'icon' => $icon, 'tone' => $tone];
    }

    private function margin(?float $m): string
    {
        return $m === null ? '-' : number_format($m, 1, ',', '.') . '%';
    }

    public function blocks(User $user, Request $request): array
    {
        $dim = Profit::normalizeDimension((string) $this->filterValue('dimension', 'pop'));
        $period = Profit::periodOrDefault((string) $this->filterValue('period', ''));
        $entity = $this->filterValue('entity');
        $label = Profit::DIMENSIONS[$dim];

        if ($entity !== null && is_numeric($entity)) {
            try {
                return $this->drillBlocks($dim, (int) $entity, $period);
            } catch (ProfitException $e) {
                return [['type' => 'text', 'text' => $e->getMessage(), 'tone' => 'warning']];
            }
        }

        $rep = Profit::report($dim, $period);
        $t = $rep['totals'];
        $blocks = [];
        $blocks[] = ['type' => 'stats', 'title' => 'Semua ' . $label . ' · ' . Profit::periodLabel($period), 'items' => [
            self::stat('Pelanggan Aktif', $t['customers'], self::num($t['customers']), 'fa-users', 'neutral'),
            self::stat('ARPU', $t['arpu'], $this->rupiah($t['arpu']), 'fa-user-tag', 'neutral'),
            self::stat('Pendapatan', $t['revenue'], $this->rupiah($t['revenue']), 'fa-arrow-down', 'primary'),
            self::stat('Biaya', $t['cost_total'], $this->rupiah($t['cost_total']), 'fa-arrow-up', 'warning'),
            self::stat('Laba', $t['profit'], $this->rupiah($t['profit']), 'fa-sack-dollar', $t['profit'] < 0 ? 'danger' : 'success'),
            self::stat('Margin', $t['margin'] ?? 0, $this->margin($t['margin']), 'fa-percent', $t['profit'] < 0 ? 'danger' : 'success'),
        ]];

        $trend = Profit::trend($dim, $period);
        $blocks[] = $this->trendChart($trend);

        $rank = Profit::ranking($rep);
        foreach (['best' => 'Laba Tertinggi', 'worst' => 'Laba Terendah'] as $k => $title) {
            $items = [];
            foreach ($rank[$k] as $i => $r) {
                $items[] = [
                    'title'    => ($i + 1) . '. ' . $r['name'],
                    'subtitle' => 'Pendapatan ' . $this->rupiah($r['revenue']) . ' · biaya ' . $this->rupiah($r['cost_total']),
                    'meta'     => $this->rupiah($r['profit']) . ' · ' . $this->margin($r['margin']),
                    'icon'     => $k === 'best' ? 'fa-arrow-trend-up' : 'fa-arrow-trend-down',
                    'link'     => ['page' => $this->key(), 'f' => ['dimension' => $dim, 'period' => $period, 'entity' => (string) $r['id']]],
                ];
            }
            $blocks[] = ['type' => 'list', 'title' => $title, 'empty' => 'Belum ada data.', 'items' => $items];
        }

        $rows = [];
        foreach ($rep['rows'] as $r) {
            $rows[] = [
                'nama'       => $r['name'],
                'pelanggan'  => self::num($r['customers']),
                'pendapatan' => $this->rupiah($r['revenue']),
                'biaya'      => $this->rupiah($r['cost_total']),
                'laba'       => $this->rupiah($r['profit']),
                'margin'     => $this->margin($r['margin']),
            ];
        }
        $blocks[] = ['type' => 'table', 'title' => 'Laba-Rugi per ' . $label, 'empty' => 'Belum ada data ' . $label . '.',
            'columns' => [
                ['key' => 'nama', 'label' => $label], ['key' => 'pelanggan', 'label' => 'Plg', 'align' => 'end'],
                ['key' => 'pendapatan', 'label' => 'Pendapatan', 'align' => 'end'], ['key' => 'biaya', 'label' => 'Biaya', 'align' => 'end'],
                ['key' => 'laba', 'label' => 'Laba', 'align' => 'end'], ['key' => 'margin', 'label' => 'Margin', 'align' => 'end'],
            ], 'rows' => $rows];

        return $blocks;
    }

    private function trendChart(array $trend): array
    {
        return ['type' => 'chart', 'title' => 'Tren 6 Bulan', 'chart' => 'bar', 'money' => true,
            'labels' => array_column($trend, 'label'),
            'series' => [
                ['name' => 'Pendapatan', 'data' => array_map(fn ($x) => (float) $x['revenue'], $trend), 'tone' => 'primary'],
                ['name' => 'Biaya', 'data' => array_map(fn ($x) => (float) $x['cost_total'], $trend), 'tone' => 'warning'],
                ['name' => 'Laba', 'data' => array_map(fn ($x) => (float) $x['profit'], $trend), 'tone' => 'success'],
            ]];
    }

    private function drillBlocks(string $dim, int $entity, string $period): array
    {
        $d = Profit::drill($dim, $entity, $period);
        $r = $d['row'];
        $blocks = [];
        $blocks[] = ['type' => 'stats', 'title' => Profit::DIMENSIONS[$dim] . ' ' . $d['name'] . ' · ' . Profit::periodLabel($period), 'items' => [
            self::stat('Pelanggan Aktif', $r['customers'], self::num($r['customers']), 'fa-users', 'neutral'),
            self::stat('ARPU', $r['arpu'], $this->rupiah($r['arpu']), 'fa-user-tag', 'neutral'),
            self::stat('Pendapatan', $r['revenue'], $this->rupiah($r['revenue']), 'fa-arrow-down', 'primary'),
            self::stat('Biaya', $r['cost_total'], $this->rupiah($r['cost_total']), 'fa-arrow-up', 'warning'),
            self::stat('Laba', $r['profit'], $this->rupiah($r['profit']), 'fa-sack-dollar', $r['profit'] < 0 ? 'danger' : 'success'),
            self::stat('Margin', $r['margin'] ?? 0, $this->margin($r['margin']), 'fa-percent', $r['profit'] < 0 ? 'danger' : 'success'),
        ]];

        $kv = [];
        foreach (Profit::COST_COLUMNS as $k => $label) {
            $kv[] = ['label' => $label, 'display' => $this->rupiah($r['costs'][$k] ?? 0)];
        }
        foreach ($d['items'] as $x) {
            $kv[] = ['label' => '· ' . $x['item']->name . ' (' . $x['item']->categoryLabel() . ')', 'display' => $this->rupiah($x['amount']), 'tone' => 'neutral'];
        }
        $blocks[] = ['type' => 'kv', 'title' => 'Rincian Biaya', 'items' => $kv];
        $blocks[] = $this->trendChart($d['trend']);

        $items = [];
        foreach (array_slice($d['customers'], 0, 20) as $c) {
            $items[] = ['title' => $c['name'], 'meta' => $this->rupiah($c['amount']), 'icon' => 'fa-user'];
        }
        $blocks[] = ['type' => 'list', 'title' => 'Pembayaran Pelanggan Terbesar', 'empty' => 'Belum ada pembayaran di periode ini.', 'items' => $items];

        return $blocks;
    }
}
