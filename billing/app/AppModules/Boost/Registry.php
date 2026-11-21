<?php

// Modul native grup SPEED BOOST: dua tab di menu boosts.index (Boost Pelanggan & Produk).
// Dibaca oleh App\AppModules\Registry. Modul tersembunyi bila tabel boost belum ada (BoostBase::canView).
use App\AppModules\Boost as B;

return [
    B\BoostCustomerModule::class,
    B\BoostProductModule::class,
];
