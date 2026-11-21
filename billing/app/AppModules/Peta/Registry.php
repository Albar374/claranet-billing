<?php

// Halaman native grup Peta (Map Pelanggan, Peta Jaringan, Monitoring Lokasi Absensi).
// Dibaca oleh App\AppModules\Registry.
return [
    \App\AppModules\Peta\CustomerMapPage::class,
    \App\AppModules\Peta\NetworkMapPage::class,
    \App\AppModules\Peta\AttendanceMonitoringPage::class,
];
