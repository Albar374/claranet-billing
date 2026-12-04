<?php

// Modul native grup TARGET SALES: "Target Saya" untuk user portal sales (menu web salesportal.targets), hanya baca.
// Tersembunyi bila sales_target_enabled = 0 atau tabel sales_targets belum ada (TargetSayaModule::canView).
return [
    \App\AppModules\SalesTarget\TargetSayaModule::class,
];
