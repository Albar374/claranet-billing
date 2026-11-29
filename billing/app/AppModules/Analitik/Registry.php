<?php

// Modul native grup Analitik: Laporan → Analitik Bisnis (churn & proyeksi pendapatan).
// Dibaca oleh App\AppModules\Registry.
use App\AppModules\Analitik as A;

return [
    A\BusinessAnalyticsModule::class,
    A\AuditFindingModule::class, // AUDIT & ANTI-KECURANGAN: temuan + tinjau (Wajar / Ditindaklanjuti)
];
