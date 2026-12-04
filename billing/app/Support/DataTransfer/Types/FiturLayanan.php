<?php

namespace App\Support\DataTransfer\Types;

use App\Exports\Generic\RowsExport;
use App\Exports\Generic\TemplateExport;
use App\Imports\FupRuleImport;
use App\Imports\FupTopupImport;
use App\Imports\LoyaltyAdjustmentImport;
use App\Imports\LoyaltyRewardImport;
use App\Imports\SpeedBoostProductImport;
use App\Models\Package;
use App\Models\SpeedBoost;
use App\Support\Features\Boost;
use App\Support\Features\Fup\Fup;
use App\Support\Features\Fup\Models\FupRule;
use App\Support\Features\Fup\Models\FupTopup;
use App\Support\Features\Loyalty\Loyalty;
use App\Support\Features\Loyalty\LoyaltyReward;
use Illuminate\Support\Facades\DB;

/**
 * Layanan Pelanggan (fitur 1.0.48+) — data setup yang bisa diimport/diexport massal lewat Pengaturan → Import Data:
 *   fup-aturan      : aturan FUP per paket (kunci: nama paket)
 *   fup-produk      : produk tambahan kuota FUP (kunci: nama + paket)
 *   loyalty-hadiah  : katalog hadiah Poin Loyalitas (kunci: nama)
 *   loyalty-koreksi : penyesuaian poin massal lewat layanan Loyalty (idempoten per kode_ref)
 *   boost-produk    : produk Speed Boost (kunci: nama)
 * Data perusahaan aktif (koneksi default). Ekspor laporan/riwayat ada di halaman modulnya (LayananExportController).
 */
class FiturLayanan
{
    public const FUP_RULE_HEADINGS = [
        'paket', 'aktif', 'kuota_gb', 'throttle_upload', 'throttle_download', 'malam_aktif', 'malam_mulai',
        'malam_selesai', 'malam_upload', 'malam_download', 'malam_tidak_dihitung', 'malam_saat_throttle',
    ];

    public const FUP_TOPUP_HEADINGS = ['nama', 'deskripsi', 'paket', 'kuota_gb', 'harga', 'berlaku_hari', 'urutan', 'aktif'];

    public const REWARD_HEADINGS = ['nama', 'deskripsi', 'tipe', 'poin', 'nilai', 'speed_boost', 'urutan', 'aktif'];

    public const ADJUST_HEADINGS = ['id_pelanggan', 'nama_pelanggan', 'poin', 'catatan', 'kode_ref'];

    public const BOOST_HEADINGS = ['nama', 'deskripsi', 'upload', 'download', 'profil_mikrotik', 'durasi_jam', 'harga', 'urutan', 'aktif'];

    private const EXPORT_LIMIT = 50000;

