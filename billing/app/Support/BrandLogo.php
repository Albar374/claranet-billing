<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/**
 * Pembuat logo mark + favicon sederhana untuk brand server (dipakai `brand:apply --logo-text`):
 * kotak membulat berwarna brand dengan teks singkat (maks. 4 huruf) di tengah.
 *
 * Dengan PHP GD (terpasang di Dockerfile) → PNG 512×512 (logos/) + PNG 64×64 (favicons/).
 * Tanpa GD → SVG (logos/ & favicons/); storage_url()/brand_logo_path() dan layout
 * hanya memakai <img>/<link rel=icon>, jadi SVG tetap tampil.
 * File disimpan di disk `public` dengan nama unik (cache browser ikut berganti).
 */
class BrandLogo
{
    public const LOGO_SIZE    = 512;
    public const FAVICON_SIZE = 64;

    /** Font TrueType yang dicoba berurutan (dompdf membawa DejaVu). */
    public static function fontCandidates(): array
    {
        return [
            base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans-Bold.ttf'),
            '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
            '/usr/share/fonts/dejavu/DejaVuSans-Bold.ttf',
            '/usr/share/fonts/TTF/DejaVuSans-Bold.ttf',
        ];
    }

    /** Teks logo: huruf/angka saja, kapital, maks. 4 karakter. */
    public static function normalizeText(string $text): string
    {
        $t = strtoupper(preg_replace('/[^A-Za-z0-9]+/', '', $text));
        return substr($t, 0, 4);
    }

    /** #RGB / #RRGGBB → [r,g,b] atau null bila tidak valid. */
    public static function parseColor(?string $hex): ?array
    {
        $hex = ltrim(trim((string) $hex), '#');
        if (preg_match('/^[0-9a-fA-F]{3}$/', $hex)) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        if (!preg_match('/^[0-9a-fA-F]{6}$/', $hex)) {
            return null;
        }
        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }

    public static function gdAvailable(): bool
    {
        return function_exists('imagecreatetruecolor') && function_exists('imagepng');
    }

    /**
     * Buat & simpan logo + favicon. Kembalian: ['logo' => path, 'favicon' => path, 'format' => png|svg].
     *
     * @param  bool|null  $useGd  null = otomatis (GD bila ada); false = paksa SVG (untuk tes).
     */
    public static function generate(string $text, string $color, string $slug = 'brand', ?bool $useGd = null): array
    {
        $text = self::normalizeText($text);
        if ($text === '') {
            throw new \InvalidArgumentException('Teks logo kosong (hanya huruf/angka).');
        }
        $rgb = self::parseColor($color);
        if ($rgb === null) {
            throw new \InvalidArgumentException("Warna tidak valid: {$color}");
        }
        $slug  = trim(preg_replace('/[^a-z0-9-]+/', '', strtolower($slug)), '-') ?: 'brand';
        $stamp = date('YmdHis');
        $disk  = Storage::disk('public');

        if (($useGd ?? self::gdAvailable()) && self::gdAvailable()) {
            $logo = self::renderPng($text, $rgb, self::LOGO_SIZE);
            $fav  = self::downscalePng($logo, self::FAVICON_SIZE);
            $logoPath = "logos/brand-{$slug}-{$stamp}.png";
            $favPath  = "favicons/brand-{$slug}-{$stamp}.png";
            $disk->put($logoPath, self::pngBytes($logo));
            $disk->put($favPath, self::pngBytes($fav));
            return ['logo' => $logoPath, 'favicon' => $favPath, 'format' => 'png'];
        }

        $svg = self::svg($text, $rgb);
        $logoPath = "logos/brand-{$slug}-{$stamp}.svg";
        $favPath  = "favicons/brand-{$slug}-{$stamp}.svg";
        $disk->put($logoPath, $svg);
        $disk->put($favPath, $svg);
        return ['logo' => $logoPath, 'favicon' => $favPath, 'format' => 'svg'];
    }

    /** Warna teks kontras: putih untuk latar gelap, abu tua untuk latar terang. */
    private static function textRgb(array $rgb): array
    {
        $lum = (0.299 * $rgb[0] + 0.587 * $rgb[1] + 0.114 * $rgb[2]) / 255;
        return $lum > 0.6 ? [17, 24, 39] : [255, 255, 255];
    }

