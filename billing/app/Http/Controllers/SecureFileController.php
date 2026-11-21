<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Serves sensitive files (KTP, dokumen identitas) dengan auth check.
 * File disimpan di storage/app/private/* dan TIDAK dapat diakses langsung
 * lewat /storage/... atau /storage-file/... — hanya melalui controller ini.
 */
class SecureFileController extends Controller
{
    /**
     * Folder relatif yang diizinkan disajikan oleh controller ini.
     */
    private const ALLOWED_FOLDERS = ['ktp', 'prospects/ktp', 'prospects/rumah', 'customers/field-photos'];

    public function show(Request $request, string $path)
    {
        // ── 1. Validasi path tidak path-traversal ─────────────────────────────
        $folderOk = false;
        foreach (self::ALLOWED_FOLDERS as $f) {
            if (str_starts_with($path, $f . '/')) {
                $folderOk = true;
                break;
            }
        }
        if (!$folderOk) abort(404);

        // ── 2. Auth check: admin/staff (web) ATAU pemilik customer (portal) ─
        $authorized = false;

        if (Auth::guard('web')->check()) {
            // Semua staff yang login boleh lihat (sesuai kebijakan internal)
            $authorized = true;
        } elseif ($customerId = $request->session()->get('customer_portal_id')) {
            $customer = Customer::find($customerId);
            if ($customer && $customer->ktp_photo === $path) {
                $authorized = true;
            }
        } elseif ($apiUser = $request->user('customer')) {
            // Akses dari API customer (Sanctum) — hanya KTP miliknya sendiri
            if ($apiUser->ktp_photo === $path) {
                $authorized = true;
            }
        }

        if (!$authorized) abort(403);

        // ── 3. Sanitize path: cegah path-traversal walaupun folder sudah valid ──
        // Path tidak boleh mengandung ".." atau backslash setelah whitelist match.
        if (str_contains($path, '..') || str_contains($path, "\0")) abort(404);
        $path = ltrim($path, '/');

        // ── 4. Resolusi file: prioritas private disk, fallback ke public ─────
        // Gunakan Storage facade — lebih robust di hosting dengan open_basedir
        // restrictions yang menyebabkan realpath() return false.
        $disks = ['private', 'public'];
        foreach ($disks as $diskName) {
            try {
                $disk = \Illuminate\Support\Facades\Storage::disk($diskName);
                if (!$disk->exists($path)) continue;

                $absolute = $disk->path($path);
                if (!is_file($absolute) || !is_readable($absolute)) {
                    \Log::warning("SecureFile: {$path} exists in {$diskName} disk but not readable on filesystem ({$absolute})");
                    continue;
                }

                // Set Content-Type eksplisit dari ekstensi — `response()->file()`
                // kadang tidak set MIME tepat waktu, dan header `nosniff` di bawah
                // membuat browser menolak render bila content-type kosong/salah.
                $ext  = strtolower(pathinfo($absolute, PATHINFO_EXTENSION));
                $mime = match ($ext) {
                    'jpg', 'jpeg' => 'image/jpeg',
                    'png'         => 'image/png',
                    'gif'         => 'image/gif',
                    'webp'        => 'image/webp',
                    'pdf'         => 'application/pdf',
                    default       => @mime_content_type($absolute) ?: 'application/octet-stream',
                };

                return response()->file($absolute, [
                    'Content-Type'           => $mime,
                    'Cache-Control'          => 'private, no-store, max-age=0',
                    'X-Content-Type-Options' => 'nosniff',
                ]);
            } catch (\Throwable $e) {
                \Log::warning("SecureFile error reading {$path} from {$diskName}: " . $e->getMessage());
                continue;
            }
        }

        \Log::info("SecureFile not found: {$path} (checked private+public disks)");
        abort(404, 'File tidak ditemukan');
    }
}
