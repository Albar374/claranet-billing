<?php

namespace App\Http\Controllers;

/**
 * Halaman publik "Aplikasi Pelanggan" (tanpa login): info aplikasi Android pelanggan,
 * tombol unduh APK (setting customer_app_apk_url = aplikasi baru, fallback app_apk_url = aplikasi lama;
 * sama dengan CustomerPortalApiController::appVersion)
 * dan tombol masuk portal pelanggan. Dipakai juga oleh landing page perusahaan
 * (mis. ClaraNet) lewat /aplikasi & /aplikasi/unduh.
 */
class CustomerAppController extends Controller
{
    /** URL absolut APK aplikasi pelanggan, atau null bila belum diatur. Aplikasi BARU diutamakan. */
    public static function apkUrl(): ?string
    {
        return self::newAppApkUrl() ?? self::absoluteApkUrl(setting('app_apk_url', ''));
    }

    /** APK aplikasi pelanggan baru (setting `customer_app_apk_url`, upload → apk/pelanggan.apk). */
    public static function newAppApkUrl(): ?string
    {
        return self::absoluteApkUrl(setting('customer_app_apk_url', ''));
    }

    /** Path storage (hasil upload di Pengaturan) / URL → URL absolut; kosong → null. */
    public static function absoluteApkUrl($value): ?string
    {
        $apk = trim((string) $value);
        if ($apk === '') {
            return null;
        }
        if (!preg_match('#^https?://#i', $apk)) {
            return url('storage/' . ltrim($apk, '/'));
        }
        return $apk;
    }

    /** Speed Boost hanya disebut bila fiturnya ada & aktif (fitur opsional). */
    public static function boostEnabled(): bool
    {
        try {
            return class_exists(\App\Support\Features\Boost::class)
                && \App\Support\Features\Boost::enabled();
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function show()
    {
        $apkUrl  = self::apkUrl();
        $isNew   = self::newAppApkUrl() !== null;
        $version = trim((string) setting($isNew ? 'customer_app_version' : 'app_latest_version', ''));
        $notes   = trim((string) setting($isNew ? 'customer_app_notes' : 'app_release_notes', ''));

        $features = [
            ['icon' => 'fa-file-invoice-dollar', 'title' => 'Cek & bayar tagihan', 'desc' => 'Lihat tagihan bulan ini, riwayat pembayaran, dan unduh invoice kapan saja.'],
            ['icon' => 'fa-qrcode',              'title' => 'Bayar pakai QRIS',     'desc' => 'Scan QRIS dari aplikasi e-wallet atau mobile banking — status lunas otomatis.'],
            ['icon' => 'fa-headset',             'title' => 'Lapor gangguan',       'desc' => 'Buat tiket gangguan dan pantau progres penanganan oleh teknisi.'],
            ['icon' => 'fa-wifi',                'title' => 'Atur WiFi & reboot modem', 'desc' => 'Ganti nama & password WiFi atau restart modem langsung dari HP.'],
        ];
        if (self::boostEnabled()) {
            $features[] = ['icon' => 'fa-bolt', 'title' => 'Speed Boost', 'desc' => 'Tambah kecepatan sementara saat butuh ekstra — bayar dari saldo, kembali normal otomatis.'];
        }

        return view('customer-app.show', compact('apkUrl', 'version', 'notes', 'features'));
    }

    /** Link unduh tetap (dipakai landing page): ke APK bila ada, bila tidak ke halaman info. */
    public function download()
    {
        $apkUrl = self::apkUrl();

        return $apkUrl
            ? redirect()->away($apkUrl)
            : redirect()->route('customer-app.download');
    }
}
