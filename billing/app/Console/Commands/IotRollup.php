<?php

namespace App\Console\Commands;

use App\Support\Features\Iot\Iot;
use Illuminate\Console\Command;

/**
 * MODUL PERANGKAT IoT: rollup pembacaan mentah → per jam (avg/min/max/last/samples, idempoten) lalu retensi:
 * mentah > iot_raw_days (default 14), rollup > 400 hari, event & log perintah > 400 hari. Perusahaan A & B.
 * Tetap berjalan walau iot_enabled mati supaya retensi terjaga (tabel kosong = no-op).
 */
class IotRollup extends Command
{
    protected $signature = 'iot:rollup {--no-prune : Lewati penghapusan data lama}';
    protected $description = 'Perangkat IoT: rollup per jam + retensi data lama';

    public function handle(): int
    {
        foreach (Iot::connections() as $conn) {
            try {
                Iot::onConnection($conn, function () use ($conn) {
                    $r = Iot::rollup();
                    $msg = sprintf('[%s] rollup %d perangkat · %d baris', $conn, $r['devices'], $r['rows']);
                    if (!$this->option('no-prune')) {
                        $p = Iot::prune();
                        $msg .= sprintf(' · hapus mentah %d · rollup %d · event %d · perintah %d', $p['raw'], $p['hourly'], $p['events'], $p['commands']);
                    }
                    $this->line($msg);
                });
            } catch (\Throwable $e) {
                $this->error("[{$conn}] gagal: " . $e->getMessage());
            }
        }
        $this->info('Selesai.');
        return self::SUCCESS;
    }
}
