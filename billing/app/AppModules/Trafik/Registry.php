<?php

// Modul native grup MONITORING TRAFIK UPLINK: daftar uplink + status/saran upgrade (menu traffic.index), baca-saja.
// Dibaca oleh App\AppModules\Registry. Modul tersembunyi bila fitur nonaktif (UplinkTrafficModule::canView).
use App\AppModules\Trafik as T;

return [
    T\UplinkTrafficModule::class,
];
