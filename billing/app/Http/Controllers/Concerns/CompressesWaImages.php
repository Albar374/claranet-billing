<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Kompres & simpan gambar chat WhatsApp ke storage publik.
 *
 * Strategi: resize ke sisi maks 1600px (bila lebih besar) lalu encode WebP q82.
 * WebP q82 ~ setara kualitas visual JPEG q90 tapi ukuran jauh lebih kecil, tanpa
 * degradasi yang terlihat. Fallback ke JPEG bila WebP tak didukung / gambar gagal
 * di-decode (mis. animasi GIF) — dalam kasus itu simpan biner asli apa adanya.
 *
 * Dipakai bersama oleh inbound (WaInboundController) & outbound (WabaChatController).
 */
trait CompressesWaImages
{
    /** Batas sisi terpanjang (px). Cukup tajam untuk chat, hemat ukuran. */
    protected int $waImgMaxSide = 1600;

    /** Kualitas WebP (0-100). 82 = sweet spot kualitas vs ukuran. */
    protected int $waImgQuality = 82;

    /**
     * Kompres biner gambar → simpan ke disk 'public' → balikan metadata.
     *
     * @return array{path:string,url:string,mime:string} path relatif, url relatif (/storage/...), mime hasil
     */
    protected function compressAndStoreWaImage(string $binary, string $sourceMime = 'image/jpeg'): array
    {
        $dir = 'wa-media/' . date('Y/m');

        // GIF (kemungkinan animasi) atau GD tak ada → simpan asli tanpa kompres.
        if ($sourceMime === 'image/gif' || !function_exists('imagecreatefromstring')) {
            return $this->storeRawWaImage($binary, $sourceMime, $dir);
        }

        $img = @imagecreatefromstring($binary);
        if ($img === false) {
            return $this->storeRawWaImage($binary, $sourceMime, $dir);
        }

        // Resize proporsional bila melebihi batas.
        $w = imagesx($img);
        $h = imagesy($img);
        $max = max($w, $h);
        if ($max > $this->waImgMaxSide) {
            $scale = $this->waImgMaxSide / $max;
            $nw = (int) round($w * $scale);
            $nh = (int) round($h * $scale);
            $resized = imagecreatetruecolor($nw, $nh);
            imagealphablending($resized, false);
            imagesavealpha($resized, true);
            imagecopyresampled($resized, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
            $img = $resized;
        }

        // Encode ke WebP bila didukung, else JPEG.
        $gd = function_exists('gd_info') ? gd_info() : [];
        if (!empty($gd['WebP Support']) && function_exists('imagewebp')) {
            $ext = 'webp';
            $mime = 'image/webp';
            ob_start();
            imagewebp($img, null, $this->waImgQuality);
            $out = ob_get_clean();
        } else {
            $ext = 'jpg';
            $mime = 'image/jpeg';
            ob_start();
            imagejpeg($img, null, $this->waImgQuality);
            $out = ob_get_clean();
        }

        // Kalau hasil kompres malah lebih besar dari asli (gambar kecil), pakai asli.
        if ($out === false || ($sourceMime !== 'image/webp' && strlen($out) >= strlen($binary))) {
            return $this->storeRawWaImage($binary, $sourceMime, $dir);
        }

        $path = $dir . '/' . Str::uuid()->toString() . '.' . $ext;
        Storage::disk('public')->put($path, $out);

        return ['path' => $path, 'url' => '/storage/' . $path, 'mime' => $mime];
    }

    /** Simpan biner asli tanpa kompres (fallback). */
    private function storeRawWaImage(string $binary, string $mime, string $dir): array
    {
        $ext = match ($mime) {
            'image/png'  => 'png',
            'image/webp' => 'webp',
            'image/gif'  => 'gif',
            default      => 'jpg',
        };
        $path = $dir . '/' . Str::uuid()->toString() . '.' . $ext;
        Storage::disk('public')->put($path, $binary);

        return ['path' => $path, 'url' => '/storage/' . $path, 'mime' => $mime];
    }
}
