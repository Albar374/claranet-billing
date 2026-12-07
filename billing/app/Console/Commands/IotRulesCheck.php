<?php

namespace App\Console\Commands;

use App\Support\Features\Iot\Rules\IotRules;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * MODUL PERANGKAT IoT — evaluasi berkala aturan peringatan (durasi, offline, jendela jadwal) untuk semua
 * aturan aktif × perangkat cakupannya, Perusahaan A & B. Pelengkap listener IotReadingIngested /
 * IotDeviceStatusChanged. Master: iot_enabled + iot_rules_enabled → berhenti sendiri bila mati.
 */
class IotRulesCheck extends Command
{
    protected $signature = 'iot:rules-check';

    protected $description = 'IoT: evaluasi aturan peringatan (durasi/offline/jadwal) semua perusahaan';

    public function handle(): int
    {
        if (!IotRules::enabled()) {
            $this->line('Aturan IoT nonaktif — lewati.');
            return self::SUCCESS;
        }

        $original = DB::getDefaultConnection();
        foreach (IotRules::connections() as $conn) {
            try {
                DB::setDefaultConnection($conn);
                config(['database.default' => $conn]);
                $r = IotRules::check($conn);
                $this->line("[{$conn}] aturan {$r['rules']} · perangkat {$r['devices']} · dibuka {$r['opened']} · selesai {$r['resolved']}");
            } catch (\Throwable $e) {
                $this->error("[{$conn}] gagal: " . $e->getMessage());
            } finally {
                DB::setDefaultConnection($original);
                config(['database.default' => $original]);
            }
        }
        return self::SUCCESS;
    }
}
