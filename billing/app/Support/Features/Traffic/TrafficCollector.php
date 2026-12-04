<?php

namespace App\Support\Features\Traffic;

use App\Models\StaffNotification;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\WhatsappService;
use App\Support\Features\OwnerReport;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

/**
 * Pengumpul trafik uplink (traffic:collect tiap menit) + rollup/retensi (traffic:rollup tiap jam) + peringatan ambang.
 *
 * Collector:
 *  - interface aktif dikelompokkan per perangkat MikroTik (satu koneksi API per router per putaran);
 *  - tiap router dibatasi traffic_router_timeout (default 5 dtk); router tak terjangkau dilewati (last_error dicatat);
 *  - satu putaran dibatasi traffic_run_budget (default 45 dtk) — router yang belum terambil didahulukan putaran berikut
 *    (urut last_polled_at terlama);
 *  - bps = selisih counter byte × 8 / selisih detik; counter mundur = wrap 32-bit (bila masuk akal) atau reset
 *    (reboot/clear counter) → hanya simpan baseline baru, tanpa sampel; jeda > 15 menit juga hanya baseline.
 * Hanya MEMBACA router (/interface/print) — tidak pernah menulis konfigurasi apa pun.
 */
final class TrafficCollector
{
    public const STAFF_NOTIF_TYPE = 'traffic.uplink';
    public const PERMISSION = 'traffic-setup.index';
    /** Permission dasbor trafik (agen dasbor) — pemiliknya ikut menerima peringatan. */
    public const DASHBOARD_PERMISSION = 'traffic.index';

    /** Jeda maksimal antar counter agar selisih masih dianggap valid (detik). */
    public const MAX_GAP_SECONDS = 900;
    /** Jeda minimal agar bps tidak liar akibat pembulatan waktu (detik). */
    public const MIN_GAP_SECONDS = 5;
    /** Batas waras bps (1 Tbps) — di atas ini dianggap counter rusak. */
    public const MAX_BPS = 1_000_000_000_000;

    private const LEVEL_RANK = ['warn' => 1, 'critical' => 2];

    // ── Collect ─────────────────────────────────────────────────────────────

    /**
     * Satu putaran pengumpulan. Mengembalikan statistik.
     * @param bool $force jalankan walau traffic_enabled mati (tombol uji manual)
     */
    public static function collect(?callable $log = null, bool $force = false, ?array $onlyInterfaceIds = null): array
    {
        $stats = ['routers' => 0, 'interfaces' => 0, 'samples' => 0, 'baseline' => 0, 'unreachable' => 0,
                  'missing' => 0, 'skipped_budget' => 0, 'alerts' => 0];
        if ((!$force && !UplinkTraffic::enabled()) || !UplinkTraffic::ready()) return $stats;

        $started = microtime(true);
        $budget = UplinkTraffic::runBudget();
        $timeout = UplinkTraffic::routerTimeout();

        $ifaces = UplinkInterface::query()->where('is_active', true)->whereNotNull('mikrotik_device_id')
            ->when($onlyInterfaceIds !== null, fn ($q) => $q->whereIn('id', $onlyInterfaceIds ?: [0]))
            ->orderByRaw('last_polled_at IS NULL DESC')->orderBy('last_polled_at')->orderBy('id')
            ->limit(2000)->get();

        $groups = $ifaces->groupBy(fn (UplinkInterface $i) => $i->deviceConnection() . '#' . $i->mikrotik_device_id);

        foreach ($groups as $group) {
            /** @var \Illuminate\Support\Collection<int, UplinkInterface> $group */
            if (microtime(true) - $started >= $budget) {
                $stats['skipped_budget'] += $group->count();
                continue;
            }
            $stats['routers']++;
            $first = $group->first();
            $device = $first->mikrotikDevice();
            if (!$device || !$device->is_active) {
                self::markError($group, 'Perangkat MikroTik tidak ditemukan / nonaktif.');
                $stats['unreachable']++;
                $log && $log("[skip] perangkat #{$first->mikrotik_device_id} ({$first->deviceConnection()}) tidak ditemukan/nonaktif");
                continue;
            }

            $client = app(RouterOsClient::class);
            try {
                if (!$client->connect($device, $timeout)) {
                    $err = $client->lastError ?: 'Router tidak terjangkau.';
                    self::markError($group, $err);
                    $stats['unreachable']++;
                    $log && $log("[gagal] {$device->name}: {$err}");
                    continue;
                }
                $counters = $client->counters($group->pluck('interface_name')->all());
                $routerErr = $client->lastError;
            } catch (\Throwable $e) {
                self::markError($group, 'exception: ' . mb_substr($e->getMessage(), 0, 180));
                $stats['unreachable']++;
                continue;
            } finally {
                try { $client->disconnect(); } catch (\Throwable) {}
            }

            $now = now();
            foreach ($group as $iface) {
                $stats['interfaces']++;
                $c = $counters[$iface->interface_name] ?? null;
                if (!$c) {
                    $stats['missing']++;
                    self::markError(collect([$iface]), $routerErr ?: "Interface '{$iface->interface_name}' tidak ditemukan di router.");
                    continue;
                }
                $saved = self::record($iface, (int) $c['rx'], (int) $c['tx'], $now);
                $saved ? $stats['samples']++ : $stats['baseline']++;
                if ($saved) {
                    try {
                        if (self::checkAlert($iface, $now)) $stats['alerts']++;
                    } catch (\Throwable $e) {
                        Log::info('[Traffic] cek ambang gagal: ' . $e->getMessage());
                    }
                }
            }
            $log && $log("[ok] {$device->name}: " . count($counters) . '/' . $group->count() . ' interface');
        }
        return $stats;
    }

