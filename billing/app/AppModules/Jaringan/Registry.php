<?php

// Modul native grup Jaringan (menu Mikrotik, RADIUS, Infrastruktur, Monitoring, OLT).
// Dibaca oleh App\AppModules\Registry.
return [
    // MIKROTIK
    \App\AppModules\Jaringan\MikrotikRouterModule::class,
    \App\AppModules\Jaringan\PppoeProfileModule::class,
    \App\AppModules\Jaringan\IpPoolModule::class,
    \App\AppModules\Jaringan\PackageModule::class,
    \App\AppModules\Jaringan\RegionalModule::class,
    // RADIUS
    \App\AppModules\Jaringan\RadiusProfileModule::class,
    \App\AppModules\Jaringan\RadiusPackageModule::class,
    \App\AppModules\Jaringan\RadiusUserModule::class,
    \App\AppModules\Jaringan\RadiusNasModule::class,
    \App\AppModules\Jaringan\RadiusPoolModule::class,
    // INFRASTRUKTUR (Zona = Reference\ZoneModule)
    \App\AppModules\Jaringan\PopModule::class,
    \App\AppModules\Jaringan\NetworkRouterModule::class,
    \App\AppModules\Jaringan\OdcModule::class,
    \App\AppModules\Jaringan\OdpModule::class,
    \App\AppModules\Jaringan\InfraRequestModule::class,
    // OLT
    \App\AppModules\Jaringan\OltDeviceModule::class,
    \App\AppModules\Jaringan\OnuModule::class,
    // MONITORING
    \App\AppModules\Jaringan\MissingInvoiceModule::class,
];
