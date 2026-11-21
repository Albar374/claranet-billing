<?php

// Modul native grup Kemitraan (menu KEMITRAAN: pelanggan, tagihan, tiket, reseller, request, paket, laporan).
// Varian menu ISP dengan 'from' => 'kemitraan' ditulis "route@kemitraan" di menuRoutes().
// Tidak native (tetap WebView): kemitraan.dashboard (dashboard grafik/kartu ringkasan).
return [
    // PELANGGAN
    \App\AppModules\Kemitraan\ResellerCustomerModule::class,
    \App\AppModules\Kemitraan\ResellerProspectModule::class,
    \App\AppModules\Kemitraan\ResellerCustomerQueueModule::class,
    \App\AppModules\Kemitraan\ResellerInvoiceModule::class,
    // TIKET
    \App\AppModules\Kemitraan\ResellerInstallationTicketModule::class,
    \App\AppModules\Kemitraan\ResellerComplaintTicketModule::class,
    // RESELLER
    \App\AppModules\Kemitraan\ResellerModule::class,
    // REQUEST
    \App\AppModules\Kemitraan\WithdrawalModule::class,
    \App\AppModules\Kemitraan\SetoranModule::class,
    \App\AppModules\Kemitraan\CustomerChangeRequestModule::class,
    \App\AppModules\Kemitraan\SettingsRequestModule::class,
    \App\AppModules\Kemitraan\PaketRequestModule::class,
    \App\AppModules\Kemitraan\ImportRequestModule::class,
    // PAKET
    \App\AppModules\Kemitraan\ResellerPackageModule::class,
    \App\AppModules\Kemitraan\ResellerProfileModule::class,
    \App\AppModules\Kemitraan\ResellerPoolModule::class,
    \App\AppModules\Kemitraan\ResellerZoneModule::class,
    \App\AppModules\Kemitraan\ResellerAddonModule::class,
    // LAPORAN
    \App\AppModules\Kemitraan\InvoiceReportModule::class,
    \App\AppModules\Kemitraan\CommissionReportModule::class,
    \App\AppModules\Kemitraan\RevenueReportModule::class,
    \App\AppModules\Kemitraan\FreeCustomerReportModule::class,
    // PENGATURAN BAGI HASIL
    \App\AppModules\Kemitraan\DeductionModule::class,
];
