<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Helper untuk portal staf bersama (teknisi/gudang/sales) yang perlu
 * menggabungkan data dari dua database perusahaan.
 *
 * Cara pakai:
 *   $tickets = CompanyMerge::collect(
 *       fn($conn) => Ticket::on($conn)->where(...)->get()
 *   );
 *
 * Setiap item hasil akan mendapat atribut `_company` berisi 1 atau 2.
 */
class CompanyMerge
{
    /**
     * Jalankan callback untuk setiap koneksi dan gabungkan hasilnya.
     *
     * @param  callable(string $connection): Collection  $callback
     */
    public static function collect(callable $callback): Collection
    {
        $ctx = app(CompanyContext::class);

        return collect($ctx->allConnections())->flatMap(function (string $conn) use ($callback, $ctx) {
            $companyId = $conn === CompanyContext::CONNECTION_B
                ? CompanyContext::COMPANY_B
                : CompanyContext::COMPANY_A;

            return $callback($conn)->each(function ($item) use ($companyId) {
                // Tandai dari perusahaan mana item ini berasal
                if (is_object($item)) {
                    $item->_company = $companyId;
                }
            });
        });
    }

    /**
     * Ambil satu record dari kedua DB, return yang pertama ditemukan.
     *
     * @param  callable(string $connection): mixed  $callback
     */
    public static function first(callable $callback): mixed
    {
        $ctx = app(CompanyContext::class);

        foreach ($ctx->allConnections() as $conn) {
            $result = $callback($conn);
            if ($result) return $result;
        }
        return null;
    }

    /**
     * Hitung total dari kedua DB.
     *
     * @param  callable(string $connection): int  $callback
     */
    public static function sum(callable $callback): int
    {
        $ctx = app(CompanyContext::class);
        return collect($ctx->allConnections())->sum($callback);
    }

    /**
     * Label nama perusahaan untuk ditampilkan di UI.
     */
    public static function companyLabel(int $companyId): string
    {
        return CompanyContext::nameFor($companyId) ?? "Perusahaan #{$companyId}";
    }

    /**
     * Badge HTML untuk label perusahaan di tabel.
     */
    public static function companyBadge(int $companyId): string
    {
        // Mode satu perusahaan: tidak ada badge A/B.
        if (CompanyContext::singleCompany()) {
            return '';
        }
        return match ($companyId) {
            CompanyContext::COMPANY_A =>
                '<span class="inline-flex items-center gap-1 px-2 py-0.5 bg-blue-50 text-blue-700 rounded text-xs font-medium">
                    <i class="fas fa-building" style="font-size:8px"></i> A
                 </span>',
            CompanyContext::COMPANY_B =>
                '<span class="inline-flex items-center gap-1 px-2 py-0.5 bg-amber-50 text-amber-700 rounded text-xs font-medium">
                    <i class="fas fa-building" style="font-size:8px"></i> B
                 </span>',
            default => "<span class=\"text-xs text-gray-400\">#$companyId</span>",
        };
    }
}
