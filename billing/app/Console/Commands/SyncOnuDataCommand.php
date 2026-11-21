<?php

namespace App\Console\Commands;

use App\Jobs\FetchOnuDataJob;
use App\Models\OltDevice;
use Illuminate\Console\Command;

class SyncOnuDataCommand extends Command
{
    protected $signature = 'onu:sync
                            {--olt= : ID OLT tertentu (opsional, default semua OLT aktif)}
                            {--loop : Jalankan terus menerus dengan interval --interval detik}
                            {--interval=600 : Interval loop dalam detik (default 10 menit) — beri jeda agar OLT tak terus-menerus sibuk telnet & tidak bentrok dgn query live}
                            {--rx-only : Sync ringan, hanya update RX power (tanpa SN/nama/deskripsi)}
                            {--with-mac : Ambil juga MAC ONU (show mac dynamic) + auto-link pelanggan via MAC}';

    protected $description = 'Ambil data ONU dari semua OLT aktif dan simpan ke database';

    public function handle(): int
    {
        $oltId    = $this->option('olt') ? (int) $this->option('olt') : null;
        $loop     = (bool) $this->option('loop');
        $interval = max(60, (int) $this->option('interval'));

        if ($loop) {
            $this->info('[ONU Sync Service] Berjalan dalam mode loop.');
            $this->info('[ONU Sync Service] Sync awal LENGKAP (SN+nama), lalu interval HANYA RX power.');
            $this->info('[ONU Sync Service] Interval dari pengaturan admin (menit), fallback --interval.');
            $this->info('[ONU Sync Service] Tekan Ctrl+C untuk berhenti.');
            $this->newLine();

            // Sekali di awal: full sync supaya SN/nama/deskripsi terisi.
            $this->runSync($oltId, false);

            while (true) {
                // Interval dinamis: baca pengaturan admin tiap siklus → perubahan
                // berlaku tanpa restart service. 0/unset = pakai opsi --interval.
                $settingMin = (int) \App\Models\Setting::get('onu_sync_interval_minutes', 0);
                $wait = $settingMin > 0 ? max(60, $settingMin * 60) : $interval;
                $this->info('[ONU Sync] Menunggu ' . $wait . ' detik...');
                sleep($wait);
                // Siklus berikutnya: RX-only (ringan & cepat).
                $this->runSync($oltId, true);
            }
        } else {
            // Manual / sekali jalan: full sync (kecuali --rx-only). --with-mac → ambil MAC + auto-link.
            $this->runSync($oltId, (bool) $this->option('rx-only'), (bool) $this->option('with-mac'));
        }

        return self::SUCCESS;
    }

    private function runSync(?int $oltId, bool $rxOnly = false, bool $withMac = false): void
    {
        $label = $oltId
            ? (OltDevice::find($oltId)?->name ?? "OLT #{$oltId}")
            : 'semua OLT';
        $mode = $rxOnly ? 'RX-only' : ($withMac ? 'LENGKAP + MAC' : 'LENGKAP');

        $this->info('[' . now()->format('Y-m-d H:i:s') . "] Mulai sync ({$mode}) ONU dari {$label}...");

        try {
            FetchOnuDataJob::dispatchSync($oltId, $rxOnly, null, $withMac);
            $this->info('[' . now()->format('Y-m-d H:i:s') . '] Selesai.');
        } catch (\Throwable $e) {
            $this->error('[' . now()->format('Y-m-d H:i:s') . '] Error: ' . $e->getMessage());
        }
    }
}
