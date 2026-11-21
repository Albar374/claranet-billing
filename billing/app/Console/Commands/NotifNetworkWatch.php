<?php

namespace App\Console\Commands;

use App\Services\CompanyContext;
use App\Services\RadiusService;
use App\Support\GroupNotifyEvents;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Deteksi gangguan massal PPPoE (via RADIUS radacct) → Notifikasi Grup event `network.alert`.
 * Pola sama dengan `noc:watch-pppoe` (set online sekarang vs sebelumnya) tetapi state cache
 * TERPISAH, sehingga keduanya tidak saling mengganggu.
 *
 * Hanya pelanggan AKTIF non-isolir. Dikelompokkan per OLT lalu per ODP (ODP di bawah OLT yang
 * sudah dialert tidak dialert lagi), plus ambang total. Anti-spam: cooldown per kelompok
 * (default 2 jam, cache) + dedupe_key GroupNotifier per blok 2 jam.
 *
 * Settings opsional: notif_net_olt_min (5), notif_net_odp_min (3), notif_net_total_min (20),
 * notif_net_cooldown_min (120).
 */
class NotifNetworkWatch extends Command
{
    protected $signature = 'notif:network-watch {--dry-run : Deteksi saja, jangan kirim} {--force : Jalankan walau tak ada saluran berlangganan}';

    protected $description = 'Deteksi PPPoE offline massal (per OLT/ODP) & kirim network.alert ke Notifikasi Grup';

    private const ONLINE_SET = 'notif:net:pppoe_online_set';
    private const COOLDOWN   = 'notif:net:cooldown:';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        if (!$this->option('force') && !$dry && !self::hasSubscribers()) return self::SUCCESS;

        $radius = app(RadiusService::class);
        if (!$radius->enabled()) { $this->line('RADIUS nonaktif — lewati.'); return self::SUCCESS; }

        $online    = array_keys($radius->onlineSessions());
        $prev      = Cache::get(self::ONLINE_SET);
        if (!$dry) Cache::put(self::ONLINE_SET, array_fill_keys($online, true), 3600);
        if (!is_array($prev) || !$prev) { $this->line('Baseline pertama disimpan.'); return self::SUCCESS; }

        $wentDown = array_values(array_diff(array_keys($prev), $online));
        if (!$wentDown) { $this->line('Tidak ada PPPoE yang baru offline.'); return self::SUCCESS; }

        $oltMin   = max(2, (int) setting('notif_net_olt_min', 5));
        $odpMin   = max(2, (int) setting('notif_net_odp_min', 3));
        $totalMin = max(5, (int) setting('notif_net_total_min', 20));
        $cooldown = max(10, (int) setting('notif_net_cooldown_min', 120));

        $multi = !CompanyContext::singleCompany();
        $conns = $multi ? [CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B] : [CompanyContext::CONNECTION_A];
        $alerts = [];
        $grandTotal = 0;

        foreach ($conns as $conn) {
            try {
                if (!Schema::connection($conn)->hasTable('customers')) continue;
                $rows = collect();
                foreach (array_chunk($wentDown, 500) as $chunk) {
                    $rows = $rows->merge(DB::connection($conn)->table('customers')
                        ->whereIn('pppoe_username', $chunk)
                        ->where('status', 'active')
                        ->where(fn ($q) => $q->whereNull('service_status')->orWhere('service_status', '!=', 'isolir'))
                        ->get(['id', 'name', 'reseller_id', 'zone_id', 'olt_device_id', 'odp_id']));
                }
                if ($rows->isEmpty()) continue;
                $grandTotal += $rows->count();

                $alertedOlts = [];
                foreach ($rows->whereNotNull('olt_device_id')->groupBy('olt_device_id') as $oltId => $g) {
                    if ($g->count() < $oltMin) continue;
                    $olt = DB::connection($conn)->table('olt_devices')->where('id', $oltId)->first(['name', 'reseller_id', 'zone_id']);
                    $alertedOlts[] = (int) $oltId;
                    $alerts[] = $this->buildAlert($conn, 'olt', (int) $oltId, 'OLT ' . ($olt->name ?? "#{$oltId}"),
                        $g, $olt->reseller_id ?? null, $olt->zone_id ?? null, $multi);
                }
                foreach ($rows->whereNotNull('odp_id')->groupBy('odp_id') as $odpId => $g) {
                    if ($g->count() < $odpMin) continue;
                    if ($g->every(fn ($c) => in_array((int) $c->olt_device_id, $alertedOlts, true))) continue;
                    $odp = DB::connection($conn)->table('odps')->where('id', $odpId)->first(['name', 'reseller_id', 'zone_id']);
                    $alerts[] = $this->buildAlert($conn, 'odp', (int) $odpId, 'ODP ' . ($odp->name ?? "#{$odpId}"),
                        $g, $odp->reseller_id ?? null, $odp->zone_id ?? null, $multi);
                }
            } catch (\Throwable $e) {
                $this->warn("[{$conn}] deteksi gagal: " . $e->getMessage());
            }
        }

