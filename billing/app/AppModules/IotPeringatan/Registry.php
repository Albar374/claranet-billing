<?php

// Modul native grup PERINGATAN IoT: daftar peringatan aturan perangkat IoT (menu iot.alerts.index), baca-saja.
// Dibaca oleh App\AppModules\Registry. Modul tersembunyi bila modul IoT nonaktif (IotAlertModule::canView).
use App\AppModules\IotPeringatan as P;

return [
    P\IotAlertModule::class,
];
