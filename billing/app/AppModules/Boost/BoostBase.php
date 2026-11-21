<?php

namespace App\AppModules\Boost;

use App\AppModules\AppModule;
use App\Models\User;
use App\Support\Features\BoostView;

/**
 * Dasar modul Speed Boost (menu web boosts.index, izin boosts.index).
 * Baca-saja di aplikasi: kelola produk / hentikan boost tetap lewat halaman web admin.
 */
abstract class BoostBase extends AppModule
{
    public function menuRoutes(): array { return ['boosts.index']; }
    public function permission(): string { return 'boosts.index'; }
    public function icon(): string { return 'fa-bolt'; }

    /** Tabel/kelas backend belum ada → modul tidak ditawarkan (hindari query ke tabel yang tidak ada). */
    public function canView(User $user): bool
    {
        return BoostView::ready() && parent::canView($user);
    }

    public function canWrite(User $user): bool
    {
        return false;
    }

    /** Staf bersama melihat boost kedua perusahaan (pola CompanyMerge) — hanya koneksi yang tabelnya sudah ada. */
    public function companies(User $user): array
    {
        $conns = array_values(array_filter(self::mergedConnections(), fn ($c) => BoostView::ready($c)));
        return count($conns) >= 2 ? $conns : [];
    }
}
