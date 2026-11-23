<?php

// Modul native grup Pelanggan / Lead / Tiket (menu PELANGGAN, LEAD, TIKET + Tiket Selesai).
// Tidak native (tetap WebView): customers.map (peta), customer-dismantles.report (dashboard grafik).
return [
    // PELANGGAN
    \App\AppModules\Pelanggan\CustomerModule::class,
    \App\AppModules\Pelanggan\ProspectModule::class,
    \App\AppModules\Pelanggan\PendingProspectModule::class,
    \App\AppModules\Pelanggan\CustomerQueueModule::class,
    \App\AppModules\Pelanggan\DismantleModule::class,
    // LEAD
    \App\AppModules\Pelanggan\LeadModule::class,
    \App\AppModules\Pelanggan\SalesModule::class,
    \App\AppModules\Pelanggan\InstallationRequestModule::class,
    \App\AppModules\Pelanggan\OnlineSignupModule::class,   // tab "Pendaftaran Online" (installation-requests.index)
    // KONTRAK DIGITAL (menu contracts.index)
    \App\AppModules\Pelanggan\ContractModule::class,
    // TIKET
    \App\AppModules\Pelanggan\InstallationTicketModule::class,
    \App\AppModules\Pelanggan\SurveyTicketModule::class,
    \App\AppModules\Pelanggan\TroubleTicketModule::class,
    \App\AppModules\Pelanggan\DismantleTicketModule::class,
    \App\AppModules\Pelanggan\RelocationTicketModule::class,
    \App\AppModules\Pelanggan\ProjectTicketModule::class,
    // TIKET SELESAI
    \App\AppModules\Pelanggan\InstallationReportModule::class,
    \App\AppModules\Pelanggan\TroubleReportModule::class,
];
