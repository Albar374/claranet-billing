<?php

namespace App\Console\Commands;

use App\Support\Features\Iot\Iot;
use Illuminate\Console\Command;

/**
 * MODUL PERANGKAT IoT: perangkat online yang tidak terlihat > iot_offline_minutes (default 5) → transisi offline
 * lewat Iot::ingest (event + IotDeviceStatusChanged). Perusahaan A & B. Master: iot_enabled (default 0).
 */
class IotOfflineCheck extends Command
{
    protected $signature = 'iot:offline-check {--force : Jalankan walau iot_enabled mati}';
    protected $description = 'Perangkat IoT: tandai offline perangkat yang lama tidak terlihat (tiap menit)';

    public function handle(): int
    {
        if (!$this->option('force') && !Iot::enabled()) {
            $this->line('Perangkat IoT nonaktif (setting iot_enabled) — lewati.');
            return self::SUCCESS;
        }
        $total = 0;
        foreach (Iot::connections() as $conn) {
            try {
                $n = Iot::onConnection($conn, fn () => Iot::offlineCheck());
                $total += (int) $n;
                if ($n) $this->line("[{$conn}] ditandai offline: {$n}");
            } catch (\Throwable $e) {
                $this->error("[{$conn}] gagal: " . $e->getMessage());
            }
        }
        $this->info("Selesai. Perangkat ditandai offline: {$total} (batas " . Iot::offlineMinutes() . ' menit).');
        return self::SUCCESS;
    }
}
