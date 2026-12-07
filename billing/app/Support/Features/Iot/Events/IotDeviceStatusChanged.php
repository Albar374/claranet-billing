<?php

namespace App\Support\Features\Iot\Events;

use App\Models\IotDevice;
use Illuminate\Foundation\Events\Dispatchable;

/** MODUL PERANGKAT IoT — dikirim Iot::ingest() saat perangkat berubah online ⇄ offline. */
class IotDeviceStatusChanged
{
    use Dispatchable;

    public function __construct(
        public IotDevice $device,
        public bool $online,
    ) {}
}
