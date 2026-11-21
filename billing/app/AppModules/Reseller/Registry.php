<?php

// Modul native Portal Reseller (WebMenu::reseller). Menu yang tetap WebView: dashboard, peta jaringan,
// laporan pelanggan (grafik), monitoring PPPoE (sesi live Mikrotik), dashboard gudang, import data (upload file).

use App\AppModules\Reseller;

return [
    Reseller\CustomerModule::class,
    Reseller\InvoiceModule::class,
    Reseller\InstallationTicketModule::class,
    Reseller\ComplaintTicketModule::class,
    Reseller\KanbanModule::class,
    Reseller\ChangeRequestModule::class,
    Reseller\PackageModule::class,
    Reseller\ProfileModule::class,
    Reseller\PoolModule::class,
    Reseller\AddonModule::class,
    Reseller\VlanModule::class,
    Reseller\SaldoModule::class,
    Reseller\WithdrawalModule::class,
    Reseller\SetoranModule::class,
    Reseller\SetoranPeriodModule::class,
    Reseller\RevenueReportModule::class,
    Reseller\InvoiceReportModule::class,
    Reseller\ZoneModule::class,
    Reseller\OdcModule::class,
    Reseller\OdpModule::class,
    Reseller\MonitoringInvoiceModule::class,
    Reseller\MikrotikModule::class,
    Reseller\OltModule::class,
    Reseller\WhatsappModule::class,
    Reseller\TelegramModule::class,
    Reseller\NotifGroupModule::class,
    Reseller\GudangItemModule::class,
    Reseller\GudangCategoryModule::class,
    Reseller\GudangTechnicianStockModule::class,
    Reseller\GudangHistoryModule::class,
    Reseller\SettingsModule::class,
    Reseller\TeknisiModule::class,
    Reseller\ComplaintTypeModule::class,
];
