<?php

namespace App\Support;

use App\Models\User;

/**
 * Satu sumber menu billing untuk sidebar web DAN aplikasi MySkynet (/api/staff/menu).
 * Isi array dipindah apa adanya dari layouts app / staff-portal / reseller-portal —
 * ubah menu di sini saja agar web & aplikasi selalu sama.
 */
class WebMenu
{
    public const SECTION_LABELS = [
        'UTAMA'         => 'Dashboard',
        'PELANGGAN'     => 'Pelanggan',
        'LEAD'          => 'Sales',
        'TIKET'         => 'Tiket',
        'INVOICE'       => 'Invoice',
        'TRANSAKSI'     => 'Transaksi',
        'FINANCE'       => 'Finance',
        'ABSENSI'       => 'Absensi',
        'KEMITRAAN'     => 'Kemitraan',
        'VENDOR'        => 'Vendor',
        'MIKROTIK'      => 'Mikrotik',
        'RADIUS'        => 'RADIUS',
        'INFRASTRUKTUR' => 'Infrastruktur',
        'MONITORING'    => 'Monitoring',
        'IOT'           => 'IoT',
        'OLT'           => 'OLT',
        'CCTV'          => 'CCTV',
        'INTEGRASI'     => 'Integrasi',
        'INVENTARIS'    => 'Inventaris',
        'LANDING PAGE'  => 'Landing Page',
        'LAPORAN'       => 'Laporan',
        'PENGATURAN'    => 'Pengaturan',
        'SISTEM'        => 'Sistem',
    ];

    /** Route menu web → layar bawaan aplikasi MySkynet (item menu mendapat `native_screen`). */
    public const APP_SCREENS = [
        'absen.dashboard' => 'absen',
    ];

    public const SECTION_ICONS = [
        'UTAMA'         => 'fa-gauge-high',
        'PELANGGAN'     => 'fa-users',
        'LEAD'          => 'fa-user-tie',
        'TIKET'         => 'fa-ticket',
        'INVOICE'       => 'fa-receipt',
        'TRANSAKSI'     => 'fa-money-bill-wave',
        'FINANCE'       => 'fa-sack-dollar',
        'ABSENSI'       => 'fa-user-clock',
        'KEMITRAAN'     => 'fa-handshake',
        'VENDOR'        => 'fa-screwdriver-wrench',
        'MIKROTIK'      => 'fa-server',
        'RADIUS'        => 'fa-shield-halved',
        'INFRASTRUKTUR' => 'fa-network-wired',
        'MONITORING'    => 'fa-chart-line',
        'IOT'           => 'fa-microchip',
        'OLT'           => 'fa-network-wired',
        'CCTV'          => 'fa-video',
        'INTEGRASI'     => 'fa-plug',
        'INVENTARIS'    => 'fa-boxes-stacked',
        'LANDING PAGE'  => 'fa-globe',
        'LAPORAN'       => 'fa-chart-bar',
        'PENGATURAN'    => 'fa-sliders',
        'SISTEM'        => 'fa-gear',
    ];

