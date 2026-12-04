<?php

namespace App\Support\Features\Backup;

/**
 * Enkripsi file backup dengan passphrase (AES-256-GCM via openssl_encrypt, per potongan 1 MB).
 *
 * Format file (.enc):
 *   "RGLBAK1\n" (8 byte) | salt (16 byte) |
 *   berulang: panjang ciphertext (4 byte, big-endian) | flag akhir (1 byte) | IV (12) | tag (16) | ciphertext
 * Kunci = PBKDF2-SHA256(passphrase, salt, 200.000 iterasi, 32 byte). AAD tiap potongan = nomor urut + flag akhir,
 * sehingga potongan yang ditukar/dipotong/ditambah terdeteksi. Passphrase TIDAK pernah ditulis ke log/file.
 *
 * Dekripsi manual: php artisan backup:decrypt <file.enc> <keluaran.sql.gz> (passphrase dari pengaturan).
 */
final class BackupCrypto
{
    public const MAGIC = "RGLBAK1\n";
    public const CHUNK = 1048576;
    private const ITER = 200000;
    private const CIPHER = 'aes-256-gcm';

    public static function isEncrypted(string $path): bool
    {
        $f = @fopen($path, 'rb');
        if (!$f) return false;
        $head = fread($f, strlen(self::MAGIC));
        fclose($f);
        return $head === self::MAGIC;
    }

    public static function encryptFile(string $in, string $out, string $passphrase): void
    {
        if ($passphrase === '') throw new \RuntimeException('Passphrase enkripsi kosong.');
        $fi = @fopen($in, 'rb');
        $fo = @fopen($out, 'wb');
        if (!$fi || !$fo) throw new \RuntimeException('Tidak bisa membuka file untuk enkripsi.');
        try {
            $salt = random_bytes(16);
            $key = hash_pbkdf2('sha256', $passphrase, $salt, self::ITER, 32, true);
            fwrite($fo, self::MAGIC . $salt);
            $i = 0;
            $cur = (string) fread($fi, self::CHUNK);
            while (true) {
                $next = feof($fi) ? '' : (string) fread($fi, self::CHUNK);
                $final = $next === '';
                $iv = random_bytes(12);
                $tag = '';
                $ct = openssl_encrypt($cur, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag, self::aad($i, $final), 16);
                if ($ct === false) throw new \RuntimeException('Enkripsi gagal (openssl).');
                if (fwrite($fo, pack('N', strlen($ct)) . ($final ? "\x01" : "\x00") . $iv . $tag . $ct) === false) {
                    throw new \RuntimeException('Gagal menulis file terenkripsi (disk penuh?).');
                }
                if ($final) break;
                $cur = $next;
                $i++;
            }
        } finally {
            fclose($fi);
            fclose($fo);
        }
    }

    public static function decryptFile(string $in, string $out, string $passphrase): void
    {
        $fi = @fopen($in, 'rb');
        $fo = @fopen($out, 'wb');
        if (!$fi || !$fo) throw new \RuntimeException('Tidak bisa membuka file untuk dekripsi.');
        try {
            if (fread($fi, strlen(self::MAGIC)) !== self::MAGIC) throw new \RuntimeException('Bukan file backup terenkripsi.');
            $salt = fread($fi, 16);
            if (strlen((string) $salt) !== 16) throw new \RuntimeException('File terenkripsi rusak.');
            $key = hash_pbkdf2('sha256', $passphrase, $salt, self::ITER, 32, true);
            $i = 0;
            while (true) {
                $hdr = fread($fi, 4 + 1 + 12 + 16);
                if ($hdr === '' || $hdr === false) throw new \RuntimeException('File terenkripsi terpotong.');
                if (strlen($hdr) !== 33) throw new \RuntimeException('File terenkripsi rusak.');
                $len = unpack('N', substr($hdr, 0, 4))[1];
                $final = $hdr[4] === "\x01";
                $iv = substr($hdr, 5, 12);
                $tag = substr($hdr, 17, 16);
                if ($len > self::CHUNK + 64) throw new \RuntimeException('File terenkripsi rusak.');
                $ct = $len > 0 ? self::readExact($fi, $len) : '';
                $pt = openssl_decrypt($ct, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag, self::aad($i, $final));
                if ($pt === false) throw new \RuntimeException('Dekripsi gagal: passphrase salah atau file rusak.');
                fwrite($fo, $pt);
                if ($final) {
                    if (fread($fi, 1) !== '') throw new \RuntimeException('File terenkripsi berisi data tambahan yang tidak sah.');
                    break;
                }
                $i++;
            }
        } finally {
            fclose($fi);
            fclose($fo);
        }
    }

    private static function readExact($f, int $len): string
    {
        $buf = '';
        while (strlen($buf) < $len && !feof($f)) {
            $part = fread($f, $len - strlen($buf));
            if ($part === false || $part === '') break;
            $buf .= $part;
        }
        if (strlen($buf) !== $len) throw new \RuntimeException('File terenkripsi terpotong.');
        return $buf;
    }

    private static function aad(int $i, bool $final): string
    {
        return 'RGLBAK1|' . $i . '|' . ($final ? '1' : '0');
    }
}
