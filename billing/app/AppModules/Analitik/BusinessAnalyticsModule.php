<?php

namespace App\AppModules\Analitik;

use App\AppModules\Field;
use App\AppModules\Keuangan\Support\ReportModule;
use App\Models\User;
use App\Services\Analytics\AnalyticsQuery;
use App\Services\Analytics\ChurnService;
use App\Services\Analytics\RevenueForecastService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Laporan → Analitik Bisnis (BusinessAnalyticsController web): ringkasan proyeksi pendapatan + jumlah
 * pelanggan per level risiko churn, lalu satu baris per pelanggan berisiko (skor tertinggi dulu).
 * Angka dari service yang sama dengan web (ChurnService / RevenueForecastService, cache bersama).
 * Grafik tren & aging lengkap hanya di web. Sensor Nominal ditangani engine (tipe money / teks "Rp").
 */
class BusinessAnalyticsModule extends ReportModule
{
    /** Baris pelanggan maksimum yang dikirim ke aplikasi (urut skor). */
    private const MAX_ROWS = 1000;

    private const TONE = ['tinggi' => 'danger', 'sedang' => 'warning', 'rendah' => 'success'];

    public function key(): string { return 'business-analytics'; }
    public function menuRoutes(): array { return ['analytics.index']; }
    public function title(): string { return 'Analitik Bisnis'; }
    public function icon(): string { return 'fa-chart-line'; }

    public function filters(): array
    {
        return [
            self::filter('level', 'Level Risiko (default sedang & tinggi)')->options(['tinggi' => 'Tinggi', 'sedang' => 'Sedang', 'rendah' => 'Rendah', 'semua' => 'Semua']),
            self::filter('scope', 'Pelanggan (default ISP)')->options(AnalyticsQuery::SCOPES),
        ];
    }

    protected function build(User $user, Request $request): array
    {
        $scope = (string) $this->f('scope', 'isp');
        if (!array_key_exists($scope, AnalyticsQuery::SCOPES) || ($scope !== 'isp' && !$this->seesMitraRevenue())) $scope = 'isp';
        $level = (string) $this->f('level', '');

        $churnSvc = new ChurnService(null, $scope);
        $churn = $churnSvc->compute();
        $rep = (new RevenueForecastService(null, $scope))->report();
        $p = $rep['proyeksi'];
        $rate = number_format($p['tingkat_koleksi'] * 100, 1, ',', '.') . '%';

        $rows = [
            self::sum('mrr', 'MRR Saat Ini', $rep['mrr']['mrr'], 'Pendapatan',
                Field::formatNumber($rep['mrr']['pelanggan_berbayar']) . ' pelanggan berbayar', 'info', $rep['mrr']['pelanggan_aktif']),
            self::sum('proyeksi-tagihan', 'Proyeksi Tagihan ' . $p['periode'], $p['tagihan'], 'Pendapatan',
                Field::formatNumber($p['jumlah_tagihan']) . ' tagihan', 'info', $p['jumlah_tagihan']),
            self::sum('proyeksi-pemasukan', 'Proyeksi Pemasukan ' . $p['periode'], $p['pemasukan'], 'Pendapatan',
                'Tingkat koleksi ' . $rate . ($p['basis_bulan'] ? " ({$p['basis_bulan']} bulan)" : ' (asumsi, belum ada riwayat)'), 'success'),
            self::sum('piutang', 'Piutang', $rep['piutang']['total'], 'Pendapatan',
                Field::formatNumber($rep['piutang']['jumlah_pelanggan']) . ' pelanggan', 'warning', $rep['piutang']['jumlah_invoice']),
            self::sum('berisiko', 'Pendapatan Berisiko / bulan', $rep['risiko']['bulanan'], 'Pendapatan',
                Field::formatNumber($rep['risiko']['jumlah_pelanggan']) . ' pelanggan risiko tinggi', 'danger', $rep['risiko']['jumlah_pelanggan']),
        ];
        foreach (ChurnService::LEVELS as $k => $label) {
            $rows[] = self::count('level-' . $k, 'Risiko ' . $label, $churn['counts'][$k] ?? 0, 'Risiko Churn',
                'dari ' . Field::formatNumber($churn['total']) . ' pelanggan aktif', self::TONE[$k]);
        }

        $list = match ($level) {
            'tinggi', 'sedang', 'rendah' => $churnSvc->rows($level),
            'semua' => $churn['rows'],
            default => array_values(array_filter($churn['rows'], fn ($r) => $r['level'] !== 'rendah')),
        };
        foreach ($churnSvc->hydrate(array_slice($list, 0, self::MAX_ROWS)) as $i => $r) {
            $c = $r['customer'] ?? [];
            $rows[] = [
                'id'       => 'c' . $r['id'],
                'grp'      => 'customer',
                'title'    => $c['name'] ?? ('#' . $r['id']),
                'subtitle' => collect([$c['customer_id'] ?? null, $c['package'] ?? null, $r['factors'][0]['teks'] ?? null])->filter()->implode(' · '),
                'badge'    => (ChurnService::LEVELS[$r['level']] ?? $r['level']) . ' ' . $r['score'],
                'tone'     => self::TONE[$r['level']] ?? 'neutral',
                'amount'   => $r['mrr'],
                'ref_id'   => $r['id'],
                'sort_key' => self::DATA_SORT + $i,
                'v1'       => $r['score'],
                't1'       => implode("\n", array_map(fn ($f) => "+{$f['poin']} {$f['teks']}", $r['factors'])),
                't2'       => implode("\n", $r['advice']),
                't3'       => collect([$c['zone'] ?? null, ($c['service_status'] ?? '') === 'isolir' ? 'Isolir' : null, $c['whatsapp'] ?? null])->filter()->implode(' · ') ?: null,
            ];
        }
        return [$rows];
    }

    public function row(Model $m): array
    {
        $row = parent::row($m);
        if ($m->grp === 'customer') {
            $row['meta'] = 'Skor ' . (int) $m->v1;
        } elseif ($m->amount === null && $m->cnt !== null) {
            $row['meta'] = Field::formatNumber($m->cnt) . ' pelanggan';
        }
        return $row;
    }

    public function detailFields(): array
    {
        return [
            Field::make('title', 'Keterangan'),
            Field::make('badge', 'Level / Skor'),
            Field::make('subtitle', 'Rincian'),
            Field::make('t1', 'Faktor Risiko')->type('textarea'),
            Field::make('t2', 'Saran Tindakan')->type('textarea'),
            Field::make('t3', 'Info Pelanggan'),
            Field::make('amount', 'Nilai Bulanan / Jumlah')->type('money'),
            Field::make('cnt', 'Jumlah Data')->type('number'),
        ];
    }
}
