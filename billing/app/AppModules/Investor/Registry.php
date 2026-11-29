<?php

// Modul native BAGI HASIL INVESTOR (menu web investor.index di grup FINANCE / Keuangan): laporan baca-saja.
// Dibaca oleh App\AppModules\Registry. Modul tersembunyi bila tabel investor belum ada.
use App\AppModules\Investor as I;

return [
    I\InvestorStatementModule::class,
];