        // Tanpa kelompok OLT/ODP tapi total offline besar → alert umum.
        if (!$alerts && $grandTotal >= $totalMin) {
            $alerts[] = [
                'key'  => 'total',
                'ctx'  => [
                    'reseller_id' => null,
                    'vars' => $this->vars('PPPoE offline massal', 'Beberapa area', $grandTotal, '-', '-'),
                ],
            ];
        }

        $sent = 0;
        foreach ($alerts as $a) {
            $cdKey = self::COOLDOWN . $a['key'];
            if (Cache::has($cdKey)) continue;
            $v = $a['ctx']['vars'];
            $this->line("ALERT {$a['key']}: {$v['perangkat']} — {$v['jumlah']} pelanggan offline" . ($dry ? ' (dry-run)' : ''));
            if ($dry) continue;
            Cache::put($cdKey, 1, now()->addMinutes($cooldown));
            $a['ctx']['url']        = $v['link'];
            $a['ctx']['dedupe_key'] = 'net:' . $a['key'] . ':' . now()->format('Y-m-d') . ':' . intdiv((int) now()->format('G'), 2);
            GroupNotifyEvents::fire('network.alert', $a['ctx']);
            $sent++;
        }
        $this->info("network.alert: {$sent} dikirim, " . count($alerts) . ' terdeteksi, ' . $grandTotal . ' pelanggan aktif baru offline.');
        return self::SUCCESS;
    }

    /** Ada saluran aktif yang berlangganan network.alert? (cek ringan; gagal → anggap tidak ada). */
    public static function hasSubscribers(): bool
    {
        try {
            if (!Schema::hasTable('group_notification_channels')) return false;
            return DB::table('group_notification_channels')
                ->where('is_active', true)
                ->where('events', 'like', '%network.alert%')
                ->exists();
        } catch (\Throwable) {
            return false;
        }
    }

    private function buildAlert(string $conn, string $kind, int $id, string $label, $group, $resellerId, $zoneId, bool $multi): array
    {
        $zone = '-';
        try {
            if ($zoneId) $zone = (string) (DB::connection($conn)->table('zones')->where('id', $zoneId)->value('name') ?? '-');
        } catch (\Throwable) {
        }
        $sample = $group->pluck('name')->filter()->take(5)->implode(', ');
        if ($group->count() > 5) $sample .= ', +' . ($group->count() - 5) . ' lainnya';
        $mitra = '-';
        try {
            if ($resellerId) $mitra = (string) (DB::connection($conn)->table('resellers')->where('id', $resellerId)->value('name') ?? '-');
        } catch (\Throwable) {
        }
        if ($multi) $label .= ' (' . $this->companyName($conn) . ')';

        return [
            'key' => "{$conn}:{$kind}:{$id}",
            'ctx' => [
                'reseller_id' => $resellerId ? (int) $resellerId : null,
                'zone_id'     => $zoneId ? (int) $zoneId : null,
                'vars'        => array_merge($this->vars('PPPoE offline massal', $label, $group->count(), $zone, $sample ?: '-'), ['mitra' => $mitra]),
            ],
        ];
    }

    private function vars(string $jenis, string $perangkat, int $jumlah, string $zona, string $pelanggan): array
    {
        return [
            'jenis'     => $jenis,
            'perangkat' => $perangkat,
            'jumlah'    => (string) $jumlah,
            'zona'      => $zona,
            'pelanggan' => $pelanggan,
            'mitra'     => '-',
            'waktu'     => now('Asia/Jakarta')->format('d/m/Y H:i'),
            'link'      => GroupNotifyEvents::link(['monitoring.pppoe', 'dashboard']),
        ];
    }

    private function companyName(string $conn): string
    {
        try {
            $id = $conn === CompanyContext::CONNECTION_A ? CompanyContext::COMPANY_A : CompanyContext::COMPANY_B;
            return (string) (CompanyContext::nameFor($id) ?: $conn);
        } catch (\Throwable) {
            return $conn;
        }
    }
}
