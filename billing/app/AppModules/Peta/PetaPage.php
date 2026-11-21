<?php

namespace App\AppModules\Peta;

use App\AppModules\AppPage;

/**
 * Dasar halaman peta native (Map Pelanggan, Peta Jaringan, Monitoring Lokasi Absensi).
 * Helper koordinat, batas titik dan lingkaran radius (garis poligon).
 */
abstract class PetaPage extends AppPage
{
    /** Batas marker pelanggan per halaman — sisanya disaring lewat filter (stats menyebut jumlah total). */
    public const MAX_CUSTOMERS = 3000;

    /** Koordinat valid → [lat, lng] float, selain itu null (kosong, bukan angka, 0/0, di luar rentang). */
    protected static function coord(mixed $lat, mixed $lng): ?array
    {
        if ($lat === null || $lng === null || $lat === '' || $lng === '') return null;
        if (!is_numeric($lat) || !is_numeric($lng)) return null;
        $lat = (float) $lat; $lng = (float) $lng;
        if (abs($lat) > 90 || abs($lng) > 180 || ($lat == 0.0 && $lng == 0.0)) return null;
        return [round($lat, 7), round($lng, 7)];
    }

    protected static function marker(array $c, string $title, ?string $subtitle, string $tone, ?string $icon = null, ?array $link = null): array
    {
        return array_filter([
            'lat' => $c[0], 'lng' => $c[1], 'title' => $title, 'subtitle' => $subtitle ?: null,
            'tone' => $tone, 'icon' => $icon, 'link' => $link,
        ], fn ($v) => $v !== null);
    }

    protected static function line(array $a, array $b, string $tone, ?string $label = null): array
    {
        return array_filter(['points' => [$a, $b], 'tone' => $tone, 'label' => $label], fn ($v) => $v !== null);
    }

    /** Lingkaran radius (meter) sebagai poligon tertutup — blok map tidak punya circle. */
    protected static function circle(array $c, float $meters, int $steps = 36): array
    {
        $pts = [];
        $dLat = $meters / 111320.0;
        $dLng = $meters / (111320.0 * max(cos(deg2rad($c[0])), 0.000001));
        for ($i = 0; $i <= $steps; $i++) {
            $t = 2 * M_PI * $i / $steps;
            $pts[] = [round($c[0] + $dLat * sin($t), 7), round($c[1] + $dLng * cos($t), 7)];
        }
        return $pts;
    }

    protected static function stat(string $label, int|float $value, ?string $icon = null, ?string $tone = null, ?string $hint = null, ?array $link = null): array
    {
        return array_filter(['label' => $label, 'value' => $value, 'display' => self::num($value), 'icon' => $icon, 'tone' => $tone, 'hint' => $hint, 'link' => $link],
            fn ($v) => $v !== null);
    }

    protected function boolFilter(string $key, bool $default): bool
    {
        $v = $this->filterValue($key, $default);
        return is_bool($v) ? $v : filter_var($v, FILTER_VALIDATE_BOOLEAN);
    }
}
