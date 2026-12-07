<?php

namespace App\AppModules\BranchReport;

use App\AppModules\AppPage;
use App\AppModules\Field;
use App\Models\User;
use App\Support\Features\Branch\BranchReport;
use Illuminate\Http\Request;

/**
 * Ringkasan Cabang (menu web branch-reports.index, grup LAPORAN) — halaman native baca-saja di aplikasi staf.
 * Sumber sama dengan /laporan-cabang (BranchReport, perusahaan aktif). Cakupan cabang = BranchAccess::effectiveIds
 * untuk user token (tanpa switcher sesi). f[branch] = rincian per area + tunggakan terbesar (nama pelanggan hanya
 * untuk user ber-akses menu Pelanggan). Tersembunyi bila fitur Multi Cabang nonaktif.
 */
class BranchSummaryPage extends AppPage
{
    public function key(): string { return 'ringkasan-cabang'; }
    public function menuRoutes(): array { return [BranchReport::PERMISSION]; }
    public function permission(): string { return BranchReport::PERMISSION; }
    public function title(): string { return 'Ringkasan Cabang'; }
    public function icon(): string { return 'fa-sitemap'; }

    public function canView(User $user): bool
    {
        return BranchReport::enabled() && parent::canView($user);
    }

    public function canWrite(User $user): bool
    {
        return false;
    }

    public function filters(): array
    {
        return [
            Field::make('period', 'Bulan')->type('select')->options(fn () => BranchReport::periodOptions())->default(now()->format('Y-m')),
            Field::make('branch', 'Cabang')->type('select')->options(function () {
                $ids = BranchReport::scopeIds($this->user);
                $out = [];
                foreach (BranchReport::branches($ids) as $id => $b) $out[(string) $id] = $b['name'];
                if ($ids === null) $out[(string) BranchReport::NO_BRANCH] = BranchReport::NO_BRANCH_LABEL;
                return $out;
            }),
        ];
    }

    private function pct(?float $v): string
    {
        return BranchReport::pct($v);
    }

    private static function stat(string $label, mixed $value, string $display, string $icon, string $tone): array
    {
        return ['label' => $label, 'value' => $value, 'display' => $display, 'icon' => $icon, 'tone' => $tone];
    }