    public static function types(): array
    {
        return [
            'fup-aturan' => [
                'permission' => 'fup.index',
                'group' => 'billing', 'label' => 'Aturan FUP per Paket', 'title' => 'Import Aturan FUP per Paket',
                'desc'  => 'Kuota bulanan, kecepatan throttle & jendela malam per paket (FUP & Night Boost). Berlaku pada putaran fup:run berikutnya.',
                'icon'  => 'fa-gauge-simple', 'color' => 'blue',
                'cols'  => 'paket*, aktif, kuota_gb, throttle_upload, throttle_download, malam_aktif, malam_mulai, malam_selesai, …',
                'import'   => FupRuleImport::class,
                'template' => fn () => self::fupRuleTemplate(),
                'export'   => fn () => new RowsExport('Aturan FUP', self::FUP_RULE_HEADINGS, self::fupRuleRows()),
                'count'    => fn () => Fup::ready() ? FupRule::query()->count() : 0,
            ],
            'fup-produk' => [
                'permission' => 'fup.index',
                'group' => 'billing', 'label' => 'Produk Tambahan Kuota FUP', 'title' => 'Import Produk Tambahan Kuota FUP',
                'desc'  => 'Paket tambahan kuota (GB) yang bisa dibeli pelanggan dari saldo saat kuota FUP habis.',
                'icon'  => 'fa-plus-circle', 'color' => 'cyan',
                'cols'  => 'nama*, deskripsi, paket, kuota_gb*, harga*, berlaku_hari, urutan, aktif',
                'import'   => FupTopupImport::class,
                'template' => fn () => self::fupTopupTemplate(),
                'export'   => fn () => new RowsExport('Produk Kuota FUP', self::FUP_TOPUP_HEADINGS, self::fupTopupRows()),
                'count'    => fn () => Fup::ready() ? FupTopup::query()->count() : 0,
            ],
            'loyalty-hadiah' => [
                'permission' => 'loyalty.index',
                'group' => 'billing', 'label' => 'Katalog Hadiah Poin', 'title' => 'Import Katalog Hadiah Poin Loyalitas',
                'desc'  => 'Hadiah penukaran poin: saldo, voucher Speed Boost, atau potongan tagihan.',
                'icon'  => 'fa-gift', 'color' => 'amber',
                'cols'  => 'nama*, deskripsi, tipe*, poin*, nilai, speed_boost, urutan, aktif',
                'import'   => LoyaltyRewardImport::class,
                'template' => fn () => self::rewardTemplate(),
                'export'   => fn () => new RowsExport('Hadiah Poin', self::REWARD_HEADINGS, self::rewardRows()),
                'count'    => fn () => Loyalty::ready() ? LoyaltyReward::query()->count() : 0,
            ],
            'loyalty-koreksi' => [
                'permission' => 'loyalty.index',
                'group' => 'billing', 'label' => 'Penyesuaian Poin Massal', 'title' => 'Import Penyesuaian Poin Loyalitas',
                'desc'  => 'Tambah / kurangi poin banyak pelanggan sekaligus (sama dengan Koreksi Poin Manual, tercatat di ledger). Aman diimport ulang.',
                'icon'  => 'fa-star', 'color' => 'purple',
                'cols'  => 'id_pelanggan*, poin* (+/-), catatan*, kode_ref',
                'import'   => LoyaltyAdjustmentImport::class,
                'template' => fn () => self::adjustTemplate(),
                'export'   => fn () => new RowsExport('Penyesuaian Poin', self::ADJUST_HEADINGS, self::adjustRows()),
                'count'    => fn () => Loyalty::ready() ? DB::table('customer_points')->where('source', 'adjustment')->count() : 0,
            ],
            'boost-produk' => [
                'permission' => 'boosts.index',
                'group' => 'billing', 'label' => 'Produk Speed Boost', 'title' => 'Import Produk Speed Boost',
                'desc'  => 'Pilihan tambahan kecepatan sementara (kecepatan, durasi, harga) yang dibeli pelanggan dari saldo.',
                'icon'  => 'fa-bolt', 'color' => 'orange',
                'cols'  => 'nama*, deskripsi, upload, download, profil_mikrotik, durasi_jam*, harga*, urutan, aktif',
                'import'   => SpeedBoostProductImport::class,
                'template' => fn () => self::boostTemplate(),
                'export'   => fn () => new RowsExport('Produk Speed Boost', self::BOOST_HEADINGS, self::boostRows()),
                'count'    => fn () => Boost::ready() ? SpeedBoost::query()->count() : 0,
            ],
        ];
    }

    // ── Referensi ───────────────────────────────────────────────────────────

    private static function packageSheet(): array
    {
        $rows = [['nama', 'harga', 'kecepatan_download', 'milik']];
        try {
            foreach (Package::query()->orderByRaw('reseller_id IS NULL DESC')->orderBy('name')->get(['name', 'price', 'speed_download', 'reseller_id']) as $p) {
                $rows[] = [$p->name, (float) $p->price, Fup::kbpsLabel((int) $p->speed_download), $p->reseller_id ? 'mitra' : 'ISP'];
            }
        } catch (\Throwable) {
        }
        return $rows;
    }

    private static function packageNames(): array
    {
        try {
            return Package::query()->pluck('name', 'id')->all();
        } catch (\Throwable) {
            return [];
        }
    }

