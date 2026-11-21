<?php

namespace App\Jobs;

use App\Models\OltDevice;
use App\Services\OltService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class FetchHsgqJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 120;
    public int $tries   = 1;

    public function __construct(public readonly int $oltId) {}

    public function handle(): void
    {
        $olt = OltDevice::find($this->oltId);
        if (!$olt) return;

        $telnetDev                  = $olt->replicate(['id']);
        $telnetDev->id              = $olt->id;
        $telnetDev->connection_type = 'telnet';

        $svc    = new OltService();
        $result = $svc->getHsgqInterfaces($telnetDev);

        if ($result['ok']) {
            Cache::put('olt_hsgq_iface_' . $olt->id, [
                'data' => $result,
                'at'   => now()->toDateTimeString(),
            ], 300);
            Log::info("FetchHsgqJob: {$olt->name} — " . count($result['rows']) . " ONU.");
        } else {
            Log::warning("FetchHsgqJob: {$olt->name} gagal — " . $result['error']);
        }
    }
}
