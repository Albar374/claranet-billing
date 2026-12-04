<?php

namespace App\Support\Features\Backup;

/**
 * "Uji restore" sebuah file backup:
 *   1) mode database — buat database sementara `<db>_restoretest` (koneksi PDO terpisah, kredensial koneksi
 *      sumber), jalankan seluruh dump, hitung tabel & baris per tabel, lalu DROP database itu (selalu, di finally).
 *   2) mode parse — bila user DB tidak boleh CREATE DATABASE: baca dump, hitung CREATE TABLE & baris data
 *      per tabel tanpa menjalankannya.
 * Hasil dibandingkan dengan jumlah tabel/baris yang dicatat saat backup dibuat.
 * Database sumber TIDAK PERNAH disentuh: nama sementara wajib berakhiran _restoretest dan berbeda dari sumber.
 */
class RestoreTester
{
    /**
     * @param  array<string,int>  $expected  jumlah baris per tabel saat backup (table_counts)
     * @return array{ok:bool, mode:string, message:string, tables:int, rows:int}
     */
    public function test(string $conn, string $path, array $expected, ?string $passphrase = null, bool $forceParse = false): array
    {
        $tmpGz = null;
        try {
            if (BackupCrypto::isEncrypted($path)) {
                if ($passphrase === null || $passphrase === '') {
                    return ['ok' => false, 'mode' => 'parse', 'message' => 'File terenkripsi, tetapi passphrase tidak tersedia di pengaturan.', 'tables' => 0, 'rows' => 0];
                }
                $tmpGz = $path . '.restoretest.gz';
                BackupCrypto::decryptFile($path, $tmpGz, $passphrase);
                $path = $tmpGz;
            }

            $cfg = (array) config("database.connections.{$conn}");
            $pdo = null;
            $tmpDb = null;
            $why = '';
            if (!$forceParse) {
                try {
                    [$pdo, $tmpDb] = $this->createTempDb($cfg);
                } catch (\Throwable $e) {
                    $why = $this->clean($e->getMessage(), $cfg);
                    $pdo = null;
                }
            }

            if ($pdo && $tmpDb) {
                try {
                    $this->execute($pdo, $path);
                    $actual = [];
                    $st = $pdo->prepare("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE'");
                    $st->execute([$tmpDb]);
                    foreach ($st->fetchAll(\PDO::FETCH_COLUMN) as $t) {
                        $actual[(string) $t] = (int) $pdo->query('SELECT COUNT(*) FROM ' . SqlDumper::id((string) $t))->fetchColumn();
                    }
                    return $this->compare('database', $expected, $actual, "Dipulihkan ke database sementara {$tmpDb} lalu dihapus.");
                } finally {
                    try { $pdo->exec('DROP DATABASE IF EXISTS ' . SqlDumper::id($tmpDb)); } catch (\Throwable) {}
                }
            }

            $actual = $this->parse($path);
            $note = 'Diverifikasi dengan membaca isi dump (tanpa menjalankan)'
                . ($why !== '' ? ' — database sementara tidak bisa dibuat: ' . $why : '') . '.';
            return $this->compare('parse', $expected, $actual, $note);
        } catch (\Throwable $e) {
            return ['ok' => false, 'mode' => 'error', 'message' => 'Uji restore gagal: ' . mb_substr($e->getMessage(), 0, 300), 'tables' => 0, 'rows' => 0];
        } finally {
            if ($tmpGz && is_file($tmpGz)) @unlink($tmpGz);
        }
    }

