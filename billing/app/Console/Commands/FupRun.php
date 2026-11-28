<?php

namespace App\Console\Commands;

use App\Support\Features\Fup\Fup;
use Illuminate\Console\Command;

class FupRun extends Command
{
    protected $signature = 'fup:run';
    protected $description = 'FUP & Night Boost: sampel pemakaian RADIUS lalu terapkan/lepas throttle & kecepatan malam (semua perusahaan)';

    public function handle(): int
    {
        // Sengaja TIDAK berhenti saat fup_enabled mati: kecepatan yang masih terpasang wajib dikembalikan.
        $r = Fup::run(fn ($m) => $this->line($m));
        if ($r['evaluated'] > 0 || $r['sampled'] > 0) {
            $this->info(sprintf('Sampel %d · dievaluasi %d · dipasang %d · dilepas %d · gagal %d',
                $r['sampled'], $r['evaluated'], $r['applied'], $r['reverted'], $r['failed']));
        }
        return self::SUCCESS;
    }
}
