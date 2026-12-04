<?php

namespace App\Console\Commands;

use App\Support\Features\PartnerApi\PartnerApi;
use App\Support\Features\PartnerApi\Webhooks;
use Illuminate\Console\Command;

/**
 * WEBHOOK MITRA: kirim antrian partner_webhook_deliveries yang jatuh tempo (HMAC-SHA256, retry backoff) — semua
 * perusahaan. Dijadwalkan tiap menit (routes/console.php), satu putaran ≤ --budget detik. Berhenti bila
 * partner_api_enabled = 0.
 */
class PartnerWebhooksDispatch extends Command
{
    protected $signature = 'partner:webhooks-dispatch {--limit=200 : Maks. pengiriman per perusahaan per putaran} {--budget=50 : Batas waktu satu putaran (detik)}';
    protected $description = 'Webhook Mitra: kirim antrian webhook yang jatuh tempo (semua perusahaan)';

    public function handle(): int
    {
        if (!PartnerApi::enabled()) {
            $this->line('Integrasi Mitra nonaktif (setting partner_api_enabled).');
            return self::SUCCESS;
        }
        $deadline = microtime(true) + max(5, (int) $this->option('budget'));
        $limit = max(1, (int) $this->option('limit'));
        foreach (PartnerApi::connections() as $conn) {
            try {
                $r = Webhooks::dispatch($conn, $limit, $deadline);
                $this->line(sprintf('[%s] terkirim %d · dijadwalkan ulang %d · gagal %d', $conn, $r['sent'], $r['retry'], $r['failed']));
            } catch (\Throwable $e) {
                $this->error("[{$conn}] gagal: " . $e->getMessage());
            }
        }
        return self::SUCCESS;
    }
}
