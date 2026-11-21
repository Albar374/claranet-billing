<?php

namespace App\Console\Commands;

use App\Support\Features\Boost;
use Illuminate\Console\Command;

class BoostExpire extends Command
{
    protected $signature = 'boost:expire';
    protected $description = 'Kembalikan kecepatan pelanggan ke paket untuk Speed Boost yang sudah habis (semua perusahaan)';

    public function handle(): int
    {
        // Sengaja TIDAK berhenti saat boost_enabled mati: boost yang sudah berjalan wajib dikembalikan.
        $r = Boost::expireDue(fn ($m) => $this->line($m));
        if ($r['checked'] > 0) {
            $this->info(sprintf('Diperiksa %d boost · dikembalikan %d · gagal %d', $r['checked'], $r['reverted'], $r['failed']));
        }
        return self::SUCCESS;
    }
}
