<?php

namespace Tests\Feature\Integrasi;

use Dotenv\Dotenv;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Basis tes integrasi. Aplikasi ini bergantung pada DUA koneksi MySQL (mysql = A,
 * mysql_b = B) dan banyak model dipin ke `mysql`, jadi SQLite :memory: dari
 * phpunit.xml tidak bisa dipakai. Tes berjalan di database MySQL TERPISAH:
 *
 *   A: INTEGRASI_TEST_DB_A (default: <DB_DATABASE dari .env>_test)
 *   B: INTEGRASI_TEST_DB_B (default: <DB_B_DATABASE dari .env>_test)
 *
 * Struktur tabel disalin dari database dev (.env) sekali per proses bila belum
 * ada — migrasi dari nol tidak bisa (boot aplikasi membaca tabel settings).
 * Setiap tes dibungkus transaksi di kedua koneksi lalu di-rollback. Database
 * sumber dan database tes tidak boleh sama, dan nama tes wajib berakhiran _test.
 */
abstract class IntegrasiTestCase extends TestCase
{
    use DatabaseTransactions;

    protected $connectionsToTransact = ['mysql', 'mysql_b'];

    private static bool $schemaReady = false;

    public function createApplication()
    {
        $base   = dirname(__DIR__, 3);
        $dotenv = is_file($base . '/.env') ? Dotenv::parse(file_get_contents($base . '/.env')) : [];
        $srcA = $dotenv['DB_DATABASE'] ?? null;
        $srcB = $dotenv['DB_B_DATABASE'] ?? null;
        $testA = getenv('INTEGRASI_TEST_DB_A') ?: ($srcA ? $srcA . '_test' : null);
        $testB = getenv('INTEGRASI_TEST_DB_B') ?: ($srcB ? $srcB . '_test' : null);

        foreach ([[$srcA, $testA], [$srcB, $testB]] as [$src, $test]) {
            if (!$src || !$test || !str_ends_with($test, '_test') || $test === $src) {
                throw new \RuntimeException("Database tes tidak aman/tidak dikenal: '{$test}' (sumber '{$src}').");
            }
        }

        // Boot aplikasi sudah membaca tabel settings → skema & env DB wajib siap
        // SEBELUM parent::createApplication(). phpunit.xml menimpa DB_CONNECTION /
        // DB_DATABASE ke SQLite; kembalikan ke MySQL tes.
        $conn = fn (string $p) => [
            'host' => $dotenv[$p . 'HOST'] ?? '127.0.0.1', 'port' => $dotenv[$p . 'PORT'] ?? '3306',
            'user' => $dotenv[$p . 'USERNAME'] ?? 'root', 'pass' => $dotenv[$p . 'PASSWORD'] ?? '',
        ];
        if (!self::$schemaReady) {
            $this->cloneSchema($conn('DB_'), $srcA, $testA);
            $this->cloneSchema($conn('DB_B_'), $srcB, $testB);
            self::$schemaReady = true;
        }
        $env = ['DB_CONNECTION' => 'mysql', 'DB_DATABASE' => $testA, 'DB_B_DATABASE' => $testB, 'DB_URL' => '', 'DB_B_URL' => ''];
        foreach (['HOST', 'PORT', 'USERNAME', 'PASSWORD'] as $k) {
            $env['DB_' . $k]   = $dotenv['DB_' . $k] ?? '';
            $env['DB_B_' . $k] = $dotenv['DB_B_' . $k] ?? '';
        }
        foreach ($env as $k => $v) {
            putenv("{$k}={$v}");
            $_ENV[$k] = $_SERVER[$k] = $v;
        }

        $app = parent::createApplication();

        // Pengaman: config ter-cache (php artisan config:cache) mengabaikan env di atas.
        if (config('database.connections.mysql.database') !== $testA
            || config('database.connections.mysql_b.database') !== $testB) {
            throw new \RuntimeException('Konfigurasi DB tidak mengarah ke database tes (config ter-cache?). Jalankan php artisan config:clear.');
        }
        return $app;
    }

