<?php

namespace App\AppModules\Keuangan;

use App\AppModules\Field;
use App\AppModules\Keuangan\Support\ReportModule;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Laporan → Laporan Sales (ReportController::sales): rekap per sales (user sales_id + nama manual sales_name
 * digabung per nama) — pelanggan ISP bergabung di tahun terpilih, total / aktif / off. Query disalin dari web
 * (web memaginasi rekap di PHP, jadi data view hanya 1 halaman).
 */
class ReportSalesModule extends ReportModule
{
    public function key(): string { return 'report-sales'; }
    public function menuRoutes(): array { return ['reports.sales']; }
    public function title(): string { return 'Laporan Sales'; }
    public function icon(): string { return 'fa-user-tie'; }

    public function filters(): array
    {
        $years = range(now()->year, now()->year - 6);
        return [self::filter('year', 'Tahun Bergabung (default tahun ini)')->options(array_combine($years, $years))];
    }

    protected function build(User $user, Request $request): array
    {
        $year = (int) ($this->f('year') ?: now()->year);
        $base = fn () => Customer::whereNull('reseller_id')->whereYear('join_date', $year)
            ->where(fn ($q) => $q->whereNotNull('sales_id')->orWhere(fn ($w) => $w->whereNotNull('sales_name')->where('sales_name', '!=', '')));

        $byId = (clone $base())->whereNotNull('sales_id')
            ->selectRaw("sales_id, count(*) as total, sum(status = 'active') as aktif")->groupBy('sales_id')->get();
        $names = User::whereIn('id', $byId->pluck('sales_id')->all())->pluck('name', 'id');
        $byManual = (clone $base())->whereNull('sales_id')->whereNotNull('sales_name')->where('sales_name', '!=', '')
            ->selectRaw("sales_name, count(*) as total, sum(status = 'active') as aktif")->groupBy('sales_name')->get();

        $recap = [];
        foreach ($byId as $r) {
            $name = $names[$r->sales_id] ?? ('User #' . $r->sales_id);
            $recap[mb_strtolower($name)] = ['name' => $name, 'total' => (int) $r->total, 'aktif' => (int) $r->aktif];
        }
        foreach ($byManual as $r) {
            $k = mb_strtolower($r->sales_name);
            if (isset($recap[$k])) {
                $recap[$k]['total'] += (int) $r->total;
                $recap[$k]['aktif'] += (int) $r->aktif;
            } else {
                $recap[$k] = ['name' => $r->sales_name, 'total' => (int) $r->total, 'aktif' => (int) $r->aktif];
            }
        }
        $recap = collect($recap)->map(fn ($x) => $x + ['off' => $x['total'] - $x['aktif']])->sortByDesc('total')->values();

        $rows = [
            self::count('sales', 'Jumlah Sales', $recap->count(), 'Ringkasan ' . $year, null, 'info'),
            self::count('total', 'Total Pelanggan', $recap->sum('total'), 'Ringkasan ' . $year, null, 'info'),
            self::count('aktif', 'Pelanggan Aktif', $recap->sum('aktif'), 'Ringkasan ' . $year, null, 'success'),
            self::count('off', 'Pelanggan Off', $recap->sum('off'), 'Ringkasan ' . $year, null, 'neutral'),
        ];
        foreach ($recap as $i => $x) {
            $rows[] = [
                'id' => 'sales-' . md5(mb_strtolower($x['name'])), 'grp' => 'sales', 'title' => $x['name'],
                'subtitle' => "Aktif {$x['aktif']} · Off {$x['off']}", 'badge' => 'Sales', 'tone' => 'neutral',
                'cnt' => $x['total'], 'v1' => $x['aktif'], 'v2' => $x['off'], 'sort_key' => self::DATA_SORT + $i,
            ];
        }
        return [$rows];
    }

    public function row(\Illuminate\Database\Eloquent\Model $m): array
    {
        $row = parent::row($m);
        if ($m->cnt !== null) $row['meta'] = Field::formatNumber($m->cnt) . ' pelanggan';
        return $row;
    }

    public function detailFields(): array
    {
        return [
            Field::make('title', 'Sales / Keterangan'),
            Field::make('cnt', 'Total Pelanggan')->type('number'),
            Field::make('v1', 'Aktif')->type('number'),
            Field::make('v2', 'Off')->type('number'),
        ];
    }
}
