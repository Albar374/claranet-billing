<?php

namespace App\Support\Features\Backup\Targets;

use App\Models\Setting;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Offsite S3-compatible (AWS S3, Cloudflare R2, Wasabi, MinIO, IDCloudHost/Biznet Object Storage, …).
 * Paket Flysystem S3 (league/flysystem-aws-s3-v3) TIDAK terpasang → PUT/DELETE/LIST ditandatangani
 * sendiri dengan AWS Signature V4 lewat Http client Laravel (bisa di-Http::fake di tes).
 *
 * Setting: backup_s3_enabled, backup_s3_endpoint, backup_s3_region, backup_s3_bucket, backup_s3_key,
 *          backup_s3_secret (RAHASIA, Setting::getSecret), backup_s3_prefix, backup_s3_path_style.
 */
class S3Target implements OffsiteTarget
{
    private const EMPTY_SHA256 = 'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855';

    public function key(): string { return 's3'; }

    public function label(): string { return 'S3-compatible'; }

    public function enabled(): bool
    {
        return (string) Setting::get('backup_s3_enabled', '0') === '1';
    }

    public function configured(): bool
    {
        return $this->cfg('endpoint') !== '' && $this->cfg('bucket') !== '' && $this->cfg('key') !== '' && $this->secret() !== '';
    }

    public function upload(string $localPath, string $remoteName, string $sha256): array
    {
        if (!$this->configured()) return ['ok' => false, 'remote' => null, 'message' => 'Konfigurasi S3 belum lengkap.'];
        $objectKey = $this->objectKey($remoteName);
        $fh = @fopen($localPath, 'rb');
        if (!$fh) return ['ok' => false, 'remote' => null, 'message' => 'File backup lokal tidak bisa dibaca.'];
        try {
            $resp = $this->send('PUT', $objectKey, [], $sha256, Utils::streamFor($fh), (int) filesize($localPath));
        } catch (\Throwable $e) {
            return ['ok' => false, 'remote' => null, 'message' => 'Unggah S3 gagal: ' . $this->clean($e->getMessage())];
        } finally {
            if (is_resource($fh)) @fclose($fh);
        }
        if (!$resp->successful()) {
            return ['ok' => false, 'remote' => null, 'message' => 'Unggah S3 ditolak: ' . $this->describe($resp)];
        }
        return ['ok' => true, 'remote' => $objectKey, 'message' => 'Terunggah ke s3://' . $this->cfg('bucket') . '/' . $objectKey];
    }

    public function delete(string $remote): void
    {
        $resp = $this->send('DELETE', $remote, [], self::EMPTY_SHA256, '', 0);
        if (!$resp->successful() && $resp->status() !== 404) {
            throw new \RuntimeException('Hapus objek S3 gagal: ' . $this->describe($resp));
        }
    }

