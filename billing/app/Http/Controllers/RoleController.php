<?php
namespace App\Http\Controllers;

use App\Models\User;
use App\Services\DeveloperRoleContextService;
use Illuminate\Http\Request;
use App\Models\Role;
use App\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class RoleController extends Controller
{
    public function __construct(private DeveloperRoleContextService $developerRoleContext)
    {
    }

    /**
     * All menu-level permissions grouped by sidebar section.
     * permission key = route name used as Spatie permission name.
     */
    public static function menuPermissions(): array
    {
        return [
            ['section' => 'UTAMA', 'items' => [
                ['permission' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'fa-gauge-high'],
            ]],
            ['section' => 'PELANGGAN', 'items' => [
                ['permission' => 'customers.index',           'label' => 'Data Pelanggan',         'icon' => 'fa-users'],
                ['permission' => 'customers.map',             'label' => 'Map Pelanggan',          'icon' => 'fa-map-marked-alt'],
                ['permission' => 'prospects.index',           'label' => 'Calon Pelanggan',        'icon' => 'fa-user-plus'],
                ['permission' => 'prospects.pending',         'label' => 'Pelanggan Pending',      'icon' => 'fa-user-clock'],
                ['permission' => 'leads.index',               'label' => 'Lead Management',        'icon' => 'fa-user-tag'],
                ['permission' => 'sales.index',               'label' => 'Sales',                  'icon' => 'fa-user-tie'],
                ['permission' => 'sales-targets.index',       'label' => 'Target Sales & Papan Peringkat (Edit = atur/salin/hapus target, pengaturan)', 'icon' => 'fa-bullseye'], // TARGET SALES
                ['permission' => 'customer-queue.index',      'label' => 'Antrian Pelanggan Baru', 'icon' => 'fa-clock'],
                ['permission' => 'customer-dismantles.index', 'label' => 'Pelanggan Dismantle',    'icon' => 'fa-user-slash'],
                ['permission' => 'device-retrieval.index',    'label' => 'Penarikan Perangkat (Edit = buat tugas tarik, tugaskan teknisi, catat hasil, pengaturan)', 'icon' => 'fa-truck-ramp-box'], // PENARIKAN PERANGKAT
                ['permission' => 'churn.index',               'label' => 'Pelanggan Berisiko (Edit = tindak lanjut, hitung ulang, pengaturan)', 'icon' => 'fa-heart-crack'], // RETENSI
                ['permission' => 'termination-credits.index', 'label' => 'Kredit Berhenti Langganan (Edit = putuskan kredit, pengaturan)', 'icon' => 'fa-money-bill-transfer'], // RETENSI
                ['permission' => 'package-changes.index',     'label' => 'Ubah Paket & Cuti (Edit = setujui/tolak)', 'icon' => 'fa-right-left'],
                ['permission' => 'packages.index',            'label' => 'Paket Internet',         'icon' => 'fa-box'],
                ['permission' => 'regionals.index',           'label' => 'Regional Paket',         'icon' => 'fa-map'],
                ['permission' => 'branches.index',            'label' => 'Cabang (Edit = kelola cabang, pengguna, pemetaan zona/regional, sinkron, pengaturan)', 'icon' => 'fa-code-branch'], // MULTI CABANG
                ['permission' => 'promo.index',               'label' => 'Kode Promo & Referral (Edit = kupon, terapkan, pengaturan)', 'icon' => 'fa-tags'],
                ['permission' => 'contracts.index',           'label' => 'Kontrak Digital (Edit = buat/kirim, batalkan, pengaturan)', 'icon' => 'fa-file-signature'], // KONTRAK DIGITAL
                ['permission' => 'contracts.templates',       'label' => 'Template Kontrak (Edit = buat/ubah/hapus template)', 'icon' => 'fa-file-lines'],      // KONTRAK DIGITAL
                ['permission' => 'customer-groups.index',     'label' => 'Akun Induk (Edit = kelola anggota, kirim & catat bayar gabungan)', 'icon' => 'fa-sitemap'], // AKUN INDUK
            ]],
            ['section' => 'TIKET', 'items' => [
                ['permission' => 'installation-requests.index',    'label' => 'Request Pemasangan',          'icon' => 'fa-file-signature'],
                ['permission' => 'booking.index',                  'label' => 'Jadwal Pemasangan (Edit = slot, tanggal tutup, booking manual, ubah/batal jadwal, tugaskan teknisi, pengaturan)', 'icon' => 'fa-calendar-plus'], // BOOKING JADWAL PEMASANGAN
                ['permission' => 'installation-tickets.index',     'label' => 'Tiket Pemasangan',            'icon' => 'fa-screwdriver-wrench'],
                ['permission' => 'survey-tickets.index',           'label' => 'Tiket Survei',                'icon' => 'fa-clipboard-list'],
                ['permission' => 'tickets.index',                  'label' => 'Tiket Gangguan',              'icon' => 'fa-ticket'],
                ['permission' => 'customer-dismantles.tickets',    'label' => 'Tiket Dismantle',             'icon' => 'fa-truck-ramp-box'],
                ['permission' => 'relocation-tickets.index',       'label' => 'Tiket Relokasi',              'icon' => 'fa-map-location-dot'],
                ['permission' => 'project-tickets.index',          'label' => 'Tiket Project',               'icon' => 'fa-diagram-project'],
                ['permission' => 'kemitraan.installation-tickets', 'label' => 'Tiket Pemasangan Reseller',   'icon' => 'fa-screwdriver-wrench'],
                ['permission' => 'kemitraan.complaint-tickets',    'label' => 'Tiket Gangguan Reseller',     'icon' => 'fa-ticket'],
                ['permission' => 'csat.index',                     'label' => 'Survei Kepuasan (Edit = pengaturan & tiket tindak lanjut)', 'icon' => 'fa-face-smile'],
                ['permission' => 'incidents.index',                'label' => 'Insiden Gangguan & Status Page (Edit = buat/update/kompensasi)', 'icon' => 'fa-tower-broadcast'],
                ['permission' => 'sla.index',                      'label' => 'SLA Tiket & Eskalasi (Edit = kebijakan, hitung ulang, pengaturan)', 'icon' => 'fa-stopwatch'], // SLA TIKET & ESKALASI
                ['permission' => 'reports.installation',           'label' => 'Pemasangan Selesai',          'icon' => 'fa-screwdriver-wrench'],
                ['permission' => 'reports.trouble',                'label' => 'Gangguan Selesai',            'icon' => 'fa-triangle-exclamation'],
                ['permission' => 'customer-dismantles.report',     'label' => 'Dismantle Selesai',           'icon' => 'fa-truck-ramp-box'],
            ]],
            ['section' => 'INVOICE', 'items' => [
                ['permission' => 'invoices.index',        'label' => 'Invoice Bulanan', 'icon' => 'fa-receipt'],
                ['permission' => 'invoices.manual.index', 'label' => 'Invoice Manual',  'icon' => 'fa-file-invoice'],
                ['permission' => 'payments.index',        'label' => 'Pembayaran',      'icon' => 'fa-money-bill-wave'],
                ['permission' => 'saldo.index',           'label' => 'Saldo Pelanggan', 'icon' => 'fa-wallet'],
                ['permission' => 'boosts.index',          'label' => 'Speed Boost (Edit = produk, beri/hentikan, pengaturan)', 'icon' => 'fa-bolt'], // SPEED BOOST
                ['permission' => 'prepaid.index',         'label' => 'Paket Prabayar (Edit = produk, tambah masa aktif, tipe tagihan, pengaturan)', 'icon' => 'fa-hourglass-half'], // PAKET PRABAYAR
                ['permission' => 'fup.index',             'label' => 'FUP & Night Boost (Edit = aturan paket, produk kuota, beri/reset kuota, pengaturan)', 'icon' => 'fa-gauge-simple'], // FUP & NIGHT BOOST
                ['permission' => 'loyalty.index',         'label' => 'Poin Loyalitas (Edit = aturan, hadiah, koreksi poin)', 'icon' => 'fa-star'], // POIN LOYALITAS
                ['permission' => 'bank-mutations.index',  'label' => 'Mutasi Bank (Edit = cocokkan manual, impor, pengaturan)', 'icon' => 'fa-building-columns'], // MUTASI BANK OTOMATIS
            ]],
            ['section' => 'TRANSAKSI', 'items' => [
                ['permission' => 'kemitraan.transaksi',   'label' => 'Transaksi',   'icon' => 'fa-money-bill-wave'],
                ['permission' => 'invoices.titip-bayar', 'label' => 'Titip Bayar', 'icon' => 'fa-hand-holding-dollar'],
                ['permission' => 'collector.index',      'label' => 'Kolektor Lapangan (Edit = penugasan, terima/tolak setoran, pengaturan)', 'icon' => 'fa-person-walking'], // KOLEKTOR LAPANGAN
                ['permission' => 'collector.tasks',      'label' => 'Tagih Lapangan — kolektor (Edit = catat bayar tunai, kunjungan, setoran)', 'icon' => 'fa-hand-holding-dollar'], // KOLEKTOR LAPANGAN
            ]],
            ['section' => 'FINANCE', 'items' => [
                ['permission' => 'finance.index',              'label' => 'Dashboard Finance', 'icon' => 'fa-chart-pie'],
                ['permission' => 'finance.transactions.index', 'label' => 'Transaksi Kas',     'icon' => 'fa-right-left'],
                ['permission' => 'finance.bills.index',        'label' => 'Hutang Vendor',     'icon' => 'fa-file-invoice-dollar'],
                ['permission' => 'finance.payroll.index',      'label' => 'Pembayaran Gaji',   'icon' => 'fa-money-check'],
                ['permission' => 'finance.loans.index',        'label' => 'Kasbon Karyawan (Edit = cairkan & pelunasan)', 'icon' => 'fa-hand-holding-dollar'],
                ['permission' => 'finance.accounts.index',     'label' => 'Akun Kas & Bank',   'icon' => 'fa-wallet'],
                ['permission' => 'finance.categories.index',   'label' => 'Kategori Keuangan', 'icon' => 'fa-tags'],
                ['permission' => 'finance.budgets.index',      'label' => 'Anggaran',          'icon' => 'fa-money-check-dollar'],
                ['permission' => 'finance.recurrings.index',   'label' => 'Biaya Rutin',       'icon' => 'fa-clock-rotate-left'],
                ['permission' => 'investor.index',             'label' => 'Bagi Hasil Investor (Edit = investor, kontrak, buat/hitung ulang laporan, link, kirim WA, pengaturan)', 'icon' => 'fa-handshake-angle'], // BAGI HASIL INVESTOR
                ['permission' => 'investor.payout',            'label' => 'Bagi Hasil Investor — Setujui & Bayar', 'icon' => 'fa-money-check-dollar'], // BAGI HASIL INVESTOR
                ['permission' => 'profit.index',               'label' => 'Laba per POP/Area (Edit = item biaya per POP/area, pengaturan)', 'icon' => 'fa-chart-column'], // LABA PER POP/AREA
                ['permission' => 'fixed-assets.index',         'label' => 'Aset Tetap & Penyusutan (Edit = aset, pelepasan, bukukan penyusutan, pengaturan, impor)', 'icon' => 'fa-boxes-stacked'], // ASET TETAP & PENYUSUTAN
                ['type' => 'subgroup', 'label' => 'Akuntansi', 'icon' => 'fa-book', 'children' => [
                    ['permission' => 'finance.accounting.accounts.index',   'label' => 'Bagan Akun (COA)',      'icon' => 'fa-sitemap'],
                    ['permission' => 'finance.accounting.journals.index',   'label' => 'Jurnal Umum (Edit = jurnal manual & batal)', 'icon' => 'fa-book-open'],
                    ['permission' => 'finance.accounting.ledger',           'label' => 'Buku Besar',            'icon' => 'fa-book'],
                    ['permission' => 'finance.accounting.trial-balance',    'label' => 'Neraca Saldo',          'icon' => 'fa-table-list'],
                    ['permission' => 'finance.accounting.balance-sheet',    'label' => 'Neraca',                'icon' => 'fa-scale-balanced'],
                    ['permission' => 'finance.accounting.income-statement', 'label' => 'Laba Rugi (Akuntansi)', 'icon' => 'fa-chart-column'],
                ]],
                ['type' => 'subgroup', 'label' => 'Laporan Finance', 'icon' => 'fa-chart-line', 'children' => [
                    ['permission' => 'finance.reports.laba-rugi',   'label' => 'Laba Rugi',           'icon' => 'fa-scale-balanced'],
                    ['permission' => 'finance.reports.arus-kas',    'label' => 'Arus Kas',            'icon' => 'fa-money-bill-trend-up'],
                    ['permission' => 'finance.reports.pemasukan',   'label' => 'Laporan Pemasukan',   'icon' => 'fa-arrow-down'],
                    ['permission' => 'finance.reports.pengeluaran', 'label' => 'Laporan Pengeluaran', 'icon' => 'fa-arrow-up'],
                    ['permission' => 'finance.reports.piutang',     'label' => 'Piutang & Umur Piutang', 'icon' => 'fa-hourglass-half'],
                    ['permission' => 'finance.reports.posisi',      'label' => 'Posisi Keuangan',     'icon' => 'fa-building-columns'],
                    ['permission' => 'finance.reports.gaji',        'label' => 'Laporan Gaji',        'icon' => 'fa-file-invoice'],
                    ['permission' => 'finance.reports.pph21',       'label' => 'Laporan PPh 21',      'icon' => 'fa-receipt'],
                    ['permission' => 'finance.reports.bpjs',        'label' => 'Laporan BPJS',        'icon' => 'fa-shield-heart'],
                    ['permission' => 'tax-reports.index',           'label' => 'Laporan Pajak & Regulasi (Edit = ubah tarif)', 'icon' => 'fa-landmark'], // LAPORAN PAJAK
                ]],
            ]],
            ['section' => 'ABSENSI', 'items' => [
                ['permission' => 'absensi.index',               'label' => 'Dashboard Absensi',   'icon' => 'fa-user-clock'],
                ['permission' => 'absensi.records.index',       'label' => 'Riwayat Absensi',     'icon' => 'fa-clock-rotate-left'],
                ['permission' => 'absensi.monitoring',          'label' => 'Monitoring Lokasi',   'icon' => 'fa-map-location-dot'],
                ['permission' => 'absensi.leaves.index',        'label' => 'Izin & Cuti',         'icon' => 'fa-calendar-minus'],
                ['permission' => 'absensi.schedules.index',     'label' => 'Jadwal Shift',        'icon' => 'fa-calendar-week'],
                ['permission' => 'absensi.corrections.index',   'label' => 'Koreksi Absensi',     'icon' => 'fa-pen-to-square'],
                ['permission' => 'absensi.reimbursements.index', 'label' => 'Reimbursement (Edit = Finance: ACC & transfer)', 'icon' => 'fa-receipt'],
                ['permission' => 'absensi.loans.index',         'label' => 'Kasbon (Edit = setujui / tolak)', 'icon' => 'fa-hand-holding-dollar'],
                ['permission' => 'absensi.salaries.index',      'label' => 'Gaji Karyawan',       'icon' => 'fa-money-bill-wave'],
                ['permission' => 'absensi.payroll.index',       'label' => 'Penggajian (Edit = hitung, setujui, buka kembali)', 'icon' => 'fa-file-invoice-dollar'],
                ['permission' => 'absensi.commissions.index',   'label' => 'Komisi (Edit = aturan, sinkron, batal)', 'icon' => 'fa-hand-holding-dollar'],
                ['permission' => 'absensi.payroll.a1',          'label' => 'Bukti Potong A1',     'icon' => 'fa-file-signature'],
                ['permission' => 'absensi.employees.index',     'label' => 'Karyawan (termasuk profil & dokumen)', 'icon' => 'fa-id-badge'],
                ['permission' => 'absensi.contracts.index',     'label' => 'Kontrak Karyawan',    'icon' => 'fa-file-contract'],
                ['permission' => 'absensi.leave-balances.index', 'label' => 'Saldo Cuti',         'icon' => 'fa-umbrella-beach'],
                ['permission' => 'absensi.offboarding.index',   'label' => 'Offboarding (Edit = mulai, selesai, batal)', 'icon' => 'fa-person-walking-arrow-right'],
                ['permission' => 'absensi.org.index',           'label' => 'Departemen & Jabatan', 'icon' => 'fa-sitemap'],
                ['permission' => 'absensi.shifts.index',        'label' => 'Shift Kerja',         'icon' => 'fa-business-time'],
                ['permission' => 'absensi.locations.index',     'label' => 'Lokasi Kantor',       'icon' => 'fa-location-dot'],
                ['permission' => 'absensi.notifications.index', 'label' => 'Log Notifikasi',      'icon' => 'fa-bell'],
                ['permission' => 'absensi.audit.index',         'label' => 'Audit Log Absensi',   'icon' => 'fa-shield-halved'],
                ['permission' => 'absensi.settings.index',      'label' => 'Pengaturan Absensi',  'icon' => 'fa-sliders'],
            ]],
            ['section' => 'KEMITRAAN', 'items' => [
                ['permission' => 'kemitraan.dashboard',         'label' => 'Dashboard Kemitraan',     'icon' => 'fa-gauge-high'],
                ['permission' => 'kemitraan.customers',         'label' => 'Pelanggan Reseller',      'icon' => 'fa-users'],
                ['permission' => 'kemitraan.invoices',          'label' => 'Tagihan Reseller',        'icon' => 'fa-file-invoice'],
                ['permission' => 'kemitraan.resellers',         'label' => 'Reseller',                'icon' => 'fa-handshake'],
                ['permission' => 'kemitraan.kanban',            'label' => 'Kanban Teknisi Mitra (Edit = pindah kartu)', 'icon' => 'fa-table-columns'],
                ['type' => 'subgroup', 'label' => 'Request Reseller', 'icon' => 'fa-inbox', 'children' => [
                    ['permission' => 'kemitraan.pencairan',           'label' => 'Pencairan Dana',          'icon' => 'fa-money-bill-transfer'],
                    ['permission' => 'kemitraan.setoran.index',       'label' => 'Setoran Mitra',           'icon' => 'fa-hand-holding-dollar'],
                    ['permission' => 'kemitraan.request-update',      'label' => 'Update Pelanggan',        'icon' => 'fa-clipboard-check'],
                    ['permission' => 'kemitraan.settings-requests',   'label' => 'Update Akun Reseller',    'icon' => 'fa-gear'],
                    ['permission' => 'kemitraan.paket.request.index', 'label' => 'Request Paket',           'icon' => 'fa-box'],
                    ['permission' => 'kemitraan.import-requests',     'label' => 'Request Import',          'icon' => 'fa-file-import'],
                ]],
                ['type' => 'subgroup', 'label' => 'Paket Reseller', 'icon' => 'fa-box', 'children' => [
                    ['permission' => 'kemitraan.paket.package.index', 'label' => 'Paket Internet',  'icon' => 'fa-wifi'],
                    ['permission' => 'kemitraan.paket.profile.index', 'label' => 'Profile Mikrotik','icon' => 'fa-sliders'],
                    ['permission' => 'kemitraan.paket.pool.index',    'label' => 'IP Pool',         'icon' => 'fa-network-wired'],
                    ['permission' => 'kemitraan.paket.zona.index',    'label' => 'Zona',            'icon' => 'fa-map-location-dot'],
                    ['permission' => 'kemitraan.paket.addon.index',   'label' => 'Addons',          'icon' => 'fa-puzzle-piece'],
                ]],
                ['permission' => 'kemitraan.invoice-report',      'label' => 'Laporan Invoice Reseller','icon' => 'fa-chart-line'],
                ['permission' => 'kemitraan.commission-report',   'label' => 'Laporan Bagi Hasil',      'icon' => 'fa-percent'],
                ['permission' => 'kemitraan.revenue-report',      'label' => 'Laporan Pendapatan',      'icon' => 'fa-coins'],
                ['permission' => 'kemitraan.free-customer-report','label' => 'Laporan Pelanggan Free',  'icon' => 'fa-gift'],
                ['permission' => 'kemitraan.deductions',          'label' => 'Pengaturan Bagi Hasil',   'icon' => 'fa-sliders'],
            ]],
            ['section' => 'VENDOR', 'items' => [
                ['permission' => 'vendor.index',       'label' => 'Daftar Vendor',  'icon' => 'fa-screwdriver-wrench'],
                ['permission' => 'vendor.customers',   'label' => 'Pelanggan Vendor', 'icon' => 'fa-users'],
                ['permission' => 'vendor.withdrawals', 'label' => 'Pencairan Vendor', 'icon' => 'fa-money-check-dollar'],
                ['type' => 'subgroup', 'label' => 'Laporan Vendor', 'icon' => 'fa-chart-line', 'children' => [
                    ['permission' => 'vendor.report.commission',  'label' => 'Laporan Bagi Hasil',      'icon' => 'fa-percent'],
                    ['permission' => 'vendor.report.withdrawals', 'label' => 'Laporan Pencairan Dana',  'icon' => 'fa-money-bill-transfer'],
                ]],
            ]],
            ['section' => 'MIKROTIK', 'items' => [
                ['permission' => 'mikrotik.index',           'label' => 'Router Mikrotik',      'icon' => 'fa-server'],
                ['permission' => 'pppoe-profiles.index',     'label' => 'Profile PPPoE',        'icon' => 'fa-sliders'],
                ['permission' => 'ip-pools.index',           'label' => 'IP Pool',              'icon' => 'fa-network-wired'],
                ['permission' => 'ipam.index',               'label' => 'IPAM (Edit = pengaturan)', 'icon' => 'fa-sitemap'], // IPAM
                ['permission' => 'mikrotik.config',          'label' => 'Konfigurasi Mikrotik', 'icon' => 'fa-terminal'],
                ['permission' => 'mikrotik.isolir-template', 'label' => 'Template Isolir',      'icon' => 'fa-paint-brush'],
                ['permission' => 'vouchers.index',           'label' => 'Voucher Hotspot',      'icon' => 'fa-ticket'],
                ['permission' => 'vouchers.report',          'label' => 'Laporan Voucher',      'icon' => 'fa-chart-line'],
            ]],
            ['section' => 'RADIUS', 'items' => [
                ['permission' => 'radius.index',          'label' => 'Koneksi Server',  'icon' => 'fa-plug'],
                ['permission' => 'radius.profiles.index', 'label' => 'Profile RADIUS',  'icon' => 'fa-sliders'],
                ['permission' => 'radius.packages.index', 'label' => 'Paket',          'icon' => 'fa-box'],
                ['permission' => 'radius.users.index',    'label' => 'Secret / User',   'icon' => 'fa-user-lock'],
                ['permission' => 'radius.nas.index',      'label' => 'NAS / Router',    'icon' => 'fa-server'],
                ['permission' => 'radius.pools.index',    'label' => 'IP Pool',         'icon' => 'fa-network-wired'],
            ]],
            ['section' => 'INFRASTRUKTUR', 'items' => [
                ['permission' => 'network-map.index',     'label' => 'Peta Jaringan',        'icon' => 'fa-map-location-dot'],
                ['permission' => 'pops.index',            'label' => 'POP',                  'icon' => 'fa-building'],
                ['permission' => 'network-routers.index', 'label' => 'Router',               'icon' => 'fa-route'],
                ['permission' => 'odcs.index',            'label' => 'ODC',                  'icon' => 'fa-box-open'],
                ['permission' => 'odps.index',            'label' => 'ODP',                  'icon' => 'fa-code-branch'],
                ['permission' => 'capacity.index',        'label' => 'Kapasitas Jaringan (Edit = pengaturan)', 'icon' => 'fa-chart-pie'], // KAPASITAS JARINGAN
                ['permission' => 'geo-insight.index',     'label' => 'Peta Sebaran & Heatmap (baca-saja; titik pelanggan butuh akses Pelanggan)', 'icon' => 'fa-map-location'], // PETA SEBARAN & HEATMAP
                ['permission' => 'maintenance.index',     'label' => 'Perawatan Berkala Aset (Edit = rencana, tugas, isi checklist, pengaturan)', 'icon' => 'fa-calendar-check'], // PERAWATAN BERKALA ASET
                ['permission' => 'poles.index',           'label' => 'Sewa Tiang & Izin Jaringan (Edit = tiang, impor CSV, kontrak sewa, pembayaran, izin, pengaturan)', 'icon' => 'fa-tower-broadcast'], // SEWA TIANG & IZIN JARINGAN
                ['permission' => 'infra-requests.index',  'label' => 'Request Update Infra', 'icon' => 'fa-inbox'],
            ]],
            ['section' => 'MONITORING', 'items' => [
                ['permission' => 'monitoring.pppoe',           'label' => 'Monitor PPPoE',     'icon' => 'fa-circle-nodes'],
                ['permission' => 'monitoring.static-ip',       'label' => 'Monitor IP Static', 'icon' => 'fa-ethernet'],
                ['permission' => 'monitoring.missing-invoice', 'label' => 'Monitor Invoice',   'icon' => 'fa-file-circle-question'],
                ['permission' => 'olt.index',                  'label' => 'OLT',               'icon' => 'fa-network-wired'],
                ['permission' => 'genieacs.index',             'label' => 'GenieACS',          'icon' => 'fa-satellite-dish'],
                ['permission' => 'onu.index',                  'label' => 'ONU Monitor',       'icon' => 'fa-circle-nodes'],
                ['permission' => 'quality.index',              'label' => 'Kualitas Koneksi (Edit = buat tiket/abaikan/pengaturan)', 'icon' => 'fa-signal'], // KUALITAS KONEKSI
                ['permission' => 'integration-health.index',   'label' => 'Kesehatan Integrasi (Edit = periksa sekarang/pengaturan)', 'icon' => 'fa-heart-pulse'], // KESEHATAN INTEGRASI
                ['permission' => 'traffic.index',              'label' => 'Trafik Uplink (dashboard, baca-saja)', 'icon' => 'fa-gauge-high'], // MONITORING TRAFIK UPLINK (dashboard)
                ['permission' => 'traffic-setup.index',        'label' => 'Setup Trafik Uplink (Edit = daftar/ubah interface, uji, pengaturan)', 'icon' => 'fa-ethernet'], // MONITORING TRAFIK UPLINK (setup)
                ['permission' => 'iot.index',                  'label' => 'Perangkat IoT (Edit = akun, perangkat, aturan, pengaturan)', 'icon' => 'fa-microchip'], // MODUL PERANGKAT IoT
                ['permission' => 'iot.control',                'label' => 'Perangkat IoT — Kirim Perintah (ON/OFF/Reboot)', 'icon' => 'fa-power-off'], // MODUL PERANGKAT IoT
            ]],
            ['section' => 'CCTV', 'items' => [
                ['permission' => 'cctv.dashboard',      'label' => 'Dashboard CCTV',   'icon' => 'fa-gauge-high'],
                ['permission' => 'cctv.live.index',     'label' => 'Live View',        'icon' => 'fa-tv'],
                ['permission' => 'cctv.cameras.index',  'label' => 'Kamera & Grup (Edit = role CCTV teknisi: tambah/ubah kamera, PTZ)', 'icon' => 'fa-video'],
                ['permission' => 'cctv.playback.index', 'label' => 'Playback',         'icon' => 'fa-clock-rotate-left'],
                ['permission' => 'cctv.events.index',   'label' => 'Event & Analitik', 'icon' => 'fa-bolt'],
                ['permission' => 'cctv.access.index',   'label' => 'Akses Kamera (Edit = atur grup kamera per user)', 'icon' => 'fa-user-shield'],
                ['permission' => 'cctv.settings.index', 'label' => 'Pengaturan CCTV (Edit = role CCTV admin)', 'icon' => 'fa-sliders'],
            ]],
            ['section' => 'INVENTARIS', 'items' => [
                ['permission' => 'inventory.index',            'label' => 'Stok Barang',       'icon' => 'fa-boxes-stacked'],
                ['permission' => 'inventory.low-stock',        'label' => 'Stok Menipis (Edit = draft pembelian, terima, pengaturan)', 'icon' => 'fa-cart-flatbed'], // STOK MENIPIS
                ['permission' => 'inventory.movements',        'label' => 'Perpindahan Barang','icon' => 'fa-arrow-right-arrow-left'],
                ['permission' => 'inventory.teknisi-requests', 'label' => 'Permintaan Teknisi', 'icon' => 'fa-clipboard-list'],
                ['permission' => 'inventory.teknisi-handover', 'label' => 'Penyerahan',         'icon' => 'fa-truck-ramp-box'],
                ['permission' => 'inventory.teknisi-stock',    'label' => 'Stok Teknisi',       'icon' => 'fa-user-gear'],
                ['permission' => 'inventory.damaged',          'label' => 'Barang Rusak',       'icon' => 'fa-triangle-exclamation'],
                ['permission' => 'inventory.checks',           'label' => 'Barang Perlu Dicek', 'icon' => 'fa-magnifying-glass'],
                ['permission' => 'inventory.report',           'label' => 'Laporan Barang',     'icon' => 'fa-chart-pie'],
                ['permission' => 'inventory-categories.index', 'label' => 'Kategori Barang',    'icon' => 'fa-tags'],
                ['permission' => 'inventory-units.index',      'label' => 'Satuan Barang',      'icon' => 'fa-ruler'],
            ]],
            ['section' => 'LAPORAN', 'items' => [
                ['permission' => 'analytics.index',         'label' => 'Analitik Bisnis (churn & proyeksi)', 'icon' => 'fa-chart-line'], // ANALITIK BISNIS
                ['permission' => 'audit-findings.index',    'label' => 'Audit & Anti-Kecurangan (Edit = tinjau temuan, pindai, pengaturan)', 'icon' => 'fa-user-secret'], // AUDIT & ANTI-KECURANGAN
                ['permission' => 'approvals.index',         'label' => 'Persetujuan Berjenjang (Edit = setujui/tolak permintaan, pengaturan)', 'icon' => 'fa-stamp'], // PERSETUJUAN BERJENJANG
                ['permission' => 'owner-report.index',      'label' => 'Laporan Owner Otomatis (Edit = pengaturan & buat/kirim)', 'icon' => 'fa-file-pdf'], // LAPORAN OWNER
                ['permission' => 'branch-reports.index',    'label' => 'Laporan per Cabang (baca-saja; daftar penunggak butuh akses Pelanggan)', 'icon' => 'fa-sitemap'], // LAPORAN PER CABANG
                ['permission' => 'reports.index',          'label' => 'Laporan Pendapatan',             'icon' => 'fa-coins'],
                ['permission' => 'reports.invoices',        'label' => 'Laporan Invoice',                'icon' => 'fa-receipt'],
                ['permission' => 'reports.new-customers',   'label' => 'Laporan Invoice Pelanggan Baru', 'icon' => 'fa-user-plus'],
                ['permission' => 'reports.new-activations', 'label' => 'Laporan Pelanggan Baru',         'icon' => 'fa-user-check'],
                ['permission' => 'reports.sales',           'label' => 'Laporan Sales',                  'icon' => 'fa-user-tie'],
                ['permission' => 'reports.complaints',      'label' => 'Laporan Gangguan',               'icon' => 'fa-triangle-exclamation'],
                ['permission' => 'reports.titip-bayar',     'label' => 'Laporan Titip Bayar',            'icon' => 'fa-hand-holding-dollar'],
                ['permission' => 'reports.free-customers',  'label' => 'Rekap Pelanggan Free',           'icon' => 'fa-gift'],
                ['permission' => 'technician-report.index', 'label' => 'Laporan Tiket',                  'icon' => 'fa-clipboard-list'],
            ]],
            ['section' => 'PENGATURAN', 'items' => [
                ['permission' => 'qiscus.chat.index',      'label' => 'Chat WhatsApp',   'icon' => 'fa-brands fa-whatsapp'],
                ['permission' => 'wachat.index',           'label' => 'Chat WA (Gateway)', 'icon' => 'fa-comments'],
                ['permission' => 'cs-online.index',        'label' => 'CS Online',       'icon' => 'fa-headset'],
                ['permission' => 'announcements.index',    'label' => 'Pengumuman',      'icon' => 'fa-bullhorn'],
                ['permission' => 'customer-android.index', 'label' => 'Setting Android', 'icon' => 'fa-mobile-screen-button'],
                ['permission' => 'ai-settings.index',      'label' => 'AI Asisten',      'icon' => 'fa-robot'],
                ['permission' => 'addons.index',           'label' => 'Addons',          'icon' => 'fa-puzzle-piece'],
                ['permission' => 'settings.schedule',      'label' => 'Schedule',        'icon' => 'fa-clock'],
                ['permission' => 'settings.import',        'label' => 'Import Data',     'icon' => 'fa-file-import'],
                ['type' => 'subgroup', 'label' => 'Landing Page', 'icon' => 'fa-globe', 'children' => [
                    ['permission' => 'landing-admin.index', 'label' => 'Hero / Slide',       'icon' => 'fa-images'],
                    ['permission' => 'lp.settings',         'label' => 'Pengaturan Halaman', 'icon' => 'fa-sliders'],
                    ['permission' => 'lp.blog.index',       'label' => 'Blog',               'icon' => 'fa-rss'],
                    ['permission' => 'lp.clients',          'label' => 'Client / Partner',   'icon' => 'fa-building'],
                    ['permission' => 'lp.testimonials',     'label' => 'Testimonial',        'icon' => 'fa-star'],
                    ['permission' => 'lp.sharelink.index',  'label' => 'Sharelink',          'icon' => 'fa-link'],
                ]],
                ['type' => 'subgroup', 'label' => 'Pengaturan Invoice', 'icon' => 'fa-file-invoice', 'children' => [
                    ['permission' => 'bank-accounts.index',       'label' => 'Rekening',         'icon' => 'fa-building-columns'],
                    ['permission' => 'settings.invoice-template', 'label' => 'Template Invoice', 'icon' => 'fa-file-invoice'],
                ]],
                ['type' => 'subgroup', 'label' => 'Pengaturan Tiket', 'icon' => 'fa-ticket', 'children' => [
                    ['permission' => 'complaint-types.index', 'label' => 'Jenis Gangguan',  'icon' => 'fa-tags'],
                    ['permission' => 'repair-types.index',    'label' => 'Jenis Perbaikan', 'icon' => 'fa-wrench'],
                ]],
                ['type' => 'subgroup', 'label' => 'Notifikasi', 'icon' => 'fa-bell', 'children' => [
                    ['permission' => 'notification-settings.index', 'label' => 'Pengaturan Notifikasi', 'icon' => 'fa-sliders'],
                    ['permission' => 'notification-channels.index', 'label' => 'Notifikasi Grup',       'icon' => 'fa-people-group'],
                ]],
                ['type' => 'subgroup', 'label' => 'Integrasi', 'icon' => 'fa-plug', 'children' => [
                    ['permission' => 'vlans.index',           'label' => 'VLANs',              'icon' => 'fa-diagram-project'],
                    ['permission' => 'whatsapp.index',        'label' => 'WhatsApp',           'icon' => 'fa-brands fa-whatsapp'],
                    ['permission' => 'wa-business.index',     'label' => 'WhatsApp Business',  'icon' => 'fa-brands fa-whatsapp'],
                    ['permission' => 'payment-gateway.index', 'label' => 'Payment Gateway',    'icon' => 'fa-credit-card'],
                    ['permission' => 'qiscus.index',          'label' => 'Qiscus Omnichannel', 'icon' => 'fa-comments'],
                    ['permission' => 'integrasi-myasistant.index', 'label' => 'MyAsistant',     'icon' => 'fa-robot'],
                    ['permission' => 'partner-api.index', 'label' => 'API & Webhook Mitra (Edit = kunci API, webhook, kirim tes/ulang, pengaturan)', 'icon' => 'fa-key'], // WEBHOOK & API KEY MITRA
                ]],
            ]],
            ['section' => 'SISTEM', 'items' => [
                ['permission' => 'settings.zones',    'label' => 'Zona',                'icon' => 'fa-map-marker-alt'],
                ['permission' => 'settings.index',    'label' => 'Pengaturan',          'icon' => 'fa-gear'],
                ['permission' => 'isolasi.index',     'label' => 'Isolasi Manual',      'icon' => 'fa-ban'],
                ['permission' => 'notifications.index','label' => 'Riwayat Notifikasi', 'icon' => 'fa-bell'],
                ['permission' => 'users.index',       'label' => 'Manajemen User',      'icon' => 'fa-user-gear'],
                ['permission' => 'roles.index',       'label' => 'Manajemen Role',      'icon' => 'fa-shield-halved'],
                ['permission' => 'security.index',    'label' => 'Keamanan Login (Edit = pengaturan 2FA/kunci akun, buka kunci, reset 2FA, paksa logout)', 'icon' => 'fa-user-shield'], // KEAMANAN LOGIN
                ['permission' => 'security.logins',   'label' => 'Riwayat Login',       'icon' => 'fa-clock-rotate-left'], // KEAMANAN LOGIN
                ['permission' => 'backup.index',      'label' => 'Backup Database',     'icon' => 'fa-database'],
                ['permission' => 'backup-auto.index', 'label' => 'Backup Otomatis (Edit = pengaturan, backup sekarang, tes koneksi, uji restore, hapus)', 'icon' => 'fa-cloud-arrow-up'], // BACKUP OTOMATIS
                ['permission' => 'backup-auto.download', 'label' => 'Unduh Backup Otomatis (file berisi seluruh data)', 'icon' => 'fa-download'], // BACKUP OTOMATIS
                ['permission' => 'update.index',      'label' => 'Info Aplikasi',       'icon' => 'fa-cloud-arrow-down'],
                ['permission' => 'logs.index',        'label' => 'Log Sistem',          'icon' => 'fa-clipboard-list'],
                ['permission' => 'tracking.index',    'label' => 'Log Tracking',        'icon' => 'fa-location-crosshairs'],
                ['permission' => 'settings.terms',    'label' => 'Syarat & Ketentuan',  'icon' => 'fa-file-contract'],
            ]],
        ];
    }

    /** Flat list of all permission names (termasuk anak dari subgroup). */
    public static function allPermissionNames(): array
    {
        return collect(static::menuPermissions())
            ->flatMap(fn($g) => collect($g['items'])->flatMap(function ($item) {
                if (($item['type'] ?? null) === 'subgroup') {
                    return collect($item['children'])->pluck('permission')->all();
                }
                return [$item['permission'] ?? null];
            }))
            ->filter()
            ->values()
            ->all();
    }

    /**
     * Menu yang murni "lihat" (laporan/dashboard/monitor pasif) — TIDAK punya akses Edit,
     * jadi checkbox Edit disembunyikan & permission ".edit"-nya tidak dibuat.
     */
    public const READONLY_PERMISSIONS = [
        'dashboard',
        'kemitraan.dashboard',
        // Finance (dashboard & laporan read-only)
        'finance.index',
        'finance.reports.laba-rugi', 'finance.reports.arus-kas',
        'finance.reports.pemasukan', 'finance.reports.pengeluaran',
        'finance.reports.piutang', 'finance.reports.posisi', 'finance.reports.gaji',
        'finance.reports.pph21', 'finance.reports.bpjs', 'absensi.payroll.a1',
        'investor.payout', // BAGI HASIL INVESTOR: satu izin (setujui & bayar), tanpa Edit
        'backup-auto.download', // BACKUP OTOMATIS: satu izin unduh, tanpa Edit
        'traffic.index', // MONITORING TRAFIK UPLINK: dashboard baca-saja, tanpa Edit
        'iot.control', // MODUL PERANGKAT IoT: satu izin kirim perintah, tanpa Edit
        'geo-insight.index', // PETA SEBARAN & HEATMAP: baca-saja, tanpa Edit
        'branch-reports.index', // LAPORAN PER CABANG: baca-saja, tanpa Edit
        'security.logins', // KEAMANAN LOGIN: Riwayat Login baca-saja (+ ekspor), tanpa Edit
        // Akuntansi (laporan read-only)
        'finance.accounting.ledger', 'finance.accounting.trial-balance',
        'finance.accounting.balance-sheet', 'finance.accounting.income-statement',
        // Absensi (dashboard, riwayat, monitoring & audit read-only)
        'absensi.index', 'absensi.records.index', 'absensi.monitoring', 'absensi.audit.index',
        // CCTV (dashboard, live, playback & event read-only; edit hanya kamera/akses/pengaturan)
        'cctv.dashboard', 'cctv.live.index', 'cctv.playback.index', 'cctv.events.index',
        // Laporan
        'reports.index', 'reports.invoices', 'reports.new-customers', 'reports.sales',
        'reports.complaints', 'reports.titip-bayar', 'reports.free-customers',
        'reports.new-activations',
        'technician-report.index',
        // Laporan inventaris (read-only)
        'inventory.report',
        // Laporan kemitraan
        'kemitraan.invoice-report', 'kemitraan.commission-report',
        'kemitraan.revenue-report', 'kemitraan.free-customer-report',
        // Laporan vendor
        'vendor.report.commission',
        'vendor.report.withdrawals',
        // Laporan voucher hotspot
        'vouchers.report',
        // Analitik Bisnis (read-only)
        'analytics.index',
    ];

    /** Apakah menu (permission read) punya varian akses Edit. */
    public static function permissionHasEdit(string $permission): bool
    {
        return !in_array($permission, static::READONLY_PERMISSIONS, true);
    }

    /** Nama permission Edit untuk sebuah menu (contoh: customers.index → customers.index.edit). */
    public static function editPermissionName(string $permission): string
    {
        return $permission . '.edit';
    }

    /** Flat list semua permission Edit (".edit") untuk menu yang mendukungnya. */
    public static function allEditPermissionNames(): array
    {
        return collect(static::allPermissionNames())
            ->filter(fn($p) => static::permissionHasEdit($p))
            ->map(fn($p) => static::editPermissionName($p))
            ->values()
            ->all();
    }

    /** Semua permission yang dikelola halaman Role: akses Lihat (read) + akses Edit. */
    public static function allManagedPermissionNames(): array
    {
        return array_merge(static::allPermissionNames(), static::allEditPermissionNames());
    }

    /** Flat list semua items dalam satu section, termasuk anak subgroup. */
    public static function flattenItems(array $items): array
    {
        $flat = [];
        foreach ($items as $item) {
            if (($item['type'] ?? null) === 'subgroup') {
                foreach ($item['children'] as $child) {
                    $flat[] = $child;
                }
            } else {
                $flat[] = $item;
            }
        }
        return $flat;
    }

    private function isProtectedRole(Role $role): bool
    {
        return User::isDeveloperRoleName($role->name);
    }

    private function syncDeveloperRolePermissions(): void
    {
        $allPerms = [];
        foreach (static::allManagedPermissionNames() as $name) {
            $allPerms[] = Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $developerRoles = Role::whereIn('name', User::developerRoleNames())
            ->where('guard_name', 'web')
            ->get();

        if ($developerRoles->isEmpty()) {
            $developerRoles = collect([
                Role::firstOrCreate(['name' => User::DEVELOPER_ROLE, 'guard_name' => 'web']),
            ]);
        }

        foreach ($developerRoles as $developerRole) {
            $developerRole->syncPermissions($allPerms);
        }
    }

    public function index(Request $request)
    {
        $perPage = in_array((int) $request->per_page, [10, 25, 50, 100]) ? (int) $request->per_page : 10;
        // Role Developer disembunyikan dari tabel (dikelola otomatis, tak bisa diubah/dihapus).
        $query   = Role::withCount('users')->with('permissions')
            ->whereNotIn('name', User::developerRoleNames());

        if ($request->filled('search')) {
            $query->where('name', 'like', '%' . $request->search . '%');
        }

        $roles = $query->orderBy('name')->paginate($perPage)->withQueryString();
        return view('roles.index', compact('roles'));
    }

    public function store(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:100|unique:roles,name']);

        if (in_array(strtolower($data['name']), array_map('strtolower', User::legacyDeveloperRoleNames()), true)) {
            return back()
                ->withInput()
                ->withErrors(['name' => 'Nama role admin utama sekarang adalah Developer.']);
        }

        Role::create(['name' => $data['name'], 'guard_name' => 'web']);
        return redirect()->route('roles.index')->with('success', "Role '{$data['name']}' berhasil dibuat.");
    }

    public function edit(Role $role)
    {
        if ($this->isProtectedRole($role)) {
            return redirect()->route('roles.index')
                ->with('error', 'Role Developer dikelola otomatis dan tidak dapat diubah.');
        }

        $menuPermissions = static::menuPermissions();
        $rolePermissions = $role->permissions->pluck('name')->toArray();
        return view('roles.edit', compact('role', 'menuPermissions', 'rolePermissions'));
    }

    public function update(Request $request, Role $role)
    {
        if ($this->isProtectedRole($role)) {
            return redirect()->route('roles.index')
                ->with('error', 'Role Developer selalu memiliki semua akses dan tidak dapat diubah.');
        }

        $selected = array_values(array_intersect(
            $request->input('permissions', []),
            static::allManagedPermissionNames()
        ));

        // Akses Edit selalu menyertakan akses Lihat (tak bisa edit tanpa bisa membuka menunya).
        foreach ($selected as $permName) {
            if (str_ends_with($permName, '.edit')) {
                $base = substr($permName, 0, -strlen('.edit'));
                if (in_array($base, static::allPermissionNames(), true) && !in_array($base, $selected, true)) {
                    $selected[] = $base;
                }
            }
        }

        // Ensure all selected permissions exist in DB
        foreach ($selected as $permName) {
            Permission::firstOrCreate(['name' => $permName, 'guard_name' => 'web']);
        }

        $role->syncPermissions($selected);

        // Ensure Developer always has all permissions
        $this->syncDeveloperRolePermissions();

        // Clear Spatie permission cache so changes take effect immediately
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return redirect()->route('roles.index')
            ->with('success', "Hak akses role '{$role->name}' berhasil diperbarui.");
    }

    public function rename(Request $request, Role $role)
    {
        if ($this->isProtectedRole($role)) {
            return back()->with('error', 'Role Developer tidak dapat diubah namanya.');
        }

        $data = $request->validate([
            'name' => 'required|string|max:100|unique:roles,name,' . $role->id,
        ]);

        $role->update(['name' => $data['name']]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return back()->with('success', "Nama role berhasil diubah menjadi '{$data['name']}'.");
    }

    public function destroy(Role $role)
    {
        if ($this->isProtectedRole($role)) {
            return back()->with('error', 'Role Developer tidak dapat dihapus.');
        }

        if ($role->users()->count() > 0) {
            return back()->with('error', "Role '{$role->name}' masih digunakan oleh {$role->users()->count()} user, tidak bisa dihapus.");
        }
        $role->delete();
        return redirect()->route('roles.index')->with('success', "Role '{$role->name}' berhasil dihapus.");
    }

    public function bulkAction(Request $request)
    {
        $request->validate(['action' => 'required|in:delete', 'ids' => 'required|array']);
        $ids = $request->ids;

        // Protect Developer from bulk actions
        $protectedIds = Role::whereIn('name', User::developerRoleNames())
            ->where('guard_name', 'web')
            ->pluck('id')
            ->all();
        $ids = array_values(array_diff($ids, $protectedIds));

        if ($request->action === 'delete') {
            $roles = Role::whereIn('id', $ids)->get();
            $skipped = 0;
            foreach ($roles as $role) {
                if ($role->users()->count() > 0) { $skipped++; continue; }
                $role->delete();
            }
            $msg = 'Role berhasil dihapus.';
            if ($skipped) $msg .= " {$skipped} role dilewati karena masih memiliki user.";
            return redirect()->route('roles.index')->with('success', $msg);
        }

        return redirect()->route('roles.index');
    }

    /**
     * Aktif/nonaktifkan Sensor Nominal untuk semua user ber-role ini (nilai Rupiah di
     * dashboard, grafik, invoice, laporan disamarkan + export/cetak keuangan diblokir).
     */
    public function setHideNominal(Request $request, Role $role)
    {
        if ($this->isProtectedRole($role)) {
            return back()->with('error', 'Role Developer tidak dapat diubah.');
        }
        // Aksi tulis: wajib akses Edit menu Role (bila role-nya bukan Administrator).
        $actor = $request->user();
        $editPerm = static::editPermissionName('roles.index');
        if (!$this->developerRoleContext->canUseDeveloperBypass($actor)
            && !$actor->hasRole('Administrator')
            && in_array($editPerm, static::allEditPermissionNames(), true)
            && !$this->developerRoleContext->canAccessPermission($actor, $editPerm)) {
            return back()->with('error', 'Anda hanya memiliki akses lihat pada menu ini.');
        }

        $on = $request->boolean('hide_nominal');
        $role->forceFill(['hide_nominal' => $on])->save();

        return back()->with('success', $on
            ? "Sensor nominal AKTIF untuk role \"{$role->name}\"."
            : "Sensor nominal dinonaktifkan untuk role \"{$role->name}\".");
    }

    public function setPortal(Request $request, Role $role)
    {
        if ($this->isProtectedRole($role)) {
            return back()->with('error', 'Role Developer tidak dapat diubah.');
        }

        $data = $request->validate([
            'portal' => 'nullable|in:admin,reseller,teknisi,gudang,sales',
        ]);

        $portal = ($data['portal'] === 'admin' || empty($data['portal'])) ? null : $data['portal'];

        // Role dashboard admin WAJIB tetap portal=admin. Tanpa guard ini, men-set
        // portal 'reseller' pada role Administrator membuat SEMUA admin dilempar ke
        // portal reseller saat login (isPortalOnly jadi true).
        if ($portal !== null && in_array($role->name, \App\Models\User::ADMIN_ROLES, true)) {
            return back()->with('error', "Role \"{$role->name}\" adalah role admin dan harus tetap di Portal Admin.");
        }

        $role->update(['portal' => $portal]);

        $label = match($portal) {
            'reseller' => 'Portal Reseller',
            'teknisi'  => 'Portal Teknisi',
            'gudang'   => 'Portal Gudang',
            'sales'    => 'Portal Sales',
            default    => 'Portal Admin',
        };

        return back()->with('success', "Portal role \"{$role->name}\" diubah ke {$label}.");
    }

    public function switchContext(Request $request)
    {
        $user = $request->user();
        if (!$user || !$user->isDeveloper()) {
            abort(403);
        }

        $data = $request->validate([
            'role_id' => 'nullable|integer|exists:roles,id',
        ]);

        if (empty($data['role_id'])) {
            $this->developerRoleContext->clear();

            return redirect()->route('dashboard')
                ->with('success', 'Mode Developer penuh diaktifkan kembali.');
        }

        $role = Role::query()
            ->whereKey($data['role_id'])
            ->where('guard_name', 'web')
            ->firstOrFail();

        if (User::isDeveloperRoleName($role->name)) {
            $this->developerRoleContext->clear();

            return redirect()->route('dashboard')
                ->with('success', 'Mode Developer penuh diaktifkan kembali.');
        }

        $this->developerRoleContext->switchToRole($user, $role);

        return redirect()->route('dashboard')
            ->with('success', "Mode role aktif diganti ke '{$role->name}'.");
    }

    public function clearContext(Request $request)
    {
        $user = $request->user();
        if (!$user || !$user->isDeveloper()) {
            abort(403);
        }

        $this->developerRoleContext->clear();

        return redirect()->route('dashboard')
            ->with('success', 'Kembali ke mode Developer penuh.');
    }
}