    /** Sidebar admin (layouts.app). Visibilitas per item tetap disaring di layout / forApp(). */
    public static function admin(User $user): array
    {
        $menu = [
            ['section' => 'UTAMA', 'items' => [
                ['route' => 'dashboard',            'icon' => 'fa-gauge-high',          'label' => 'Dashboard'],
            ]],
            ['section' => 'PELANGGAN', 'items' => [
                ['route' => 'customers.index',      'icon' => 'fa-users',               'label' => 'Data Pelanggan'],
                ['route' => 'customers.map',        'icon' => 'fa-map-marked-alt',      'label' => 'Map Pelanggan'],
                ['route' => 'prospects.index',      'icon' => 'fa-user-plus',           'label' => 'Calon Pelanggan'],
                ['route' => 'prospects.pending',    'icon' => 'fa-user-clock',          'label' => 'Pelanggan Pending'],
                ['route' => 'customer-queue.index',    'icon' => 'fa-clock',      'label' => 'Antrian Pelanggan Baru'],
                ['route' => 'customer-dismantles.index', 'icon' => 'fa-user-slash', 'label' => 'Pelanggan Dismantle'],
                ['route' => 'device-retrieval.index',    'match' => 'device-retrieval.*', 'icon' => 'fa-truck-ramp-box', 'label' => 'Penarikan Perangkat'], // PENARIKAN PERANGKAT
                ['route' => 'churn.index',               'icon' => 'fa-heart-crack', 'label' => 'Pelanggan Berisiko'],        // RETENSI
                ['route' => 'termination-credits.index', 'icon' => 'fa-money-bill-transfer', 'label' => 'Kredit Berhenti Langganan'], // RETENSI
                ['route' => 'promo.index',          'match' => 'promo.*', 'icon' => 'fa-tags',          'label' => 'Kode Promo & Referral'],
                ['route' => 'package-changes.index',  'icon' => 'fa-right-left',  'label' => 'Ubah Paket & Cuti'],
                ['route' => 'contracts.index',        'match' => 'contracts.*', 'icon' => 'fa-file-signature', 'label' => 'Kontrak Digital'], // KONTRAK DIGITAL
                ['route' => 'customer-groups.index',  'match' => 'customer-groups.*', 'icon' => 'fa-sitemap', 'label' => 'Akun Induk'], // AKUN INDUK
            ]],
            ['section' => 'LEAD', 'items' => [
                ['route' => 'leads.index',                 'icon' => 'fa-user-tag',       'label' => 'Lead Management'],
                ['route' => 'sales.index',                 'icon' => 'fa-user-tie',       'label' => 'Sales'],
                ['route' => 'sales-targets.index',         'match' => 'sales-targets.*', 'icon' => 'fa-bullseye', 'label' => 'Target Sales'], // TARGET SALES & PAPAN PERINGKAT
                ['route' => 'installation-requests.index', 'icon' => 'fa-file-signature', 'label' => 'Request Pemasangan'],
                ['route' => 'booking.index',               'match' => 'booking.*', 'icon' => 'fa-calendar-plus', 'label' => 'Jadwal Pemasangan'], // BOOKING JADWAL PEMASANGAN
            ]],
            ['section' => 'TIKET', 'items' => [
                ['route' => 'installation-tickets.index',  'icon' => 'fa-screwdriver-wrench', 'label' => 'Tiket Pemasangan'],
                ['route' => 'survey-tickets.index',        'icon' => 'fa-clipboard-list',     'label' => 'Tiket Survei'],
                ['route' => 'tickets.index',               'icon' => 'fa-ticket',             'label' => 'Tiket Gangguan'],
                ['route' => 'customer-dismantles.tickets', 'icon' => 'fa-truck-ramp-box',     'label' => 'Tiket Dismantle'],
                ['route' => 'relocation-tickets.index',   'icon' => 'fa-map-location-dot',    'label' => 'Tiket Relokasi'],
                ['route' => 'project-tickets.index',      'icon' => 'fa-diagram-project',    'label' => 'Tiket Project'],
                ['route' => 'csat.index',                 'icon' => 'fa-face-smile',          'label' => 'Survei Kepuasan'],
                ['route' => 'incidents.index',            'icon' => 'fa-tower-broadcast',    'label' => 'Insiden Gangguan'],
                ['route' => 'sla.index',                  'match' => 'sla.*', 'icon' => 'fa-stopwatch', 'label' => 'SLA Tiket'], // SLA TIKET & ESKALASI
                ['type' => 'subgroup', 'key' => 'tiket-selesai', 'icon' => 'fa-circle-check', 'label' => 'Tiket Selesai', 'children' => [
                    ['route' => 'reports.installation',       'icon' => 'fa-screwdriver-wrench',  'label' => 'Pemasangan Selesai'],
                    ['route' => 'reports.trouble',            'icon' => 'fa-triangle-exclamation','label' => 'Gangguan Selesai'],
                    ['route' => 'customer-dismantles.report', 'icon' => 'fa-truck-ramp-box',      'label' => 'Dismantle Selesai'],
                ]],
            ]],
            ['section' => 'INVOICE', 'items' => [
                ['route' => 'invoices.index',         'icon' => 'fa-receipt',        'label' => 'Invoice Bulanan'],
                ['route' => 'invoices.manual.index',  'icon' => 'fa-file-invoice',   'label' => 'Invoice Manual'],
            ]],
            ['section' => 'TRANSAKSI', 'items' => [
                ['route' => 'kemitraan.transaksi',    'icon' => 'fa-money-bill-wave',     'label' => 'Transaksi'],
                ['route' => 'invoices.titip-bayar',   'icon' => 'fa-hand-holding-dollar', 'label' => 'Titip Bayar'],
                ['route' => 'saldo.index',            'icon' => 'fa-wallet',              'label' => 'Saldo Pelanggan'],
                ['route' => 'boosts.index',           'match' => 'boosts.*', 'icon' => 'fa-bolt', 'label' => 'Speed Boost'], // SPEED BOOST
                ['route' => 'prepaid.index',          'match' => 'prepaid.*', 'icon' => 'fa-hourglass-half', 'label' => 'Paket Prabayar'], // PAKET PRABAYAR
                ['route' => 'fup.index',              'match' => 'fup.*', 'icon' => 'fa-gauge-simple', 'label' => 'FUP & Night Boost'], // FUP & NIGHT BOOST
                ['route' => 'loyalty.index',          'match' => 'loyalty.*', 'icon' => 'fa-star', 'label' => 'Poin Loyalitas'], // POIN LOYALITAS
                ['route' => 'bank-mutations.index',   'match' => 'bank-mutations.*', 'icon' => 'fa-building-columns', 'label' => 'Mutasi Bank'], // MUTASI BANK OTOMATIS
                ['route' => 'collector.index',        'icon' => 'fa-person-walking', 'label' => 'Kolektor Lapangan'], // KOLEKTOR LAPANGAN (admin/kasir)
                ...(\App\Support\Features\Collector\Collector::enabled() ? [['route' => 'collector.tasks', 'icon' => 'fa-hand-holding-dollar', 'label' => 'Tagih Lapangan']] : []), // KOLEKTOR LAPANGAN (kolektor)
            ]],
            ['section' => 'FINANCE', 'items' => [
                ['route' => 'finance.index',              'icon' => 'fa-chart-pie',           'label' => 'Dashboard Finance'],
                ['route' => 'finance.transactions.index', 'icon' => 'fa-right-left',          'label' => 'Transaksi Kas'],
                ['route' => 'finance.bills.index',        'icon' => 'fa-file-invoice-dollar', 'label' => 'Hutang Vendor'],
                ['route' => 'finance.payroll.index',      'icon' => 'fa-money-check',         'label' => 'Pembayaran Gaji'],
                ['route' => 'finance.loans.index',        'icon' => 'fa-hand-holding-dollar', 'label' => 'Kasbon Karyawan'],
                ['route' => 'finance.accounts.index',     'icon' => 'fa-wallet',              'label' => 'Akun Kas & Bank'],
                ['route' => 'finance.categories.index',   'icon' => 'fa-tags',                'label' => 'Kategori Keuangan'],
                ['route' => 'finance.budgets.index',      'icon' => 'fa-money-check-dollar',  'label' => 'Anggaran'],
                ['route' => 'finance.recurrings.index',   'icon' => 'fa-clock-rotate-left',   'label' => 'Biaya Rutin'],
                ['route' => 'investor.index',             'match' => 'investor.*', 'icon' => 'fa-handshake-angle', 'label' => 'Bagi Hasil Investor'], // BAGI HASIL INVESTOR
                ['route' => 'profit.index',               'match' => 'profit.*', 'icon' => 'fa-chart-column', 'label' => 'Laba per POP/Area'], // LABA PER POP/AREA
                ['route' => 'fixed-assets.index',         'match' => 'fixed-assets.*', 'icon' => 'fa-boxes-stacked', 'label' => 'Aset Tetap & Penyusutan'], // ASET TETAP & PENYUSUTAN
                ['type' => 'subgroup', 'key' => 'finance-akuntansi', 'icon' => 'fa-book', 'label' => 'Akuntansi', 'children' => [
                    ['route' => 'finance.accounting.accounts.index',    'icon' => 'fa-sitemap',         'label' => 'Bagan Akun (COA)'],
                    ['route' => 'finance.accounting.journals.index',    'icon' => 'fa-book-open',       'label' => 'Jurnal Umum'],
                    ['route' => 'finance.accounting.ledger',            'icon' => 'fa-book',            'label' => 'Buku Besar'],
                    ['route' => 'finance.accounting.trial-balance',     'icon' => 'fa-table-list',      'label' => 'Neraca Saldo'],
                    ['route' => 'finance.accounting.balance-sheet',     'icon' => 'fa-scale-balanced',  'label' => 'Neraca'],
                    ['route' => 'finance.accounting.income-statement',  'icon' => 'fa-chart-column',    'label' => 'Laba Rugi (Akuntansi)'],
                ]],
                ['type' => 'subgroup', 'key' => 'finance-laporan', 'icon' => 'fa-chart-line', 'label' => 'Laporan Finance', 'children' => [
                    ['route' => 'finance.reports.laba-rugi',   'icon' => 'fa-scale-balanced',      'label' => 'Laba Rugi'],
                    ['route' => 'finance.reports.arus-kas',    'icon' => 'fa-money-bill-trend-up', 'label' => 'Arus Kas'],
                    ['route' => 'finance.reports.pemasukan',   'icon' => 'fa-arrow-down',          'label' => 'Laporan Pemasukan'],
                    ['route' => 'finance.reports.pengeluaran', 'icon' => 'fa-arrow-up',            'label' => 'Laporan Pengeluaran'],
                    ['route' => 'finance.reports.piutang',     'icon' => 'fa-hourglass-half',      'label' => 'Piutang & Umur Piutang'],
                    ['route' => 'finance.reports.posisi',      'icon' => 'fa-building-columns',    'label' => 'Posisi Keuangan'],
                    ['route' => 'finance.reports.gaji',        'icon' => 'fa-file-invoice',        'label' => 'Laporan Gaji'],
                    ['route' => 'finance.reports.pph21',       'icon' => 'fa-receipt',             'label' => 'Laporan PPh 21'],
                    ['route' => 'finance.reports.bpjs',        'icon' => 'fa-shield-heart',        'label' => 'Laporan BPJS'],
                    ['route' => 'tax-reports.index',           'icon' => 'fa-landmark',            'label' => 'Laporan Pajak & Regulasi'], // LAPORAN PAJAK
                ]],
            ]],
            ['section' => 'ABSENSI', 'items' => [
                // Absensi milik user sendiri — muncul untuk role wajib absen (Pengaturan Absensi).
                ...(\App\Services\AbsensiService::isEligible($user)
                    ? [['route' => 'absen.dashboard', 'icon' => 'fa-face-smile', 'label' => 'Absensi Saya', 'always_visible' => true],
                       ['route' => 'absensi.my-payslips', 'icon' => 'fa-money-check', 'label' => 'Slip Gaji Saya', 'always_visible' => true]] : []),
                ['route' => 'absensi.index',               'icon' => 'fa-user-clock',        'label' => 'Dashboard Absensi'],
                ['route' => 'absensi.records.index',       'icon' => 'fa-clock-rotate-left', 'label' => 'Riwayat Absensi'],
                ['route' => 'absensi.monitoring',          'icon' => 'fa-map-location-dot',  'label' => 'Monitoring Lokasi'],
                ['route' => 'absensi.leaves.index',        'icon' => 'fa-calendar-minus',    'label' => 'Izin & Cuti'],
                ['route' => 'absensi.schedules.index',     'icon' => 'fa-calendar-week',     'label' => 'Jadwal Shift'],
                ['route' => 'absensi.corrections.index',   'icon' => 'fa-pen-to-square',     'label' => 'Koreksi Absensi'],
                ['route' => 'absensi.reimbursements.index', 'icon' => 'fa-receipt',          'label' => 'Reimbursement'],
                ['route' => 'absensi.loans.index',         'icon' => 'fa-hand-holding-dollar', 'label' => 'Kasbon'],
                ['route' => 'absensi.salaries.index',      'icon' => 'fa-money-bill-wave',   'label' => 'Gaji Karyawan'],
                ['route' => 'absensi.payroll.index',       'icon' => 'fa-file-invoice-dollar', 'label' => 'Penggajian'],
                ['route' => 'absensi.commissions.index',   'icon' => 'fa-hand-holding-dollar', 'label' => 'Komisi'],
                ['route' => 'absensi.payroll.a1',          'icon' => 'fa-file-signature',    'label' => 'Bukti Potong A1'],
                ['route' => 'absensi.employees.index',     'icon' => 'fa-id-badge',          'label' => 'Karyawan'],
                ['route' => 'absensi.contracts.index',     'icon' => 'fa-file-contract',     'label' => 'Kontrak Karyawan'],
                ['route' => 'absensi.leave-balances.index', 'icon' => 'fa-umbrella-beach',   'label' => 'Saldo Cuti'],
                ['route' => 'absensi.offboarding.index',   'icon' => 'fa-person-walking-arrow-right', 'label' => 'Offboarding'],
                ['type' => 'subgroup', 'key' => 'absensi-master', 'icon' => 'fa-gears', 'label' => 'Master & Sistem', 'children' => [
                    ['route' => 'absensi.org.index',           'icon' => 'fa-sitemap',        'label' => 'Departemen & Jabatan'],
                    ['route' => 'absensi.shifts.index',        'icon' => 'fa-business-time',  'label' => 'Shift Kerja'],
                    ['route' => 'absensi.locations.index',     'icon' => 'fa-location-dot',   'label' => 'Lokasi Kantor'],
                    ['route' => 'absensi.notifications.index', 'icon' => 'fa-bell',           'label' => 'Log Notifikasi'],
                    ['route' => 'absensi.audit.index',         'icon' => 'fa-shield-halved',  'label' => 'Audit Log'],
                    ['route' => 'absensi.settings.index',      'icon' => 'fa-sliders',        'label' => 'Pengaturan Absensi'],
                ]],
            ]],
            ['section' => 'KEMITRAAN', 'items' => [
                ['route' => 'kemitraan.dashboard',             'icon' => 'fa-gauge-high',    'label' => 'Dashboard'],
                ['type' => 'subgroup', 'key' => 'kemitraan-pelanggan', 'icon' => 'fa-users', 'label' => 'Pelanggan', 'children' => [
                    ['route' => 'kemitraan.customers',  'icon' => 'fa-users',      'label' => 'Pelanggan Reseller'],
                    ['route' => 'prospects.index',      'icon' => 'fa-user-plus',  'label' => 'Calon Pelanggan',   'from' => 'kemitraan'],
                    ['route' => 'customer-queue.index', 'icon' => 'fa-list-check', 'label' => 'Antrian Pelanggan', 'from' => 'kemitraan'],
                ]],
                ['route' => 'kemitraan.invoices',              'icon' => 'fa-file-invoice',  'label' => 'Tagihan Reseller'],
                ['type' => 'subgroup', 'key' => 'kemitraan-tiket', 'icon' => 'fa-ticket', 'label' => 'Tiket', 'children' => [
                    ['route' => 'kemitraan.installation-tickets', 'icon' => 'fa-screwdriver-wrench', 'label' => 'Tiket Pemasangan'],
                    ['route' => 'kemitraan.complaint-tickets',    'icon' => 'fa-ticket',             'label' => 'Tiket Gangguan'],
                    ['route' => 'kemitraan.kanban',               'icon' => 'fa-table-columns',      'label' => 'Kanban Teknisi Mitra'],
                ]],
                ['route' => 'kemitraan.resellers',             'icon' => 'fa-handshake',     'label' => 'Reseller'],
                ['type' => 'subgroup', 'key' => 'kemitraan-request', 'icon' => 'fa-inbox', 'label' => 'Request', 'children' => [
                    ['route' => 'kemitraan.pencairan',             'icon' => 'fa-money-bill-transfer', 'label' => 'Pencairan Dana'],
                    ['route' => 'kemitraan.setoran.index',         'icon' => 'fa-hand-holding-dollar', 'label' => 'Setoran Mitra'],
                    ['route' => 'kemitraan.request-update',        'icon' => 'fa-clipboard-check',     'label' => 'Update Pelanggan'],
                    ['route' => 'kemitraan.settings-requests',     'icon' => 'fa-gear',                'label' => 'Request Update Akun'],
                    ['route' => 'kemitraan.paket.request.index',   'icon' => 'fa-box',                 'label' => 'Request Paket'],
                    ['route' => 'kemitraan.import-requests',       'icon' => 'fa-file-import',         'label' => 'Request Import'],
                ]],
                ['type' => 'subgroup', 'key' => 'kemitraan-paket', 'icon' => 'fa-box', 'label' => 'Paket', 'children' => [
                    ['route' => 'kemitraan.paket.package.index', 'icon' => 'fa-wifi',             'label' => 'Paket Internet'],
                    ['route' => 'kemitraan.paket.profile.index', 'icon' => 'fa-sliders',          'label' => 'Profile Mikrotik'],
                    ['route' => 'kemitraan.paket.pool.index',    'icon' => 'fa-network-wired',    'label' => 'IP Pool'],
                    ['route' => 'kemitraan.paket.zona.index',    'icon' => 'fa-map-location-dot', 'label' => 'Zona'],
                    ['route' => 'kemitraan.paket.addon.index',   'icon' => 'fa-puzzle-piece',     'label' => 'Addons'],
                ]],
                ['type' => 'subgroup', 'key' => 'kemitraan-laporan', 'icon' => 'fa-chart-line', 'label' => 'Laporan', 'children' => [
                    ['route' => 'kemitraan.invoice-report',    'icon' => 'fa-chart-line', 'label' => 'Laporan Invoice Reseller'],
                    ['route' => 'kemitraan.commission-report', 'icon' => 'fa-percent',    'label' => 'Laporan Bagi Hasil'],
                    ['route' => 'kemitraan.revenue-report',    'icon' => 'fa-coins',      'label' => 'Pendapatan'],
                    ['route' => 'kemitraan.free-customer-report', 'icon' => 'fa-gift',    'label' => 'Pelanggan Free'],
                ]],
                ['route' => 'kemitraan.deductions',            'icon' => 'fa-sliders',       'label' => 'Pengaturan Bagi Hasil'],
            ]],
            ['section' => 'VENDOR', 'items' => [
                ['route' => 'vendor.index',       'icon' => 'fa-screwdriver-wrench', 'label' => 'Daftar Vendor'],
                ['route' => 'vendor.customers',   'icon' => 'fa-users',              'label' => 'Pelanggan'],
                ['route' => 'vendor.withdrawals', 'icon' => 'fa-money-check-dollar', 'label' => 'Pencairan'],
                ['type' => 'subgroup', 'key' => 'vendor-laporan', 'icon' => 'fa-chart-line', 'label' => 'Laporan', 'children' => [
                    ['route' => 'vendor.report.commission',  'icon' => 'fa-percent',           'label' => 'Laporan Bagi Hasil'],
                    ['route' => 'vendor.report.withdrawals', 'icon' => 'fa-money-bill-transfer', 'label' => 'Laporan Pencairan Dana'],
                ]],
            ]],
            ['section' => 'MIKROTIK', 'items' => [
                ['route' => 'mikrotik.index',           'icon' => 'fa-server',              'label' => 'Router'],
                ['route' => 'pppoe-profiles.index',     'icon' => 'fa-sliders',             'label' => 'Profile PPPoE'],
                ['route' => 'ip-pools.index',           'icon' => 'fa-network-wired',       'label' => 'IP Pool'],
                ['route' => 'ipam.index',               'match' => 'ipam.*', 'icon' => 'fa-sitemap', 'label' => 'IPAM'], // IPAM
                ['route' => 'packages.index',           'icon' => 'fa-box',                 'label' => 'Paket Internet'],
                ['route' => 'regionals.index',          'icon' => 'fa-map',                 'label' => 'Regional Paket'],
                ['route' => 'branches.index',           'match' => 'branches.*', 'icon' => 'fa-code-branch', 'label' => 'Cabang'], // MULTI CABANG
                ['route' => 'mikrotik.config',          'icon' => 'fa-terminal',            'label' => 'Konfigurasi Mikrotik'],
                ['route' => 'mikrotik.isolir-template', 'icon' => 'fa-paint-brush',         'label' => 'Template Isolir'],
                ['route' => 'vouchers.index',           'match' => 'vouchers.*',           'icon' => 'fa-ticket',              'label' => 'Voucher Hotspot'],
            ]],
            ['section' => 'RADIUS', 'items' => [
                ['route' => 'radius.index',          'icon' => 'fa-plug',            'label' => 'Koneksi Server'],
                ['route' => 'radius.profiles.index', 'icon' => 'fa-sliders',         'label' => 'Profile RADIUS'],
                ['route' => 'radius.packages.index', 'icon' => 'fa-box',             'label' => 'Paket'],
                ['route' => 'radius.users.index',    'icon' => 'fa-user-lock',       'label' => 'Secret / User'],
                ['route' => 'radius.nas.index',      'icon' => 'fa-server',          'label' => 'NAS / Router'],
                ['route' => 'radius.pools.index',    'icon' => 'fa-network-wired',   'label' => 'IP Pool'],
            ]],
            ['section' => 'INFRASTRUKTUR', 'items' => [
                ['route' => 'network-map.index',    'icon' => 'fa-map-location-dot',    'label' => 'Peta Jaringan'],
                ['route' => 'settings.zones',       'icon' => 'fa-map-marker-alt',      'label' => 'Zona'],
                ['route' => 'pops.index',           'icon' => 'fa-building',            'label' => 'POP'],
                ['route' => 'network-routers.index','icon' => 'fa-route',               'label' => 'Router'],
                ['route' => 'odcs.index',           'icon' => 'fa-box-open',            'label' => 'ODC'],
                ['route' => 'odps.index',           'icon' => 'fa-code-branch',         'label' => 'ODP'],
                ['route' => 'capacity.index',       'match' => 'capacity.*', 'icon' => 'fa-chart-pie', 'label' => 'Kapasitas Jaringan'], // KAPASITAS JARINGAN
                ['route' => 'geo-insight.index',    'match' => 'geo-insight.*', 'icon' => 'fa-map-location', 'label' => 'Peta Sebaran'], // PETA SEBARAN & HEATMAP
                ['route' => 'maintenance.index',    'match' => 'maintenance.*', 'icon' => 'fa-calendar-check', 'label' => 'Perawatan Berkala'], // PERAWATAN BERKALA ASET
                ['route' => 'poles.index',          'match' => 'poles.*', 'icon' => 'fa-tower-broadcast', 'label' => 'Sewa Tiang & Izin'], // SEWA TIANG & IZIN JARINGAN
                ['route' => 'infra-requests.index', 'icon' => 'fa-inbox',               'label' => 'Request Update'],
            ]],
            ['section' => 'MONITORING', 'items' => [
                ['route' => 'monitoring.pppoe',           'icon' => 'fa-circle-nodes',   'label' => 'PPPoE'],
                ['route' => 'monitoring.static-ip',       'icon' => 'fa-ethernet',       'label' => 'IP Static'],
                ['route' => 'monitoring.missing-invoice', 'icon' => 'fa-file-circle-question', 'label' => 'Invoice'],
                ['route' => 'genieacs.index',             'icon' => 'fa-satellite-dish', 'label' => 'GenieACS'],
                ['route' => 'quality.index',              'match' => 'quality.*', 'icon' => 'fa-signal', 'label' => 'Kualitas Koneksi'], // KUALITAS KONEKSI
                ['route' => 'integration-health.index',   'match' => 'integration-health.*', 'icon' => 'fa-heart-pulse', 'label' => 'Kesehatan Integrasi'], // KESEHATAN INTEGRASI
                ['route' => 'traffic.index',              'match' => 'traffic.*', 'icon' => 'fa-gauge-high', 'label' => 'Trafik Uplink'], // MONITORING TRAFIK UPLINK (dashboard)
                ['route' => 'traffic-setup.index',        'match' => 'traffic-setup.*', 'icon' => 'fa-ethernet', 'label' => 'Setup Trafik Uplink'], // MONITORING TRAFIK UPLINK (setup)
            ]],
            // MODUL PERANGKAT IoT: halaman lain (perangkat, akun, pengaturan) lewat tab di dalam modul — izin semuanya iot.index.
            ['section' => 'IOT', 'items' => [
                ['route' => 'iot.index',                  'match' => 'iot.*', 'icon' => 'fa-microchip', 'label' => 'Perangkat IoT'], // MODUL PERANGKAT IoT
            ]],
            ['section' => 'OLT', 'items' => [
                ['route' => 'olt.index',                  'icon' => 'fa-network-wired',  'label' => 'Daftar OLT'],
                ['route' => 'onu.index',                  'icon' => 'fa-circle-nodes',   'label' => 'ONU'],
            ]],
            ['section' => 'CCTV', 'items' => [
                ['route' => 'cctv.dashboard',      'icon' => 'fa-gauge-high',        'label' => 'Dashboard CCTV'],
                ['route' => 'cctv.live.index',     'icon' => 'fa-tv',                'label' => 'Live View'],
                ['route' => 'cctv.cameras.index',  'icon' => 'fa-video',             'label' => 'Kamera & Grup'],
                ['route' => 'cctv.playback.index', 'icon' => 'fa-clock-rotate-left', 'label' => 'Playback'],
                ['route' => 'cctv.events.index',   'icon' => 'fa-bolt',              'label' => 'Event & Analitik'],
                ['route' => 'cctv.access.index',   'icon' => 'fa-user-shield',       'label' => 'Akses Kamera'],
                ['route' => 'cctv.settings.index', 'icon' => 'fa-sliders',           'label' => 'Pengaturan CCTV'],
            ]],
            ['section' => 'INVENTARIS', 'items' => [
                ['route' => 'inventory.index',              'icon' => 'fa-boxes-stacked',       'label' => 'Stok Barang'],
                ['route' => 'inventory.low-stock',          'icon' => 'fa-cart-flatbed',        'label' => 'Stok Menipis'], // STOK MENIPIS + draft pembelian
                ['route' => 'inventory.movements',          'icon' => 'fa-arrow-right-arrow-left','label' => 'Perpindahan Barang'],
                ['route' => 'inventory.teknisi-requests',   'icon' => 'fa-clipboard-list',      'label' => 'Permintaan Teknisi'],
                ['route' => 'inventory.teknisi-handover',   'icon' => 'fa-truck-ramp-box',      'label' => 'Penyerahan'],
                ['route' => 'inventory.teknisi-stock',      'icon' => 'fa-user-gear',           'label' => 'Stok Teknisi'],
                ['route' => 'inventory.damaged',            'icon' => 'fa-triangle-exclamation','label' => 'Barang Rusak'],
                ['route' => 'inventory.checks',             'icon' => 'fa-magnifying-glass',    'label' => 'Barang Perlu Dicek'],
                ['route' => 'inventory.report',             'icon' => 'fa-chart-pie',           'label' => 'Laporan Barang'],
                ['route' => 'inventory-categories.index',   'icon' => 'fa-tags',                'label' => 'Kategori Barang'],
                ['route' => 'inventory-units.index',        'icon' => 'fa-ruler',               'label' => 'Satuan Barang'],
            ]],
            ['section' => 'LAPORAN', 'items' => [
                // ANALITIK BISNIS: prediksi churn & proyeksi pendapatan
                ['route' => 'analytics.index',         'icon' => 'fa-chart-line',          'label' => 'Analitik Bisnis'],
                ['route' => 'branch-reports.index',    'match' => 'branch-reports.*', 'icon' => 'fa-sitemap', 'label' => 'Laporan per Cabang'], // LAPORAN PER CABANG
                ['route' => 'audit-findings.index',    'match' => 'audit-findings.*', 'icon' => 'fa-user-secret', 'label' => 'Audit & Anti-Kecurangan'], // AUDIT & ANTI-KECURANGAN
                ['route' => 'approvals.index',         'match' => 'approvals.*', 'icon' => 'fa-stamp', 'label' => 'Persetujuan Berjenjang'], // PERSETUJUAN BERJENJANG
                ['route' => 'reports.index',           'icon' => 'fa-coins',               'label' => 'Laporan Pendapatan'],
                ['route' => 'reports.invoices',        'icon' => 'fa-receipt',             'label' => 'Laporan Invoice'],
                ['route' => 'reports.titip-bayar',     'icon' => 'fa-hand-holding-dollar', 'label' => 'Laporan Titip Bayar'],
                ['route' => 'reports.new-customers',   'icon' => 'fa-user-plus',           'label' => 'Laporan Invoice Pelanggan Baru'],
                ['route' => 'reports.new-activations', 'icon' => 'fa-user-check',          'label' => 'Laporan Pelanggan Baru'],
                ['route' => 'reports.free-customers',  'icon' => 'fa-gift',                'label' => 'Rekap Pelanggan Free'],
                ['route' => 'reports.sales',           'icon' => 'fa-user-tie',            'label' => 'Laporan Sales'],
                ['route' => 'reports.complaints',      'icon' => 'fa-triangle-exclamation','label' => 'Laporan Gangguan'],
                ['route' => 'technician-report.index', 'icon' => 'fa-clipboard-list',      'label' => 'Laporan Tiket'],
            ]],
            ['section' => 'PENGATURAN', 'items' => [
                ['route' => 'announcements.index',       'icon' => 'fa-bullhorn',             'label' => 'Pengumuman'],
                ['route' => 'customer-android.index',    'icon' => 'fa-mobile-screen-button','label' => 'Setting Android'],
                ['route' => 'ai-settings.index',         'icon' => 'fa-robot',                'label' => 'AI Assistant'],
                ['type' => 'subgroup', 'key' => 'landing-page', 'icon' => 'fa-globe', 'label' => 'Landing Page', 'children' => [
                    ['route' => 'landing-admin.index', 'icon' => 'fa-images',   'label' => 'Hero / Slide'],
                    ['route' => 'lp.settings',         'icon' => 'fa-sliders',  'label' => 'Pengaturan Halaman'],
                    ['route' => 'lp.blog.index',       'icon' => 'fa-rss',      'label' => 'Blog'],
                    ['route' => 'lp.clients',          'icon' => 'fa-building', 'label' => 'Client / Partner'],
                    ['route' => 'lp.testimonials',     'icon' => 'fa-star',     'label' => 'Testimonial'],
                    ['route' => 'lp.sharelink.index',  'icon' => 'fa-link',     'label' => 'Sharelink'],
                ]],
                ['route' => 'addons.index', 'icon' => 'fa-puzzle-piece', 'label' => 'Addons'],
                ['type' => 'subgroup', 'key' => 'invoice-config', 'icon' => 'fa-file-invoice', 'label' => 'Pengaturan Invoice', 'children' => [
                    ['route' => 'bank-accounts.index',       'icon' => 'fa-building-columns', 'label' => 'Rekening'],
                    ['route' => 'settings.invoice-template', 'icon' => 'fa-file-invoice',     'label' => 'Template Invoice'],
                ]],
                ['type' => 'subgroup', 'key' => 'tiket-config', 'icon' => 'fa-ticket', 'label' => 'Pengaturan Tiket', 'children' => [
                    ['route' => 'complaint-types.index', 'icon' => 'fa-tags',   'label' => 'Jenis Gangguan'],
                    ['route' => 'repair-types.index',    'icon' => 'fa-wrench', 'label' => 'Jenis Perbaikan'],
                ]],
                ['type' => 'subgroup', 'key' => 'notifikasi-config', 'icon' => 'fa-bell', 'label' => 'Notifikasi', 'children' => [
                    ['route' => 'notification-settings.index', 'icon' => 'fa-sliders', 'label' => 'Pengaturan Notifikasi'],
                    ['route' => 'notification-channels.index', 'icon' => 'fa-people-group', 'label' => 'Notifikasi Grup'],
                ]],
                ['route' => 'settings.schedule', 'icon' => 'fa-clock', 'label' => 'Schedule'],
                ['route' => 'settings.import', 'icon' => 'fa-file-import', 'label' => 'Import Data'],
                ['type' => 'subgroup', 'key' => 'integrasi', 'icon' => 'fa-plug', 'label' => 'Integrasi', 'children' => [
                    ['route' => 'vlans.index',           'icon' => 'fa-diagram-project',    'label' => 'VLANs'],
                    ['route' => 'whatsapp.index',        'icon' => 'fa-brands fa-whatsapp', 'label' => 'WhatsApp'],
                    ['route' => 'wa-business.index',     'icon' => 'fa-brands fa-whatsapp', 'label' => 'WhatsApp Business'],
                    ['route' => 'payment-gateway.index', 'icon' => 'fa-credit-card',        'label' => 'Payment Gateway'],
                    ['route' => 'qiscus.index',          'icon' => 'fa-comments',           'label' => 'Qiscus Omnichannel'],
                    ['route' => 'integrasi-myasistant.index', 'icon' => 'fa-robot',          'label' => 'MyAsistant'],
                    ['route' => 'partner-api.index', 'match' => 'partner-api.*', 'icon' => 'fa-key', 'label' => 'API & Webhook Mitra'], // WEBHOOK & API KEY MITRA
                ]],
                ['type' => 'subgroup', 'key' => 'sistem', 'icon' => 'fa-gear', 'label' => 'Sistem', 'children' => [
                    ['route' => 'settings.index',  'icon' => 'fa-gear',             'label' => 'Pengaturan Umum'],
                    ['route' => 'users.index',     'icon' => 'fa-user-gear',        'label' => 'Manajemen User'],
                    ['route' => 'roles.index',     'icon' => 'fa-shield-halved',    'label' => 'Manajemen Role'],
                    ['route' => 'security.index',  'match' => 'security.index', 'icon' => 'fa-user-shield', 'label' => 'Keamanan Login'], // KEAMANAN LOGIN
                    ['route' => 'security.logins', 'match' => 'security.logins*', 'icon' => 'fa-clock-rotate-left', 'label' => 'Riwayat Login'], // KEAMANAN LOGIN
                    ['route' => 'backup.index',   'icon' => 'fa-database',         'label' => 'Backup Database'],
                    ['route' => 'backup-auto.index', 'match' => 'backup-auto.*', 'icon' => 'fa-cloud-arrow-up', 'label' => 'Backup Otomatis'], // BACKUP OTOMATIS
                    ['route' => 'update.index',    'icon' => 'fa-cloud-arrow-down', 'label' => 'Info Aplikasi'],
                    ['route' => 'logs.index',      'icon' => 'fa-clipboard-list',   'label' => 'Log Sistem'],
                    ['route' => 'tracking.index',  'icon' => 'fa-location-crosshairs', 'label' => 'Log Tracking'],
                    ['route' => 'monitor.index',   'icon' => 'fa-diagram-project',  'label' => 'Monitor'],
                    ['route' => 'settings.terms',  'icon' => 'fa-file-contract',    'label' => 'Syarat & Ketentuan'],
                ]],
                ['type' => 'subgroup', 'key' => 'akun', 'icon' => 'fa-user', 'label' => 'Akun', 'children' => [
                    ['route' => 'profile',              'icon' => 'fa-user',      'label' => 'Profile', 'always_visible' => true],
                    ['route' => 'sales.requests.index', 'icon' => 'fa-handshake', 'label' => 'Sales'],
                    // PERSETUJUAN BERJENJANG: permintaan milik user sendiri (semua staf; hanya saat fitur aktif)
                    ...(\Illuminate\Support\Facades\Route::has('approval-mine.index') && (string) setting('approval_enabled', '0') === '1'
                        ? [['route' => 'approval-mine.index', 'icon' => 'fa-stamp', 'label' => 'Permintaan Persetujuan Saya', 'always_visible' => true]] : []),
                ]],
            ]],
        ];

        // LAPORAN OWNER OTOMATIS: disisipkan setelah "Analitik Bisnis" bila route fiturnya terdaftar.
        if (\Illuminate\Support\Facades\Route::has('owner-report.index')) {
            foreach ($menu as &$group) {
                if ($group['section'] === 'LAPORAN') {
                    array_splice($group['items'], 1, 0, [
                        ['route' => 'owner-report.index', 'icon' => 'fa-file-pdf', 'label' => 'Laporan Owner'],
                    ]);
                }
            }
            unset($group);
        }

        // Laporan pendapatan / bagi hasil mitra hanya untuk Developer (halaman terkunci bagi role lain).
        if (!$user->canSeeMitraRevenue()) {
            $hidden = ['kemitraan.commission-report', 'kemitraan.revenue-report'];
            foreach ($menu as &$group) {
                $group['items'] = array_values(array_filter(array_map(function ($item) use ($hidden) {
                    if (($item['type'] ?? '') === 'subgroup') {
                        $item['children'] = array_values(array_filter($item['children'],
                            fn ($c) => !in_array($c['route'] ?? '', $hidden, true)));
                        return $item['children'] ? $item : null;
                    }
                    return in_array($item['route'] ?? '', $hidden, true) ? null : $item;
                }, $group['items'])));
            }
            unset($group);
        }

        return $menu;
    }

