<?php

namespace App\Support\Features\Quality;

use App\Services\RadiusService;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Sumber data Kualitas Koneksi dari FreeRADIUS accounting (tabel radacct di koneksi `radius`,
 * dikonfigurasi RadiusService dari Setting grup "radius"). Satu server RADIUS dipakai bersama
 * perusahaan A & B (username PPPoE unik).
 *
 * Tidak pernah melempar: RADIUS nonaktif → available()=false; server gagal → null dan ditandai
 * "down" selama DOWN_SECONDS supaya halaman berikutnya tidak menunggu timeout konek lagi.
 */
class RadiusQualitySource implements QualityDataSource
{
    public const DOWN_KEY = 'quality.radius_down';
    public const DOWN_SECONDS = 60;
    public const MAX_ROWS = 3000;

    public function __construct(private RadiusService $radius) {}

    public function available(): bool
    {
        try {
            if (!$this->radius->enabled()) return false;
            return !Cache::get(self::DOWN_KEY);
        } catch (\Throwable) {
            return false;
        }
    }

    private function down(\Throwable $e, string $where): void
    {
        Log::warning("[Quality] RADIUS {$where}: " . $e->getMessage());
        try { Cache::put(self::DOWN_KEY, 1, self::DOWN_SECONDS); } catch (\Throwable) {}
    }

    /** Ekspresi SQL "sesi terbuka & segar" — sama dengan RadiusService::freshOpen() (jam server RADIUS). */
    private function freshExpr(): string
    {
        return '(acctstoptime IS NULL AND COALESCE(acctupdatetime, acctstarttime) >= DATE_SUB(NOW(), INTERVAL '
            . (int) RadiusService::SESSION_STALE_MINUTES . ' MINUTE)) AS is_fresh';
    }

    public function sessions(string $username, CarbonInterface $since): ?array
    {
        $username = trim($username);
        if ($username === '' || !$this->available()) return null;
        try {
            return $this->radius->connection()->table('radacct')
                ->where('username', $username)
                ->where(fn ($w) => $w->whereNull('acctstoptime')->orWhere('acctstoptime', '>=', $since->format('Y-m-d H:i:s')))
                ->orderByDesc('acctstarttime')->orderByDesc('radacctid')
                ->limit(self::MAX_ROWS)
                ->select('*')->selectRaw($this->freshExpr())
                ->get()->map(fn ($r) => (array) $r)->all();
        } catch (\Throwable $e) {
            $this->down($e, 'sessions');
            return null;
        }
    }

    public function stopCounts(CarbonInterface $since, int $min = 1, int $limit = 500): ?array
    {
        if (!$this->available()) return null;
        try {
            $rows = $this->radius->connection()->table('radacct')
                ->whereNotNull('acctstoptime')
                ->where('acctstoptime', '>=', $since->format('Y-m-d H:i:s'))
                ->whereNotNull('username')->where('username', '!=', '')
                ->groupBy('username')
                ->havingRaw('COUNT(*) >= ?', [max(1, $min)])
                ->orderByRaw('COUNT(*) DESC')
                ->limit(max(1, $limit))
                ->selectRaw('username, COUNT(*) AS c, MAX(acctstoptime) AS last_stop')
                ->get();
            $out = [];
            foreach ($rows as $r) {
                $out[(string) $r->username] = ['count' => (int) $r->c, 'last_stop' => $r->last_stop ? (string) $r->last_stop : null];
            }
            return $out;
        } catch (\Throwable $e) {
            $this->down($e, 'stopCounts');
            return null;
        }
    }

    public function offlineSince(CarbonInterface $since): ?array
    {
        if (!$this->available()) return null;
        try {
            $online = $this->radius->activeUsernames();
            if ($online === null) return null;
            $onlineSet = [];
            foreach ($online as $u) $onlineSet[mb_strtolower((string) $u)] = true;

            $rows = $this->radius->connection()->table('radacct')
                ->whereNotNull('acctstoptime')
                ->where('acctstoptime', '>=', $since->format('Y-m-d H:i:s'))
                ->whereNotNull('username')->where('username', '!=', '')
                ->groupBy('username')
                ->selectRaw('username, MAX(acctstoptime) AS last_stop')
                ->get();
            $out = [];
            foreach ($rows as $r) {
                $u = (string) $r->username;
                if (isset($onlineSet[mb_strtolower($u)])) continue;
                $out[$u] = (string) $r->last_stop;
            }
            return $out;
        } catch (\Throwable $e) {
            $this->down($e, 'offlineSince');
            return null;
        }
    }
}
