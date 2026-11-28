<?php

namespace App\Support\Features\Ipam;

/**
 * Helper rentang IPv4 untuk IPAM. Format sama dengan kolom ip_pools.ranges (dan
 * RadiusService::expandPoolRanges): "a-b", CIDR "x/nn", alamat tunggal, dipisah koma.
 * Dihitung sebagai interval [awal, akhir] (long) — TANPA mengekspansi tiap alamat,
 * jadi pool /16 tetap ringan. CIDR /1-/30 melewati alamat network & broadcast.
 */
final class IpRange
{
    /** @return array<int, array{0:int, 1:int}> interval terurut & digabung */
    public static function parse(?string $ranges): array
    {
        $out = [];
        foreach (array_filter(array_map('trim', explode(',', (string) $ranges))) as $entry) {
            if (str_contains($entry, '-')) {
                [$a, $b] = array_map('trim', explode('-', $entry, 2));
                $s = self::toLong($a);
                $e = self::toLong($b);
                if ($s === null || $e === null || $e < $s) continue;
                $out[] = [$s, $e];
            } elseif (str_contains($entry, '/')) {
                [$net, $mask] = explode('/', $entry, 2);
                $netL = self::toLong(trim($net));
                $mask = (int) trim($mask);
                if ($netL === null || $mask < 1 || $mask > 32) continue;
                $size = 1 << (32 - $mask);
                $base = $netL & (~($size - 1) & 0xFFFFFFFF);
                $out[] = $mask >= 31 ? [$base, $base + $size - 1] : [$base + 1, $base + $size - 2];
            } else {
                $ip = self::toLong($entry);
                if ($ip !== null) $out[] = [$ip, $ip];
            }
        }
        return self::merge($out);
    }

    /** Alamat IPv4 valid → long (0..2^32-1), selain itu null. */
    public static function toLong(?string $ip): ?int
    {
        $ip = trim((string) $ip);
        if ($ip === '' || filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) return null;
        $l = ip2long($ip);
        return $l === false ? null : ($l < 0 ? $l + 4294967296 : $l);
    }

    public static function toIp(int $long): string
    {
        return long2ip($long);
    }

    /** Jumlah alamat di interval. */
    public static function size(array $intervals): int
    {
        $n = 0;
        foreach ($intervals as [$s, $e]) $n += $e - $s + 1;
        return $n;
    }

    public static function contains(array $intervals, int $ip): bool
    {
        foreach ($intervals as [$s, $e]) {
            if ($ip >= $s && $ip <= $e) return true;
        }
        return false;
    }

    /** Dua kumpulan interval beririsan? Kembalikan jumlah alamat yang beririsan (0 = tidak). */
    public static function overlap(array $a, array $b): int
    {
        $n = 0;
        foreach ($a as [$s1, $e1]) {
            foreach ($b as [$s2, $e2]) {
                $s = max($s1, $s2);
                $e = min($e1, $e2);
                if ($s <= $e) $n += $e - $s + 1;
            }
        }
        return $n;
    }

    /**
     * Iterasi alamat di interval (maks. $cap alamat) — dipakai halaman detail pool.
     * @return \Generator<int, int>
     */
    public static function iterate(array $intervals, int $cap = 4096): \Generator
    {
        $i = 0;
        foreach ($intervals as [$s, $e]) {
            for ($ip = $s; $ip <= $e; $ip++) {
                if ($i++ >= $cap) return;
                yield $ip;
            }
        }
    }

    /** @param array<int, array{0:int,1:int}> $list */
    private static function merge(array $list): array
    {
        if (!$list) return [];
        usort($list, fn ($x, $y) => $x[0] <=> $y[0]);
        $out = [array_shift($list)];
        foreach ($list as [$s, $e]) {
            $last = &$out[count($out) - 1];
            if ($s <= $last[1] + 1) {
                $last[1] = max($last[1], $e);
            } else {
                $out[] = [$s, $e];
            }
            unset($last);
        }
        return $out;
    }
}
