<?php

// Modul native grup KAPASITAS JARINGAN: daftar keterisian port ODP (menu capacity.index), baca-saja.
// Dibaca oleh App\AppModules\Registry. Modul tersembunyi bila fitur nonaktif (OdpCapacityModule::canView).
use App\AppModules\Kapasitas as K;

return [
    K\OdpCapacityModule::class,
];
