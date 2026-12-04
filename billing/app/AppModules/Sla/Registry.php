<?php

// Modul native grup SLA TIKET: papan SLA tiket aktif (menu sla.index), baca-saja.
// Dibaca oleh App\AppModules\Registry. Modul tersembunyi bila fitur nonaktif (SlaBoardModule::canView).
use App\AppModules\Sla as S;

return [
    S\SlaBoardModule::class,
];
