<?php

namespace App\Services\Analytics;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Basis Analitik Bisnis (ChurnService & RevenueForecastService): koneksi perusahaan,
 * cakupan pelanggan & helper SQL lintas driver (MySQL/MariaDB produksi, SQLite cadangan).
 *
 * Semua query lewat DB::connection($conn) eksplisit — aman dipanggil dari konteks mana pun
 * (web per perusahaan, bot owner yang membaca A & B bergantian, CLI) tanpa mengganti koneksi default.
 *
 * Cakupan ($scope) disamakan dengan dashboard:
 *  - 'isp'      : pelanggan langsung ISP (reseller_id NULL) — default
 *  - 'reseller' : pelanggan mitra (reseller_id terisi)
 *  - 'all'      : semua pelanggan
 */
abstract class AnalyticsQuery
{
    public const SCOPES = ['isp' => 'Pelanggan ISP', 'reseller' => 'Pelanggan Mitra', 'all' => 'Semua Pelanggan'];

    /** Lama cache hasil hitung (detik). */
    public const CACHE_TTL = 600;

    protected string $conn;
    protected string $scope;
    /** @var int[]|null filter zona (safe mode) — null = semua zona */
    protected ?array $zones;

    /** @var array<string, bool> cache cek skema per proses: "conn|tabel|kolom" */
    private static array $schema = [];

    public function __construct(?string $connection = null, string $scope = 'isp', ?array $zoneIds = null)
    {
        $this->conn  = $connection ?: DB::getDefaultConnection();
        $this->scope = array_key_exists($scope, self::SCOPES) ? $scope : 'isp';
        if ($zoneIds === null && function_exists('safe_zone_ids')) {
            try { $zoneIds = safe_zone_ids(); } catch (\Throwable) { $zoneIds = null; }
        }
        $this->zones = $zoneIds !== null ? array_values(array_map('intval', $zoneIds)) : null;
    }

    public function connection(): string { return $this->conn; }
    public function scope(): string { return $this->scope; }

    protected function db(): ConnectionInterface
    {
        return DB::connection($this->conn);
    }

    /** Kunci cache unik per koneksi + cakupan + zona. */
    protected function cacheKey(string $name): string
    {
        $z = $this->zones === null ? 'all' : md5(implode(',', $this->zones));
        return "analytics:{$name}:v1:{$this->conn}:{$this->scope}:{$z}";
    }

    /** Query pelanggan sesuai cakupan (semua status). $activeOnly = hanya status 'active'. */
    protected function customers(bool $activeOnly = false): Builder
    {
        $q = $this->db()->table('customers');
        if ($this->scope === 'isp') $q->whereNull('reseller_id');
        elseif ($this->scope === 'reseller') $q->whereNotNull('reseller_id');
        if ($this->zones !== null) $q->whereIn('zone_id', $this->zones ?: [0]);
        if ($activeOnly) $q->where('status', 'active');
        return $q;
    }

    /** Subquery "id pelanggan dalam cakupan" untuk whereIn('customer_id', ...). */
    protected function customerIds(bool $activeOnly = false): Builder
    {
        return $this->customers($activeOnly)->select('id');
    }

    protected function hasTable(string $table): bool
    {
        $k = "{$this->conn}|{$table}|";
        if (!isset(self::$schema[$k])) {
            try { self::$schema[$k] = Schema::connection($this->conn)->hasTable($table); }
            catch (\Throwable) { self::$schema[$k] = false; }
        }
        return self::$schema[$k];
    }

    protected function hasColumn(string $table, string $column): bool
    {
        $k = "{$this->conn}|{$table}|{$column}";
        if (!isset(self::$schema[$k])) {
            try { self::$schema[$k] = $this->hasTable($table) && Schema::connection($this->conn)->hasColumn($table, $column); }
            catch (\Throwable) { self::$schema[$k] = false; }
        }
        return self::$schema[$k];
    }

    /** Kosongkan cache cek skema (dipakai uji). */
    public static function flushSchemaCache(): void
    {
        self::$schema = [];
    }

    protected function isSqlite(): bool
    {
        return $this->db()->getDriverName() === 'sqlite';
    }

    /** Ekspresi "YYYY-MM" dari kolom tanggal/waktu. */
    protected function ymExpr(string $col): string
    {
        return $this->isSqlite() ? "strftime('%Y-%m', {$col})" : "DATE_FORMAT({$col}, '%Y-%m')";
    }

    /** Ekspresi selisih hari tanggal($a) − tanggal($b) (bilangan bulat). */
    protected function daysDiffExpr(string $a, string $b): string
    {
        return $this->isSqlite()
            ? "CAST(julianday(date({$a})) - julianday(date({$b})) AS INTEGER)"
            : "DATEDIFF({$a}, {$b})";
    }

    protected static function setting(string $key, mixed $default = null): mixed
    {
        try {
            return function_exists('setting') ? setting($key, $default) : $default;
        } catch (\Throwable) {
            return $default;
        }
    }
}