    public function test(): array
    {
        if (!$this->configured()) return ['ok' => false, 'message' => 'Isi endpoint, bucket, access key & secret key terlebih dahulu.'];
        try {
            $key = $this->objectKey('.rgl-backup-test-' . bin2hex(random_bytes(4)) . '.txt');
            $body = 'tes koneksi backup ' . now()->toIso8601String();
            $put = $this->send('PUT', $key, [], hash('sha256', $body), $body, strlen($body));
            if (!$put->successful()) return ['ok' => false, 'message' => 'Tulis objek uji ditolak: ' . $this->describe($put)];
            $del = $this->send('DELETE', $key, [], self::EMPTY_SHA256, '', 0);
            if (!$del->successful()) return ['ok' => true, 'message' => 'Tulis OK, tetapi hapus objek uji ditolak (' . $this->describe($del) . ') — retensi offsite tidak akan bisa menghapus file lama.'];
            return ['ok' => true, 'message' => 'Koneksi S3 OK (tulis & hapus objek uji berhasil di bucket ' . $this->cfg('bucket') . ').'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Koneksi S3 gagal: ' . $this->clean($e->getMessage())];
        }
    }

    // ── SigV4 ───────────────────────────────────────────────────────────────

    /** @param \Psr\Http\Message\StreamInterface|string $body */
    protected function send(string $method, string $objectKey, array $query, string $payloadHash, $body, int $length): Response
    {
        [$url, $headers] = $this->sign($method, $objectKey, $query, $payloadHash, now()->utc());
        $req = Http::timeout(max(30, (int) Setting::get('backup_offsite_timeout', '900')))
            ->connectTimeout(15)
            ->withHeaders($headers);
        if ($method === 'PUT') {
            // put() (bukan send()) agar body dari withBody() benar-benar ikut terkirim.
            return $req->withBody($body, 'application/octet-stream')->put($url);
        }
        return $method === 'DELETE' ? $req->delete($url) : $req->send($method, $url);
    }

    /**
     * Bangun URL + header bertanda tangan AWS SigV4 (layanan "s3").
     * @return array{0:string,1:array<string,string>}
     */
    public function sign(string $method, string $objectKey, array $query, string $payloadHash, \DateTimeInterface $now): array
    {
        $endpoint = $this->cfg('endpoint');
        if (!preg_match('#^https?://#i', $endpoint)) $endpoint = 'https://' . $endpoint;
        $p = parse_url($endpoint);
        $scheme = strtolower($p['scheme'] ?? 'https');
        $host = strtolower($p['host'] ?? '');
        $port = $p['port'] ?? null;
        if ($port !== null && (($scheme === 'https' && (int) $port === 443) || ($scheme === 'http' && (int) $port === 80))) $port = null;
        $bucket = $this->cfg('bucket');
        $pathStyle = (string) Setting::get('backup_s3_path_style', '1') === '1';

        $encKey = implode('/', array_map('rawurlencode', explode('/', ltrim($objectKey, '/'))));
        if ($pathStyle) {
            $hostHeader = $host . ($port ? ':' . $port : '');
            $uri = '/' . rawurlencode($bucket) . ($objectKey !== '' ? '/' . $encKey : '');
        } else {
            $hostHeader = $bucket . '.' . $host . ($port ? ':' . $port : '');
            $uri = '/' . $encKey;
        }

        ksort($query);
        $qs = [];
        foreach ($query as $k => $v) $qs[] = rawurlencode((string) $k) . '=' . rawurlencode((string) $v);
        $canonicalQuery = implode('&', $qs);

        $amzDate = gmdate('Ymd\THis\Z', $now->getTimestamp());
        $date = substr($amzDate, 0, 8);
        $region = $this->cfg('region') !== '' ? $this->cfg('region') : 'us-east-1';
        $scope = "{$date}/{$region}/s3/aws4_request";

        $canonicalHeaders = "host:{$hostHeader}\nx-amz-content-sha256:{$payloadHash}\nx-amz-date:{$amzDate}\n";
        $signedHeaders = 'host;x-amz-content-sha256;x-amz-date';
        $canonicalRequest = "{$method}\n{$uri}\n{$canonicalQuery}\n{$canonicalHeaders}\n{$signedHeaders}\n{$payloadHash}";
        $stringToSign = "AWS4-HMAC-SHA256\n{$amzDate}\n{$scope}\n" . hash('sha256', $canonicalRequest);

        $kDate = hash_hmac('sha256', $date, 'AWS4' . $this->secret(), true);
        $kRegion = hash_hmac('sha256', $region, $kDate, true);
        $kService = hash_hmac('sha256', 's3', $kRegion, true);
        $kSigning = hash_hmac('sha256', 'aws4_request', $kService, true);
        $signature = hash_hmac('sha256', $stringToSign, $kSigning);

        $url = "{$scheme}://{$hostHeader}{$uri}" . ($canonicalQuery !== '' ? '?' . $canonicalQuery : '');
        return [$url, [
            'x-amz-date' => $amzDate,
            'x-amz-content-sha256' => $payloadHash,
            'Authorization' => "AWS4-HMAC-SHA256 Credential={$this->cfg('key')}/{$scope}, SignedHeaders={$signedHeaders}, Signature={$signature}",
        ]];
    }

    // ── Helper ──────────────────────────────────────────────────────────────

    public function objectKey(string $remoteName): string
    {
        $prefix = trim($this->cfg('prefix'), '/');
        return ($prefix !== '' ? $prefix . '/' : '') . ltrim($remoteName, '/');
    }

    private function cfg(string $k): string
    {
        return trim((string) Setting::get('backup_s3_' . $k, ''));
    }

    private function secret(): string
    {
        return trim((string) Setting::getSecret('backup_s3_secret', ''));
    }

    private function describe(Response $r): string
    {
        $body = (string) $r->body();
        $code = preg_match('#<Code>([^<]{1,80})</Code>#', $body, $m) ? $m[1] : '';
        $msg = preg_match('#<Message>([^<]{1,200})</Message>#', $body, $m2) ? $m2[1] : '';
        return trim('HTTP ' . $r->status() . ($code !== '' ? " {$code}" : '') . ($msg !== '' ? " — {$msg}" : ''));
    }

    /** Buang apa pun yang mirip kredensial dari pesan error. */
    private function clean(string $msg): string
    {
        foreach ([$this->secret(), $this->cfg('key')] as $s) {
            if ($s !== '') $msg = str_replace($s, '***', $msg);
        }
        $msg = preg_replace('/Signature=[0-9a-f]+/i', 'Signature=***', $msg) ?? $msg;
        return mb_substr($msg, 0, 300);
    }
}
