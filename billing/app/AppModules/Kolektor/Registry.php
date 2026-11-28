<?php

// Modul native grup KOLEKTOR LAPANGAN. Dibaca oleh App\AppModules\Registry.
//  - collector.tasks (kolektor): tab "Tagihan" & "Setoran" — tersembunyi saat fitur nonaktif (Collector::enabled).
//  - collector.index (kasir/admin): daftar setoran + terima/tolak.
use App\AppModules\Kolektor as K;

return [
    K\CollectorTaskModule::class,
    K\CollectorDepositModule::class,
    K\CollectorReviewModule::class,
];
