<?php

// Modul native grup Operasional (menu Inventaris, Vendor, Absensi). Dibaca oleh App\AppModules\Registry.
// Tetap WebView: absensi.index (dashboard grafik + live feed), absensi.monitoring (peta),
// absen.dashboard (Absensi Saya = layar native aplikasi), rekam wajah (kamera).
return [
    // INVENTARIS
    \App\AppModules\Operasional\InventoryItemModule::class,
    \App\AppModules\Operasional\InventoryMovementModule::class,
    \App\AppModules\Operasional\InventoryRequestModule::class,
    \App\AppModules\Operasional\InventoryHandoverModule::class,
    \App\AppModules\Operasional\InventoryTechnicianStockModule::class,
    \App\AppModules\Operasional\InventoryDamagedModule::class,
    \App\AppModules\Operasional\InventoryCheckModule::class,
    \App\AppModules\Operasional\InventoryReportModule::class,
    \App\AppModules\Operasional\InventoryCategoryModule::class,
    \App\AppModules\Operasional\InventoryUnitModule::class,
    // VENDOR
    \App\AppModules\Operasional\VendorModule::class,
    \App\AppModules\Operasional\VendorCustomerModule::class,
    \App\AppModules\Operasional\VendorWithdrawalModule::class,
    \App\AppModules\Operasional\VendorCommissionReportModule::class,
    \App\AppModules\Operasional\VendorWithdrawalReportModule::class,
    // ABSENSI
    \App\AppModules\Operasional\AbsensiRecordModule::class,
    \App\AppModules\Operasional\AbsensiLeaveModule::class,
    \App\AppModules\Operasional\AbsensiScheduleModule::class,
    \App\AppModules\Operasional\AbsensiCorrectionModule::class,
    \App\AppModules\Operasional\AbsensiReimbursementModule::class,
    \App\AppModules\Operasional\AbsensiSalaryModule::class,
    \App\AppModules\Operasional\AbsensiPayrollModule::class,
    // HR × Finance v2 (docs/hr-finance-v2-contract.md §10)
    \App\AppModules\Operasional\AbsensiLoanModule::class,
    \App\AppModules\Operasional\AbsensiCommissionModule::class,
    \App\AppModules\Operasional\AbsensiCommissionRuleModule::class,
    \App\AppModules\Operasional\AbsensiLeaveBalanceModule::class,
    \App\AppModules\Operasional\AbsensiContractModule::class,
    \App\AppModules\Operasional\AbsensiOffboardingModule::class,
    \App\AppModules\Operasional\AbsensiEmployeeModule::class,
    \App\AppModules\Operasional\AbsensiDepartmentModule::class,
    \App\AppModules\Operasional\AbsensiPositionModule::class,
    \App\AppModules\Operasional\AbsensiShiftModule::class,
    \App\AppModules\Operasional\AbsensiLocationModule::class,
    \App\AppModules\Operasional\AbsensiNotificationModule::class,
    \App\AppModules\Operasional\AbsensiAuditModule::class,
    \App\AppModules\Operasional\AbsensiSettingModule::class,
    // PERAWATAN BERKALA ASET (tab Tugas + Checklist; admin = maintenance.index, teknisi = teknisi.maintenance.index)
    \App\AppModules\Operasional\MaintenanceTaskModule::class,
    \App\AppModules\Operasional\MaintenanceItemModule::class,
    \App\AppModules\Operasional\TkMaintenanceTaskModule::class,
    \App\AppModules\Operasional\TkMaintenanceItemModule::class,
];
