<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Services\CompanyContext;
use App\Services\RadiusService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Pantau transisi PPPoE offline (via RADIUS) di background lalu PUSH ke NOC Online
 * agar NOC otomatis mendiagnosa. Billing = sumber, NOC = pemeriksa.
 *
 * Filter default supaya tak membanjiri:
 *  - Hanya pelanggan AKTIF (status=active, service_status≠isolir) — offline isolir itu wajar.
 *  - Abaikan bila RADIUS off / NOC belum dikonfigurasi.
 *
 * Konfigurasi (Settings):
 *  - noc_push_enabled : '1' aktif
 *  - noc_base_url     : URL NOC, mis. http://10.1.200.15:3200
 *  - noc_api_key      : API key NOC (= API_KEY di .env NOC)
 */
class NocWatchPppoe extends Command
{
    protected $signature = 'noc:watch-pppoe';
    protected $description = 'Deteksi PPPoE offline & push ke NOC Online untuk auto-diagnosa';

    private const ONLINE_SET = 'noc:pppoe_online_set';
    private const PUSHED      = 'noc:pppoe_pushed';   // anti-dobel push per user (TTL pendek)

    public function handle(): int
    {
        if (setting('noc_push_enabled', '0') !== '1') return self::SUCCESS;
        $nocUrl = rtrim((string) setting('noc_base_url', ''), '/');
        $nocKey = (string) setting('noc_api_key', '');
        if ($nocUrl === '' || $nocKey === '') { $this->warn('NOC belum dikonfigurasi (noc_base_url/noc_api_key).'); return self::SUCCESS; }

        $radius = app(RadiusService::class);
        if (!$radius->enabled()) return self::SUCCESS;

        // Set online sekarang vs sebelumnya → yang baru OFFLINE.
        $online = array_keys($radius->onlineSessions());
        $onlineSet = array_fill_keys($online, true);
        $prev = (array) Cache::get(self::ONLINE_SET, []);
        $isFirst = empty($prev);
        Cache::put(self::ONLINE_SET, $onlineSet, 3600);
        if ($isFirst) return self::SUCCESS; // baseline pertama

        $wentDown = array_values(array_diff(array_keys($prev), $online));
        if (!$wentDown) return self::SUCCESS;

        // Ambil pelanggan AKTIF (non-isolir) yang username-nya baru offline, lintas-DB.
        $targets = [];      // username => nama
        $byOlt   = [];      // olt_device_id => count (deteksi gangguan massal)
        foreach ([CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B] as $conn) {
            try {
                Customer::on($conn)
                    ->whereIn('pppoe_username', $wentDown)
                    ->where('status', 'active')
                    ->where(fn ($q) => $q->whereNull('service_status')->orWhere('service_status', '!=', 'isolir'))
                    ->get(['name', 'pppoe_username', 'olt_device_id'])
                    ->each(function ($c) use (&$targets, &$byOlt) {
                        $targets[$c->pppoe_username] = $c->name;
                        if ($c->olt_device_id) $byOlt[$c->olt_device_id] = ($byOlt[$c->olt_device_id] ?? 0) + 1;
                    });
            } catch (\Throwable) {}
        }
        if (!$targets) return self::SUCCESS;

        // Tandai gangguan massal: ≥5 pelanggan satu OLT offline bersamaan.
        $massOlt = array_keys(array_filter($byOlt, fn ($n) => $n >= 5));

        $pushed = (array) Cache::get(self::PUSHED, []);
        $sent = 0;
        foreach ($targets as $username => $name) {
            if (isset($pushed[$username]) && (time() - $pushed[$username]) < 600) continue; // anti-dobel 10 mnt
            $pushed[$username] = time();
            $this->pushToNoc($nocUrl, $nocKey, $username, $name, count($targets), count($massOlt) > 0);
            $sent++;
            if ($sent >= 30) break; // cap per menit
        }
        Cache::put(self::PUSHED, $pushed, 1800);

        $this->info("PPPoE offline: {$sent} pelanggan aktif di-push ke NOC" . ($massOlt ? ' (gangguan massal OLT terdeteksi)' : '') . '.');
        return self::SUCCESS;
    }

    private function pushToNoc(string $url, string $key, string $username, ?string $name, int $batch, bool $mass): void
    {
        try {
            \Illuminate\Support\Facades\Http::withHeaders(['x-api-key' => $key])
                ->timeout(8)
                ->post($url . '/api/pppoe-offline', [
                    'username' => $username,
                    'name'     => $name,
                    'batch'    => $batch,
                    'mass_outage' => $mass,
                ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[NocWatchPppoe] push gagal: ' . $e->getMessage());
        }
    }
}
