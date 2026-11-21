<?php

// Halaman native (AppPage) grup Dashboard/Sistem. Dibaca oleh App\AppModules\Registry.
return [
    \App\AppModules\Dashboard\DashboardPage::class,
    \App\AppModules\Dashboard\KemitraanDashboardPage::class,
    \App\AppModules\Dashboard\AbsensiDashboardPage::class,
    \App\AppModules\Dashboard\DismantleReportPage::class,
    \App\AppModules\Dashboard\AppInfoPage::class,
    \App\AppModules\Dashboard\MonitorPage::class,
    \App\AppModules\Dashboard\BackupPage::class,
];