    public function blocks(User $user, Request $request): array
    {
        $ids = BranchReport::scopeIds($user);
        $b = $this->filterValue('branch');
        $f = BranchReport::filters(['mode' => 'month', 'period' => $this->filterValue('period'), 'branch' => $b]);
        if ($f['branch'] !== null && !BranchReport::canSeeBranch($ids, $f['branch'])) {
            return [['type' => 'text', 'tone' => 'warning', 'text' => 'Cabang ini tidak dapat Anda lihat.']];
        }

        $data = BranchReport::build($f, $ids, $f['branch'] !== null ? 'zone' : 'branch');
        $t = $data['totals'];
        $title = ($f['branch'] !== null ? BranchReport::branchName($f['branch'], $ids) : 'Semua cabang') . ' · ' . BranchReport::label($f);

        $blocks = [];
        $blocks[] = ['type' => 'stats', 'title' => $title, 'items' => [
            self::stat('Pelanggan aktif', $t['active'], self::num($t['active']), 'fa-users', 'primary'),
            self::stat('Baru / berhenti', $t['new'] - $t['stopped'], '+' . self::num($t['new']) . ' / −' . self::num($t['stopped']), 'fa-user-plus', 'info'),
            self::stat('MRC', $t['mrc'], $this->rupiah($t['mrc']), 'fa-sack-dollar', 'neutral'),
            self::stat('Tagihan terbit', $t['issued_amount'], $this->rupiah($t['issued_amount']), 'fa-file-invoice', 'neutral'),
            self::stat('Terbayar', $t['paid_amount'], $this->rupiah($t['paid_amount']), 'fa-circle-check', 'success'),
            self::stat('Collection rate', $t['collection_rate'] ?? 0, $this->pct($t['collection_rate']), 'fa-percent', 'success'),
            self::stat('Tunggakan', $t['arrears'], $this->rupiah($t['arrears']), 'fa-triangle-exclamation', 'danger'),
            self::stat('Tiket gangguan', $t['tickets'], self::num($t['tickets']) . ' · ' . BranchReport::hours($t['avg_resolve_hours']), 'fa-screwdriver-wrench', 'warning'),
        ]];

        // Tren: terbayar per cabang (sensor nominal → collection rate).
        $trend = BranchReport::trend($f, $ids);
        $hide = BranchReport::hidesMoney($user);
        $metric = $hide ? 'collection' : 'paid';
        $blocks[] = ['type' => 'chart', 'title' => 'Tren ' . BranchReport::TREND_MONTHS . ' Bulan · ' . BranchReport::TREND_METRICS[$metric],
            'chart' => 'line', 'money' => !$hide, 'labels' => $trend['labels'],
            'series' => array_map(fn ($s) => ['name' => $s['name'], 'data' => array_map(fn ($v) => (float) ($v ?? 0), $s[$metric])], $trend['series'])];

        $rows = [];
        foreach ($data['rows'] as $r) {
            $rows[] = [
                'nama'       => $r['name'],
                'aktif'      => self::num($r['active']),
                'baru'       => self::num($r['new']),
                'mrc'        => $this->rupiah($r['mrc']),
                'collection' => $this->pct($r['collection_rate']),
                'tunggakan'  => $this->rupiah($r['arrears']),
                'gangguan'   => self::num($r['tickets']),
            ];
        }
        $label = $f['branch'] !== null ? 'Area' : 'Cabang';
        $blocks[] = ['type' => 'table', 'title' => 'Per ' . $label, 'empty' => 'Belum ada data.', 'columns' => [
            ['key' => 'nama', 'label' => $label], ['key' => 'aktif', 'label' => 'Aktif', 'align' => 'end'],
            ['key' => 'baru', 'label' => 'Baru', 'align' => 'end'], ['key' => 'mrc', 'label' => 'MRC', 'align' => 'end'],
            ['key' => 'collection', 'label' => 'Koleksi', 'align' => 'end'], ['key' => 'tunggakan', 'label' => 'Tunggakan', 'align' => 'end'],
            ['key' => 'gangguan', 'label' => 'Gangguan', 'align' => 'end'],
        ], 'rows' => $rows];

        if ($f['branch'] === null) {
            $items = [];
            foreach ($data['rows'] as $r) {
                $items[] = [
                    'title'    => $r['name'],
                    'subtitle' => self::num($r['active']) . ' aktif · koleksi ' . $this->pct($r['collection_rate']),
                    'meta'     => 'Tunggakan ' . $this->rupiah($r['arrears']),
                    'icon'     => 'fa-sitemap',
                    'link'     => ['page' => $this->key(), 'f' => ['period' => $f['period'], 'branch' => (string) $r['key']]],
                ];
            }
            $blocks[] = ['type' => 'list', 'title' => 'Rincian per Cabang', 'empty' => 'Belum ada cabang yang dapat Anda lihat.', 'items' => $items];
        } elseif (BranchReport::canSeeCustomers($user)) {
            $items = [];
            foreach (BranchReport::topUnpaid($f, $ids) as $c) {
                $items[] = [
                    'title'    => $c['name'],
                    'subtitle' => trim($c['code'] . ' · ' . $c['zone'], ' ·'),
                    'meta'     => $this->rupiah($c['amount']) . ' · ' . self::num($c['invoices']) . ' tagihan',
                    'icon'     => 'fa-user',
                    'badge'    => $c['status'] !== 'active' ? ['label' => $c['status'], 'tone' => 'neutral'] : null,
                    'link'     => ['module' => 'customers', 'id' => (string) $c['id']],
                ];
            }
            $blocks[] = ['type' => 'list', 'title' => 'Tunggakan Terbesar', 'empty' => 'Tidak ada tunggakan jatuh tempo.', 'items' => array_map(fn ($i) => array_filter($i, fn ($v) => $v !== null), $items)];
        }

        return $blocks;
    }
}
