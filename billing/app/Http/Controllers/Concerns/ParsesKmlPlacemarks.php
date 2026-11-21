<?php

namespace App\Http\Controllers\Concerns;

/**
 * Parsing placemark (Point) dari file KML/KMZ.
 * Dipakai bersama oleh import Peta Jaringan, ODC, dan ODP — supaya nama & koordinat
 * pin diambil langsung dari file, tak perlu input manual.
 */
trait ParsesKmlPlacemarks
{
    /** Ekstrak isi XML KML dari file (KMZ = zip berisi doc.kml). */
    protected function extractKmlContent(string $path, string $ext): string
    {
        if (in_array($ext, ['kml', 'xml'], true)) {
            return (string) file_get_contents($path);
        }
        // KMZ / ZIP — buka dan cari file .kml di dalam
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            throw new \RuntimeException('Tidak bisa membuka archive KMZ.');
        }
        $kmlContent = null;
        // Prefer doc.kml; fallback ke file .kml pertama
        if (($idx = $zip->locateName('doc.kml', \ZipArchive::FL_NOCASE)) !== false) {
            $kmlContent = $zip->getFromIndex($idx);
        } else {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                if (preg_match('/\.kml$/i', $name)) {
                    $kmlContent = $zip->getFromIndex($i);
                    break;
                }
            }
        }
        $zip->close();
        if ($kmlContent === null) {
            throw new \RuntimeException('Tidak ditemukan file .kml di dalam archive.');
        }
        return $kmlContent;
    }

    /**
     * Ambil daftar Placemark (Point only) dari KML XML.
     * Return: [['name' => ..., 'desc' => ..., 'lat' => ..., 'lng' => ...], ...]
     */
    protected function parseKmlPlacemarks(string $xml): array
    {
        $placemarks = [];
        // Hilangkan namespace agar SimpleXML mudah
        $xml = preg_replace('/xmlns="[^"]*"/', '', $xml, 1);
        try {
            $doc = @simplexml_load_string($xml);
        } catch (\Throwable) {
            return [];
        }
        if (!$doc) return [];

        // KML structure: <kml><Document>(<Folder>)*<Placemark>...
        $allPlacemarks = $doc->xpath('//Placemark') ?: [];
        foreach ($allPlacemarks as $pm) {
            // Ambil koordinat dari <Point> DI MANA PUN dalam placemark: langsung
            // (<Placemark><Point>) ATAU di dalam <MultiGeometry> (umum di ekspor Google Earth).
            $coordNodes = $pm->xpath('.//Point/coordinates') ?: [];
            if (empty($coordNodes)) continue;

            // coordinates = "lng,lat[,alt]" (satu titik). Bersihkan spasi/baris baru.
            $coords = trim((string) $coordNodes[0]);
            if ($coords === '') continue;
            // Jika ada beberapa tuple (dipisah spasi/baris), ambil yang pertama.
            $firstTuple = preg_split('/\s+/', $coords)[0] ?? $coords;
            $parts = explode(',', $firstTuple);
            if (count($parts) < 2) continue;
            $lng = (float) trim($parts[0]);
            $lat = (float) trim($parts[1]);
            if ($lat == 0.0 && $lng == 0.0) continue;
            $placemarks[] = [
                'name' => trim((string) ($pm->name ?? '')),
                'desc' => trim((string) ($pm->description ?? '')),
                'lat'  => $lat,
                'lng'  => $lng,
            ];
        }
        return $placemarks;
    }

    /**
     * Ambil daftar garis (LineString) dari KML XML — untuk import kabel/rute di peta.
     * Return: [['name'=>..., 'desc'=>..., 'path'=>[[lat,lng],...]], ...]
     * LineString di mana pun dalam placemark (langsung atau di dalam MultiGeometry).
     */
    protected function parseKmlLines(string $xml): array
    {
        $lines = [];
        $xml = preg_replace('/xmlns="[^"]*"/', '', $xml, 1);
        try {
            $doc = @simplexml_load_string($xml);
        } catch (\Throwable) {
            return [];
        }
        if (!$doc) return [];

        foreach ($doc->xpath('//Placemark') ?: [] as $pm) {
            $coordNodes = $pm->xpath('.//LineString/coordinates') ?: [];
            foreach ($coordNodes as $node) {
                $raw = trim((string) $node);
                if ($raw === '') continue;
                $path = [];
                foreach (preg_split('/\s+/', $raw) as $tuple) {
                    $parts = explode(',', $tuple);
                    if (count($parts) < 2) continue;
                    $lng = (float) trim($parts[0]);
                    $lat = (float) trim($parts[1]);
                    if ($lat == 0.0 && $lng == 0.0) continue;
                    $path[] = [$lat, $lng]; // simpan [lat,lng] agar langsung dipakai Leaflet
                }
                if (count($path) < 2) continue; // garis butuh minimal 2 titik
                $lines[] = [
                    'name' => trim((string) ($pm->name ?? '')),
                    'desc' => trim((string) ($pm->description ?? '')),
                    'path' => $path,
                ];
            }
        }
        return $lines;
    }

    /**
     * Ambil URL gambar pertama dari HTML description placemark (mis. foto Google My Maps
     * `<img src="https://mymaps.usercontent.google.com/...">`). Null bila tak ada.
     */
    protected function extractDescImageUrl(?string $desc): ?string
    {
        if (!$desc) return null;
        if (preg_match('/<img[^>]+src=["\']([^"\']+)["\']/i', $desc, $m)) {
            $url = html_entity_decode(trim($m[1]));
            return preg_match('#^https?://#i', $url) ? $url : null;
        }
        return null;
    }

    /**
     * Bersihkan description placemark jadi teks catatan yang rapi: buang tag <img>/HTML,
     * decode entity, rapikan baris "deskripsi:/name:/description:" (buang yang kosong).
     */
    protected function cleanDescText(?string $desc): ?string
    {
        if (!$desc) return null;
        // Buang tag img & br→newline, lalu strip semua tag.
        $t = preg_replace('/<img[^>]*>/i', '', $desc);
        $t = preg_replace('/<br\s*\/?>/i', "\n", (string) $t);
        $t = strip_tags((string) $t);
        $t = html_entity_decode($t, ENT_QUOTES | ENT_HTML5);
        // Rapikan tiap baris; buang baris label kosong (mis. "description:" tanpa isi).
        $lines = [];
        foreach (preg_split('/\r?\n/', $t) as $line) {
            $line = trim($line);
            if ($line === '') continue;
            if (preg_match('/^(deskripsi|name|description|nama)\s*:\s*$/i', $line)) continue; // label tanpa nilai
            $lines[] = $line;
        }
        $clean = trim(implode("\n", $lines));
        return $clean !== '' ? $clean : null;
    }

    /**
     * Unduh gambar dari URL ke disk 'public' → return path relatif (untuk kolom photo).
     * Aman: timeout pendek, cek content-type image, batasi ukuran; null bila gagal.
     */
    protected function fetchRemoteImageToStorage(?string $url, string $folder): ?string
    {
        if (!$url || !preg_match('#^https?://#i', $url)) return null;
        try {
            $resp = \Illuminate\Support\Facades\Http::timeout(15)
                ->withHeaders(['User-Agent' => 'Mozilla/5.0'])
                ->get($url);
            if (!$resp->ok()) return null;
            $mime = strtolower((string) $resp->header('Content-Type'));
            if (!str_starts_with($mime, 'image/')) return null;
            $body = $resp->body();
            if ($body === '' || strlen($body) > 8 * 1024 * 1024) return null; // maks 8 MB
            $ext = match (true) {
                str_contains($mime, 'png')  => 'png',
                str_contains($mime, 'webp') => 'webp',
                str_contains($mime, 'gif')  => 'gif',
                default                     => 'jpg',
            };
            $path = trim($folder, '/') . '/' . \Illuminate\Support\Str::random(40) . '.' . $ext;
            \Illuminate\Support\Facades\Storage::disk('public')->put($path, $body);
            return $path;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[fetchRemoteImageToStorage] ' . $e->getMessage());
            return null;
        }
    }
}
