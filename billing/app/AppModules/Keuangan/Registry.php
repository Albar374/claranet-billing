<?php

// Modul native grup Keuangan: INVOICE, TRANSAKSI, FINANCE (+ Laporan Finance) dan LAPORAN.
// Dibaca oleh App\AppModules\Registry.
use App\AppModules\Keuangan as K;

return [
    // INVOICE
    K\InvoiceModule::class,
    K\ManualInvoiceModule::class,
    // TRANSAKSI
    K\TransaksiModule::class,
    K\TitipBayarModule::class,
    // FINANCE
    K\FinanceDashboardModule::class,
    K\FinanceTransactionModule::class,
    K\FinanceBillModule::class,
    K\FinancePayrollModule::class,
    K\FinanceLoanModule::class,
    K\FinanceAccountModule::class,
    K\FinanceCategoryModule::class,
    K\FinanceBudgetModule::class,
    K\FinanceRecurringModule::class,
    // FINANCE → Akuntansi (double-entry)
    K\AccAccountModule::class,
    K\AccJournalModule::class,
    K\AccTrialBalanceModule::class,
    K\AccBalanceSheetModule::class,
    K\LabaRugiModule::class,
    K\ArusKasModule::class,
    K\PemasukanModule::class,
    K\PengeluaranModule::class,
    K\PiutangModule::class,
    K\PosisiKeuanganModule::class,
    K\FinanceGajiModule::class,
    // LAPORAN
    K\ReportPendapatanModule::class,
    K\ReportInvoiceModule::class,
    K\ReportTitipBayarModule::class,
    K\ReportNewCustomersModule::class,
    K\ReportNewActivationsModule::class,
    K\ReportFreeCustomersModule::class,
    K\ReportSalesModule::class,
    K\ReportComplaintsModule::class,
    K\TechnicianReportModule::class,
];
