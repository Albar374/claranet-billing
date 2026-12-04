<?php

namespace App\Support\Features\PartnerApi;

/**
 * Proteksi SSRF untuk URL webhook: hanya http/https, tanpa kredensial di URL, host di-resolve dan SEMUA IP-nya wajib
 * publik (bukan privat/loopback/link-local/reserved) kecuali setting partner_webhook_allow_private = 1. IP hasil
 * resolve dipakai untuk koneksi (CURLOPT_RESOLVE) agar tidak bisa dibelokkan DNS rebinding di antara cek & kirim.
 */
class UrlGuard
{
    /** @var (callable(string):array)|null resolver DNS (bisa diganti di tes) */
    public static $resolver = null;

    /** Validasi format saja (dipakai form admin). Mengembalikan pesan galat atau null. */
    public static function formatError(string $url): ?string
    {
        $url = trim($url);
        if ($url === '' || strlen($url) > 500) return 'URL wajib diisi (maks. 500 karakter).';
        $p = parse_url($url);
        if (!$p || empty($p['scheme']) || empty($p['host'])) return 'URL tidak valid.';
        if (!in_array(strtolower($p['scheme']), ['http', 'https'], true)) return 'URL harus diawali http:// atau https://.';
        if (isset($p['user']) || isset($p['pass'])) return 'URL tidak boleh memuat username/password.';
        return null;
    }

    /**
     * Cek penuh sebelum kirim. Mengembalikan ['ok'=>bool, 'error'=>?string, 'host'=>string, 'port'=>int, 'ips'=>array].
     */
    public static function check(string $url, ?bool $allowPrivate = null): array
    {
        $allowPrivate ??= PartnerApi::setting('partner_webhook_allow_private') === '1';
        $fail = fn (string $msg) => ['ok' => false, 'error' => $msg, 'host' => '', 'port' => 0, 'ips' => []];

        if ($err = self::formatError($url)) return $fail($err);
        $p = parse_url(trim($url));
        $scheme = strtolower($p['scheme']);
        $host = strtolower(trim((string) $p['host'], '[]'));
        $port = isset($p['port']) ? (int) $p['port'] : ($scheme === 'https' ? 443 : 80);

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $ips = [$host];
        } else {
            if ($host === 'localhost' || str_ends_with($host, '.localhost') || !str_contains($host, '.')) {
                if (!$allowPrivate) return $fail('Host lokal tidak diizinkan.');
            }
            $ips = self::resolve($host);
            if (!$ips) return $fail('Host tidak dapat di-resolve.');
        }

        if (!$allowPrivate) {
            foreach ($ips as $ip) {
                if (!self::isPublicIp($ip)) return $fail("Alamat {$ip} adalah IP privat/lokal — diblokir (proteksi SSRF).");
            }
        }
        return ['ok' => true, 'error' => null, 'host' => $host, 'port' => $port, 'ips' => $ips];
    }

    public static function isPublicIp(string $ip): bool
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP)) return false;
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return false;
        // Tambahan yang tidak selalu tercakup flag PHP: 0.0.0.0/8, 100.64/10 (CGNAT), IPv4-mapped IPv6.
        if (str_contains($ip, '.') && !str_contains($ip, ':')) {
            $long = ip2long($ip);
            if ($long === false) return false;
            foreach ([['0.0.0.0', 8], ['100.64.0.0', 10], ['127.0.0.0', 8], ['169.254.0.0', 16]] as [$net, $bits]) {
                $mask = -1 << (32 - $bits);
                if (($long & $mask) === (ip2long($net) & $mask)) return false;
            }
        } else {
            $lower = strtolower($ip);
            if ($lower === '::' || $lower === '::1') return false;
            if (str_starts_with($lower, '::ffff:')) return self::isPublicIp(substr($ip, 7));
            if (preg_match('/^f[cd]/', $lower) || preg_match('/^fe[89ab]/', $lower)) return false;
        }
        return true;
    }

    private static function resolve(string $host): array
    {
        if (is_callable(self::$resolver)) return array_values((array) (self::$resolver)($host));
        $ips = [];
        try {
            foreach (@gethostbynamel($host) ?: [] as $ip) $ips[] = $ip;
            if (function_exists('dns_get_record')) {
                foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $r) {
                    if (!empty($r['ipv6'])) $ips[] = $r['ipv6'];
                }
            }
        } catch (\Throwable) {
            // gagal resolve → kosong
        }
        return array_values(array_unique($ips));
    }
}
