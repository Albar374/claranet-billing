<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\UploadedFile;
use Illuminate\Http\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Trait untuk kompres + simpan foto upload dengan fallback robust.
 *
 * - Pakai GD library untuk kompres (resize ke max dimension, convert ke JPEG)
 * - Tulis ke temp file dulu lalu pindah via Storage facade
 *   → Laravel auto-handle pembuatan direktori + permission
 *   → Aman di hosting strict seperti aaPanel (open_basedir, owner mismatch)
 * - Fallback ke simpan file original tanpa kompres kalau GD gagal,
 *   supaya upload TIDAK pernah hilang
 *
 * Disk yang dipakai: selalu 'public' (private disk tidak kompatibel dengan aaPanel open_basedir)
 */
trait CompressesImageUpload
{
    /**
     * Universal store helper:
     *  - Kalau file adalah image (jpg/png/webp/gif) → kompres via compressAndStore()
     *  - Kalau bukan image (PDF, dll.) → simpan as-is ke disk yang sesuai
     *
     * Pakai ini sebagai pengganti `$file->store(...)` langsung supaya semua upload
     * otomatis ter-kompres saat applicable tapi tetap aman untuk file non-image.
     *
     * @param  UploadedFile  $file
     * @param  string        $folder
     * @param  string|null   $disk         Default: 'public'
     * @param  int           $maxDimension Untuk image saja
     * @param  int           $quality      Untuk image saja
     * @return string                       Path relatif terhadap disk
     */
    protected function storeUpload(
        UploadedFile $file,
        string $folder,
        ?string $disk = 'public',
        int $maxDimension = 1600,
        int $quality = 80
    ): string {
        if (!$file->isValid()) {
            throw new \RuntimeException('File upload tidak valid: ' . $file->getErrorMessage());
        }

        $disk = $disk ?: 'public';
        $mime = strtolower((string) $file->getMimeType());

        // Image → kompres
        if (str_starts_with($mime, 'image/') && $mime !== 'image/svg+xml') {
            return $this->compressAndStore($file, $folder, $maxDimension, $quality, $disk);
        }

        // Non-image (PDF, dll.) → simpan as-is, tapi tetap rename untuk hindari konflik & secure name
        $ext = strtolower($file->getClientOriginalExtension() ?: 'bin');
        $name = Str::random(40) . '.' . $ext;
        Storage::disk($disk)->putFileAs($folder, $file, $name);
        return $folder . '/' . $name;
    }

