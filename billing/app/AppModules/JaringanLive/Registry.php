<?php

// Halaman native grup "Jaringan live" (menu jaringan non-CRUD yang membaca perangkat/konfigurasi):
// Konfigurasi & Template Isolir Mikrotik, Koneksi Server RADIUS, Monitoring PPPoE & IP Static, GenieACS.
// Dibaca oleh App\AppModules\Registry.
return [
    \App\AppModules\JaringanLive\MikrotikConfigPage::class,
    \App\AppModules\JaringanLive\IsolirTemplatePage::class,
    \App\AppModules\JaringanLive\RadiusServerPage::class,
    \App\AppModules\JaringanLive\PppoeMonitorPage::class,
    \App\AppModules\JaringanLive\StaticIpPage::class,
    \App\AppModules\JaringanLive\GenieacsPage::class,
];
