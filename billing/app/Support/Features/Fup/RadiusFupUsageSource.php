<?php

namespace App\Support\Features\Fup;

use App\Services\RadiusService;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;

/**
 * Counter sesi PPPoE dari FreeRADIUS accounting (radacct, koneksi `radius` — dipakai bersama A & B).
 * bytes = acctinputoctets + acctoutputoctets (+ gigawords × 2^32). Granularitas = interval
 * Interim-Update NAS: delta baru terlihat setelah NAS mengirim update accounting.
 */
class RadiusFupUsageSource implements FupUsageSource
{
    private const CHUNK = 500;

    public function __construct(private RadiusService $radius) {}

    public function available(): bool
    {
        try {
            return $this->radius->enabled();
        } catch (\Throwable) {
            return false;
        }
    }

    public function sessions(array $usernames, CarbonInterface $since): ?array
    {
        $usernames = array_values(array_unique(array_filter(array_map(fn ($u) => trim((string) $u), $usernames))));
        if (!$usernames || !$this->available()) return $usernames ? null : [];
        $out = [];
        try {
            $conn = $this->radius->connection();
            $hasGiga = null;
            foreach (array_chunk($usernames, self::CHUNK) as $chunk) {
                $rows = $conn->table('radacct')
                    ->whereIn('username', $chunk)
                    ->where(fn ($w) => $w->whereNull('acctstoptime')->orWhere('acctstoptime', '>=', $since->format('Y-m-d H:i:s')))
                    ->get();
                foreach ($rows as $r) {
                    $r = (array) $r;
                    $hasGiga ??= array_key_exists('acctinputgigawords', $r);
                    $in  = (int) ($r['acctinputoctets'] ?? 0)  + ($hasGiga ? (int) ($r['acctinputgigawords'] ?? 0) * 4294967296 : 0);
                    $outB = (int) ($r['acctoutputoctets'] ?? 0) + ($hasGiga ? (int) ($r['acctoutputgigawords'] ?? 0) * 4294967296 : 0);
                    $out[mb_strtolower((string) $r['username'])][] = [
                        'id'         => (string) ($r['radacctid'] ?? ($r['acctuniqueid'] ?? '')),
                        'bytes'      => max(0, $in + $outB),
                        'started_at' => isset($r['acctstarttime']) ? (string) $r['acctstarttime'] : null,
                    ];
                }
            }
        } catch (\Throwable $e) {
            Log::warning('[FUP] radacct: ' . $e->getMessage());
            return null;
        }
        return $out;
    }
}
