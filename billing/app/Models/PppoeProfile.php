<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PppoeProfile extends Model
{
    protected $fillable = [
        'reseller_id',
        'name', 'rate_limit_up', 'rate_limit_down',
        'burst_limit_up', 'burst_limit_down',
        'burst_threshold_up', 'burst_threshold_down',
        'burst_time',
        'priority', 'limit_at_up', 'limit_at_down',
        'local_address', 'remote_address',
        'dns_1', 'dns_2',
        'session_timeout', 'idle_timeout',
        'description', 'is_active', 'mikrotik_ids',
    ];

    protected $casts = ['is_active' => 'boolean', 'mikrotik_ids' => 'array'];

    // DNS default — fallback kalau dns_1 / dns_2 kosong di DB.
    public const DEFAULT_DNS_1 = '103.250.14.251';
    public const DEFAULT_DNS_2 = '103.250.14.252';

    /** Effective DNS 1 — fallback ke default kalau kosong. */
    public function effectiveDns1(): string
    {
        return trim((string) $this->dns_1) ?: self::DEFAULT_DNS_1;
    }

    /** Effective DNS 2 — fallback ke default kalau kosong. */
    public function effectiveDns2(): string
    {
        return trim((string) $this->dns_2) ?: self::DEFAULT_DNS_2;
    }

    /**
     * Format dns-server untuk dikirim ke MikroTik `/ppp/profile`.
     * Selalu return non-empty string (pakai default kalau DB kosong).
     */
    public function effectiveDnsServer(): string
    {
        return $this->effectiveDns1() . ',' . $this->effectiveDns2();
    }

    public function reseller() { return $this->belongsTo(\App\Models\Reseller::class); }

    /**
     * Resolve profile by name DISCOPE ke pemilik paket/pelanggan, supaya sync PPPoE
     * tidak salah mengambil profile bernama sama milik scope lain (mis. profile reseller
     * untuk paket ISP, atau sebaliknya).
     *
     * - ISP / admin  : $resellerId = null  → hanya profile dengan reseller_id NULL.
     * - Reseller (N) : utamakan profile milik reseller N; kalau tidak ada, fallback ke
     *   profile official global (reseller_id NULL) — paket reseller official memang refer
     *   profile ISP.
     *
     * Penting: `where('reseller_id', null)` di SQL = `reseller_id = NULL` (tidak pernah
     * match), jadi cabang NULL wajib pakai whereNull.
     */
    public static function resolveByName(string $name, ?int $resellerId = null): ?self
    {
        $scoped = static::where('name', $name)
            ->when(
                $resellerId,
                fn ($q) => $q->where('reseller_id', $resellerId),
                fn ($q) => $q->whereNull('reseller_id')
            )
            ->first();

        if ($scoped) return $scoped;

        // Paket reseller boleh memakai profile official global sebagai fallback.
        return $resellerId
            ? static::where('name', $name)->whereNull('reseller_id')->first()
            : null;
    }

    /**
     * Hard-block delete untuk profile sistem bernama "ISOLIR" — wajib ada di
     * semua MikroTik untuk skema isolir pelanggan.
     */
    protected static function booted(): void
    {
        static::deleting(function (self $profile) {
            if (\App\Services\IsolirSyncService::isIsolirName((string) $profile->name)) {
                throw new \RuntimeException("Profile \"{$profile->name}\" adalah profile sistem dan tidak boleh dihapus.");
            }
        });

        static::updating(function (self $profile) {
            // Jaga nama ISOLIR tetap "ISOLIR" — tidak boleh di-rename
            if ($profile->isDirty('name') && \App\Services\IsolirSyncService::isIsolirName((string) $profile->getOriginal('name'))) {
                $profile->name = $profile->getOriginal('name');
            }
        });
    }

    /**
     * Build the full Mikrotik rate-limit string.
     *
     * Format (positional — later fields require all prior fields):
     *   max_rx/tx [burst_rx/tx [thresh_rx/tx [bursttime [priority [limitAt_rx/tx]]]]]
     *
     * Any section after max-limit that needs to be "skipped" uses 0.
     */
    public function getRateLimitAttribute(): string
    {
        $base = "{$this->rate_limit_up}/{$this->rate_limit_down}";

        $hasBurst    = $this->burst_limit_up || $this->burst_limit_down;
        $hasPriority = !is_null($this->priority);
        $hasLimitAt  = $this->limit_at_up || $this->limit_at_down;

        // Burst section (required placeholder if priority or limit-at is set)
        if ($hasBurst || $hasPriority || $hasLimitAt) {
            $bUp   = $this->burst_limit_up       ?: '0';
            $bDown = $this->burst_limit_down     ?: '0';
            $tUp   = $this->burst_threshold_up   ?: '0';
            $tDown = $this->burst_threshold_down ?: '0';
            $bt    = $this->burst_time           ?: '0';
            $base .= " {$bUp}/{$bDown} {$tUp}/{$tDown} {$bt}/{$bt}";
        }

        // Priority (required placeholder if limit-at is set)
        if ($hasPriority || $hasLimitAt) {
            $base .= ' ' . ($this->priority ?? 8);
        }

        // Limit-at (guaranteed minimum rate)
        if ($hasLimitAt) {
            $laUp   = $this->limit_at_up   ?: '0';
            $laDown = $this->limit_at_down ?: '0';
            $base  .= " {$laUp}/{$laDown}";
        }

        return $base;
    }
}
