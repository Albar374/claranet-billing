<?php

// Modul native grup MODUL PERANGKAT IoT: daftar + detail perangkat (menu iot.index), aksi ON/OFF/Reboot (izin iot.control).
// Dibaca oleh App\AppModules\Registry. Modul tersembunyi bila fitur nonaktif / tabel belum ada (IotDeviceModule::canView).
use App\AppModules\Iot as I;

return [
    I\IotDeviceModule::class,
];
