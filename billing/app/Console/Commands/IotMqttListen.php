<?php

namespace App\Console\Commands;

use App\Support\Features\Iot\Iot;
use App\Support\Features\Iot\Mqtt\MqttListener;
use Illuminate\Console\Command;

/**
 * MODUL PERANGKAT IoT — MQTT: dengarkan broker semua akun MQTT aktif (Perusahaan A & B) selama --seconds
 * (default 55, dijadwalkan tiap menit di latar belakang) → Iot::ingest. Tasmota / ESPHome / JSON kustom.
 * Master: iot_enabled (default 0).
 */
class IotMqttListen extends Command
{
    protected $signature = 'iot:mqtt-listen {--seconds=55 : Lama mendengarkan (detik)} {--account= : Hanya ID akun ini} {--force : Jalankan walau iot_enabled mati}';
    protected $description = 'Perangkat IoT: dengarkan broker MQTT (Tasmota/ESPHome/JSON) dan simpan nilai perangkat';

    public function handle(): int
    {
        if (!$this->option('force') && !Iot::enabled()) {
            $this->line('Perangkat IoT nonaktif (setting iot_enabled) — lewati.');
            return self::SUCCESS;
        }
        $seconds = max(1, min(300, (int) $this->option('seconds')));
        $account = $this->option('account') ? (int) $this->option('account') : null;

        $r = (new MqttListener(fn ($m) => $this->line($m)))->run($seconds, $account);
        $this->info(sprintf('Akun MQTT %d · tersambung %d · pesan %d · disimpan %d · galat %d',
            $r['accounts'], $r['connected'], $r['messages'], $r['ingested'], $r['errors']));
        return self::SUCCESS;
    }
}
