<?php

// Modul native grup Sewa Tiang & Izin Jaringan. Dibaca oleh App\AppModules\Registry.
// Admin: tiang (menu poles.index). Teknisi: tk-tiang (menu teknisi.poles.index).
// Tetap WebView: peta tiang, kontrak sewa + pembayaran, izin jaringan (halaman admin /tiang-izin).
return [
    \App\AppModules\Poles\PoleModule::class,
    \App\AppModules\Poles\TkPoleModule::class,
];