    private static function markError($ifaces, string $error): void
    {
        $ids = collect($ifaces)->pluck('id')->all();
        if (!$ids) return;
        UplinkInterface::query()->whereIn('id', $ids)->update([
            'last_error' => mb_substr($error, 0, 255), 'last_polled_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * Simpan baseline counter baru + sampel bps bila selisih valid. true = sampel tersimpan.
     */
    public static function record(UplinkInterface $iface, int $rxTotal, int $txTotal, Carbon $at): bool
    {
        $rates = self::rates(
            $iface->last_rx_bytes !== null ? (int) $iface->last_rx_bytes : null,
            $iface->last_tx_bytes !== null ? (int) $iface->last_tx_bytes : null,
            $iface->last_counter_at, $rxTotal, $txTotal, $at
        );
        if ($rates) {
            UplinkTrafficSample::query()->insert([
                'interface_id' => $iface->id, 'sampled_at' => $at->copy(), 'rx_bps' => $rates['rx_bps'], 'tx_bps' => $rates['tx_bps'],
                'rx_bytes_total' => max(0, $rxTotal), 'tx_bytes_total' => max(0, $txTotal),
            ]);
        }
        $iface->forceFill([
            'last_rx_bytes' => max(0, $rxTotal), 'last_tx_bytes' => max(0, $txTotal), 'last_counter_at' => $at->copy(),
            'last_polled_at' => $at->copy(), 'last_error' => null,
        ])->save();
        return (bool) $rates;
    }

    /**
     * bps dari dua pembacaan counter. null = tidak valid (baseline pertama, counter reset, jeda terlalu
     * pendek/panjang, atau hasil tidak waras).
     * @return array{rx_bps:int, tx_bps:int}|null
     */
    public static function rates(?int $lastRx, ?int $lastTx, $lastAt, int $rx, int $tx, Carbon $at): ?array
    {
        if ($lastRx === null || $lastTx === null || !$lastAt) return null;
        $lastAt = $lastAt instanceof Carbon ? $lastAt : Carbon::parse($lastAt);
        $secs = ($at->getTimestampMs() - $lastAt->getTimestampMs()) / 1000;
        if ($secs < self::MIN_GAP_SECONDS || $secs > self::MAX_GAP_SECONDS) return null;
        $dRx = self::delta($lastRx, $rx);
        $dTx = self::delta($lastTx, $tx);
        if ($dRx === null || $dTx === null) return null;
        $rxBps = (int) round($dRx * 8 / $secs);
        $txBps = (int) round($dTx * 8 / $secs);
        if ($rxBps > self::MAX_BPS || $txBps > self::MAX_BPS) return null;
        return ['rx_bps' => $rxBps, 'tx_bps' => $txBps];
    }

    /** Selisih counter; tangani wrap 32-bit. null = counter reset (reboot / clear counters). */
    public static function delta(int $last, int $cur): ?int
    {
        if ($cur >= $last) return $cur - $last;
        $max32 = 4294967296; // 2^32
        if ($last < $max32) {
            $d = $max32 - $last + $cur;
            // Wrap wajar hanya bila nilai lama sudah dekat batas 32-bit (sisa < 2^31).
            if ($last >= $max32 / 2 && $d < $max32 / 2) return $d;
        }
        return null;
    }

    // ── Peringatan ambang ───────────────────────────────────────────────────

    /**
     * Rata-rata beban (max rx/tx) N menit terakhir vs kapasitas. Kirim notifikasi staf (+ WA opsional) bila
     * ≥ ambang warn/critical. Dedup per interface per hari: satu kali per level (warn lalu critical boleh naik).
     * true = peringatan dikirim.
     */
    public static function checkAlert(UplinkInterface $iface, ?Carbon $now = null): bool
    {
        if (!UplinkTraffic::alertEnabled() || !$iface->capacity_mbps) return false;
        $now ??= now();
        $minutes = UplinkTraffic::alertMinutes();
        $rows = UplinkTrafficSample::query()->where('interface_id', $iface->id)
            ->where('sampled_at', '>', $now->copy()->subMinutes($minutes)->subSeconds(30))
            ->where('sampled_at', '<=', $now)
            ->get(['rx_bps', 'tx_bps']);
        $need = max(1, min(3, $minutes));
        if ($rows->count() < $need) return false;

        $avgLoad = $rows->avg(fn ($r) => max((int) $r->rx_bps, (int) $r->tx_bps));
        $pct = $avgLoad / ($iface->capacity_mbps * 1e6) * 100;
        $level = $pct >= UplinkTraffic::criticalPercent() ? 'critical' : ($pct >= $iface->effectiveWarnPercent() ? 'warn' : null);
        if (!$level) return false;

        $today = $now->toDateString();
        $lastDate = $iface->last_alert_date ? Carbon::parse($iface->last_alert_date)->toDateString() : null;
        if ($lastDate === $today && (self::LEVEL_RANK[$iface->last_alert_level] ?? 0) >= self::LEVEL_RANK[$level]) {
            return false;
        }

        $iface->loadMissing(['router', 'pop']);
        $name = $iface->display_name;
        $title = ($level === 'critical' ? 'Uplink KRITIS: ' : 'Uplink padat: ') . $name . ' ' . round($pct) . '%';
        $body = sprintf('Rata-rata %d menit terakhir %s dari kapasitas %d Mbps (%s%%). Router: %s%s.',
            $minutes, UplinkTraffic::formatBps($avgLoad), (int) $iface->capacity_mbps, number_format($pct, 1, ',', '.'),
            $iface->router?->name ?? '-', $iface->pop ? ', POP ' . $iface->pop->name : '');

        $iface->forceFill(['last_alert_level' => $level, 'last_alert_date' => $today])->save();
        self::notifyStaff($title, $body, (int) $iface->id);
        self::notifyWa($title, $body);
        return true;
    }

    private static function notifyStaff(string $title, string $body, int $interfaceId): int
    {
        $url = Route::has('traffic.show') ? route('traffic.show', $interfaceId)
            : (Route::has('traffic-setup.index') ? route('traffic-setup.index') : null);
        $sent = 0;
        foreach (self::staffIds() as $uid) {
            try {
                $n = new StaffNotification();
                $n->setConnection(CompanyContext::CONNECTION_A);
                $n->forceFill(['user_id' => $uid, 'type' => self::STAFF_NOTIF_TYPE, 'title' => mb_substr($title, 0, 190),
                    'body' => mb_substr($body, 0, 500), 'url' => $url])->save();
                $sent++;
            } catch (\Throwable $e) {
                Log::info('[Traffic] notifikasi staf gagal: ' . $e->getMessage());
            }
        }
        return $sent;
    }

    private static function notifyWa(string $title, string $body): int
    {
        $numbers = OwnerReport::parseNumbers(UplinkTraffic::waNumbersRaw());
        if (!$numbers || !OwnerReport::waReady()) return 0;
        $msg = '*Peringatan Trafik Uplink*' . "\n" . $title . "\n" . $body . "\n" . now()->format('d/m/Y H:i');
        $sent = 0;
        $wa = app(WhatsappService::class);
        foreach (array_slice($numbers, 0, 20) as $n) {
            try {
                if ($wa->send($n, $msg)) $sent++;
            } catch (\Throwable $e) {
                Log::warning("[Traffic] WA peringatan {$n} gagal: " . $e->getMessage());
            }
        }
        return $sent;
    }

    /** User aktif ber-izin Setup/Dasbor Trafik Uplink + Administrator (RBAC di mysql). */
    public static function staffIds(): array
    {
        $ids = [];
        $original = DB::getDefaultConnection();
        try {
            DB::setDefaultConnection(CompanyContext::CONNECTION_A);
            foreach ([self::PERMISSION, self::DASHBOARD_PERMISSION] as $perm) {
                try {
                    $ids = array_merge($ids, User::permission($perm)->where('is_active', true)->pluck('id')->all());
                } catch (\Throwable) {}
            }
            try {
                $ids = array_merge($ids, User::role(['Administrator'])->where('is_active', true)->pluck('id')->all());
            } catch (\Throwable) {}
        } finally {
            DB::setDefaultConnection($original);
        }
        return array_slice(array_values(array_unique(array_map('intval', $ids))), 0, 300);
    }

    // ── Rollup & retensi ────────────────────────────────────────────────────

    /**
     * Rollup jam-jam yang sudah selesai dari sampel mentah ke uplink_traffic_hourly (upsert, idempoten).
     * Mulai dari jam rollup terakhir (dihitung ulang) — dibatasi jendela retensi sampel mentah.
     */
    public static function rollup(?callable $log = null): array
    {
        $stats = ['interfaces' => 0, 'hours' => 0];
        if (!UplinkTraffic::ready()) return $stats;
        $end = now()->startOfHour();                              // eksklusif: jam berjalan belum di-rollup
        $floor = now()->subDays(UplinkTraffic::rawDays())->startOfHour();

        foreach (UplinkInterface::query()->orderBy('id')->pluck('id') as $id) {
            $last = UplinkTrafficHourly::query()->where('interface_id', $id)->max('hour');
            $start = $last ? Carbon::parse($last) : $floor->copy();
            if ($start->lessThan($floor)) $start = $floor->copy();
            if ($start->greaterThanOrEqualTo($end)) continue;

            $samples = UplinkTrafficSample::query()->where('interface_id', $id)
                ->where('sampled_at', '>=', $start)->where('sampled_at', '<', $end)
                ->orderBy('sampled_at')->get(['sampled_at', 'rx_bps', 'tx_bps']);
            if ($samples->isEmpty()) continue;

            $rows = [];
            foreach (UplinkTraffic::aggregateByHour($samples) as $agg) {
                $rows[] = [
                    'interface_id' => $id, 'hour' => $agg['hour']->format('Y-m-d H:00:00'),
                    'avg_rx_bps' => $agg['avg_rx_bps'], 'avg_tx_bps' => $agg['avg_tx_bps'],
                    'max_rx_bps' => $agg['max_rx_bps'], 'max_tx_bps' => $agg['max_tx_bps'],
                    'p95_rx_bps' => $agg['p95_rx_bps'], 'p95_tx_bps' => $agg['p95_tx_bps'], 'samples' => $agg['samples'],
                ];
            }
            foreach (array_chunk($rows, 500) as $chunk) {
                UplinkTrafficHourly::query()->upsert($chunk, ['interface_id', 'hour'],
                    ['avg_rx_bps', 'avg_tx_bps', 'max_rx_bps', 'max_tx_bps', 'p95_rx_bps', 'p95_tx_bps', 'samples']);
            }
            $stats['interfaces']++;
            $stats['hours'] += count($rows);
            $log && $log("[rollup] interface #{$id}: " . count($rows) . ' jam');
        }
        return $stats;
    }

    /** Hapus sampel mentah > traffic_raw_days dan rollup > traffic_hourly_days (bertahap). */
    public static function prune(): array
    {
        $out = ['raw' => 0, 'hourly' => 0];
        if (!UplinkTraffic::ready()) return $out;
        $rawCut = now()->subDays(UplinkTraffic::rawDays());
        $hourCut = now()->subDays(UplinkTraffic::hourlyDays());
        for ($i = 0; $i < 500; $i++) {
            $n = UplinkTrafficSample::query()->where('sampled_at', '<', $rawCut)->limit(5000)->delete();
            $out['raw'] += $n;
            if ($n < 5000) break;
        }
        for ($i = 0; $i < 200; $i++) {
            $n = UplinkTrafficHourly::query()->where('hour', '<', $hourCut)->limit(5000)->delete();
            $out['hourly'] += $n;
            if ($n < 5000) break;
        }
        return $out;
    }
}
