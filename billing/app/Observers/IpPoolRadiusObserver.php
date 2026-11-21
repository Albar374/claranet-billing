<?php

namespace App\Observers;

use App\Models\IpPool;
use App\Services\RadiusService;

/**
 * DUAL-WRITE LIVE IpPool → RADIUS (radippool).
 *
 * IpPool adalah sumber tunggal yang juga didorong ke MikroTik (`/ip/pool` via
 * MikrotikService::addIpPool dari `name` + `ranges`). Sebelumnya radippool hanya
 * diisi sekali lewat tombol Migrasi (snapshot), sehingga pool RADIUS & MikroTik
 * bisa berbeda saat pool ditambah/diubah setelahnya. Observer ini menyamakan isi
 * radippool dengan ranges SETIAP pool disimpan/dihapus → RADIUS = MikroTik.
 *
 * Idempotent & SILENT-FAIL (lihat RadiusService::syncPool/deletePool). Dipasang
 * berdampingan dengan SharedConfigMirrorObserver (mirror A↔B) di AppServiceProvider.
 */
class IpPoolRadiusObserver
{
    /** Create & update → samakan isi radippool dengan ranges terbaru. */
    public function saved(IpPool $pool): void
    {
        $radius = app(RadiusService::class);
        // Nama pool berubah → buang baris radippool dengan nama LAMA (cegah orphan).
        if ($pool->wasChanged('name')) {
            $radius->deletePool($pool->getOriginal('name'));
        }
        $radius->syncPool($pool);
    }

    /** Pool dihapus → buang semua baris radippool-nya. */
    public function deleted(IpPool $pool): void
    {
        app(RadiusService::class)->deletePool($pool->name);
    }
}