    /** Sidebar portal teknisi / gudang / sales (layouts.staff-portal). */
    public static function staffPortal(User $user, ?string $portal): array
    {
        $isGudang = $portal === 'gudang';
        $isSales  = $portal === 'sales';
        if ($isSales) {
            $menu = [
                ['route' => 'salesportal.dashboard',    'icon' => 'fa-gauge-high',   'label' => 'Dashboard'],
                ['route' => 'salesportal.leads.index',  'icon' => 'fa-user-plus',    'label' => 'Lead Management'],
                ['route' => 'salesportal.coverage',     'icon' => 'fa-map-location-dot', 'label' => 'Cek Coverage'],
                ['type'  => 'group', 'key' => 'pelanggan', 'icon' => 'fa-users', 'label' => 'Pelanggan', 'children' => [
                    ['route' => 'salesportal.customers.index',      'icon' => 'fa-list',      'label' => 'Daftar Pelanggan'],
                    ['route' => 'salesportal.install-requests.index', 'icon' => 'fa-file-signature', 'label' => 'Request Pemasangan'],
                ]],
                ['type'  => 'group', 'key' => 'laporan', 'icon' => 'fa-chart-line', 'label' => 'Laporan', 'children' => [
                    ['route' => 'salesportal.report',         'icon' => 'fa-circle-check',      'label' => 'Pelanggan Terpasang'],
                    ['route' => 'salesportal.requests.index', 'icon' => 'fa-clock-rotate-left', 'label' => 'Riwayat Request'],
                    ...(\Illuminate\Support\Facades\Route::has('salesportal.targets') && \App\Support\Features\SalesTarget\SalesPerformance::enabled() ? [['route' => 'salesportal.targets', 'icon' => 'fa-bullseye', 'label' => 'Target Saya']] : []), // TARGET SALES
                ]],
                ['type'  => 'group', 'key' => 'akun', 'icon' => 'fa-user', 'label' => 'Akun', 'children' => [
                    ['route' => 'profile', 'icon' => 'fa-user-pen', 'label' => 'Profile'],
                ]],
            ];
        } elseif ($isGudang) {
            $menu = [
                ['route' => 'gudang.dashboard',       'icon' => 'fa-gauge-high',    'label' => 'Dashboard'],
                ['type'  => 'group', 'key' => 'barang', 'icon' => 'fa-box', 'label' => 'Barang', 'children' => [
                    ['route' => 'gudang.items',           'icon' => 'fa-boxes-stacked',        'label' => 'Stok Barang'],
                    ['route' => 'gudang.opname',          'icon' => 'fa-clipboard-check',      'label' => 'Stok Opname'],
                    ['route' => 'gudang.categories',      'icon' => 'fa-tags',                 'label' => 'Kategori Barang'],
                    ['route' => 'gudang.damaged',         'icon' => 'fa-triangle-exclamation', 'label' => 'Barang Rusak'],
                    ['route' => 'gudang.checks',          'icon' => 'fa-magnifying-glass',     'label' => 'Barang Perlu Dicek'],
                ]],
                ['type'  => 'group', 'key' => 'teknisi', 'icon' => 'fa-user-gear', 'label' => 'Teknisi', 'children' => [
                    ['route' => 'gudang.requests.index',  'icon' => 'fa-inbox',    'label' => 'Permintaan Teknisi'],
                    ['route' => 'gudang.holdings',        'icon' => 'fa-user-tag', 'label' => 'Stok Teknisi'],
                ]],
                ['route' => 'gudang.dismantle',       'icon' => 'fa-truck-ramp-box',         'label' => 'Dismantle Alat'],
                ['route' => 'gudang.reports.pending', 'icon' => 'fa-hourglass-half',         'label' => 'Menunggu Persetujuan'],
                ['route' => 'gudang.movements',       'icon' => 'fa-arrow-right-arrow-left', 'label' => 'Riwayat Perpindahan'],
                ['type'  => 'group', 'key' => 'laporan-barang', 'icon' => 'fa-chart-column', 'label' => 'Laporan Barang', 'children' => [
                    ['route' => 'gudang.reports.summary',  'icon' => 'fa-chart-pie',               'label' => 'Rekap Barang'],
                    ['route' => 'gudang.reports.asset',    'icon' => 'fa-sack-dollar',             'label' => 'Nilai Aset'],
                    ['route' => 'gudang.reports.in',       'icon' => 'fa-circle-down',             'label' => 'Barang Masuk'],
                    ['route' => 'gudang.reports.out',      'icon' => 'fa-circle-up',               'label' => 'Barang Keluar'],
                    ['route' => 'gudang.reports.damaged',  'icon' => 'fa-triangle-exclamation',    'label' => 'Barang Rusak'],
                    ['route' => 'gudang.reports.check',    'icon' => 'fa-magnifying-glass',        'label' => 'Barang Perlu Dicek'],
                    ['route' => 'gudang.reports.teknisi',  'icon' => 'fa-user-gear',               'label' => 'Barang di Teknisi'],
                    ['route' => 'gudang.reports.customer', 'icon' => 'fa-users',                   'label' => 'Barang di Pelanggan'],
                ]],
                ['type'  => 'group', 'key' => 'akun', 'icon' => 'fa-user', 'label' => 'Akun', 'children' => [
                    ['route' => 'profile', 'icon' => 'fa-user-pen', 'label' => 'Profile'],
                ]],
            ];
        } else {
            $menu = [
                ['route' => 'teknisi.dashboard',       'icon' => 'fa-gauge-high',  'label' => 'Dashboard'],
                ['route' => 'teknisi.kanban',          'match' => 'teknisi.kanban*', 'icon' => 'fa-table-columns', 'label' => 'Papan Tugas'],
                ['type'  => 'group', 'key' => 'tiket', 'icon' => 'fa-ticket', 'label' => 'Tiket', 'children' => [
                    ['route' => 'teknisi.tickets.installation', 'icon' => 'fa-screwdriver-wrench',   'label' => 'Tiket Pemasangan'],
                    ...(\App\Support\Features\Booking\InstallBooking::enabled() ? [['route' => 'teknisi.booking.index', 'match' => 'teknisi.booking.*', 'icon' => 'fa-calendar-plus', 'label' => 'Jadwal Pasang']] : []), // BOOKING JADWAL PEMASANGAN
                    ['route' => 'teknisi.tickets.survey',       'icon' => 'fa-clipboard-list',       'label' => 'Tiket Survei'],
                    ['route' => 'teknisi.tickets.complaint',    'icon' => 'fa-triangle-exclamation', 'label' => 'Tiket Gangguan'],
                    ['route' => 'teknisi.tickets.dismantle',    'icon' => 'fa-truck-ramp-box',        'label' => 'Tiket Dismantle'],
                    ...(\App\Support\Features\DeviceRetrieval\DeviceRetrieval::enabled() && !$user->isTeknisiMitra() ? [['route' => 'teknisi.device-retrieval.index', 'match' => 'teknisi.device-retrieval.*', 'icon' => 'fa-box-open', 'label' => 'Tarik Perangkat']] : []), // PENARIKAN PERANGKAT
                    ['route' => 'teknisi.tickets.relocation',   'icon' => 'fa-map-location-dot',      'label' => 'Tiket Relokasi'],
                    ['route' => 'teknisi.project-tickets.index','icon' => 'fa-diagram-project',       'label' => 'Tiket Project'],
                ]],
                ['route' => 'teknisi.my-items',        'icon' => 'fa-box',                'label' => 'Stok Saya'],
                ['type'  => 'group', 'key' => 'request', 'icon' => 'fa-boxes-packing', 'label' => 'Request Barang', 'children' => [
                    ['route' => 'teknisi.submissions',    'icon' => 'fa-truck-arrow-right', 'label' => 'Penyerahan Barang'],
                    ['route' => 'teknisi.requests.index', 'icon' => 'fa-paper-plane',       'label' => 'Permintaan Barang'],
                ]],
                ['type'  => 'group', 'key' => 'laporan', 'icon' => 'fa-chart-line', 'label' => 'Laporan', 'children' => [
                    ['route' => 'teknisi.tickets.installation.done', 'icon' => 'fa-circle-check',      'label' => 'Pemasangan Selesai'],
                    ['route' => 'teknisi.tickets.complaint.done',    'icon' => 'fa-circle-check',      'label' => 'Gangguan Selesai'],
                    ['route' => 'teknisi.reports.item-history',      'icon' => 'fa-clock-rotate-left', 'label' => 'Riwayat Barang'],
                ]],
                ['type'  => 'group', 'key' => 'sales', 'icon' => 'fa-handshake', 'label' => 'Sales', 'children' => [
                    ['route' => 'teknisi.sales.requests.index',  'icon' => 'fa-user-plus', 'label' => 'Request Pelanggan'],
                    ['route' => 'teknisi.sales.customers.index', 'icon' => 'fa-users',     'label' => 'List Pelanggan'],
                ]],
                ['type'  => 'group', 'key' => 'infra', 'icon' => 'fa-network-wired', 'label' => 'Infrastruktur', 'children' => [
                    ['route' => 'teknisi.infra.odp', 'icon' => 'fa-code-branch', 'label' => 'ODP'],
                    ['route' => 'teknisi.infra.odc', 'icon' => 'fa-box-open',    'label' => 'ODC'],
                    ...(\App\Support\Features\Maintenance\Maintenance::enabled() ? [['route' => 'teknisi.maintenance.index', 'match' => 'teknisi.maintenance.*', 'icon' => 'fa-calendar-check', 'label' => 'Tugas Perawatan']] : []), // PERAWATAN BERKALA ASET
                    ...(\App\Support\Features\Poles\Poles::enabled() && !$user->isTeknisiMitra() ? [['route' => 'teknisi.poles.index', 'match' => 'teknisi.poles.*', 'icon' => 'fa-tower-broadcast', 'label' => 'Data Tiang']] : []), // SEWA TIANG & IZIN JARINGAN
                ]],
                ['type'  => 'group', 'key' => 'akun', 'icon' => 'fa-user', 'label' => 'Akun', 'children' => [
                    ['route' => 'profile', 'icon' => 'fa-user-pen', 'label' => 'Profile'],
                ]],
            ];

            // Teknisi MITRA (reseller_teknisi): hanya alur mitra — tiket pemasangan/gangguan dari
            // mitranya, stok dari Gudang Mitra (diserahkan/ditarik oleh mitra), ODP/ODC mitra.
            // Sembunyikan menu khusus ISP: tiket survei/dismantle/relokasi/project, permintaan &
            // penyerahan barang ke gudang ISP, serta lead Sales ISP.
            if ($user->isTeknisiMitra()) {
                $ispOnly = [
                    'teknisi.tickets.survey', 'teknisi.tickets.dismantle', 'teknisi.tickets.relocation',
                    'teknisi.project-tickets.index', 'teknisi.submissions', 'teknisi.requests.index',
                ];
                $menu = array_values(array_filter(array_map(function ($item) use ($ispOnly) {
                    if (($item['type'] ?? '') === 'group') {
                        if (in_array($item['key'], ['request', 'sales'], true)) return null;
                        $item['children'] = array_values(array_filter($item['children'],
                            fn ($c) => !in_array($c['route'] ?? '', $ispOnly, true)));
                        return $item['children'] ? $item : null;
                    }
                    return in_array($item['route'] ?? '', $ispOnly, true) ? null : $item;
                }, $menu)));
            }

            // Menu VENDOR hanya untuk teknisi yang ditandai sebagai Vendor (vendor kanonik di mysql).
            if (\App\Models\Vendor::on('mysql')->where('user_id', $user->id)->where('is_active', true)->exists()) {
                array_splice($menu, count($menu) - 1, 0, [[
                    'type' => 'group', 'key' => 'vendor', 'icon' => 'fa-handshake-angle', 'label' => 'Vendor', 'children' => [
                        ['route' => 'teknisi.vendor.customers', 'icon' => 'fa-users',       'label' => 'Daftar Pelanggan'],
                        ['route' => 'teknisi.vendor.report',    'icon' => 'fa-chart-pie',    'label' => 'Laporan Bagi Hasil'],
                        ['route' => 'teknisi.vendor.finance',   'icon' => 'fa-wallet',       'label' => 'Keuangan'],
                    ],
                ]]);
            }
        }

        // Absensi Saya + Slip Gaji Saya — untuk role wajib absen (Pengaturan Absensi), sebelum grup Akun.
        if (\App\Services\AbsensiService::isEligible($user)) {
            array_splice($menu, count($menu) - 1, 0, [
                ['route' => 'absen.dashboard',     'match' => 'absen.*',              'icon' => 'fa-face-smile', 'label' => 'Absensi Saya'],
                ['route' => 'absensi.my-payslips', 'match' => 'absensi.my-payslips*', 'icon' => 'fa-money-check', 'label' => 'Slip Gaji Saya'],
            ]);
        }

        return $menu;
    }

