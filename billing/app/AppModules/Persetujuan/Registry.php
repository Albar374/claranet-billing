<?php

// Modul native grup PERSETUJUAN BERJENJANG: kotak masuk permintaan + Setujui / Tolak (menu approvals.index).
// Dibaca oleh App\AppModules\Registry. Modul tersembunyi bila tabel approval_requests belum ada.
use App\AppModules\Persetujuan as P;

return [
    P\ApprovalInboxModule::class,
];