    /**
     * Simpan foto upload dengan kompres + resize. Return path relatif terhadap disk.
     *
     * @param  UploadedFile  $file
     * @param  string        $folder       Mis: "prospects/ktp", "ktp", "customer-requests/field-photos"
     * @param  int           $maxDimension Resize jika dimensi > nilai ini (default 1200)
     * @param  int           $quality      JPEG quality 0-100 (default 75)
     * @param  string|null   $disk         Override disk. Default: 'public'.
     * @return string                       Path relatif (mis: "prospects/ktp/abcdef.jpg")
     * @throws \RuntimeException kalau upload TIDAK valid (bahkan fallback tidak bisa save)
     */
    protected function compressAndStore(
        UploadedFile $file,
        string $folder,
        int $maxDimension = 1200,
        int $quality = 75,
        ?string $disk = null
    ): string {
        if (!$file->isValid()) {
            throw new \RuntimeException("File upload tidak valid: " . $file->getErrorMessage());
        }

        // Selalu pakai public disk — private disk tidak bisa ditulis di aaPanel (open_basedir)
        if ($disk === null) {
            $disk = 'public';
        }

        $extension = strtolower($file->getClientOriginalExtension() ?: 'jpg');
        $extension = in_array($extension, ['jpg','jpeg','png','webp']) ? $extension : 'jpg';
        $baseName  = Str::random(40);
        $filename  = $baseName . '.' . $extension;

        // ── Fallback: simpan file original tanpa kompres ────────────────────
        $storeOriginal = function () use ($file, $disk, $folder, $filename): string {
            $result = Storage::disk($disk)->putFileAs($folder, $file, $filename);
            $path = $folder . '/' . $filename;
            // Verifikasi file benar-benar ada — putFileAs kadang return false/empty
            // di hosting strict (permission/open_basedir).
            if ($result === false || !Storage::disk($disk)->exists($path)) {
                $absRoot = Storage::disk($disk)->path('');
                Log::error("storeOriginal: gagal tulis ke disk='{$disk}' path='{$path}' root='{$absRoot}'. Cek permission folder & open_basedir.");
                throw new \RuntimeException("Gagal menyimpan file (disk={$disk} path={$path}). Periksa permission folder storage atau open_basedir.");
            }
            return $path;
        };

        // GD library tidak ada → fallback langsung
        if (!extension_loaded('gd')) {
            Log::warning("compressAndStore: GD extension tidak tersedia, simpan original.");
            return $storeOriginal();
        }

        try {
            $imageInfo = @getimagesize($file->getRealPath());
            if (!is_array($imageInfo)) {
                Log::warning("compressAndStore: getimagesize gagal, simpan original.");
                return $storeOriginal();
            }
            [$origW, $origH, $type] = $imageInfo;
            if ($origW < 1 || $origH < 1) return $storeOriginal();

            // ── Guard OOM (cegah HTTP 500 pada foto resolusi tinggi) ─────────────
            // GD memuat SELURUH bitmap ke memori (≈ W×H×4–5 byte, TAK peduli ukuran
            // file terkompres). Foto kamera HP (12–48 MP) bisa jauh melewati
            // memory_limit → "Allowed memory size exhausted" = FATAL error yang TIDAK
            // bisa ditangkap try/catch → 500. Maka:
            //   1) hitung perkiraan memori puncak (src + dest + flatten PNG),
            //   2) naikkan memory_limit sementara bila kurang,
            //   3) bila tetap kurang (ini_set diblokir) / gambar ekstrem → simpan
            //      original tanpa GD (tetap tersimpan, TIDAK crash).
            @set_time_limit(120);
            $needBytes = (int) ((float) $origW * (float) $origH * 12) + 48 * 1024 * 1024;
            $capBytes  = 1024 * 1024 * 1024; // 1 GB — batas aman kompres via GD
            if ($needBytes > $capBytes) {
                Log::warning("compressAndStore: gambar {$origW}x{$origH} butuh ~" . (int) round($needBytes / 1048576) . "MB (>1GB), simpan original.");
                return $storeOriginal();
            }
            $curBytes = $this->memoryLimitBytes();
            if ($curBytes !== -1 && $curBytes < $needBytes) {
                @ini_set('memory_limit', (int) ceil($needBytes / 1048576) . 'M');
                $curBytes = $this->memoryLimitBytes();
                // ini_set bisa diblokir hosting → kalau limit masih kurang, jangan paksa
                // GD (mencegah fatal OOM); simpan original sebagai gantinya.
                if ($curBytes !== -1 && $curBytes < $needBytes) {
                    Log::warning("compressAndStore: memory_limit " . (int) round($curBytes / 1048576) . "MB < butuh " . (int) round($needBytes / 1048576) . "MB & tak bisa dinaikkan, simpan original.");
                    return $storeOriginal();
                }
            }

            $src = match ($type) {
                IMAGETYPE_JPEG => @imagecreatefromjpeg($file->getRealPath()),
                IMAGETYPE_PNG  => @imagecreatefrompng($file->getRealPath()),
                IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($file->getRealPath()) : false,
                default        => @imagecreatefromstring(@file_get_contents($file->getRealPath())),
            };
            if (!$src) {
                Log::warning("compressAndStore: imagecreatefrom* gagal type={$type}, simpan original.");
                return $storeOriginal();
            }

            // PNG → JPEG: flatten transparency dengan latar putih
            if ($type === IMAGETYPE_PNG) {
                $bg = imagecreatetruecolor($origW, $origH);
                imagefill($bg, 0, 0, imagecolorallocate($bg, 255, 255, 255));
                imagecopy($bg, $src, 0, 0, 0, 0, $origW, $origH);
                imagedestroy($src);
                $src = $bg;
            }

            // Resize jika perlu
            if ($origW > $maxDimension || $origH > $maxDimension) {
                $ratio  = min($maxDimension / $origW, $maxDimension / $origH);
                $newW   = (int) round($origW * $ratio);
                $newH   = (int) round($origH * $ratio);
                $canvas = imagecreatetruecolor($newW, $newH);
                imagecopyresampled($canvas, $src, 0, 0, 0, 0, $newW, $newH, $origW, $origH);
                imagedestroy($src);
                $src = $canvas;
            }

            // Tulis JPEG ke temp file → pindah via Storage facade
            $tmp = tempnam(sys_get_temp_dir(), 'img_');
            if (!$tmp) {
                imagedestroy($src);
                Log::warning("compressAndStore: tempnam gagal, simpan original.");
                return $storeOriginal();
            }
            $tmpJpg = $tmp . '.jpg';
            @rename($tmp, $tmpJpg);

            if (!@imagejpeg($src, $tmpJpg, $quality)) {
                imagedestroy($src);
                @unlink($tmpJpg);
                Log::warning("compressAndStore: imagejpeg gagal, simpan original.");
                return $storeOriginal();
            }
            imagedestroy($src);

            $finalName = $baseName . '.jpg';
            $finalPath = $folder . '/' . $finalName;
            try {
                $ok = Storage::disk($disk)->putFileAs($folder, new File($tmpJpg), $finalName);
            } finally {
                if (is_file($tmpJpg)) @unlink($tmpJpg);
            }
            // Verifikasi file benar-benar tersimpan; kalau tidak, fallback ke storeOriginal.
            if ($ok === false || !Storage::disk($disk)->exists($finalPath)) {
                $absRoot = Storage::disk($disk)->path('');
                Log::error("compressAndStore: putFileAs gagal disk='{$disk}' path='{$finalPath}' root='{$absRoot}'. Coba fallback original.");
                return $storeOriginal();
            }
            return $finalPath;
        } catch (\Throwable $e) {
            Log::error("compressAndStore exception: " . $e->getMessage());
            return $storeOriginal();
        }
    }

    /**
     * memory_limit PHP dalam byte. -1 = unlimited. Parse suffix G/M/K.
     */
    protected function memoryLimitBytes(): int
    {
        $v = trim((string) ini_get('memory_limit'));
        if ($v === '' || $v === '-1') return -1;
        $num  = (int) $v;
        $unit = strtolower(substr($v, -1));
        return match ($unit) {
            'g'     => $num * 1024 * 1024 * 1024,
            'm'     => $num * 1024 * 1024,
            'k'     => $num * 1024,
            default => (int) $v,
        };
    }
}
