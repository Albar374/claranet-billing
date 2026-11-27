<?php

namespace App\Support\Features\WaSafe;

use App\Models\Setting;
use App\Models\WhatsappGateway;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * MODE AMAN BROADCAST WA — pengaturan (grup setting `wa_safe`).
 * Satu tombol (enable) menyalakan semua aturan anti-blokir dengan nilai rekomendasi:
 * simpan kontak, jeda acak, teks acak, gate balasan per batch, kuota harian.
 * Hanya berlaku untuk broadcast MASSAL lewat gateway tidak resmi (Baileys lokal, pgtwa,
 * fonnte, wablas, ultramsg, custom). Gateway resmi (Qiscus / WhatsApp Business) & notifikasi
 * transaksional (OTP, invoice, pembayaran, tiket, dll.) tidak terpengaruh.
 */
final class WaSafe
{
    public const GROUP = 'wa_safe';

    public const DEFAULT_CTA = 'Balas *OK* jika pesan ini sudah diterima 🙏';

    /** Nilai rekomendasi (ditulis sekaligus oleh tombol "Aktifkan Mode Aman"). */
    public const DEFAULTS = [
        'wa_safe_delay_min'         => '20',
        'wa_safe_delay_max'         => '60',
        'wa_safe_batch_size'        => '10',
        'wa_safe_min_replies'       => '6',
        'wa_safe_reply_timeout_min' => '180',
        'wa_safe_daily_cap'         => '256',
        'wa_safe_reply_cta'         => self::DEFAULT_CTA,
        'wa_safe_save_contact'      => '1',
    ];

    public const LABELS = [
        'wa_safe_enabled'           => 'Mode Aman Broadcast WA',
        'wa_safe_delay_min'         => 'Jeda minimum antar pesan (detik)',
        'wa_safe_delay_max'         => 'Jeda maksimum antar pesan (detik)',
        'wa_safe_batch_size'        => 'Jumlah pesan per batch',
        'wa_safe_min_replies'       => 'Minimal balasan sebelum batch berikutnya',
        'wa_safe_reply_timeout_min' => 'Batas tunggu balasan (menit, 0 = tanpa batas)',
        'wa_safe_daily_cap'         => 'Maksimal pesan broadcast per hari',
        'wa_safe_reply_cta'         => 'Ajakan membalas (ditambahkan di akhir pesan)',
        'wa_safe_save_contact'      => 'Simpan nomor sebagai kontak',
    ];

    /** Provider resmi — tidak pernah lewat antrian Mode Aman. */
    public const OFFICIAL_PROVIDERS = ['qiscus', 'waba', 'meta', 'cloud', 'cloud_api', 'whatsapp_business', 'wa_business'];

    private static array $ready = [];

    public static function enabled(): bool
    {
        return (string) Setting::get('wa_safe_enabled', '0') === '1';
    }

    /** Konfigurasi efektif (angka sudah dibatasi ke rentang wajar). */
    public static function config(): array
    {
        $int = fn (string $k) => (int) Setting::get($k, self::DEFAULTS[$k]);
        $min = max(0, min(3600, $int('wa_safe_delay_min')));
        $max = max($min, min(3600, $int('wa_safe_delay_max')));
        $batch = max(1, min(500, $int('wa_safe_batch_size')));
        return [
            'enabled'           => self::enabled(),
            'delay_min'         => $min,
            'delay_max'         => $max,
            'batch_size'        => $batch,
            'min_replies'       => max(0, min($batch, $int('wa_safe_min_replies'))),
            'reply_timeout_min' => max(0, min(10080, $int('wa_safe_reply_timeout_min'))),
            'daily_cap'         => max(1, min(100000, $int('wa_safe_daily_cap'))),
            'reply_cta'         => (string) Setting::get('wa_safe_reply_cta', self::DEFAULT_CTA),
            'save_contact'      => (string) Setting::get('wa_safe_save_contact', '1') === '1',
        ];
    }

    /** Satu klik: aktifkan + tulis semua nilai rekomendasi. */
    public static function enable(): void
    {
        foreach (self::DEFAULTS as $k => $v) {
            Setting::set($k, $v, self::LABELS[$k] ?? $k, 'text', self::GROUP);
        }
        Setting::set('wa_safe_enabled', '1', self::LABELS['wa_safe_enabled'], 'boolean', self::GROUP);
    }

    public static function disable(): void
    {
        Setting::set('wa_safe_enabled', '0', self::LABELS['wa_safe_enabled'], 'boolean', self::GROUP);
    }

    /** Simpan form "Atur detail". */
    public static function saveDetail(array $data): void
    {
        foreach (array_keys(self::DEFAULTS) as $k) {
            if (!array_key_exists($k, $data)) continue;
            $v = $k === 'wa_safe_save_contact' ? ((string) $data[$k] === '1' ? '1' : '0') : trim((string) $data[$k]);
            Setting::set($k, $v, self::LABELS[$k] ?? $k, 'text', self::GROUP);
        }
    }

    public static function isOfficial(?WhatsappGateway $gw): bool
    {
        return $gw !== null && in_array(strtolower((string) $gw->provider), self::OFFICIAL_PROVIDERS, true);
    }

    /**
     * Apakah broadcast massal lewat $gw (null = gateway default) harus masuk antrian Mode Aman:
     * mode aktif + gateway ada + tidak resmi + tabel antrian sudah ada di koneksi aktif.
     */
    public static function appliesTo(?WhatsappGateway $gw = null, bool $resolveDefault = true): bool
    {
        if (!self::enabled()) return false;
        if (!$gw && $resolveDefault) $gw = WhatsappGateway::getDefault();
        if (!$gw || self::isOfficial($gw)) return false;
        return self::ready();
    }

    public static function ready(?string $conn = null): bool
    {
        $conn ??= DB::getDefaultConnection();
        if (array_key_exists($conn, self::$ready)) return self::$ready[$conn];
        try {
            $s = Schema::connection($conn);
            return self::$ready[$conn] = $s->hasTable('wa_broadcasts') && $s->hasTable('wa_broadcast_items');
        } catch (\Throwable) {
            return self::$ready[$conn] = false;
        }
    }

    public static function flushCache(): void
    {
        self::$ready = [];
    }
}
