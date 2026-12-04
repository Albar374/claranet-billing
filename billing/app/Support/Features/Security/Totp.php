<?php

namespace App\Support\Features\Security;

/**
 * TOTP (RFC 6238) murni PHP — HMAC-SHA1, 6 digit, periode 30 detik, jendela ±1 langkah.
 * Kompatibel dengan Google Authenticator / Microsoft Authenticator / Authy / Aegis.
 * Tidak ada library TOTP di composer.json, jadi diimplementasikan di sini (± 80 baris).
 */
final class Totp
{
    public const DIGITS = 6;
    public const PERIOD = 30;
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /** Secret acak base32 (default 20 byte = 160 bit, rekomendasi RFC 4226). */
    public static function generateSecret(int $bytes = 20): string
    {
        return self::base32Encode(random_bytes($bytes));
    }

    public static function base32Encode(string $bin): string
    {
        $bits = '';
        foreach (str_split($bin) as $c) {
            $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::ALPHABET[bindec(str_pad($chunk, 5, '0', STR_PAD_RIGHT))];
        }
        return $out;
    }

    public static function base32Decode(string $b32): string
    {
        $b32 = strtoupper(preg_replace('/[\s=\-]/', '', $b32) ?? '');
        $bits = '';
        foreach (str_split($b32) as $c) {
            $i = strpos(self::ALPHABET, $c);
            if ($i === false) return '';
            $bits .= str_pad(decbin($i), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) $out .= chr(bindec($byte));
        }
        return $out;
    }

    /** Langkah waktu (counter) untuk timestamp. */
    public static function step(?int $timestamp = null): int
    {
        return intdiv($timestamp ?? time(), self::PERIOD);
    }

    /** Kode TOTP untuk satu langkah waktu. */
    public static function code(string $secret, int $step): string
    {
        $key = self::base32Decode($secret);
        if ($key === '') return '';
        $msg = pack('N*', 0) . pack('N*', $step); // counter 64-bit big endian
        $hash = hash_hmac('sha1', $msg, $key, true);
        $offset = ord($hash[19]) & 0x0F;
        $bin = ((ord($hash[$offset]) & 0x7F) << 24)
            | ((ord($hash[$offset + 1]) & 0xFF) << 16)
            | ((ord($hash[$offset + 2]) & 0xFF) << 8)
            | (ord($hash[$offset + 3]) & 0xFF);
        return str_pad((string) ($bin % (10 ** self::DIGITS)), self::DIGITS, '0', STR_PAD_LEFT);
    }

    /**
     * Verifikasi kode dalam jendela ±$window langkah. Mengembalikan langkah yang cocok (untuk
     * cegah pemakaian ulang: tolak bila langkah <= $lastUsedStep), atau null bila tidak cocok.
     * Perbandingan constant-time (hash_equals) dan semua kandidat selalu dihitung.
     */
    public static function verify(string $secret, string $code, ?int $lastUsedStep = null, int $window = 1, ?int $timestamp = null): ?int
    {
        $code = preg_replace('/\D/', '', $code) ?? '';
        if (strlen($code) !== self::DIGITS || $secret === '') return null;
        $now = self::step($timestamp);
        $matched = null;
        for ($i = -$window; $i <= $window; $i++) {
            $s = $now + $i;
            $ok = hash_equals(self::code($secret, $s), $code);
            if ($ok && $matched === null && ($lastUsedStep === null || $s > $lastUsedStep)) {
                $matched = $s;
            }
        }
        return $matched;
    }

    /** URL otpauth:// untuk QR aplikasi authenticator. */
    public static function otpauthUrl(string $secret, string $account, string $issuer): string
    {
        $label = rawurlencode($issuer) . ':' . rawurlencode($account);
        return 'otpauth://totp/' . $label . '?' . http_build_query([
            'secret' => $secret, 'issuer' => $issuer, 'algorithm' => 'SHA1',
            'digits' => self::DIGITS, 'period' => self::PERIOD,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /** QR (data URI PNG) via chillerlan/php-qrcode yang sudah terpasang; null bila gagal. */
    public static function qrDataUri(string $otpauthUrl): ?string
    {
        try {
            return (new \chillerlan\QRCode\QRCode(new \chillerlan\QRCode\QROptions([
                'outputType'    => \chillerlan\QRCode\Output\QRGdImagePNG::class,
                'outputBase64'  => true,
                'scale'         => 5,
                'quietzoneSize' => 2,
            ])))->render($otpauthUrl);
        } catch (\Throwable) {
            return null;
        }
    }
}
