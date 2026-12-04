<?php

namespace App\Console\Commands;

use App\Support\Features\Sla\Sla;
use Illuminate\Console\Command;

/**
 * SLA TIKET: hitung SLA tiket aktif yang belum punya baris, perbarui status pelanggaran, naikkan level eskalasi
 * (sekali per level per tiket). Semua perusahaan, idempoten. Dijadwalkan tiap 5 menit (routes/console.php).
 */
class SlaCheck extends Command
{
    protected $signature = 'sla:check {--limit=500 : Maks. tiket baru dihitung per perusahaan}';
    protected $description = 'SLA Tiket: perbarui pelanggaran & kirim eskalasi (semua perusahaan)';

    public function handle(): int
    {
        if (!Sla::enabled()) {
            $this->line('SLA Tiket nonaktif (setting sla_enabled).');
            return self::SUCCESS;
        }
        $limit = max(1, (int) $this->option('limit'));
        foreach (Sla::connections() as $conn) {
            try {
                $r = Sla::check($conn, now(), $limit);
                $this->line(sprintf('[%s] baru %d · diperbarui %d · eskalasi %d · notifikasi %d', $conn, $r['created'], $r['updated'], $r['escalated'], $r['notified']));
            } catch (\Throwable $e) {
                $this->error("[{$conn}] gagal: " . $e->getMessage());
            }
        }
        return self::SUCCESS;
    }
}
