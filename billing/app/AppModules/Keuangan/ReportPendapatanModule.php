<?php

namespace App\AppModules\Keuangan;

use App\AppModules\Keuangan\Support\Opsi;
use App\AppModules\Keuangan\Support\ReportModule;
use App\Http\Controllers\ReportController;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Http\Request;

/**
 * Laporan → Laporan Pendapatan (ReportController::index): total, per metode, per jenis invoice, per zona.
 * Grafik harian/bulanan hanya di web; angka tabel identik (data view controller web).
 */
class ReportPendapatanModule extends ReportModule
{
    public const RANGES = ['month' => 'Per Bulan', '3months' => '3 Bulan Terakhir', '6months' => '6 Bulan Terakhir', '1year' => '1 Tahun Terakhir',
        'q1' => 'Q1 (Jan–Mar)', 'q2' => 'Q2 (Apr–Jun)', 'q3' => 'Q3 (Jul–Sep)', 'q4' => 'Q4 (Okt–Des)'];
    public const TYPES = ['bulanan' => 'Invoice Bulanan', 'psb' => 'Pemasangan Baru', 'reaktivasi' => 'Aktivasi Ulang', 'lainnya' => 'Lainnya'];

    public function key(): string { return 'report-pendapatan'; }
    public function menuRoutes(): array { return ['reports.index']; }
    public function title(): string { return 'Laporan Pendapatan'; }
    public function icon(): string { return 'fa-coins'; }

    public function filters(): array
    {
        return [
            self::filter('range', 'Rentang')->options(self::RANGES),
            self::filter('month', 'Bulan / Tahun (default bulan ini)')->options(fn () => Opsi::months(36, 0)),
            self::filter('zone_id', 'Zona')->options(fn () => Zone::safeMode()->orderBy('name')->pluck('name', 'id')->all()),
        ];
    }

    protected function build(User $user, Request $request): array
    {
        $range = array_key_exists((string) $this->f('range'), self::RANGES) ? $this->f('range') : '';
        $ym = Opsi::ym($this->f('month'));
        $d = $this->webData(ReportController::class, 'index', [
            'range'   => $range === 'month' ? '' : $range,
            'year'    => $ym[0] ?? null,
            'month'   => $ym[1] ?? null,
            'zone_id' => $this->f('zone_id'),
        ]);
        $p = (string) ($d['periodLabel'] ?? '');
        $ms = $d['monthStats'] ?? [];

        $rows = [self::sum('total', 'Total Pendapatan', $ms['revenue'] ?? 0, 'Ringkasan', $p, 'success')];
        foreach ($d['byMethod'] ?? [] as $r) {
            $rows[] = self::sum('metode-' . ($r->method ?: 'lain'), Opsi::methodLabel($r->method ?: 'cash'), $r->total, 'Per Metode', $r->count . ' transaksi', 'info', (int) $r->count);
        }
        foreach (self::TYPES as $k => $label) {
            $rows[] = self::sum('jenis-' . $k, $label, $d['revenueByType'][$k] ?? 0, 'Per Jenis Invoice', null, 'info');
        }
        foreach ($d['byZone'] ?? [] as $i => $r) {
            $rows[] = self::sum('zona-' . $i, $r->zone_name, $r->total, 'Per Zona', null, 'neutral');
        }
        return [$rows];
    }
}
