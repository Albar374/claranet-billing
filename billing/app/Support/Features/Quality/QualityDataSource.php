<?php

namespace App\Support\Features\Quality;

use Carbon\CarbonInterface;

/**
 * Sumber data accounting sesi PPPoE untuk Kualitas Koneksi (default: RADIUS radacct).
 * Dapat ditukar lewat container (`app()->instance(QualityDataSource::class, ...)`) — dipakai tes.
 *
 * Kontrak baris sesi (array asosiatif, kolom gaya radacct; kolom opsional boleh tidak ada):
 *   acctstarttime, acctstoptime (null = sesi terbuka), acctupdatetime, acctsessiontime,
 *   acctinputoctets, acctoutputoctets, acctinputgigawords, acctoutputgigawords,
 *   acctterminatecause, is_fresh (0/1 — sesi terbuka & masih segar menurut jam server RADIUS).
 *
 * Semua metode WAJIB mengembalikan null (bukan melempar) bila sumber tidak tersedia.
 */
interface QualityDataSource
{
    /** Sumber aktif & bisa dipakai? */
    public function available(): bool;

    /**
     * Sesi satu username yang masih terbuka atau berakhir sejak $since (terbaru dulu).
     * @return array<int, array<string, mixed>>|null
     */
    public function sessions(string $username, CarbonInterface $since): ?array;

    /**
     * Jumlah sesi yang BERAKHIR sejak $since per username (hanya yang >= $min), terbanyak dulu.
     * @return array<string, array{count:int, last_stop:?string}>|null
     */
    public function stopCounts(CarbonInterface $since, int $min = 1, int $limit = 500): ?array;

    /**
     * Username yang sesi terakhirnya berakhir sejak $since dan kini TIDAK punya sesi segar.
     * @return array<string, string>|null  username → waktu stop terakhir
     */
    public function offlineSince(CarbonInterface $since): ?array;
}
