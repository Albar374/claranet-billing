<?php

namespace App\AppModules\Sistem;

use App\AppModules\Action;
use App\AppModules\AppPage;
use App\AppModules\Field;
use App\Http\Controllers\Api\StaffApiController;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Pengaturan → Syarat & Ketentuan (SettingController::terms + settings/terms.blade.php).
 * Halaman web hanya-baca: teksnya tetap di blade, angka diambil dari pengaturan
 * (sched_invoice_generate_day = Pengaturan Jadwal, auto_suspend_days = masa tenggang).
 * Satu-satunya nilai yang bisa diubah = masa tenggang → settings.update (route Pengaturan Umum,
 * hanya bila user punya akses edit Pengaturan Umum; web memeriksa ulang). Tanggal invoice dibuat
 * diatur di menu Pengaturan Jadwal.
 */
class TermsPage extends AppPage
{
    public function key(): string { return 'terms'; }
    public function menuRoutes(): array { return ['settings.terms']; }
    public function title(): string { return 'Syarat & Ketentuan'; }
    public function icon(): string { return 'fa-file-contract'; }

    /** Sama dengan SettingController::terms. */
    public function values(): array
    {
        $generateDay = (int) setting('sched_invoice_generate_day', 28);
        $invoiceDate = 1;
        $dueDate     = 5;
        $graceDays   = (int) setting('auto_suspend_days', 3);
        return compact('generateDay', 'invoiceDate', 'dueDate', 'graceDays') + ['isolirDate' => $dueDate + $graceDays];
    }

    public function blocks(User $user, Request $request): array
    {
        ['generateDay' => $g, 'invoiceDate' => $i, 'dueDate' => $d, 'graceDays' => $grace, 'isolirDate' => $iso] = $this->values();

        return [
            ['type' => 'text', 'title' => 'Syarat & Ketentuan Layanan', 'tone' => 'primary',
                'text' => "Alur kerja sistem billing & kebijakan layanan.\nDokumen ini menjelaskan siklus penagihan, masa tenggang, isolir, serta kebijakan penonaktifan sementara dan pengaktifan kembali pelanggan."],
            ['type' => 'list', 'title' => 'Alur Siklus Penagihan', 'items' => [
                ['title' => 'Invoice Dibuat', 'subtitle' => 'Sistem membuat tagihan periode berikutnya secara otomatis.', 'badge' => ['label' => 'Tanggal ' . $g, 'tone' => 'primary'], 'icon' => 'fa-file-invoice'],
                ['title' => 'Tanggal Invoice', 'subtitle' => 'Tanggal resmi invoice tetap tanggal 1, sebagai awal periode berjalan.', 'badge' => ['label' => 'Tanggal ' . $i, 'tone' => 'info'], 'icon' => 'fa-calendar-day'],
                ['title' => 'Jatuh Tempo', 'subtitle' => 'Batas akhir pembayaran tagihan sebelum masa tenggang berjalan.', 'badge' => ['label' => 'Tanggal ' . $d, 'tone' => 'warning'], 'icon' => 'fa-hourglass-half'],
                ['title' => 'Masa Tenggang', 'subtitle' => 'Toleransi keterlambatan ' . $grace . ' hari setelah jatuh tempo.', 'badge' => ['label' => $grace . ' Hari', 'tone' => 'warning'], 'icon' => 'fa-clock'],
                ['title' => 'Isolir Layanan', 'subtitle' => 'Jika belum dibayar, layanan internet diputus (isolir) secara otomatis.', 'badge' => ['label' => 'Tanggal ' . $iso, 'tone' => 'danger'], 'icon' => 'fa-ban'],
            ]],
            ['type' => 'text', 'tone' => 'info',
                'text' => "Contoh: tagihan bulan Juli dibuat tanggal {$g} Juni, tertanggal 1 Juli, jatuh tempo 5 Juli, dan bila belum dibayar hingga masa tenggang berakhir, layanan diisolir pada tanggal {$iso} Juli."],
            ['type' => 'text', 'title' => 'Penonaktifan Sementara (Off Sementara)',
                'text' => "Layanan dihentikan sementara atas kehendak pelanggan.\n• Permintaan off sementara harus dari pelanggan langsung.\n• Tidak boleh atas permintaan reseller/mitra.\n• Selama off sementara, layanan internet dinonaktifkan.\n• Pengajuan off sementara minimal sebelum tagihan keluar (tanggal {$g})."],
            ['type' => 'text', 'title' => 'Pengaktifan Kembali',
                'text' => "Syarat mengaktifkan kembali pelanggan yang non-aktif.\n• Wajib melunasi tunggakan bulan sebelumnya terlebih dahulu.\n• Tagihan bulan berjalan dihitung prorata (prorate) sesuai sisa hari pemakaian.\n• Layanan aktif kembali setelah pembayaran dikonfirmasi.\n• Jika saat diaktifkan kembali masih ada tagihan yang jatuh tempo, internet tetap terisolir sampai tunggakan dilunasi."],
            ['type' => 'text', 'title' => 'Penonaktifan Permanen (Off Permanen)',
                'text' => "Pelanggan berhenti berlangganan secara permanen.\n• Data pelanggan off permanen tidak dihapus dari sistem.\n• Penghapusan data hanya atas permintaan pelanggan langsung.\n• Wajib melalui verifikasi data yang valid sebelum data dihapus."],
            ['type' => 'text', 'title' => 'Pencairan Dana Reseller',
                'text' => "Ketentuan penarikan saldo komisi mitra/reseller.\n• Pengajuan pencairan hanya 1 permintaan dalam satu waktu.\n• Pengajuan baru menunggu proses pencairan sebelumnya selesai dulu.\n• Proses pencairan dilakukan maksimal 1×24 jam kerja."],
            ['type' => 'text', 'title' => 'Catatan Penting', 'tone' => 'warning',
                'text' => 'Prorata hanya berlaku untuk tagihan bulan berjalan saat pengaktifan kembali. Tunggakan bulan-bulan sebelumnya tetap ditagih penuh dan wajib dilunasi sebelum layanan diaktifkan.'],
            ['type' => 'text', 'tone' => 'neutral', 'text' => 'Ketentuan dapat berubah sewaktu-waktu mengikuti kebijakan sistem & pengaturan jadwal billing.'],
        ];
    }

    /** Ubah masa tenggang hanya untuk user yang boleh menyimpan Pengaturan Umum (settings.update). */
    private function canEditSettings(User $u): bool
    {
        return StaffApiController::canEdit($u, 'settings.index');
    }

    public function actions(): array
    {
        $grace = $this->values()['graceDays'];
        return [
            Action::make('grace', 'Ubah Masa Tenggang')->route('settings.update')->icon('fa-clock')->global()->params(fn () => [])
                ->visible(fn ($m, User $u) => $this->canEditSettings($u))
                ->fields([Field::make('auto_suspend_days', 'Masa Tenggang / Toleransi Suspend (hari)')->type('number')->required()->min(0)->max(60)->default($grace)
                    ->help('Tanggal isolir = jatuh tempo (5) + masa tenggang. Tanggal invoice dibuat diatur di Pengaturan Jadwal.')]),
        ];
    }
}