    /** Sidebar portal reseller (layouts.reseller-portal). */
    public static function reseller(User $user): array
    {
        // "Setoran ke ISP" hanya untuk mitra mode setoran, atau yang pernah berganti mode
        // (riwayat setoran tetap bisa dibuka setelah kembali ke bagi hasil).
        $r = \App\Models\Reseller::where('user_id', $user->id)->first();
        $showSetoran = false;
        if ($r) {
            try {
                $showSetoran = (method_exists($r, 'isSetoran') && $r->isSetoran())
                    || (method_exists($r, 'modeHistories') && $r->modeHistories()->exists())
                    || (method_exists($r, 'deposits') && $r->deposits()->exists());
            } catch (\Throwable) {
                $showSetoran = false; // tabel belum dimigrasi
            }
        }

        return [
            ['route' => 'reseller.dashboard',  'icon' => 'fa-gauge-high',   'label' => 'Dashboard'],
            ['route' => 'reseller.customers',  'icon' => 'fa-users',        'label' => 'Pelanggan'],
            ['route' => 'reseller.invoices',   'icon' => 'fa-file-invoice', 'label' => 'Tagihan'],
            ['type' => 'group', 'key' => 'tiket', 'icon' => 'fa-ticket', 'label' => 'Tiket & Pemasangan', 'children' => [
                ['route' => 'reseller.installation.index','icon' => 'fa-screwdriver-wrench',   'label' => 'Tiket Pemasangan'],
                ['route' => 'reseller.tickets.complaint', 'icon' => 'fa-triangle-exclamation', 'label' => 'Tiket Gangguan'],
                ['route' => 'reseller.kanban',            'icon' => 'fa-table-columns',        'label' => 'Kanban Teknisi'],
            ]],
            ['route' => 'reseller.requests',   'icon' => 'fa-clipboard-check', 'label' => 'Request Update'],
            ['route' => 'reseller.package-changes.index', 'icon' => 'fa-right-left', 'label' => 'Ubah Paket & Cuti'],
            ['type' => 'group', 'key' => 'paket', 'icon' => 'fa-box', 'label' => 'Paket', 'children' => [
                ['route' => 'reseller.paket.package.index', 'icon' => 'fa-wifi',           'label' => 'Paket Internet'],
                ['route' => 'reseller.paket.profile.index', 'icon' => 'fa-sliders',        'label' => 'Profile Mikrotik'],
                ['route' => 'reseller.paket.pool.index',    'icon' => 'fa-network-wired',  'label' => 'IP Pool'],
                ['route' => 'reseller.paket.addon.index',   'icon' => 'fa-puzzle-piece',   'label' => 'Addons'],
                ['route' => 'reseller.vlan.index',          'icon' => 'fa-diagram-project','label' => 'VLAN'],
            ]],
            ['type' => 'group', 'key' => 'keuangan', 'icon' => 'fa-wallet', 'label' => 'Keuangan', 'children' => [
                ...($showSetoran ? [['route' => 'reseller.setoran', 'icon' => 'fa-hand-holding-dollar', 'label' => 'Setoran ke ISP']] : []),
                ['route' => 'reseller.saldo',       'icon' => 'fa-wallet',           'label' => 'Saldo & Pencairan'],
                ['route' => 'reseller.withdrawals', 'icon' => 'fa-clock-rotate-left','label' => 'Riwayat Pencairan'],
            ]],
            ['type' => 'group', 'key' => 'laporan', 'icon' => 'fa-chart-line', 'label' => 'Laporan', 'children' => [
                ['route' => 'reseller.laporan.pelanggan',  'icon' => 'fa-users',        'label' => 'Laporan Pelanggan'],
                ['route' => 'reseller.laporan.pendapatan', 'icon' => 'fa-coins',        'label' => 'Laporan Pendapatan'],
                ['route' => 'reseller.laporan.invoice',    'icon' => 'fa-file-invoice', 'label' => 'Laporan Invoice'],
            ]],
            ['type' => 'group', 'key' => 'infrastruktur', 'icon' => 'fa-map-location-dot', 'label' => 'Infrastruktur', 'children' => [
                ['route' => 'reseller.infra.map',  'icon' => 'fa-map',              'label' => 'Peta Jaringan'],
                ['route' => 'reseller.infra.zona', 'icon' => 'fa-map-marker-alt',  'label' => 'Zona'],
                ['route' => 'reseller.infra.odc',  'icon' => 'fa-box-open',        'label' => 'ODC'],
                ['route' => 'reseller.infra.odp',  'icon' => 'fa-code-branch',     'label' => 'ODP'],
            ]],
            ['type' => 'group', 'key' => 'monitoring', 'icon' => 'fa-chart-line', 'label' => 'Monitoring', 'children' => [
                ['route' => 'reseller.monitoring.pppoe',   'icon' => 'fa-circle-nodes',         'label' => 'PPPoE'],
                ['route' => 'reseller.monitoring.invoice', 'icon' => 'fa-file-circle-question', 'label' => 'Invoice'],
            ]],
            ['type' => 'group', 'key' => 'integrasi', 'icon' => 'fa-plug', 'label' => 'Integrasi', 'children' => [
                ['route' => 'reseller.mikrotik',  'icon' => 'fa-server',        'label' => 'Mikrotik Router'],
                ['route' => 'reseller.olt.index', 'icon' => 'fa-network-wired', 'label' => 'OLT'],
                ['route' => 'reseller.vouchers',  'icon' => 'fa-ticket',        'label' => 'Voucher Hotspot'],
                ['route' => 'reseller.whatsapp',  'icon' => 'fa-brands fa-whatsapp', 'label' => 'WhatsApp Gateway'],
                ['route' => 'reseller.telegram',  'icon' => 'fa-brands fa-telegram', 'label' => 'Telegram Bot'],
                ['route' => 'reseller.notif-groups', 'icon' => 'fa-bullhorn',   'label' => 'Notifikasi Grup'],
            ]],
            ['type' => 'group', 'key' => 'gudang', 'icon' => 'fa-warehouse', 'label' => 'Gudang', 'children' => [
                ['route' => 'reseller.gudang.dashboard',    'icon' => 'fa-gauge-high',         'label' => 'Dashboard Gudang'],
                ['route' => 'reseller.gudang.barang',       'icon' => 'fa-boxes-stacked',      'label' => 'Daftar Barang'],
                ['route' => 'reseller.gudang.kategori.index','icon' => 'fa-tag',               'label' => 'Kategori'],
                ['route' => 'reseller.gudang.stok-teknisi', 'icon' => 'fa-screwdriver-wrench', 'label' => 'Stok Teknisi'],
                ['route' => 'reseller.gudang.riwayat',      'icon' => 'fa-clock-rotate-left',  'label' => 'Riwayat'],
            ]],
            ['type' => 'group', 'key' => 'pengaturan', 'icon' => 'fa-gear', 'label' => 'Pengaturan', 'children' => [
                ['route' => 'reseller.settings',              'icon' => 'fa-sliders',              'label' => 'Pengaturan Umum'],
                ['route' => 'reseller.teknisi.index',         'icon' => 'fa-screwdriver-wrench',   'label' => 'Manajemen Teknisi'],
                ['route' => 'reseller.complaint-types.index', 'icon' => 'fa-triangle-exclamation', 'label' => 'Jenis Gangguan'],
                ['route' => 'reseller.import',                'icon' => 'fa-file-import',          'label' => 'Import Data'],
            ]],
            ['type' => 'group', 'key' => 'akun', 'icon' => 'fa-user', 'label' => 'Akun', 'children' => [
                ['route' => 'profile', 'icon' => 'fa-user-pen', 'label' => 'Profile'],
            ]],
        ];
    }