    // ── FUP: aturan per paket ───────────────────────────────────────────────

    private static function fupRuleRows(): array
    {
        if (!Fup::ready()) return [];
        $names = self::packageNames();
        return FupRule::query()->orderBy('package_id')->get()
            ->map(fn (FupRule $r) => [
                $names[$r->package_id] ?? ('#' . $r->package_id), (bool) $r->is_active,
                $r->quota_gb !== null ? (float) $r->quota_gb : null, $r->throttle_rate_up, $r->throttle_rate_down,
                (bool) $r->night_enabled, $r->night_start, $r->night_end, $r->night_rate_up, $r->night_rate_down,
                (bool) $r->night_uncounted, (bool) $r->night_for_throttled,
            ])->all();
    }

    private static function fupRuleTemplate(): TemplateExport
    {
        return new TemplateExport('Aturan FUP per Paket', self::FUP_RULE_HEADINGS, [
            ['Paket 20 Mbps', 'ya', 300, '2M', '5M', 'tidak', '', '', '', '', 'tidak', 'ya'],
            ['Paket 50 Mbps', 'ya', 500, '5M', '10M', 'ya', '23:00', '06:00', '50M', '50M', 'ya', 'ya'],
        ], [
            'Kolom wajib: paket. Satu aturan per paket: paket sudah punya aturan → DIPERBARUI; belum → dibuat. Tidak ada data yang dihapus.',
            'paket: nama paket persis seperti di sheet Paket (tidak membedakan huruf besar/kecil; paket ISP diutamakan bila nama kembar).',
            'kuota_gb: kuota bulanan per periode tagihan dalam GB; kosong/0 = tanpa kuota. Bila diisi, throttle_upload & throttle_download wajib.',
            'Kecepatan format MikroTik: angka + satuan k/M/G, contoh 512k, 2M, 1G.',
            'malam_aktif: ya/tidak (bawaan tidak). Bila ya, malam_mulai & malam_selesai wajib (HH:MM, boleh melewati tengah malam) dan berbeda.',
            'malam_upload & malam_download: isi keduanya atau kosongkan keduanya. Kosong → wajib malam_tidak_dihitung = ya.',
            'malam_tidak_dihitung: pemakaian di jendela malam tidak dihitung kuota (bawaan tidak). malam_saat_throttle: kecepatan malam juga berlaku saat throttle (bawaan ya).',
            'aktif: ya/tidak (bawaan ya). Perubahan diterapkan ke jaringan pada putaran fup:run berikutnya (≤ 5 menit).',
            'Hapus baris contoh sebelum import. File hasil Export memakai kolom yang sama, bisa diedit lalu diimport ulang.',
        ], ['Paket' => self::packageSheet()]);
    }

    // ── FUP: produk tambahan kuota ──────────────────────────────────────────

    private static function fupTopupRows(): array
    {
        if (!Fup::ready()) return [];
        $names = self::packageNames();
        return FupTopup::query()->orderBy('sort')->orderBy('gb')->orderBy('id')->get()
            ->map(fn (FupTopup $t) => [
                $t->name, $t->description, $t->package_id ? ($names[$t->package_id] ?? ('#' . $t->package_id)) : '',
                (float) $t->gb, (float) $t->price, (int) $t->days, (int) $t->sort, (bool) $t->is_active,
            ])->all();
    }

    private static function fupTopupTemplate(): TemplateExport
    {
        return new TemplateExport('Produk Tambahan Kuota FUP', self::FUP_TOPUP_HEADINGS, [
            ['Tambahan 10 GB', 'Berlaku sampai akhir periode tagihan', '', 10, 15000, 0, 0, 'ya'],
            ['Tambahan 50 GB 7 Hari', '', 'Paket 20 Mbps', 50, 50000, 7, 1, 'ya'],
        ], [
            'Kolom wajib: nama, kuota_gb, harga.',
            'Dicocokkan dengan NAMA + PAKET (nama tidak membedakan huruf besar/kecil): sudah ada → DIPERBARUI; belum → dibuat. Tidak ada data yang dihapus.',
            'paket: nama paket (lihat sheet Paket); kosong = berlaku untuk semua paket ber-FUP.',
            'kuota_gb: 0,1–100.000. harga: rupiah (boleh 15.000 / 15000), dipotong dari saldo pelanggan.',
            'berlaku_hari: 0 = sampai akhir periode tagihan (bawaan), 1–366 = sejumlah hari sejak dibeli. urutan: -1000–1000 (bawaan 0). aktif: ya/tidak (bawaan ya).',
            'Hapus baris contoh sebelum import. File hasil Export memakai kolom yang sama, bisa diedit lalu diimport ulang.',
        ], ['Paket' => self::packageSheet()]);
    }

