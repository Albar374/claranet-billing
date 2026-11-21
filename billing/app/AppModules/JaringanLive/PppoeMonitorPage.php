<?php

namespace App\AppModules\JaringanLive;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Http\Controllers\MonitoringController;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Monitoring → PPPoE (MonitoringController::pppoe): sesi PPPoE live dari semua MikroTik aktif,
 * dicocokkan ke pelanggan A & B. Data diambil dari aksi controller web yang sama (filter reseller,
 * router, cari, status cocok) → angka identik web. Router gagal konek → blok peringatan.
 * "Cek mismatch" (filter) memakai MonitoringController::checkMismatch; aksi Isolir mismatch →
 * monitoring.pppoe.isolir-mismatch, Ekspor Excel → monitoring.pppoe.export (unduh).
 */
class PppoeMonitorPage extends LivePage
{
    public function key(): string { return 'monitoring-pppoe'; }
    public function menuRoutes(): array { return ['monitoring.pppoe']; }
    public function title(): string { return 'Monitoring PPPoE'; }
    public function icon(): string { return 'fa-circle-nodes'; }

    /** Monitor live: muat ulang otomatis tiap 60 detik selama layar terbuka. */
    public function refresh(): ?int
    {
        return 60;
    }

    public function filters(): array
    {
        return [
            Field::make('q', 'Cari')->placeholder('Username, IP, MAC, pelanggan, komentar'),
            Field::make('reseller_id', 'Reseller')->type('select')->options(fn () => $this->resellerOptions()),
            $this->deviceField('mikrotik_id', 'MikroTik'),
            Field::make('match', 'Status Data')->type('select')->options(['matched' => 'Terdaftar', 'unmatched' => 'Belum terdaftar']),
            Field::make('mismatch', 'Cek secret tidak cocok')->type('toggle')->default(false),
        ];
    }

    private function params(): array
    {
        return [
            'q'           => (string) $this->filterValue('q', ''),
            'reseller_id' => $this->filterValue('reseller_id'),
            'mikrotik_id' => $this->filterValue('mikrotik_id'),
            'match'       => $this->filterValue('match'),
        ];
    }

    public function blocks(User $user, Request $request): array
    {
        try {
            $d = $this->webViewData(MonitoringController::class, 'pppoe', $this->params() + ['per_page' => self::MAX_ROWS, 'page' => 1], '/monitoring/pppoe');
        } catch (\Throwable $e) {
            return [self::warn('Tidak bisa terhubung ke MikroTik: ' . $e->getMessage())];
        }
        $stats = $d['stats'] ?? [];
        /** @var \Illuminate\Pagination\LengthAwarePaginator|null $pg */
        $pg = $d['sessions'] ?? null;
        $sessions = $pg ? $pg->items() : [];
        $total = $pg ? $pg->total() : 0;

        $blocks = [
            ['type' => 'stats', 'items' => [
                ['label' => 'Total Sesi', 'value' => (int) ($stats['total_sessions'] ?? 0), 'display' => self::num($stats['total_sessions'] ?? 0), 'icon' => 'fa-circle-nodes', 'tone' => 'primary'],
                ['label' => 'Router', 'value' => (int) ($stats['devices_scanned'] ?? 0), 'display' => self::num($stats['devices_scanned'] ?? 0) . ' / ' . self::num($stats['devices_total'] ?? 0), 'icon' => 'fa-server', 'tone' => 'info', 'hint' => 'dipindai / aktif'],
                ['label' => 'Terdaftar', 'value' => (int) ($stats['matched'] ?? 0), 'display' => self::num($stats['matched'] ?? 0), 'icon' => 'fa-user-check', 'tone' => 'success'],
                ['label' => 'Belum Terdaftar', 'value' => (int) ($stats['unmatched'] ?? 0), 'display' => self::num($stats['unmatched'] ?? 0), 'icon' => 'fa-user-xmark', 'tone' => 'danger'],
            ]],
        ];
        if (($stats['devices_total'] ?? 0) === 0) {
            $blocks[] = self::info('Belum ada MikroTik aktif — tidak ada sesi yang dipindai.', 'neutral');
        }
        if (!empty($d['deviceErrors'])) {
            $blocks[] = self::warn('Tidak bisa terhubung ke MikroTik: ' . implode(', ', $d['deviceErrors']));
        }

        if ($this->filterValue('mismatch')) {
            $blocks = array_merge($blocks, $this->mismatchBlocks());
        }

        $blocks[] = ['type' => 'table', 'title' => 'Sesi PPPoE Aktif', 'empty' => 'Tidak ada sesi PPPoE.',
            'columns' => [
                ['key' => 'username', 'label' => 'Username'],
                ['key' => 'customer', 'label' => 'Pelanggan'],
                ['key' => 'ip', 'label' => 'IP'],
                ['key' => 'mac', 'label' => 'MAC'],
                ['key' => 'uptime', 'label' => 'Uptime', 'align' => 'end'],
                ['key' => 'router', 'label' => 'Router'],
                ['key' => 'comment', 'label' => 'Komentar'],
            ],
            'rows' => array_map(fn ($s) => [
                'username' => (string) ($s['username'] ?? ''),
                'customer' => $s['customer_name'] ? $s['customer_name'] . ' (' . $s['customer_id'] . ($s['company_label'] ? ' · ' . $s['company_label'] : '') . ')' : 'Belum terdaftar',
                'ip'       => (string) ($s['ip'] ?: '-'),
                'mac'      => (string) ($s['mac'] ?: '-'),
                'uptime'   => (string) ($s['uptime'] ?: '-'),
                'router'   => $s['mikrotik_name'] . ($s['reseller_name'] ? ' · ' . $s['reseller_name'] : ''),
                'comment'  => (string) ($s['comment'] ?: '-'),
            ], $sessions),
        ];
        $blocks[] = self::truncNote($total, count($sessions));

        return $blocks;
    }

