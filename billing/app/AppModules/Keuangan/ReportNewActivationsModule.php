<?php

namespace App\AppModules\Keuangan;

use App\AppModules\Field;
use App\AppModules\Keuangan\Support\Opsi;
use App\AppModules\Keuangan\Support\ReportModule;
use App\Http\Controllers\ReportController;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Laporan → Laporan Pelanggan Baru (ReportController::newActivations): data dari newActivationData web
 * (DB A & B, teknisi, redaman, nominal bulanan) — ringkasan + satu baris per pelanggan bergabung bulan itu.
 */
class ReportNewActivationsModule extends ReportModule
{
    public const STATUS = ['active' => 'Aktif', 'off_sementara' => 'Off Sementara', 'inactive' => 'Off Permanen'];

    public function key(): string { return 'report-new-activations'; }
    public function menuRoutes(): array { return ['reports.new-activations']; }
    public function title(): string { return 'Laporan Pelanggan Baru'; }
    public function icon(): string { return 'fa-user-check'; }

    public function filters(): array
    {
        return [
            self::filter('month', 'Bulan Bergabung (default bulan ini)')->options(fn () => Opsi::months(36, 0)),
            self::filter('scope', 'Pelanggan (default ISP)')->options(['isp' => 'ISP', 'reseller' => 'Reseller', 'all' => 'Semua']),
            self::filter('company', 'Perusahaan')->options(['a' => 'Perusahaan A', 'b' => 'Perusahaan B']),
            self::filter('kind', 'Kategori')->options(['paid' => 'Berbayar', 'free' => 'Free', 'active' => 'Aktif', 'off' => 'Off']),
        ];
    }

    protected function build(User $user, Request $request): array
    {
        $ym = Opsi::ym($this->f('month'));
        $d = $this->webPrivate(ReportController::class, 'newActivationData', [
            'month' => $ym[1] ?? null, 'year' => $ym[0] ?? null,
            'scope' => $this->f('scope'), 'company' => $this->f('company'), 'kind' => $this->f('kind'),
        ]);
        $st = $d['stats'] ?? [];
        $fl = $d['filters'] ?? [];
        $p = isset($fl['month']) ? Opsi::BULAN[(int) $fl['month']] . ' ' . $fl['year'] : '';

        $rows = [
            self::sum('total', 'Total Pelanggan Baru', $st['nominal'] ?? 0, 'Ringkasan', $p . ' · nominal bulanan', 'info', (int) ($st['total'] ?? 0)),
            self::count('aktif', 'Aktif', $st['active'] ?? 0, 'Ringkasan', null, 'success'),
            self::count('berbayar', 'Berbayar', $st['paid'] ?? 0, 'Ringkasan', null, 'info'),
            self::count('free', 'Free', $st['free'] ?? 0, 'Ringkasan', null, 'neutral'),
            self::count('perusahaan-a', 'Perusahaan A', $st['a'] ?? 0, 'Ringkasan', null, 'neutral'),
            self::count('perusahaan-b', 'Perusahaan B', $st['b'] ?? 0, 'Ringkasan', null, 'neutral'),
        ];
        // Nominal bulanan gabungan pelanggan reseller = pemasukan mitra → hanya Developer (scope ISP tetap tampil).
        if (!$this->seesMitraRevenue() && in_array((string) ($fl['scope'] ?? $this->f('scope')), ['reseller', 'all'], true)) {
            $rows[0] = self::hideAmount($rows[0], $p);
        }
        $rx = fn ($v) => $v === null ? '-' : Field::formatNumber($v) . ' dBm';
        foreach ($d['rows'] ?? [] as $i => $r) {
            $rows[] = [
                'id' => 'c' . $r['company'] . '-' . $r['id'], 'grp' => 'customer', 'title' => $r['name'],
                'subtitle' => collect([$r['customer_id'], $r['package'], $r['join_date']?->format('d M Y'), $r['address']])->filter()->implode(' · '),
                'badge' => self::STATUS[$r['status']] ?? ucfirst((string) $r['status']), 'tone' => $r['status'] === 'active' ? 'success' : 'neutral',
                'amount' => $r['monthly'], 'dt' => $r['join_date']?->toDateString(), 'ref_id' => $r['id'], 'sort_key' => self::DATA_SORT + $i,
                't1' => implode(', ', $r['technicians'] ?? []) ?: null, 't2' => $r['sales'],
                't3' => 'Awal ' . $rx($r['rx_initial']) . ' · Teknisi ' . $rx($r['rx_tech']) . ' · Terakhir ' . $rx($r['rx_last']),
                't4' => ($r['company'] == 2 ? 'Perusahaan B' : 'Perusahaan A') . ($r['reseller'] ? ' · Reseller' : ''),
            ];
        }
        return [$rows];
    }

    public function detailFields(): array
    {
        return [
            Field::make('title', 'Pelanggan'),
            Field::make('subtitle', 'Rincian'),
            Field::make('badge', 'Status'),
            Field::make('dt', 'Tanggal Bergabung')->type('date'),
            Field::make('amount', 'Nominal Bulanan')->type('money'),
            Field::make('t1', 'Teknisi'),
            Field::make('t2', 'Sales'),
            Field::make('t3', 'Redaman'),
            Field::make('t4', 'Perusahaan'),
            Field::make('cnt', 'Jumlah Pelanggan')->type('number'),
        ];
    }
}