    private static function renderPng(string $text, array $rgb, int $size)
    {
        $im = imagecreatetruecolor($size, $size);
        imagealphablending($im, false);
        imagesavealpha($im, true);
        imagefilledrectangle($im, 0, 0, $size - 1, $size - 1, imagecolorallocatealpha($im, 0, 0, 0, 127));
        imagealphablending($im, true);

        // Kotak membulat.
        $bg = imagecolorallocate($im, $rgb[0], $rgb[1], $rgb[2]);
        $r  = (int) round($size * 0.1875);
        imagefilledrectangle($im, $r, 0, $size - 1 - $r, $size - 1, $bg);
        imagefilledrectangle($im, 0, $r, $size - 1, $size - 1 - $r, $bg);
        foreach ([[$r, $r], [$size - 1 - $r, $r], [$r, $size - 1 - $r], [$size - 1 - $r, $size - 1 - $r]] as [$cx, $cy]) {
            imagefilledellipse($im, $cx, $cy, $r * 2, $r * 2, $bg);
        }

        [$tr, $tg, $tb] = self::textRgb($rgb);
        $fg = imagecolorallocate($im, $tr, $tg, $tb);
        $maxW = $size * 0.74;
        $maxH = $size * (strlen($text) <= 2 ? 0.46 : 0.36);

        $font = null;
        if (function_exists('imagettftext')) {
            foreach (self::fontCandidates() as $f) {
                if (is_file($f)) { $font = $f; break; }
            }
        }

        if ($font) {
            $pt = 100.0;
            $box = imagettfbbox($pt, 0, $font, $text);
            $w = abs($box[2] - $box[0]);
            $h = abs($box[1] - $box[7]);
            $pt = $pt * min($maxW / max(1, $w), $maxH / max(1, $h));
            $box = imagettfbbox($pt, 0, $font, $text);
            $w = $box[2] - $box[0];
            $h = $box[1] - $box[7];
            $x = (int) round(($size - $w) / 2 - $box[0]);
            $y = (int) round(($size - $h) / 2 - $box[7]);
            imagettftext($im, $pt, 0, $x, $y, $fg, $font, $text);
        } else {
            // Tanpa FreeType/font: huruf bawaan GD diperbesar (nearest-neighbour, tetap tajam).
            $fw = imagefontwidth(5) * strlen($text);
            $fh = imagefontheight(5);
            $small = imagecreatetruecolor($fw, $fh);
            imagealphablending($small, false);
            imagesavealpha($small, true);
            imagefilledrectangle($small, 0, 0, $fw - 1, $fh - 1, imagecolorallocatealpha($small, 0, 0, 0, 127));
            imagestring($small, 5, 0, 0, $text, imagecolorallocate($small, $tr, $tg, $tb));
            $scale = min($maxW / $fw, $maxH / $fh);
            $dw = (int) round($fw * $scale);
            $dh = (int) round($fh * $scale);
            imagecopyresized($im, $small, (int) (($size - $dw) / 2), (int) (($size - $dh) / 2), 0, 0, $dw, $dh, $fw, $fh);
        }
        return $im;
    }

    private static function downscalePng($src, int $size)
    {
        $dst = imagecreatetruecolor($size, $size);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagefilledrectangle($dst, 0, 0, $size - 1, $size - 1, imagecolorallocatealpha($dst, 0, 0, 0, 127));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $size, $size, imagesx($src), imagesy($src));
        return $dst;
    }

    private static function pngBytes($im): string
    {
        ob_start();
        imagepng($im, null, 9);
        return (string) ob_get_clean();
    }

    public static function svg(string $text, array $rgb): string
    {
        $text = self::normalizeText($text);
        [$tr, $tg, $tb] = self::textRgb($rgb);
        $bg = sprintf('#%02x%02x%02x', $rgb[0], $rgb[1], $rgb[2]);
        $fg = sprintf('#%02x%02x%02x', $tr, $tg, $tb);
        $fs = strlen($text) <= 2 ? 240 : (strlen($text) === 3 ? 190 : 150);
        return '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<svg xmlns="http://www.w3.org/2000/svg" width="512" height="512" viewBox="0 0 512 512">'
            . '<rect width="512" height="512" rx="96" ry="96" fill="' . $bg . '"/>'
            . '<text x="256" y="256" dy=".35em" text-anchor="middle" fill="' . $fg . '" '
            . 'font-family="DejaVu Sans, Arial, Helvetica, sans-serif" font-weight="700" font-size="' . $fs . '">'
            . htmlspecialchars($text, ENT_XML1) . '</text></svg>' . "\n";
    }
}
