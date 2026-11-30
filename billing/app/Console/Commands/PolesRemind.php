<?php

namespace App\Console\Commands;

use App\Support\Features\Poles\Poles;
use Illuminate\Console\Command;

class PolesRemind extends Command
{
    protected $signature = 'poles:remind';
    protected $description = 'Sewa Tiang & Izin: pengingat sewa tiang jatuh tempo & izin jaringan habis (notifikasi staf + WA opsional, semua perusahaan)';

    public function handle(): int
    {
        if ((string) setting('poles_enabled', '0') !== '1') {
            $this->line('Sewa Tiang & Izin nonaktif (setting poles_enabled).');
            return self::SUCCESS;
        }
        $r = Poles::remind(fn ($m) => $this->line($m));
        $this->info(sprintf('Sewa %d · izin %d · notifikasi %d · WA %d · gagal %d', $r['leases'], $r['permits'], $r['notified'], $r['wa'], $r['failed']));
        return self::SUCCESS;
    }
}
