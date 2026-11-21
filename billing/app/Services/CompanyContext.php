<?php

namespace App\Services;

/**
 * Menyimpan "konteks perusahaan" untuk request yang sedang berjalan.
 *
 * company_id = 1  → gunakan koneksi 'mysql'   (Pandawa NET)
 * company_id = 2  → gunakan koneksi 'mysql_b'  (PT. Pandawa Global Telematika)
 * company_id = null → staf bersama, tidak ada konteks tunggal
 *
 * Singleton — didaftarkan di AppServiceProvider.
 */
class CompanyContext
{
    public const COMPANY_A = 1;
    public const COMPANY_B = 2;

    public const CONNECTION_A = 'mysql';
    public const CONNECTION_B = 'mysql_b';

    /**
     * Nama default — dipakai sebagai fallback kalau setting belum diset.
     * Nama AKTUAL bisa diubah lewat halaman Pengaturan via key
     *   `company_a_name`  dan  `company_b_name`.
     * Gunakan `CompanyContext::nameFor($cid)` untuk dapat nama dinamis.
     */
    public const COMPANIES = [
        self::COMPANY_A => ['name' => 'Perusahaan A', 'connection' => self::CONNECTION_A, 'setting_key' => 'company_a_name'],
        self::COMPANY_B => ['name' => 'Perusahaan B', 'connection' => self::CONNECTION_B, 'setting_key' => 'company_b_name'],
    ];

    /**
     * Resolve nama perusahaan: prioritaskan setting yang bisa diubah lewat UI,
     * fallback ke nama default di const COMPANIES.
     */
    public static function nameFor(int $companyId): ?string
    {
        $meta = self::COMPANIES[$companyId] ?? null;
        if (!$meta) return null;
        $value = trim((string) \App\Models\Setting::get($meta['setting_key'], ''));
        return $value !== '' ? $value : $meta['name'];
    }

    /** Koneksi DB untuk company tertentu. */
    public static function connectionFor(int $companyId): ?string
    {
        return self::COMPANIES[$companyId]['connection'] ?? null;
    }

    private ?int $companyId = null;

    public function set(?int $companyId): void
    {
        $this->companyId = $companyId;
    }

    public function id(): ?int
    {
        return $this->companyId;
    }

    /** Koneksi DB aktif untuk request ini. */
    public function connection(): string
    {
        return $this->companyId === self::COMPANY_B
            ? self::CONNECTION_B
            : self::CONNECTION_A;
    }

    /**
     * Mode satu perusahaan (fork skynet-billing). Bila aktif, seluruh logika
     * dual-DB dikolapskan ke koneksi tunggal 'mysql'.
     */
    public static function singleCompany(): bool
    {
        return (bool) config('app.single_company', false);
    }

    /** Semua koneksi yang terdaftar. */
    public function allConnections(): array
    {
        // Single-company: hanya satu DB. Mencegah CompanyMerge/autoMigrate
        // memproses koneksi B (yang menunjuk ke DB yang sama) dua kali.
        if (self::singleCompany()) {
            return [self::CONNECTION_A];
        }
        return [self::CONNECTION_A, self::CONNECTION_B];
    }

    public function isCompanyB(): bool
    {
        return $this->companyId === self::COMPANY_B;
    }

    public function name(): ?string
    {
        if ($this->companyId === null) return null;
        return self::nameFor($this->companyId);
    }

    /** Apakah user ini staf bersama (teknisi/gudang/sales) — bisa lihat semua perusahaan. */
    public function isSharedStaff(): bool
    {
        return is_null($this->companyId);
    }
}
