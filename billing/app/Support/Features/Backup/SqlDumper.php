<?php

namespace App\Support\Features\Backup;

use Illuminate\Support\Facades\DB;

/**
 * BACKUP OTOMATIS — dump database MySQL/MariaDB murni PHP (PDO), langsung ke file .sql.gz.
 *
 * Kenapa PHP, bukan mysqldump: image aplikasi/scheduler (Dockerfile) tidak memasang klien MariaDB
 * (hanya pdo_mysql); mysqldump hanya ada di container `db` (dipakai update.sh lewat docker exec,
 * yang tidak bisa dipanggil dari dalam container scheduler).
 *
 * - Koneksi TERPISAH (clone config koneksi sumber) + START TRANSACTION WITH CONSISTENT SNAPSHOT →
 *   isi tabel InnoDB konsisten satu titik waktu, tanpa mengunci aplikasi, dan tidak mengganggu
 *   transaksi yang sedang berjalan di koneksi utama.
 * - Data dibaca per halaman (keyset pada PK integer tunggal, selain itu LIMIT/OFFSET) → memori tetap kecil.
 * - String di-quote via PDO::quote (aman untuk ' \ NUL newline); biner non-UTF-8 ditulis 0xHEX.
 * - Format: satu baris data per baris file ("(…),"), pernyataan diakhiri ";" di akhir baris —
 *   dipakai RestoreTester untuk memecah pernyataan & menghitung baris.
 * - View di-dump setelah tabel (DEFINER dibuang). Trigger/routine/event TIDAK di-dump (aplikasi tidak memakainya).
 */
final class SqlDumper
{
    public const PAGE = 1000;
    public const ROWS_PER_INSERT = 200;

    /**
     * @param  array<int,string>|null  $onlyTables  batasi tabel (untuk tes / kebutuhan khusus); null = semua
     * @return array{tables:int, views:int, rows:int, table_counts:array<string,int>}
     */
    public static function dump(string $conn, string $gzPath, ?array $onlyTables = null, ?callable $log = null): array
    {
        $cfg = config("database.connections.{$conn}");
        if (!is_array($cfg) || !in_array($cfg['driver'] ?? '', ['mysql', 'mariadb'], true)) {
            throw new \RuntimeException("Koneksi {$conn} bukan MySQL/MariaDB — dump tidak didukung.");
        }

        $tmpConn = $conn . '__backupdump';
        config(["database.connections.{$tmpConn}" => $cfg]);
        DB::purge($tmpConn);

        $gz = @gzopen($gzPath, 'wb6');
        if ($gz === false) throw new \RuntimeException('Tidak bisa menulis file backup sementara.');

        $tables = 0; $views = 0; $rows = 0; $counts = [];
        try {
            $pdo = DB::connection($tmpConn)->getPdo();
            $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
            try {
                $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
                $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
            } catch (\Throwable) {
                // Tanpa snapshot pun dump tetap jalan (mis. server tanpa InnoDB).
            }

            $dbName = (string) ($cfg['database'] ?? '');
            self::w($gz, "-- RGL Billing — Backup Otomatis\n"
                . "-- Database   : {$dbName}\n"
                . '-- Dibuat     : ' . now()->format('Y-m-d H:i:s') . "\n"
                . "-- Format     : satu baris data per baris; pernyataan diakhiri ';'\n\n"
                . "SET NAMES utf8mb4;\n"
                . "SET FOREIGN_KEY_CHECKS=0;\n"
                . "SET UNIQUE_CHECKS=0;\n"
                . "SET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n\n");

            $list = [];
            foreach ($pdo->query('SHOW FULL TABLES')->fetchAll(\PDO::FETCH_NUM) as $r) {
                $list[] = ['name' => (string) $r[0], 'type' => strtoupper((string) ($r[1] ?? 'BASE TABLE'))];
            }
            if ($onlyTables !== null) {
                $list = array_values(array_filter($list, fn ($t) => in_array($t['name'], $onlyTables, true)));
            }

            $viewList = [];
            foreach ($list as $t) {
                if ($t['type'] === 'VIEW') { $viewList[] = $t['name']; continue; }
                $n = self::dumpTable($pdo, $gz, $t['name']);
                $counts[$t['name']] = $n;
                $rows += $n;
                $tables++;
                if ($log) $log("  {$t['name']}: {$n} baris");
            }

            foreach ($viewList as $v) {
                try {
                    $row = $pdo->query('SHOW CREATE VIEW ' . self::id($v))->fetch(\PDO::FETCH_NUM);
                    $sql = preg_replace('/\sDEFINER\s*=\s*`[^`]*`@`[^`]*`/i', '', (string) ($row[1] ?? ''));
                    if ($sql !== '') {
                        self::w($gz, "DROP VIEW IF EXISTS " . self::id($v) . ";\n" . self::oneLine($sql) . ";\n\n");
                        $views++;
                    }
                } catch (\Throwable) {
                    self::w($gz, "-- view {$v} dilewati (tidak bisa dibaca)\n");
                }
            }

            self::w($gz, "SET FOREIGN_KEY_CHECKS=1;\nSET UNIQUE_CHECKS=1;\n-- selesai\n");
            try { $pdo->exec('COMMIT'); } catch (\Throwable) {}
        } finally {
            gzclose($gz);
            try { DB::disconnect($tmpConn); } catch (\Throwable) {}
            DB::purge($tmpConn);
            config(["database.connections.{$tmpConn}" => null]);
        }

        return ['tables' => $tables, 'views' => $views, 'rows' => $rows, 'table_counts' => $counts];
    }

