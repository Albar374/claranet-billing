<?php

namespace App\Console\Commands;

use App\Support\Features\Booking\BookingNotifier;
use App\Support\Features\Booking\InstallBooking;
use Illuminate\Console\Command;

/**
 * BOOKING JADWAL PEMASANGAN: pengingat WA H-1 ke calon pelanggan (semua perusahaan).
 * Dijadwalkan tiap jam; dikirim mulai jam booking_remind_hour (default 9 WIB), sekali per booking+slot.
 */
class BookingRemind extends Command
{
    protected $signature = 'booking:remind {--dry-run : Hanya tampilkan booking yang akan diingatkan}';
    protected $description = 'Kirim pengingat WhatsApp H-1 jadwal pemasangan (idempoten per booking, semua perusahaan)';

    public function handle(): int
    {
        if (!class_exists(InstallBooking::class) || !InstallBooking::enabled()) {
            $this->warn('Booking jadwal pemasangan nonaktif (setting booking_enabled).');
            return self::SUCCESS;
        }
        $dry = (bool) $this->option('dry-run');
        if (!$dry && !BookingNotifier::waEnabled()) {
            $this->warn('WhatsApp nonaktif (whatsapp_enabled / booking_wa_enabled).');
            return self::SUCCESS;
        }

        try {
            $r = BookingNotifier::remindDue($dry, fn ($m) => $this->line($m));
        } catch (\Throwable $e) {
            report($e);
            $this->error('Gagal: ' . $e->getMessage());
            return self::FAILURE;
        }

        $this->info(sprintf('%sdiperiksa %d · terkirim %d · gagal %d · sudah diingatkan %d · tanpa nomor %d',
            $dry ? '[DRY-RUN] ' : '', $r['checked'], $r['sent'], $r['failed'], $r['duplicate'], $r['skipped']));
        return self::SUCCESS;
    }
}