    // ── Aplikasi MySkynet ────────────────────────────────────────────────────
    /**
     * Menu billing milik user untuk aplikasi (GET /api/staff/menu): layout dipilih sama
     * seperti login web (reseller / portal staf / admin) dan disaring dengan aturan
     * sidebar yang sama, sehingga isi menu aplikasi = isi sidebar web user tsb.
     *
     * @return array{layout: string, home: string, sections: array<int, array>}
     */
    public static function forApp(User $user): array
    {
        $user->loadMissing('roles');
        $portal = $user->isPortalOnly() ? $user->portalType() : null;

        if ($portal === 'reseller') {
            return ['layout' => 'reseller', 'home' => $user->portalRedirectPath(), 'sections' => self::portalSections(self::reseller($user), $user)];
        }
        if (in_array($portal, ['teknisi', 'gudang', 'sales'], true)) {
            return ['layout' => $portal, 'home' => $user->portalRedirectPath(), 'sections' => self::portalSections(self::staffPortal($user, $portal), $user)];
        }

        // Admin: sama dengan $canSeeRoute di layouts.app.
        $ctx    = app(\App\Services\DeveloperRoleContextService::class);
        $bypass = $ctx->canUseDeveloperBypass($user) || $user->hasRole('Administrator');
        $can    = fn (array $i) => ($i['always_visible'] ?? false) || $bypass || $ctx->canAccessPermission($user, $i['route']);

        $sections = [];
        foreach (self::admin($user) as $group) {
            $items = [];
            foreach ($group['items'] as $item) {
                if (($item['type'] ?? '') === 'subgroup') {
                    $children = array_values(array_filter(array_map(
                        fn ($c) => $can($c) ? self::appItem($c, $user) : null, $item['children'])));
                    if ($children) {
                        $items[] = ['key' => $item['key'], 'label' => $item['label'], 'icon' => $item['icon'], 'children' => $children];
                    }
                } elseif ($can($item) && ($row = self::appItem($item, $user))) {
                    $items[] = $row;
                }
            }
            if ($items) {
                $sections[] = [
                    'key'   => strtolower($group['section']),
                    'label' => self::SECTION_LABELS[$group['section']] ?? $group['section'],
                    'icon'  => self::SECTION_ICONS[$group['section']] ?? 'fa-circle',
                    'items' => $items,
                ];
            }
        }

        return ['layout' => 'admin', 'home' => '/', 'sections' => $sections];
    }

