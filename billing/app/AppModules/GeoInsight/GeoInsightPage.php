<?php

namespace App\AppModules\GeoInsight;

use App\AppModules\Field;
use App\AppModules\Peta\PetaPage;
use App\Models\Package;
use App\Models\User;
use App\Support\Features\GeoInsight\GeoInsight;
use Illuminate\Http\Request;

/**
 * Peta Sebaran & Heatmap (menu web geo-insight.index) — halaman native baca-saja di aplikasi staf.
 * Blok map hanya mendukung marker/garis, jadi tiap SEL GRID ditampilkan sebagai satu marker di tengah kotak
 * (warna = tingkat nilai lapisan terpilih), berisi jumlah & total saja — tanpa identitas pelanggan
 * (sel < K_MIN pelanggan menyamarkan nominal kecuali user ber-izin customers.index). + tabel per area.
 */
class GeoInsightPage extends PetaPage
{
    private const MAX_CELLS = 1500;
    private const TONES = ['info', 'primary', 'warning', 'danger'];

    public function key(): string { return 'peta-sebaran'; }
    public function menuRoutes(): array { return [GeoInsight::PERMISSION]; }
    public function permission(): string { return GeoInsight::PERMISSION; }
    public function title(): string { return 'Peta Sebaran'; }
    public function icon(): string { return 'fa-map-location'; }

    public function canWrite(User $user): bool
    {
        return false;
    }

    public function filters(): array
    {
        return [
            Field::make('layer', 'Lapisan')->type('select')->options(GeoInsight::LAYERS)->default('customers'),
            Field::make('zone_id', 'Area / Zona')->type('select')->options(fn () => GeoInsight::zoneNames()),
            Field::make('package_id', 'Paket')->type('select')
                ->options(function () { try { return Package::orderBy('name')->pluck('name', 'id')->all(); } catch (\Throwable) { return []; } }),
            Field::make('period', 'Periode')->type('select')->options(fn () => GeoInsight::periodOptions())->default(now()->format('Y-m')),
            Field::make('cell', 'Ukuran kotak')->type('select')->options(array_map('strval', GeoInsight::CELL_SIZES))->default((string) GeoInsight::DEFAULT_CELL),
        ];
    }

    private function pct(?float $v): string
    {
        return $v === null ? '-' : number_format($v, 1, ',', '.') . '%';
    }

    private function money(?float $v): string
    {
        return $v === null ? 'disamarkan' : $this->rupiah($v);
    }

    public function blocks(User $user, Request $request): array
    {
        $layer = (string) $this->filterValue('layer', 'customers');
        if (!array_key_exists($layer, GeoInsight::LAYERS)) $layer = 'customers';
        $f = GeoInsight::filters([
            'zone_id'    => $this->filterValue('zone_id'),
            'package_id' => $this->filterValue('package_id'),
            'period'     => $this->filterValue('period'),
            'cell'       => $this->filterValue('cell', GeoInsight::DEFAULT_CELL),
        ]);
        $data = GeoInsight::build($f);
        $hide = GeoInsight::hidesMoney($user);
        $cells = GeoInsight::presentCells($data['cells'], $data['deg'], GeoInsight::canSeeCustomers($user), $hide);
        $t = $data['totals'];

        $metric = GeoInsight::LAYER_METRIC[$layer];
        $cells = array_values(array_filter($cells, fn ($c) => $c[$metric] !== null && $c[$metric] > 0));
        usort($cells, fn ($a, $b) => $b[$metric] <=> $a[$metric]);
        $shown = array_slice($cells, 0, self::MAX_CELLS);
        $max = $shown ? (float) $shown[0][$metric] : 0.0;
        $isMoney = in_array($layer, ['revenue', 'arrears'], true);

        $markers = [];
        foreach ($shown as $c) {
            $idx = $max > 0 ? min(count(self::TONES) - 1, (int) floor(sqrt($c[$metric] / $max) * count(self::TONES))) : 0;
            $value = $isMoney ? $this->rupiah($c[$metric]) : self::num($c[$metric]);
            $markers[] = self::marker([$c['lat'], $c['lng']], GeoInsight::LAYERS[$layer] . ': ' . $value,
                'Pelanggan ' . self::num($c['customers']) . ' · tunggakan ' . $this->money($c['arrears'])
                    . ' · gangguan ' . self::num($c['tickets']) . ' · permintaan ' . self::num($c['demand']),
                self::TONES[$idx], 'fa-square');
        }

        $rows = [];
        foreach ($data['areas'] as $a) {
            $rows[] = [
                'area'       => $a['name'],
                'pelanggan'  => self::num($a['customers']),
                'penetrasi'  => $this->pct($a['penetration_pct']),
                'pendapatan' => $this->rupiah($a['revenue']),
                'menunggak'  => $this->pct($a['arrears_pct']),
                'gangguan'   => $a['tickets_per_100'] === null ? '-' : number_format($a['tickets_per_100'], 1, ',', '.'),
            ];
        }

        return array_values(array_filter([
            ['type' => 'stats', 'title' => GeoInsight::periodLabel($f['period']), 'items' => [
                self::stat('Pelanggan aktif', $t['customers'], 'fa-users', 'primary'),
                ['label' => 'Pendapatan', 'value' => $t['revenue'], 'display' => $this->rupiah($t['revenue']), 'icon' => 'fa-arrow-down', 'tone' => 'success'],
                ['label' => 'Tunggakan', 'value' => $t['arrears'], 'display' => $this->rupiah($t['arrears']), 'icon' => 'fa-triangle-exclamation', 'tone' => 'danger'],
                self::stat('Gangguan ' . GeoInsight::TICKET_DAYS . ' hari', $t['tickets'], 'fa-screwdriver-wrench', 'warning'),
                self::stat('Permintaan belum tercover', $t['demand'], 'fa-location-dot', 'info'),
            ]],
            count($cells) > self::MAX_CELLS ? ['type' => 'text', 'tone' => 'warning',
                'text' => 'Menampilkan ' . self::num(self::MAX_CELLS) . ' kotak tertinggi dari ' . self::num(count($cells)) . '. Perbesar ukuran kotak atau pakai filter area.'] : null,
            ['type' => 'map', 'title' => GeoInsight::LAYERS[$layer] . ' (kotak ' . $f['cell'] . ' m)', 'height' => 480, 'fit' => true,
                'center' => ['lat' => -2.5, 'lng' => 118.0], 'zoom' => 5, 'markers' => $markers, 'lines' => []],
            ['type' => 'kv', 'title' => 'Legenda', 'items' => [
                ['label' => 'Rendah', 'display' => 'Biru muda', 'tone' => 'info'],
                ['label' => 'Sedang', 'display' => 'Biru', 'tone' => 'primary'],
                ['label' => 'Tinggi', 'display' => 'Kuning', 'tone' => 'warning'],
                ['label' => 'Sangat tinggi', 'display' => 'Merah', 'tone' => 'danger'],
            ]],
            ['type' => 'table', 'title' => 'Per Area', 'empty' => 'Belum ada data.', 'columns' => [
                ['key' => 'area', 'label' => 'Area'], ['key' => 'pelanggan', 'label' => 'Plg', 'align' => 'end'],
                ['key' => 'penetrasi', 'label' => 'Penetrasi', 'align' => 'end'], ['key' => 'pendapatan', 'label' => 'Pendapatan', 'align' => 'end'],
                ['key' => 'menunggak', 'label' => 'Menunggak', 'align' => 'end'], ['key' => 'gangguan', 'label' => 'Gangguan/100', 'align' => 'end'],
            ], 'rows' => $rows],
        ]));
    }
}
