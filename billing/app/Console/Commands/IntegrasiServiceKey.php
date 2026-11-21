<?php

namespace App\Console\Commands;

use App\Services\ActivityLogger;
use App\Services\IntegrasiGateway;
use Illuminate\Console\Command;

/**
 * Kelola kunci layanan integrasi MyAsistant (setting terenkripsi
 * `integrasi_service_key`). Kunci hanya ditampilkan SEKALI saat dibuat/dirotasi;
 * kunci lama tidak pernah ditampilkan.
 *
 *   php artisan integrasi:service-key           → status; buat kunci bila belum ada
 *   php artisan integrasi:service-key --rotate  → ganti kunci (kunci lama langsung tak berlaku)
 */
class IntegrasiServiceKey extends Command
{
    protected $signature = 'integrasi:service-key {--rotate : Ganti kunci yang sudah ada dengan kunci baru}';

    protected $description = 'Buat atau rotasi kunci layanan integrasi MyAsistant (X-Service-Key)';

    public function handle(): int
    {
        $exists = IntegrasiGateway::currentKey() !== null;

        if ($exists && !$this->option('rotate')) {
            $s = IntegrasiGateway::status();
            $this->info('Kunci layanan integrasi sudah ada (tidak ditampilkan).');
            $this->line('  Terakhir dirotasi : ' . ($s['rotated_at'] ?? '-'));
            $this->line('  Terakhir dipakai  : ' . ($s['last_used_at'] ?? '-'));
            $this->line('  Panggilan 24 jam  : ' . $s['calls_24h'] . ' berhasil, ' . $s['failed_24h'] . ' ditolak');
            $this->line('Gunakan --rotate untuk membuat kunci baru.');
            return self::SUCCESS;
        }

        $key = IntegrasiGateway::rotateKey();
        ActivityLogger::log(IntegrasiGateway::LOG_TYPE, $exists ? 'integrasi.key.rotated' : 'integrasi.key.created',
            ($exists ? 'Kunci layanan integrasi dirotasi' : 'Kunci layanan integrasi dibuat') . ' via artisan',
            ['user_name' => 'artisan', 'level' => 'notice', 'location' => 'CLI']);

        $this->info($exists ? 'Kunci lama sudah TIDAK berlaku. Kunci baru:' : 'Kunci layanan integrasi dibuat:');
        $this->newLine();
        $this->line('  ' . $key);
        $this->newLine();
        $this->warn('Simpan sekarang di konfigurasi MyAsistant (header X-Service-Key). Kunci ini tidak akan ditampilkan lagi.');
        return self::SUCCESS;
    }
}
