<?php

namespace App\Support\Features\Iot\Events;

use App\Models\IotDevice;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * MODUL PERANGKAT IoT — dikirim Iot::ingest() setiap ada nilai baru.
 * $values = nilai yang baru masuk (metric => float); $previousValues = last_values sebelum ingest.
 * Listener berjalan di koneksi DB default yang sedang aktif (perusahaan perangkat).
 */
class IotReadingIngested
{
    use Dispatchable;

    public function __construct(
        public IotDevice $device,
        public array $values,
        public array $previousValues,
    ) {}
}
