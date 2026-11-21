<?php

namespace App\AppModules\Dashboard;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Http\Controllers\MonitorController;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Monitor sistem (MonitorController): versi native dari monitor alur realtime web — ringkasan event
 * 10 menit terakhir (feed yang sama dengan MonitorController::events: pembayaran, chat WA, log sistem,
 * PPPoE online/offline, sinkronisasi; gabungan DB A & B), tiket terbuka, progres sinkronisasi,
 * sumber daya server, konfigurasi NOC Push (aksi → monitor.noc-push). Auto-refresh 15 detik.
 * Animasi "jaring"/Open Office (AI) hanya di web.
 */
class MonitorPage extends DashPage
{
    public const WINDOW = 600; // detik

    public function key(): string { return 'system-monitor'; }
    public function menuRoutes(): array { return ['monitor.index']; }
    public function title(): string { return 'Monitor'; }
    public function icon(): string { return 'fa-diagram-project'; }
    public function refresh(): ?int { return 15; }

    public function canView(User $user): bool { return $this->devCanView($user); }
    public function canWrite(User $user): bool { return $this->canView($user) && parent::canWrite($user); }

    public function actions(): array
    {
        return [
            Action::make('noc-push', 'NOC Push')->route('monitor.noc-push')->global()->icon('fa-satellite-dish')->tone('neutral')
                ->fields([
                    Field::make('enabled', 'Kirim PPPoE offline ke NOC')->type('toggle')->default((string) setting('noc_push_enabled', '0') === '1'),
                    Field::make('base_url', 'NOC Base URL')->type('url')->placeholder('http://10.1.200.15:3200')->default((string) setting('noc_base_url', '')),
                    Field::make('api_key', 'API Key')->type('password')->help('Kosongkan untuk tetap memakai key tersimpan.'),
                ])
                ->input(fn ($m, array $data) => ['enabled' => filter_var($data['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN) ? '1' : '0']),
        ];
    }

    public function blocks(User $user, Request $request): array
    {
        $noc = $this->callWeb(MonitorController::class, 'index')['data']['noc'] ?? [];
        $events = (array) ($this->callWeb(MonitorController::class, 'events', ['after' => now()->timestamp - self::WINDOW])['data']['events'] ?? []);

        $kinds = ['payment' => 0, 'chat' => 0, 'pppoe_down' => 0, 'pppoe_up' => 0, 'ticket' => 0, 'other' => 0];
        foreach ($events as $e) {
            $k = (string) ($e['kind'] ?? '');
            match (true) {
                $k === 'payment' => $kinds['payment']++,
                str_starts_with($k, 'chat') => $kinds['chat']++,
                $k === 'pppoe_down' => $kinds['pppoe_down']++,
                $k === 'pppoe_up' => $kinds['pppoe_up']++,
                $k === 'ticket' => $kinds['ticket']++,
                default => $kinds['other']++,
            };
        }

        $open = fn (string $type) => Ticket::whereIn('status', ['open', 'in_progress'])->where('type', $type)->count();
        $install = $open('pemasangan');
        $trouble = $open('gangguan');

        $blocks = [];
        $blocks[] = ['type' => 'stats', 'title' => 'Aktivitas 10 menit terakhir · ' . now()->format('H:i:s'), 'items' => [
            self::stat('Total Event', count($events), null, 'fa-wave-square', 'primary'),
            self::stat('Pembayaran', $kinds['payment'], null, 'fa-money-bill-wave', 'success'),
            self::stat('Chat WhatsApp', $kinds['chat'], null, 'fa-comments', 'info'),
            self::stat('PPPoE Offline', $kinds['pppoe_down'], null, 'fa-plug-circle-xmark', 'danger', 'Online kembali: ' . self::num($kinds['pppoe_up'])),
            self::stat('Tiket Gangguan Terbuka', $trouble, null, 'fa-triangle-exclamation', 'warning', null, $this->link('tickets')),
            self::stat('Tiket Pasang Terbuka', $install, null, 'fa-screwdriver-wrench', 'info', null, $this->link('installation-tickets')),
        ]];

        $blocks[] = ['type' => 'progress', 'title' => 'Sistem', 'items' => array_values(array_filter([
            ...$this->syncProgress(),
            ...$this->serverResources(),
        ]))];

        $lines = [];
        foreach (array_reverse($events) as $e) {
            $lines[] = ($e['at'] ?? '--:--:--') . (!empty($e['company']) ? ' [' . $e['company'] . ']' : '') . ' ' . strtoupper((string) ($e['level'] ?? 'info'))
                . ' ' . ($e['kind'] ?? '') . ' — ' . ($e['label'] ?? '') . (!empty($e['detail']) ? ' (' . $e['detail'] . ')' : '');
        }
        $blocks[] = ['type' => 'console', 'title' => 'Feed Event (terbaru di atas)', 'height' => 360,
            'lines' => $lines ?: ['Belum ada event dalam 10 menit terakhir.']];

        $blocks[] = ['type' => 'kv', 'title' => 'NOC Push PPPoE Offline', 'items' => [
            ['label' => 'Status', 'display' => !empty($noc['enabled']) ? 'Aktif' : 'Nonaktif', 'tone' => !empty($noc['enabled']) ? 'success' : 'neutral'],
            ['label' => 'Base URL', 'display' => (string) (($noc['base_url'] ?? '') ?: '-')],
            ['label' => 'API Key', 'display' => !empty($noc['has_key']) ? '•••• (tersimpan)' : '(kosong)'],
        ]];
        $blocks[] = $this->actionsBlock(['noc-push']);

        return $blocks;
    }

    private function syncProgress(): array
    {
        $out = [];
        foreach (['Sinkron MikroTik' => \App\Jobs\SyncMikrotikAllJob::PROGRESS_KEY, 'Buka Isolir Massal' => \App\Jobs\ReconnectIsolirAllJob::PROGRESS_KEY] as $label => $key) {
            $p = Cache::get($key);
            if (!is_array($p) || empty($p['status'])) continue;
            $done = (int) ($p['synced'] ?? $p['ok'] ?? 0);
            $total = (int) ($p['total'] ?? 0);
            $pct = $p['status'] === 'completed' ? 100 : ($total > 0 ? (int) round($done / $total * 100) : 0);
            $out[] = ['label' => $label . ' (' . $p['status'] . ')', 'value' => max(0, min(100, $pct)),
                'display' => "{$done}/{$total}", 'tone' => $p['status'] === 'completed' ? 'success' : 'info'];
        }
        return $out;
    }

    private function serverResources(): array
    {
        $out = [];
        $free = @disk_free_space(base_path());
        $total = @disk_total_space(base_path());
        if ($free !== false && $total) {
            $pct = (int) round(($total - $free) / $total * 100);
            $out[] = ['label' => 'Disk', 'value' => $pct, 'display' => $pct . '% · sisa ' . self::bytes($free), 'tone' => self::loadTone($pct)];
        }
        $mem = @file_get_contents('/proc/meminfo');
        if ($mem && preg_match('/MemTotal:\s+(\d+)/', $mem, $t) && preg_match('/MemAvailable:\s+(\d+)/', $mem, $a) && (int) $t[1] > 0) {
            $pct = (int) round(((int) $t[1] - (int) $a[1]) / (int) $t[1] * 100);
            $out[] = ['label' => 'Memori', 'value' => $pct, 'display' => $pct . '% dari ' . self::bytes((int) $t[1] * 1024), 'tone' => self::loadTone($pct)];
        }
        $load = function_exists('sys_getloadavg') ? @sys_getloadavg() : false;
        if (is_array($load)) {
            $cpus = 1;
            $info = @file_get_contents('/proc/cpuinfo');
            if ($info) $cpus = max(1, substr_count($info, "\nprocessor") + (str_starts_with($info, 'processor') ? 1 : 0));
            $pct = (int) min(100, round($load[0] / $cpus * 100));
            $out[] = ['label' => 'Beban CPU (1 menit)', 'value' => $pct, 'display' => number_format($load[0], 2) . ' · ' . $cpus . ' core', 'tone' => self::loadTone($pct)];
        }
        return $out;
    }

    private static function loadTone(int $pct): string
    {
        return $pct >= 90 ? 'danger' : ($pct >= 75 ? 'warning' : 'success');
    }
}
