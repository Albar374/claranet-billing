<?php

namespace App\AppModules\Portal;

/** Gudang → Barang Perlu Dicek (checks): transaksi `check` aktif. Aksi: kembalikan ke stok / tandai rusak. */
class GdChecksModule extends GdDamagedModule
{
    public function key(): string { return 'gd-checks'; }
    public function menuRoutes(): array { return ['gudang.checks']; }
    public function title(): string { return 'Barang Perlu Dicek'; }
    public function icon(): string { return 'fa-magnifying-glass'; }
    protected function trxType(): string { return 'check'; }
}
