<?php

namespace App\Support\Features\Fup;

use Carbon\CarbonInterface;

/**
 * Sumber counter sesi untuk meteran FUP (default: RADIUS radacct — RadiusFupUsageSource).
 * Dapat ditukar lewat container (`app()->instance(FupUsageSource::class, ...)`) — dipakai tes.
 * Semua metode WAJIB mengembalikan null (bukan melempar) bila sumber tidak tersedia.
 */
interface FupUsageSource
{
    public function available(): bool;

    /**
     * Sesi yang masih terbuka atau berakhir sejak $since, untuk banyak username sekaligus.
     * @param  string[]  $usernames
     * @return array<string, array<int, array{id:string, bytes:int, started_at:?string}>>|null
     *         username (lowercase) → daftar sesi; bytes = total upload + download sesi itu sejauh ini.
     */
    public function sessions(array $usernames, CarbonInterface $since): ?array;
}
