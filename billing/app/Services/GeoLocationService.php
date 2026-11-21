<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Resolusi lokasi perkiraan dari alamat IP (geolokasi).
 *
 * Dipakai oleh ActivityLogger untuk menandai lokasi pada setiap log (login,
 * perubahan data, dll). Sifat:
 *  - FAIL-SAFE: error/timeout/tak ada internet → null (logging tak boleh gagal).
 *  - CACHED per-IP 24 jam → hemat kuota API & cepat (hanya 1 lookup/IP/hari).
 *  - IP privat/localhost → "Jaringan Lokal" tanpa memanggil API.
 *
 * Memakai layanan gratis ip-api.com (tanpa API key). Bila ingin ganti provider,
 * cukup ubah di method resolve().
 */
class GeoLocationService
{
    public static function lookup(?string $ip): ?string
    {
        $ip = trim((string) $ip);
        if ($ip === '') return null;

        // IP lokal / privat → tak perlu panggil API.
        if (self::isPrivate($ip)) return 'Jaringan Lokal';

        return Cache::remember("geoip.$ip", now()->addHours(24), function () use ($ip) {
            return self::resolve($ip);
        });
    }

    /**
     * Reverse geocode koordinat GPS → nama tempat terbaca (mis. "Kel. X, Kec. Y, Kota Z").
     * Cached per-koordinat (dibulatkan) 24 jam, fail-safe (gagal → null).
     * Memakai Nominatim OpenStreetMap (gratis; wajib User-Agent).
     */
    public static function reverseLookup(float $lat, float $lng): ?string
    {
        $key = 'geogps.' . round($lat, 4) . ',' . round($lng, 4);
        return Cache::remember($key, now()->addHours(24), function () use ($lat, $lng) {
            try {
                $res = Http::timeout(3)
                    ->withHeaders(['User-Agent' => 'RGL-Billing/1.0 (tracking)'])
                    ->get('https://nominatim.openstreetmap.org/reverse', [
                        'format' => 'jsonv2', 'lat' => $lat, 'lon' => $lng,
                        'zoom' => 16, 'addressdetails' => 1, 'accept-language' => 'id',
                    ]);
                if (!$res->ok()) return null;
                $d = $res->json();
                $name = $d['display_name'] ?? null;
                return $name ? mb_substr($name, 0, 150) : null;
            } catch (\Throwable $e) {
                return null;
            }
        });
    }

    private static function resolve(string $ip): ?string
    {
        try {
            $res = Http::timeout(2)->get("http://ip-api.com/json/{$ip}", [
                'fields' => 'status,country,countryCode,regionName,city',
                'lang'   => 'id',
            ]);
            if (!$res->ok()) return null;
            $d = $res->json();
            if (($d['status'] ?? '') !== 'success') return null;

            $parts = array_filter([
                $d['city']       ?? null,
                $d['regionName'] ?? null,
                $d['countryCode'] ?? ($d['country'] ?? null),
            ]);
            $loc = implode(', ', $parts);
            return $loc !== '' ? mb_substr($loc, 0, 150) : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    private static function isPrivate(string $ip): bool
    {
        if ($ip === '127.0.0.1' || $ip === '::1' || strtolower($ip) === 'localhost') return true;
        // filter_var mengembalikan false bila IP dalam rentang privat/reserved.
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false
            && filter_var($ip, FILTER_VALIDATE_IP) !== false;
    }
}
