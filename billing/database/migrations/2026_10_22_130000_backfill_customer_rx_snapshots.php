<?php

use App\Services\CustomerRxSnapshotService;
use Illuminate\Database\Migrations\Migration;

/**
 * Backfill sekali: isi customers.rx_initial & rx_last dari onu_data yang SUDAH ADA,
 * supaya Laporan Pelanggan Baru langsung terisi tanpa menunggu sinkron ONU
 * berikutnya / jadwal 03:00. Untuk pelanggan lama, "redaman awal" = nilai saat ini
 * (nilai pertama yang sebenarnya tidak pernah tersimpan sebelumnya).
 * Idempoten: rx_initial yang sudah terisi tidak ditimpa.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(CustomerRxSnapshotService::class)->captureDaily();
    }

    public function down(): void
    {
        // Data snapshot — tidak dihapus saat rollback.
    }
};
