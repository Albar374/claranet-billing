<?php

namespace App\Console\Commands;

use App\Models\IotAccount;
use App\Support\Features\Iot\Iot;
use Illuminate\Console\Command;

/**
 * MODUL PERANGKAT IoT: poll semua akun aktif ber-driver polling (Tuya, eWeLink, Shelly, SNMP) di Perusahaan A & B
 * → Iot::ingest. Tiap akun ±20 dtk (driver membatasi waktunya sendiri); akun yang gagal mundur (backoff
 * 1→30 menit lewat next_poll_at). Driver push (webhook/MQTT) dilewati. Master: iot_enabled (default 0).
 */
class IotPoll extends Command
{
    protected $signature = 'iot:poll {--force : Jalankan walau iot_enabled mati / abaikan backoff} {--account= : Hanya ID akun ini}';
    protected $description = 'Perangkat IoT: ambil status/nilai perangkat dari akun ber-driver polling (tiap menit)';

    public function handle(): int
    {
        $force = (bool) $this->option('force');
        if (!$force && !Iot::enabled()) {
            $this->line('Perangkat IoT nonaktif (setting iot_enabled) — lewati.');
            return self::SUCCESS;
        }

        $budget = 50; // detik untuk seluruh putaran (jadwal tiap menit)
        $started = microtime(true);
        $tot = ['ok' => 0, 'failed' => 0, 'skipped' => 0, 'deferred' => 0, 'updated' => 0];

        foreach (Iot::connections() as $conn) {
            try {
                Iot::onConnection($conn, function () use ($force, $budget, $started, &$tot, $conn) {
                    $q = IotAccount::query()->where('is_active', true)->orderBy('id');
                    if ($this->option('account')) $q->where('id', (int) $this->option('account'));
                    foreach ($q->get() as $a) {
                        if (microtime(true) - $started > $budget) { $tot['deferred']++; continue; }
                        if (!$force && !Iot::pollDue($a)) { $tot['skipped']++; continue; }
                        $r = Iot::pollAccount($a);
                        $tot[$r['status']] = ($tot[$r['status']] ?? 0) + 1;
                        $tot['updated'] += $r['updated'];
                        if ($r['status'] !== 'skipped' || $this->output->isVerbose()) {
                            $this->line(sprintf('[%s] akun #%d %s (%s): %s — %s', $conn, $a->id, $a->name, $a->driver, $r['status'], $r['message']));
                        }
                    }
                });
            } catch (\Throwable $e) {
                $this->error("[{$conn}] gagal: " . $e->getMessage());
            }
        }

        $this->info(sprintf('Akun ok %d · gagal %d · dilewati %d · ditunda %d · perangkat diperbarui %d',
            $tot['ok'], $tot['failed'], $tot['skipped'], $tot['deferred'], $tot['updated']));
        return self::SUCCESS;
    }
}
