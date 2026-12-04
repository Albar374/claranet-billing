<?php

namespace App\Console\Commands;

use App\Support\Features\DeviceRetrieval\DeviceRetrieval;
use Illuminate\Console\Command;

class DeviceRetrievalRemind extends Command
{
    protected $signature = 'device-retrieval:remind {--dry-run : Hanya tampilkan pelanggan yang akan diingatkan}';
    protected $description = 'Ingatkan lewat WA pelanggan berhenti yang perangkatnya belum dikembalikan (semua perusahaan)';

    public function handle(): int
    {
        if ((string) setting('device_retrieval_enabled', '0') !== '1') {
            $this->warn('Fitur Penarikan Perangkat nonaktif (setting device_retrieval_enabled).');
            return self::SUCCESS;
        }
        if (!DeviceRetrieval::reminderEnabled()) {
            $this->warn('Pengingat WA penarikan perangkat nonaktif (setting device_retrieval_wa_reminder).');
            return self::SUCCESS;
        }

        $dry = (bool) $this->option('dry-run');
        $r = DeviceRetrieval::remind($dry, fn ($m) => $this->line($m));
        $this->info(sprintf('%sPelanggan %d · terkirim %d · dilewati %d · gagal %d',
            $dry ? '[DRY-RUN] ' : '', $r['customers'], $r['sent'], $r['skipped'], $r['failed']));
        return self::SUCCESS;
    }
}
