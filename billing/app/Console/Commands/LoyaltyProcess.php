<?php

namespace App\Console\Commands;

use App\Support\Features\Loyalty\Loyalty;
use Illuminate\Console\Command;

/**
 * POIN LOYALITAS (semua perusahaan): hanguskan poin kedaluwarsa, poin masa berlangganan (tonggak N bulan),
 * poin referal berhasil. Idempoten (ref unik per pelanggan) — aman dijalankan berulang.
 */
class LoyaltyProcess extends Command
{
    protected $signature = 'loyalty:process';
    protected $description = 'Poin Loyalitas: poin hangus, poin masa berlangganan & referal (semua perusahaan)';

    public function handle(): int
    {
        if (!Loyalty::enabled()) {
            $this->line('Poin Loyalitas nonaktif (setting loyalty_enabled).');
            return self::SUCCESS;
        }
        $log = fn ($m) => $this->line($m);
        $e = Loyalty::expireDue($log);
        $t = Loyalty::awardTenure($log);
        $r = Loyalty::awardReferrals($log);
        $this->info(sprintf('Hangus %d baris (%d poin) · masa berlangganan %d · referal %d', $e['rows'], $e['points'], $t, $r));
        return self::SUCCESS;
    }
}