    private static function dumpTable(\PDO $pdo, $gz, string $table): int
    {
        $qt = self::id($table);
        $create = $pdo->query("SHOW CREATE TABLE {$qt}")->fetch(\PDO::FETCH_NUM);
        self::w($gz, "-- Tabel {$table}\nDROP TABLE IF EXISTS {$qt};\n" . self::oneStatement((string) ($create[1] ?? '')) . ";\n");

        $cols = [];
        $intCol = [];
        foreach ($pdo->query("SHOW COLUMNS FROM {$qt}")->fetchAll(\PDO::FETCH_ASSOC) as $c) {
            $cols[] = (string) $c['Field'];
            $intCol[(string) $c['Field']] = (bool) preg_match('/int/i', (string) $c['Type']);
        }
        $pk = [];
        foreach ($pdo->query("SHOW KEYS FROM {$qt} WHERE Key_name = 'PRIMARY'")->fetchAll(\PDO::FETCH_ASSOC) as $k) {
            $pk[(int) $k['Seq_in_index']] = (string) $k['Column_name'];
        }
        ksort($pk);
        $pk = array_values($pk);

        $colList = implode(', ', array_map([self::class, 'id'], $cols));
        $total = 0;
        $batch = [];
        $flush = function () use (&$batch, $gz, $qt, $colList) {
            if (!$batch) return;
            self::w($gz, "INSERT INTO {$qt} ({$colList}) VALUES\n" . implode(",\n", $batch) . ";\n");
            $batch = [];
        };

        $keyset = count($pk) === 1 && ($intCol[$pk[0]] ?? false);
        if ($keyset) {
            $pkIdx = array_search($pk[0], $cols, true);
            $stmt = $pdo->prepare("SELECT * FROM {$qt} WHERE " . self::id($pk[0]) . ' > ? ORDER BY ' . self::id($pk[0]) . ' LIMIT ' . self::PAGE);
            $first = $pdo->prepare("SELECT * FROM {$qt} ORDER BY " . self::id($pk[0]) . ' LIMIT ' . self::PAGE);
            $last = null;
            while (true) {
                if ($last === null) { $first->execute(); $page = $first->fetchAll(\PDO::FETCH_NUM); }
                else { $stmt->execute([$last]); $page = $stmt->fetchAll(\PDO::FETCH_NUM); }
                foreach ($page as $r) {
                    $batch[] = self::rowSql($pdo, $r);
                    if (count($batch) >= self::ROWS_PER_INSERT) $flush();
                }
                $total += count($page);
                if (count($page) < self::PAGE) break;
                $last = $page[count($page) - 1][$pkIdx];
            }
        } else {
            $order = $pk ? ' ORDER BY ' . implode(', ', array_map([self::class, 'id'], $pk)) : '';
            $offset = 0;
            while (true) {
                $page = $pdo->query("SELECT * FROM {$qt}{$order} LIMIT " . self::PAGE . ' OFFSET ' . $offset)->fetchAll(\PDO::FETCH_NUM);
                foreach ($page as $r) {
                    $batch[] = self::rowSql($pdo, $r);
                    if (count($batch) >= self::ROWS_PER_INSERT) $flush();
                }
                $total += count($page);
                if (count($page) < self::PAGE) break;
                $offset += self::PAGE;
            }
        }
        $flush();
        self::w($gz, "\n");
        return $total;
    }

    private static function rowSql(\PDO $pdo, array $r): string
    {
        $out = [];
        foreach ($r as $v) {
            if ($v === null) $out[] = 'NULL';
            elseif (is_int($v) || is_float($v)) $out[] = (string) $v;
            elseif (is_bool($v)) $out[] = $v ? '1' : '0';
            else {
                $s = (string) $v;
                if ($s !== '' && !mb_check_encoding($s, 'UTF-8')) $out[] = '0x' . bin2hex($s);
                else $out[] = self::quote($pdo, $s);
            }
        }
        return '(' . implode(', ', $out) . ')';
    }

    /** Quote string untuk MySQL; newline/CR selalu ter-escape sehingga satu baris data = satu baris file. */
    private static function quote(\PDO $pdo, string $s): string
    {
        $q = $pdo->quote($s);
        if ($q === false) {
            $q = "'" . strtr($s, ["\\" => "\\\\", "'" => "\\'", "\0" => "\\0", "\n" => "\\n", "\r" => "\\r", "\x1a" => "\\Z"]) . "'";
        }
        return strtr($q, ["\n" => "\\n", "\r" => "\\r"]);
    }

    /** CREATE TABLE: pastikan tidak ada baris yang berakhir ';' sebelum akhir pernyataan. */
    private static function oneStatement(string $sql): string
    {
        return preg_replace('/;[ \t]*$/m', '; ', rtrim($sql, "; \n\r\t")) ?? $sql;
    }

    private static function oneLine(string $sql): string
    {
        return trim(preg_replace('/\s*[\r\n]+\s*/', ' ', $sql) ?? $sql, "; \t");
    }

    public static function id(string $name): string
    {
        return '`' . str_replace('`', '``', $name) . '`';
    }

    private static function w($gz, string $s): void
    {
        if (gzwrite($gz, $s) === false) throw new \RuntimeException('Gagal menulis file backup (disk penuh?).');
    }
}