    // ── Poin Loyalitas: katalog hadiah ──────────────────────────────────────

    private static function boostSheet(): array
    {
        $rows = [['nama', 'durasi_jam', 'harga', 'aktif']];
        try {
            if (Boost::ready()) {
                foreach (SpeedBoost::query()->orderBy('sort_order')->orderBy('price')->get(['name', 'duration_hours', 'price', 'is_active']) as $b) {
                    $rows[] = [$b->name, (int) $b->duration_hours, (float) $b->price, (bool) $b->is_active];
                }
            }
        } catch (\Throwable) {
        }
        return $rows;
    }

    private static function rewardRows(): array
    {
        if (!Loyalty::ready()) return [];
        return LoyaltyReward::with('speedBoost:id,name')->orderBy('sort')->orderBy('points')->orderBy('id')->get()
            ->map(fn (LoyaltyReward $r) => [
                $r->name, $r->description, LoyaltyRewardImport::typeLabel((string) $r->type), (int) $r->points,
                (int) $r->value, $r->type === 'boost' ? $r->speedBoost?->name : '', (int) $r->sort, (bool) $r->is_active,
            ])->all();
    }

    private static function rewardTemplate(): TemplateExport
    {
        return new TemplateExport('Katalog Hadiah Poin', self::REWARD_HEADINGS, [
            ['Saldo Rp 10.000', '', 'saldo', 100, 10000, '', 0, 'ya'],
            ['Potongan Tagihan Rp 25.000', 'Dipotong dari tagihan berikutnya', 'potongan_tagihan', 250, 25000, '', 1, 'ya'],
            ['Boost 1 Hari', '', 'boost', 150, '', 'Boost 50M 24 Jam', 2, 'ya'],
        ], [
            'Kolom wajib: nama, tipe, poin.',
            'Dicocokkan dengan NAMA hadiah (tidak membedakan huruf besar/kecil): sudah ada → DIPERBARUI; belum → dibuat. Tidak ada data yang dihapus.',
            'tipe: saldo, potongan_tagihan, atau boost. poin: biaya penukaran, 1–10.000.000.',
            'nilai: rupiah untuk saldo / potongan_tagihan (wajib > 0). Untuk tipe boost nilai diabaikan.',
            'speed_boost: nama produk Speed Boost (lihat sheet Speed Boost), wajib untuk tipe boost.',
            'urutan: 0–9999 (bawaan 0). aktif: ya/tidak (bawaan ya). deskripsi kosong = dibuat otomatis di portal.',
            'Hapus baris contoh sebelum import. File hasil Export memakai kolom yang sama, bisa diedit lalu diimport ulang.',
        ], ['Speed Boost' => self::boostSheet()]);
    }

    // ── Poin Loyalitas: penyesuaian massal ──────────────────────────────────

    private static function adjustRows(): array
    {
        if (!Loyalty::ready()) return [];
        $prefix = LoyaltyAdjustmentImport::NOTE_PREFIX;
        return DB::table('customer_points as p')
            ->leftJoin('customers as c', 'c.id', '=', 'p.customer_id')
            ->where('p.source', 'adjustment')
            ->orderByDesc('p.id')->limit(self::EXPORT_LIMIT)
            ->get(['p.points', 'p.notes', 'p.ref', 'p.customer_id', 'c.customer_id as code', 'c.name'])
            ->map(function ($p) use ($prefix) {
                $note = (string) $p->notes;
                if (str_starts_with($note, $prefix)) $note = substr($note, strlen($prefix));
                $ref = (string) $p->ref;
                if (str_starts_with($ref, 'import:')) $ref = substr($ref, 7);
                return [$p->code ?? ('#' . $p->customer_id), $p->name, (int) $p->points, $note, $ref];
            })->all();
    }