    /** @return array{0:\PDO,1:string} */
    protected function createTempDb(array $cfg): array
    {
        $src = (string) ($cfg['database'] ?? '');
        $tmp = $src . '_restoretest';
        if ($src === '' || !preg_match('/^[A-Za-z0-9_$-]{1,52}_restoretest$/', $tmp) || $tmp === $src) {
            throw new \RuntimeException('Nama database sementara tidak aman.');
        }
        if (!in_array($cfg['driver'] ?? '', ['mysql', 'mariadb'], true)) throw new \RuntimeException('Driver bukan MySQL/MariaDB.');
        $dsn = !empty($cfg['unix_socket'])
            ? 'mysql:unix_socket=' . $cfg['unix_socket'] . ';charset=utf8mb4'
            : 'mysql:host=' . ($cfg['host'] ?? '127.0.0.1') . ';port=' . ($cfg['port'] ?? 3306) . ';charset=utf8mb4';
        $pdo = new \PDO($dsn, (string) ($cfg['username'] ?? ''), (string) ($cfg['password'] ?? ''), [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_TIMEOUT => 10,
        ]);
        $pdo->exec('DROP DATABASE IF EXISTS ' . SqlDumper::id($tmp));
        $pdo->exec('CREATE DATABASE ' . SqlDumper::id($tmp) . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $pdo->exec('USE ' . SqlDumper::id($tmp));
        return [$pdo, $tmp];
    }

    private function execute(\PDO $pdo, string $gzPath): void
    {
        $gz = gzopen($gzPath, 'rb');
        if ($gz === false) throw new \RuntimeException('File dump tidak bisa dibuka.');
        try {
            $stmt = '';
            while (($line = gzgets($gz)) !== false) {
                $line = rtrim($line, "\r\n");
                if ($stmt === '' && ($line === '' || str_starts_with($line, '--'))) continue;
                $stmt .= ($stmt === '' ? '' : "\n") . $line;
                if (str_ends_with($line, ';')) {
                    $pdo->exec($stmt);
                    $stmt = '';
                }
            }
            if (trim($stmt) !== '') throw new \RuntimeException('Dump terpotong (pernyataan terakhir tidak lengkap).');
        } finally {
            gzclose($gz);
        }
    }

    /** @return array<string,int> baris per tabel menurut isi dump */
    public function parse(string $gzPath): array
    {
        $gz = gzopen($gzPath, 'rb');
        if ($gz === false) throw new \RuntimeException('File dump tidak bisa dibuka.');
        $counts = [];
        $insertTable = null;
        $complete = false;
        try {
            while (($line = gzgets($gz)) !== false) {
                $line = rtrim($line, "\r\n");
                if ($insertTable !== null) {
                    if (str_starts_with($line, '(')) $counts[$insertTable]++;
                    if (str_ends_with($line, ';')) $insertTable = null;
                    continue;
                }
                if (preg_match('/^CREATE TABLE `((?:[^`]|``)+)`/', $line, $m)) {
                    $counts[str_replace('``', '`', $m[1])] ??= 0;
                } elseif (preg_match('/^INSERT INTO `((?:[^`]|``)+)`/', $line, $m)) {
                    $insertTable = str_replace('``', '`', $m[1]);
                    $counts[$insertTable] ??= 0;
                } elseif ($line === '-- selesai') {
                    $complete = true;
                }
            }
        } finally {
            gzclose($gz);
        }
        if (!$complete) throw new \RuntimeException('Dump tidak lengkap (penanda akhir tidak ditemukan).');
        return $counts;
    }

    /** @param array<string,int> $expected @param array<string,int> $actual */
    private function compare(string $mode, array $expected, array $actual, string $note): array
    {
        $tables = count($actual);
        $rows = array_sum($actual);
        $diff = [];
        foreach ($expected as $t => $n) {
            if (!array_key_exists($t, $actual)) $diff[] = "{$t}: tabel hilang";
            elseif ((int) $actual[$t] !== (int) $n) $diff[] = "{$t}: {$actual[$t]} baris (seharusnya {$n})";
        }
        if (!$expected) {
            return ['ok' => $tables > 0, 'mode' => $mode, 'tables' => $tables, 'rows' => $rows,
                'message' => "{$tables} tabel, " . number_format($rows, 0, ',', '.') . " baris. {$note}"];
        }
        if ($diff) {
            return ['ok' => false, 'mode' => $mode, 'tables' => $tables, 'rows' => $rows,
                'message' => 'Tidak cocok dengan catatan backup: ' . implode('; ', array_slice($diff, 0, 5)) . (count($diff) > 5 ? ' …' : '') . ". {$note}"];
        }
        return ['ok' => true, 'mode' => $mode, 'tables' => $tables, 'rows' => $rows,
            'message' => "Cocok: {$tables} tabel, " . number_format($rows, 0, ',', '.') . " baris. {$note}"];
    }

    private function clean(string $msg, array $cfg): string
    {
        $pw = (string) ($cfg['password'] ?? '');
        if ($pw !== '') $msg = str_replace($pw, '***', $msg);
        return mb_substr($msg, 0, 200);
    }
}
