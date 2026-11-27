<?php

namespace App\Console\Commands;

use App\Support\Features\WaSafe\WaSafeBroadcast;
use Illuminate\Console\Command;

/**
 * Runner antrian broadcast WA Mode Aman (dijadwalkan tiap menit). Per putaran (< 50 detik):
 * patuhi kuota harian, jeda acak antar pesan, dan gate balasan per batch. Semua perusahaan.
 * Tetap memproses antrian yang sudah ada walau Mode Aman dimatikan setelahnya.
 */
class WaBroadcastRun extends Command
{
    protected $signature = 'wa:broadcast-run';
    protected $description = 'Kirim antrian broadcast WhatsApp Mode Aman (jeda acak, gate balasan, kuota harian)';

    public function handle(): int
    {
        $r = self::runOnce(fn ($m) => $this->line($m));
        $this->info("Terkirim {$r['sent']} · gagal {$r['failed']} · berhenti: {$r['stop']}");
        return self::SUCCESS;
    }

    public static function runOnce(?callable $log = null): array
    {
        try {
            return WaSafeBroadcast::run($log);
        } catch (\Throwable $e) {
            report($e);
            return ['sent' => 0, 'failed' => 0, 'stop' => 'error: ' . $e->getMessage()];
        }
    }
}
