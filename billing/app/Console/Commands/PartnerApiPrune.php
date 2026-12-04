<?php

namespace App\Console\Commands;

use App\Support\Features\PartnerApi\PartnerApi;
use Illuminate\Console\Command;

/**
 * INTEGRASI MITRA: hapus log permintaan API > partner_api_log_days (default 30) dan log pengiriman webhook selesai
 * (terkirim/gagal) > partner_webhook_log_days (default 30) — semua perusahaan. Tabel kosong / belum ada = no-op.
 */
class PartnerApiPrune extends Command
{
    protected $signature = 'partner:api-prune {--days= : Override retensi log API (hari)} {--webhook-days= : Override retensi log webhook (hari)}';
    protected $description = 'Integrasi Mitra: pangkas log permintaan API & log pengiriman webhook lama';

    public function handle(): int
    {
        $api = $this->option('days') !== null ? max(1, (int) $this->option('days')) : null;
        $hook = $this->option('webhook-days') !== null ? max(1, (int) $this->option('webhook-days')) : null;
        $r = PartnerApi::prune($api, $hook);
        $this->info("Log API dihapus: {$r['logs']}. Log pengiriman webhook dihapus: {$r['deliveries']}.");
        return self::SUCCESS;
    }
}
