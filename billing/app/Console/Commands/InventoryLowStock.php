<?php

namespace App\Console\Commands;

use App\Support\Features\Inventory\LowStock;
use Illuminate\Console\Command;

class InventoryLowStock extends Command
{
    protected $signature = 'inventory:low-stock {--dry-run : Hanya tampilkan jumlah barang menipis tanpa mengirim notifikasi}';
    protected $description = 'Peringatan stok menipis (stok <= minimum) ke staf gudang + WA ringkasan, maks. sekali per barang per hari';

    public function handle(): int
    {
        if (!LowStock::enabled()) {
            $this->warn('Fitur Stok Menipis nonaktif (setting inventory_lowstock_enabled).');
            return self::SUCCESS;
        }
        if (!LowStock::ready()) {
            $this->warn('Tabel stok menipis belum ada. Jalankan php artisan migrate.');
            return self::SUCCESS;
        }
        $dry = (bool) $this->option('dry-run');
        $r = LowStock::runAlerts($dry);
        $this->info(sprintf('%sMenipis %d barang · baru hari ini %d · notifikasi staf %d · WA %d',
            $dry ? '[DRY-RUN] ' : '', $r['low'], $r['new'], $r['users'], $r['wa']));
        return self::SUCCESS;
    }
}
