<?php

// Modul native grup Portal (WebMenu::staffPortal — portal teknisi, gudang, sales; user portal-only).
// Hak akses meniru middleware `portal:<x>` (PortalModule::hasPortal), bukan permission menu admin.
// Tidak native (tetap WebView / layar native lain): teknisi.dashboard & absen.dashboard (sudah native
// di aplikasi), salesportal.dashboard (kartu/grafik), salesportal.coverage (peta), gudang.dashboard
// (kartu ringkasan), profile.
return [
    // TEKNISI — tiket
    \App\AppModules\Portal\TkInstallationModule::class,
    \App\AppModules\Portal\TkComplaintModule::class,
    \App\AppModules\Portal\TkKanbanModule::class,
    \App\AppModules\Portal\TkSurveyModule::class,
    \App\AppModules\Portal\TkInstallationDoneModule::class,
    \App\AppModules\Portal\TkComplaintDoneModule::class,
    \App\AppModules\Portal\TkDismantleModule::class,
    \App\AppModules\Portal\TkRelocationModule::class,
    \App\AppModules\Portal\TkProjectModule::class,
    // TEKNISI — barang
    \App\AppModules\Portal\TkMyItemsModule::class,
    \App\AppModules\Portal\TkSubmissionsModule::class,
    \App\AppModules\Portal\TkRequestsModule::class,
    \App\AppModules\Portal\TkItemHistoryModule::class,
    // TEKNISI — sales & infrastruktur
    \App\AppModules\Portal\TkSalesRequestsModule::class,
    \App\AppModules\Portal\TkSalesCustomersModule::class,
    \App\AppModules\Portal\TkInfraOdpModule::class,
    \App\AppModules\Portal\TkInfraOdcModule::class,
    // TEKNISI — vendor
    \App\AppModules\Portal\TkVendorCustomersModule::class,
    \App\AppModules\Portal\TkVendorReportModule::class,
    \App\AppModules\Portal\TkVendorFinanceModule::class,
    // GUDANG
    \App\AppModules\Portal\GdItemsModule::class,
    \App\AppModules\Portal\GdCategoriesModule::class,
    \App\AppModules\Portal\GdOpnameModule::class,
    \App\AppModules\Portal\GdDamagedModule::class,
    \App\AppModules\Portal\GdChecksModule::class,
    \App\AppModules\Portal\GdRequestsModule::class,
    \App\AppModules\Portal\GdHoldingsModule::class,
    \App\AppModules\Portal\GdPendingModule::class,
    \App\AppModules\Portal\GdMovementsModule::class,
    \App\AppModules\Portal\GdDismantleModule::class,
    \App\AppModules\Portal\GdReportInModule::class,
    \App\AppModules\Portal\GdReportOutModule::class,
    \App\AppModules\Portal\GdReportDamagedModule::class,
    \App\AppModules\Portal\GdReportCheckModule::class,
    \App\AppModules\Portal\GdReportCustomerModule::class,
    \App\AppModules\Portal\GdReportAssetModule::class,
    \App\AppModules\Portal\GdReportTeknisiModule::class,
    \App\AppModules\Portal\GdReportSummaryModule::class,
    // SALES
    \App\AppModules\Portal\SpLeadsModule::class,
    \App\AppModules\Portal\SpCustomersModule::class,
    \App\AppModules\Portal\SpInstallRequestsModule::class,
    \App\AppModules\Portal\SpReportModule::class,
    \App\AppModules\Portal\SpRequestsModule::class,
];