    /** Salin struktur (tanpa data) dari database sumber bila tabel tes belum lengkap. */
    private function cloneSchema(array $c, string $sourceDb, string $testDb): void
    {
        $pdo = new \PDO("mysql:host={$c['host']};port={$c['port']};charset=utf8mb4", $c['user'], $c['pass'],
            [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
        $tables = function (string $db) use ($pdo) {
            $st = $pdo->prepare("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE'");
            $st->execute([$db]);
            return $st->fetchAll(\PDO::FETCH_COLUMN);
        };
        $src = $tables($sourceDb);
        if (!$src) throw new \RuntimeException("Database sumber '{$sourceDb}' kosong / tidak ditemukan.");

        $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$testDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $have = $tables($testDb);
        if (!array_diff($src, $have)) return;

        $pdo->exec("USE `{$testDb}`");
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach ($have as $t) $pdo->exec("DROP TABLE IF EXISTS `{$t}`");
        foreach ($src as $t) {
            $row = $pdo->query("SHOW CREATE TABLE `{$sourceDb}`.`{$t}`")->fetch(\PDO::FETCH_NUM);
            $pdo->exec($row[1]);
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
    }

    // ── Helper fixture (insert mentah: hindari observer RADIUS/MikroTik) ──────

    protected function setUp(): void
    {
        parent::setUp();
        // Pembacaan redaman langsung ke OLT diganti tiruan yang langsung gagal,
        // supaya tes tidak menunggu telnet ke host yang tidak ada. Tes yang
        // ingin OLT "menjawab" memanggil fakeOltPower().
        $this->fakeOltPower(null);
    }

    /**
     * Program jawaban OLT tiruan. null → koneksi gagal; array → hasil
     * getOnuPowerAttenuation (ZTE) sekaligus getHsgqOnuDetail (HSGQ).
     */
    protected function fakeOltPower(?array $zte, ?array $hsgq = null): FakeOltService
    {
        $fake = new FakeOltService($zte, $hsgq);
        $this->instance(\App\Services\OltService::class, $fake);
        return $fake;
    }

    /** RADIUS tiruan yang menganggap sesi online dan mencatat pemutusan sesi. */
    protected function fakeRadiusKick(int $kickResult = 1, bool $on = true): FakeRadiusService
    {
        $fake = new FakeRadiusService($kickResult, $on);
        $this->instance(\App\Services\RadiusService::class, $fake);
        return $fake;
    }

    protected function setServiceKey(string $key = 'msk_test_kunci_rahasia_123'): string
    {
        \App\Models\Setting::setSecret(\App\Services\IntegrasiGateway::KEY_SETTING, $key);
        return $key;
    }

    protected function headers(string $key, ?string $company = null, ?string $pengirim = null): array
    {
        return array_filter([
            'X-Service-Key' => $key,
            'X-Company'     => $company,
            'X-Pengirim'    => $pengirim,
            'Accept'        => 'application/json',
        ]);
    }

    protected function insertInvoice(string $conn, int $customerId, array $attrs): int
    {
        return DB::connection($conn)->table('invoices')->insertGetId(array_merge([
            'invoice_number' => 'INV-ZZ-' . random_int(100000, 999999),
            'customer_id'    => $customerId,
            'period_start'   => now()->startOfMonth()->toDateString(),
            'period_end'     => now()->endOfMonth()->toDateString(),
            'invoice_date'   => now()->startOfMonth()->toDateString(),
            'due_date'       => now()->startOfMonth()->addDays(9)->toDateString(),
            'total_amount'   => 150000,
            'paid_amount'    => 0,
            'status'         => 'unpaid',
            'created_at'     => now(),
            'updated_at'     => now(),
        ], $attrs));
    }

    protected function insertCustomer(string $conn, array $attrs): int
    {
        return DB::connection($conn)->table('customers')->insertGetId(array_merge([
            'customer_id' => 'T' . random_int(100000000, 999999999),
            'name'        => 'Pelanggan Tes',
            'address'     => 'Jl. Tes No. 1',
            'join_date'   => now()->toDateString(),
            'status'      => 'active',
            'created_at'  => now(),
            'updated_at'  => now(),
        ], $attrs));
    }
}
