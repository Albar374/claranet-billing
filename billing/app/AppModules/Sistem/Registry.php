<?php

// Modul/halaman native grup Sistem (Pengumuman, Template Invoice, Import Data, WhatsApp,
// Syarat & Ketentuan, Profil). Dibaca oleh App\AppModules\Registry.
return [
    \App\AppModules\Sistem\AnnouncementModule::class,
    \App\AppModules\Sistem\BroadcastTemplateModule::class,
    \App\AppModules\Sistem\InvoiceTemplatePage::class,
    \App\AppModules\Sistem\ImportDataPage::class,
    \App\AppModules\Sistem\WhatsappPage::class,
    \App\AppModules\Sistem\TermsPage::class,
    \App\AppModules\Sistem\ProfilePage::class,
];
