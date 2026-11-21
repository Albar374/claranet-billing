<?php

namespace App\AppModules\JaringanLive;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Http\Controllers\MonitoringController;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Monitoring → IP Static (MonitoringController::staticIp): entri address-list `localnet` dari semua
 * MikroTik aktif, dicocokkan ke pelanggan static (A & B) / IP Pool. Data dari aksi controller web
 * (filter reseller, router, status pencatatan) → angka identik web. Aksi Hapus / Isolir / Bulk →
 * route web monitoring.static-ip.{remove,isolir,bulk}. Router gagal konek → blok peringatan.
 */
class StaticIpPage extends LivePage
{
    public const BULK = ['isolir' => 'Isolir', 'remove' => 'Hapus dari localnet', 'disable' => 'Disable', 'enable' => 'Enable'];

    public function key(): string { return 'monitoring-static-ip'; }
    public function menuRoutes(): array { return ['monitoring.static-ip']; }
    public function title(): string { return 'Monitoring IP Static'; }
    public function icon(): string { return 'fa-ethernet'; }

    public function refresh(): ?int
    {
        return 60;
    }

    public function filters(): array
    {
        return [
            Field::make('reseller_id', 'Reseller')->type('select')->options(fn () => $this->resellerOptions(false, true)),
            $this->deviceField('mikrotik_id', 'MikroTik'),
            Field::make('flag', 'Pencatatan')->type('select')->options(['registered' => 'Terdaftar', 'unregistered' => 'Tidak terdaftar']),
        ];
    }

    public function blocks(User $user, Request $request): array
    {
        $params = [
            'reseller_id' => $this->filterValue('reseller_id'),
            'mikrotik_id' => $this->filterValue('mikrotik_id'),
            'flag'        => $this->filterValue('flag'),
            'per_page'    => 'all',
        ];
        try {
            $d = $this->webViewData(MonitoringController::class, 'staticIp', $params, '/monitoring/static-ip');
        } catch (\Throwable $e) {
            return [self::warn('Tidak bisa terhubung ke MikroTik: ' . $e->getMessage())];
        }
        $stats = $d['stats'] ?? [];
        $entries = collect($d['entries'] ?? [])->values();
        $devTotal = isset($d['allDevices']) ? $d['allDevices']->count() : 0;

        $blocks = [
            ['type' => 'stats', 'items' => [
                ['label' => 'Total IP', 'value' => (int) ($stats['total'] ?? 0), 'display' => self::num($stats['total'] ?? 0), 'icon' => 'fa-ethernet', 'tone' => 'primary'],
                ['label' => 'Terdaftar', 'value' => (int) ($stats['registered'] ?? 0), 'display' => self::num($stats['registered'] ?? 0), 'icon' => 'fa-circle-check', 'tone' => 'success'],
                ['label' => 'Tidak Terdaftar', 'value' => (int) ($stats['unregistered'] ?? 0), 'display' => self::num($stats['unregistered'] ?? 0), 'icon' => 'fa-triangle-exclamation', 'tone' => 'danger'],
                ['label' => 'MikroTik Aktif', 'value' => $devTotal, 'display' => self::num($devTotal), 'icon' => 'fa-server', 'tone' => 'info'],
            ]],
        ];
        if ($devTotal === 0) $blocks[] = self::info('Belum ada MikroTik aktif — tidak ada address-list yang dipindai.', 'neutral');
        if (!empty($d['deviceErrors'])) {
            $blocks[] = self::warn('Tidak bisa terhubung ke MikroTik: ' . implode(', ', $d['deviceErrors']));
        }

        $shown = $entries->take(self::MAX_ROWS);
        $blocks[] = ['type' => 'table', 'title' => "Address-list 'localnet'", 'empty' => 'Tidak ada entri.',
            'columns' => [
                ['key' => 'address', 'label' => 'IP'],
                ['key' => 'status', 'label' => 'Pencatatan'],
                ['key' => 'customer', 'label' => 'Pelanggan / Pool'],
                ['key' => 'router', 'label' => 'MikroTik'],
                ['key' => 'comment', 'label' => 'Komentar'],
            ],
            'rows' => $shown->map(fn ($e) => [
                'address'  => $e['address'] . ($e['disabled'] ? ' (disabled)' : '') . ($e['dynamic'] ? ' (dinamis)' : ''),
                'status'   => $e['registered'] ? ($e['registered_via'] === 'pool' ? 'Terdaftar (pool)' : 'Terdaftar') : 'Tidak terdaftar',
                'customer' => $e['customer_name']
                    ? $e['customer_name'] . ' (' . $e['customer_id'] . ($e['cust_service'] ? ' · ' . $e['cust_service'] : '') . ')'
                    : ($e['pool_name'] ? 'Pool ' . $e['pool_name'] : '-'),
                'router'   => $e['mikrotik_name'] . ' (#' . $e['mikrotik_id'] . ')',
                'comment'  => (string) ($e['comment'] ?: '-'),
            ])->all(),
        ];
        $blocks[] = self::truncNote($entries->count(), $shown->count());
        $blocks[] = ['type' => 'actions', 'items' => ['isolir', 'remove', 'bulk']];

        return $blocks;
    }

    private function ipFields(): array
    {
        return [
            $this->deviceField('mikrotik_id', 'MikroTik')->required(),
            Field::make('address', 'Alamat IP')->required()->max(64)->placeholder('mis. 172.16.0.10'),
        ];
    }

    public function actions(): array
    {
        return [
            Action::make('isolir', 'Isolir IP')->route('monitoring.static-ip.isolir')->icon('fa-ban')->tone('danger')->global()
                ->confirm("Pindahkan IP dari address-list 'localnet' ke 'ISOLIR'? Status pelanggan static terkait ikut di-set isolir.")
                ->fields($this->ipFields()),
            Action::make('remove', 'Hapus dari localnet')->route('monitoring.static-ip.remove')->icon('fa-trash')->tone('danger')->global()
                ->confirm("Hapus IP dari address-list 'localnet' di MikroTik?")
                ->fields($this->ipFields()),
            Action::make('bulk', 'Aksi Massal')->route('monitoring.static-ip.bulk')->icon('fa-list-check')->global()
                ->confirm('Jalankan aksi untuk semua IP yang diisi?')
                ->fields([
                    Field::make('action', 'Aksi')->type('select')->options(self::BULK)->required(),
                    $this->deviceField('mikrotik_id', 'MikroTik')->required(),
                    Field::make('addresses', 'Alamat IP')->type('textarea')->required()->help('Satu IP per baris (maks 500).'),
                ])
                ->input(fn ($m, array $data) => [
                    'action' => $data['action'] ?? null,
                    'items'  => array_map(fn ($a) => ['mikrotik_id' => (int) ($data['mikrotik_id'] ?? 0), 'address' => $a], self::lines($data['addresses'] ?? '')),
                ]),
        ];
    }
}