    /** Menu portal (item tunggal + grup) → section: item tunggal dikumpulkan di "Menu Utama". */
    private static function portalSections(array $menu, ?User $user = null): array
    {
        $main = [];
        $groups = [];
        foreach ($menu as $item) {
            if (($item['type'] ?? '') === 'group') {
                $children = array_values(array_filter(array_map(fn ($c) => self::appItem($c, $user), $item['children'])));
                if ($children) {
                    $groups[] = ['key' => $item['key'], 'label' => $item['label'], 'icon' => $item['icon'], 'items' => $children];
                }
            } elseif ($row = self::appItem($item, $user)) {
                $main[] = $row;
            }
        }

        return array_merge($main ? [['key' => 'utama', 'label' => 'Menu Utama', 'icon' => 'fa-gauge-high', 'items' => $main]] : [], $groups);
    }

    private static function appItem(array $item, ?User $user = null): ?array
    {
        if (empty($item['route']) || !\Illuminate\Support\Facades\Route::has($item['route'])) {
            return null;
        }
        try {
            $path = route($item['route'], !empty($item['from']) ? ['from' => $item['from']] : [], false);
        } catch (\Throwable) {
            return null; // route butuh parameter — tidak bisa dibuka dari menu
        }

        $row = [
            'key'   => $item['route'] . (!empty($item['from']) ? '@' . $item['from'] : ''),
            'route' => $item['route'],
            'label' => $item['label'],
            'icon'  => $item['icon'],
            'path'  => $path,
        ];

        // Menu yang sudah ada sebagai layar bawaan aplikasi (tab Absensi dsb.) → native_screen.
        if (isset(self::APP_SCREENS[$item['route']])) {
            $row['native_screen'] = self::APP_SCREENS[$item['route']];
        }

        // Menu yang sudah punya modul native (App\AppModules) → aplikasi membuka layar native.
        // Item ber-`from` hanya cocok dengan entri "route@from"; entri biasa hanya item tanpa `from`.
        // Modul tab bersaudara (tabLabel) → modul pertama yang boleh dilihat user.
        if ($user) {
            $entry = $item['route'] . (!empty($item['from']) ? '@' . $item['from'] : '');
            $keys = \App\AppModules\Registry::keysForRoute($entry);
            $first = $keys[0] ?? null;
            $tabs = $first ? array_column(\App\AppModules\Registry::siblings($first), 'key') : [];
            $candidates = $tabs ?: array_slice($keys, 0, 1);
            foreach ($candidates as $key) {
                try {
                    $module = \App\AppModules\Registry::get($key);
                    if ($module && $module->bind($user, request())->canView($user)) {
                        // Halaman (dashboard/peta/konsol) → native_page; aplikasi lama tanpa
                        // dukungan halaman tetap membuka WebView.
                        $row[$module instanceof \App\AppModules\AppPage ? 'native_page' : 'native'] = $module->key();
                        break;
                    }
                } catch (\Throwable) {
                    // modul bermasalah — tetap fallback WebView
                }
            }
        }

        return $row;
    }
}