    private static function adjustTemplate(): TemplateExport
    {
        return new TemplateExport('Penyesuaian Poin Loyalitas', self::ADJUST_HEADINGS, [
            ['PLG0001', 'Budi Santoso', 50, 'Kompensasi gangguan November', 'KOMP-2611-PLG0001'],
            ['PLG0002', 'Siti Aminah', -20, 'Koreksi poin dobel', ''],
        ], [
            'Kolom wajib: id_pelanggan, poin, catatan. nama_pelanggan hanya informasi (tidak dibaca).',
            'id_pelanggan: ID pelanggan (kolom ID di halaman Pelanggan), bukan nomor urut database.',
            'poin: bilangan bulat positif (tambah) atau negatif (kurangi), bukan 0. Pengurangan ditolak bila saldo poin pelanggan kurang.',
            'Poin tambahan mengikuti masa berlaku poin yang diatur di halaman Poin Loyalitas; tercatat di ledger sebagai "Koreksi admin" atas nama Anda.',
            'catatan: alasan penyesuaian (maks 200 karakter).',
            'kode_ref: kode unik per baris (opsional, maks 90 karakter) untuk mencegah dobel. Baris yang kode_ref-nya sudah pernah diimport dilewati.',
            'Bila kode_ref kosong, baris dengan pelanggan + poin + catatan yang sama persis dianggap sudah diimport dan dilewati — beri catatan/kode_ref berbeda bila memang ingin mengulang.',
            'Hapus baris contoh sebelum import. Export = riwayat koreksi admin (kolom sama); mengimport ulang file Export tidak menggandakan poin.',
        ]);
    }

    // ── Speed Boost: produk ─────────────────────────────────────────────────

    private static function boostRows(): array
    {
        if (!Boost::ready()) return [];
        return SpeedBoost::query()->orderBy('sort_order')->orderBy('price')->orderBy('id')->get()
            ->map(fn (SpeedBoost $b) => [
                $b->name, $b->description, $b->rate_limit_up, $b->rate_limit_down, $b->mikrotik_profile,
                (int) $b->duration_hours, (float) $b->price, (int) $b->sort_order, (bool) $b->is_active,
            ])->all();
    }

    private static function boostTemplate(): TemplateExport
    {
        return new TemplateExport('Produk Speed Boost', self::BOOST_HEADINGS, [
            ['Boost 50M 24 Jam', 'Kecepatan 50 Mbps selama 1 hari', '50M', '50M', '', 24, 10000, 0, 'ya'],
            ['Boost 100M 3 Jam', '', '', '100M', '', 3, 5000, 1, 'ya'],
        ], [
            'Kolom wajib: nama, durasi_jam, harga, serta kecepatan (upload/download) atau profil_mikrotik.',
            'Dicocokkan dengan NAMA produk (tidak membedakan huruf besar/kecil): sudah ada → DIPERBARUI; belum → dibuat. Tidak ada data yang dihapus.',
            'upload / download: format MikroTik, contoh 512k, 50M, 1G. Isi salah satu → yang lain disamakan (boost simetris). Wajib untuk RADIUS & IP statis.',
            'profil_mikrotik: nama profil PPPoE boost di MikroTik (non-RADIUS), kosong = dibuat otomatis.',
            'durasi_jam: 1–8760. harga: rupiah (boleh 10.000 / 10000), dipotong dari saldo pelanggan. urutan: 0–9999 (bawaan 0). aktif: ya/tidak (bawaan ya).',
            'Import hanya menyimpan katalog produk — tidak mengubah boost yang sedang berjalan.',
            'Hapus baris contoh sebelum import. File hasil Export memakai kolom yang sama, bisa diedit lalu diimport ulang.',
        ]);
    }
}