    /** PPPoE secret tanpa pelanggan terdaftar (MonitoringController::checkMismatch). */
    private function mismatchBlocks(): array
    {
        try {
            $res = app(MonitoringController::class)->checkMismatch(Request::create('/monitoring/pppoe/check-mismatch', 'GET'));
            $j = $res->getData(true);
        } catch (\Throwable $e) {
            return [self::warn('Cek mismatch gagal: ' . $e->getMessage())];
        }
        $rows = $j['mismatched'] ?? [];
        $out = [];
        if (!empty($j['deviceErrors'])) $out[] = self::warn('Cek mismatch — tidak bisa terhubung ke MikroTik: ' . implode(', ', $j['deviceErrors']));
        $out[] = ['type' => 'table', 'title' => 'Secret Tidak Cocok (' . self::num($j['total'] ?? count($rows)) . ')', 'empty' => 'Semua PPPoE secret sudah punya pelanggan terdaftar.',
            'columns' => [
                ['key' => 'username', 'label' => 'Username'],
                ['key' => 'profile', 'label' => 'Profile'],
                ['key' => 'router', 'label' => 'Router'],
                ['key' => 'status', 'label' => 'Status'],
                ['key' => 'comment', 'label' => 'Komentar'],
            ],
            'rows' => array_map(fn ($r) => [
                'username' => (string) $r['username'],
                'profile'  => (string) $r['profile'],
                'router'   => $r['mikrotik_name'] . ' (#' . $r['mikrotik_id'] . ')',
                'status'   => $r['already_isolir'] ? 'Sudah ISOLIR' : ($r['disabled'] ? 'Disabled' : 'Aktif'),
                'comment'  => (string) ($r['comment'] ?: '-'),
            ], array_slice($rows, 0, self::MAX_ROWS)),
        ];
        if ($rows) $out[] = ['type' => 'actions', 'items' => ['isolir-mismatch']];
        $out[] = self::truncNote(count($rows), min(count($rows), self::MAX_ROWS));

        return $out;
    }

    public function actions(): array
    {
        return [
            Action::make('isolir-mismatch', 'Isolir PPPoE Tidak Cocok')->route('monitoring.pppoe.isolir-mismatch')->icon('fa-ban')->tone('danger')->global()
                ->confirm('Ubah profile PPPoE terpilih menjadi ISOLIR (sesi tanpa secret lokal diputus paksa)?')
                ->fields([
                    $this->deviceField('mikrotik_id', 'MikroTik')->required(),
                    Field::make('usernames', 'Username PPPoE')->type('textarea')->required()->help('Satu username per baris (dari tabel Secret Tidak Cocok).'),
                ])
                ->input(fn ($m, array $data) => ['items' => array_map(
                    fn ($u) => ['mikrotik_id' => (int) ($data['mikrotik_id'] ?? 0), 'username' => $u],
                    self::lines($data['usernames'] ?? '')
                )]),
            Action::make('export', 'Ekspor Excel')->route('monitoring.pppoe.export')->method('GET')->download()->icon('fa-file-excel')->tone('neutral')->global()
                ->fields([
                    Field::make('q', 'Cari'),
                    Field::make('reseller_id', 'Reseller')->type('select')->options(fn () => $this->resellerOptions()),
                    $this->deviceField('mikrotik_id', 'MikroTik'),
                    Field::make('match', 'Status Data')->type('select')->options(['matched' => 'Terdaftar', 'unmatched' => 'Belum terdaftar']),
                ]),
        ];
    }
}
