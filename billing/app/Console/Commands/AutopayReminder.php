<?php

namespace App\Console\Commands;

use App\Support\Features\Autopay;
use App\Support\Features\Wallet;
use Illuminate\Console\Command;

class AutopayReminder extends Command
{
    protected $signature = 'wallet:autopay-reminder {--dry-run : Hanya tampilkan pelanggan yang akan diingatkan}';
    protected $description = 'Ingatkan pelanggan bayar otomatis yang saldonya kurang N hari sebelum jatuh tempo (semua perusahaan)';

    public function handle(): int
    {
        if (!Wallet::enabled()) {
            $this->warn('Fitur saldo nonaktif (setting wallet_enabled).');
            return self::SUCCESS;
        }
        if (!Autopay::reminderEnabled()) {
            $this->warn('Pengingat bayar otomatis nonaktif (setting wallet_autopay_reminder_enabled).');
            return self::SUCCESS;
        }
        $days = Autopay::reminderDays();
        if (!$days) {
            $this->warn('Hari pengingat kosong (setting wallet_autopay_reminder_days).');
            return self::SUCCESS;
        }

        $dry = (bool) $this->option('dry-run');
        $r = Autopay::remindLowBalance($dry, fn ($m) => $this->line($m));
        $this->info(sprintf('%sH-%s · diperiksa %d tagihan · diingatkan %d · saldo cukup %d · sudah diingatkan %d',
            $dry ? '[DRY-RUN] ' : '', implode(',', $days), $r['checked'], $r['sent'], $r['enough'], $r['duplicate']));
        return self::SUCCESS;
    }
}
