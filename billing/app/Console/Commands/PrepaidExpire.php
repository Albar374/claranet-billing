<?php

namespace App\Console\Commands;

use App\Support\Features\Prepaid\Prepaid;
use Illuminate\Console\Command;

class PrepaidExpire extends Command
{
    protected $signature = 'prepaid:expire';
    protected $description = 'Paket Prabayar: isolir pelanggan yang masa aktifnya habis + pengingat H-1 (semua perusahaan)';

    public function handle(): int
    {
        if (!Prepaid::enabled()) {
            $this->line('Paket Prabayar nonaktif (setting prepaid_enabled).');
            return self::SUCCESS;
        }
        $log = fn ($m) => $this->line($m);

        $e = Prepaid::expireDue($log);
        $r = Prepaid::remindDue($log);
        if ($e['checked'] > 0 || $r['checked'] > 0) {
            $this->info(sprintf('Berakhir: diperiksa %d · diisolir %d · disambung %d · gagal %d | Pengingat H-1: %d terkirim',
                $e['checked'], $e['isolated'], $e['extended'], $e['failed'], $r['sent']));
        }
        return self::SUCCESS;
    }
}
