<?php

namespace App\Support\DataTransfer\Types;

use App\Exports\Generic\RowsExport;
use App\Exports\Generic\TemplateExport;
use App\Imports\HotspotVoucherProfileImport;
use App\Imports\PromoCouponImport;
use App\Models\HotspotVoucherProfile;
use App\Models\InventoryItem;
use App\Models\IpPool;
use App\Models\MikrotikDevice;
use App\Models\Package;
use App\Models\PppoeProfile;
use App\Models\PromoCoupon;
use App\Support\Features\Promo;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * Voucher & Promo — profil voucher hotspot + kode promo (import/template/export),
 * ditambah kartu tautan ("link-*") ke import yang sudah ada di halaman lain
 * (paket, IP pool, PPPoE profile, barang inventaris). Kartu tautan hanya muncul bila route-nya ada.
 */
class Lainnya
{
    private const VOUCHER_HEADINGS = [
        'nama', 'router', 'hotspot_profile', 'hotspot_server', 'durasi', 'masa_berlaku_jam', 'kuota_mb',
        'harga', 'harga_mitra', 'panjang_kode', 'format_kode', 'prefix', 'mode_user', 'login_url',
        'warna', 'jual_mitra', 'aktif', 'catatan',
    ];

    private const PROMO_HEADINGS = [
        'kode', 'nama', 'deskripsi', 'tipe', 'nilai', 'maks_potongan', 'berlaku_dari', 'berlaku_sampai',
        'kuota_total', 'kuota_per_pelanggan', 'paket', 'khusus_pelanggan_baru', 'jumlah_bulan', 'aktif',
    ];

    public static function types(): array
    {
        return [
            'voucher-profil' => [
                'group' => 'lainnya', 'label' => 'Profil Voucher Hotspot', 'title' => 'Import Profil Voucher Hotspot',
                'desc'  => 'Paket voucher hotspot (durasi, kuota, harga). Hanya disimpan ke database — sinkron ke MikroTik dari halaman Voucher.',
                'icon'  => 'fa-ticket', 'color' => 'teal',
                'cols'  => 'nama*, router, hotspot_profile, durasi, masa_berlaku_jam, kuota_mb, harga, harga_mitra, format_kode, aktif, …',
                'import'   => HotspotVoucherProfileImport::class,
                'template' => fn () => self::voucherTemplate(),
                'export'   => fn () => new RowsExport('Profil Voucher', self::VOUCHER_HEADINGS, self::voucherRows()),
                'count'    => fn () => self::voucherReady() ? HotspotVoucherProfile::query()->count() : 0,
            ],
            'kupon-promo' => [
                'group' => 'lainnya', 'label' => 'Kode Promo', 'title' => 'Import Kode Promo',
                'desc'  => 'Kupon/kode promo diskon tagihan (persen atau nominal).',
                'icon'  => 'fa-tags', 'color' => 'pink',
                'cols'  => 'kode*, nama*, tipe, nilai*, maks_potongan, berlaku_dari, berlaku_sampai, kuota_total, paket, aktif, …',
                'import'   => PromoCouponImport::class,
                'template' => fn () => self::promoTemplate(),
                'export'   => fn () => new RowsExport('Kode Promo', self::PROMO_HEADINGS, self::promoRows()),
                'count'    => fn () => Promo::ready() ? PromoCoupon::query()->count() : 0,
            ],
        ] + self::linkTypes();
    }

    // ── Kartu tautan ke import di halaman lain ──────────────────────────────

    private static function linkTypes(): array
    {
        $links = [
            'link-paket' => [
                'group' => 'jaringan', 'label' => 'Paket Internet', 'title' => 'Import Paket Internet',
                'desc'  => 'Import/export paket dilakukan di halaman Paket Internet.',
                'icon'  => 'fa-box', 'color' => 'indigo',
                'cols'  => 'lihat template di halaman Paket',
                'link' => 'packages.template', 'link_import' => 'packages.index', 'link_export' => 'packages.export',
                'count' => fn () => Package::query()->whereNull('reseller_id')->count(),
            ],
            'link-ip-pool' => [
                'group' => 'jaringan', 'label' => 'IP Pool', 'title' => 'Import IP Pool',
                'desc'  => 'Import IP Pool dilakukan di halaman IP Pool (sinkron ke router dari halaman tsb).',
                'icon'  => 'fa-network-wired', 'color' => 'cyan',
                'cols'  => 'lihat template di halaman IP Pool',
                'link' => 'ip-pools.template', 'link_import' => 'ip-pools.index',
                'count' => fn () => IpPool::query()->whereNull('reseller_id')->count(),
            ],
            'link-pppoe-profile' => [
                'group' => 'jaringan', 'label' => 'PPPoE Profile', 'title' => 'Import PPPoE Profile',
                'desc'  => 'Import PPPoE Profile dilakukan di halaman PPPoE Profile (sinkron ke router dari halaman tsb).',
                'icon'  => 'fa-layer-group', 'color' => 'orange',
                'cols'  => 'lihat template di halaman PPPoE Profile',
                'link' => 'pppoe-profiles.template', 'link_import' => 'pppoe-profiles.index',
                'count' => fn () => PppoeProfile::query()->whereNull('reseller_id')->count(),
            ],
            'link-barang-inventaris' => [
                'group' => 'lainnya', 'label' => 'Barang Inventaris', 'title' => 'Import Barang Inventaris',
                'desc'  => 'Import/export barang gudang dilakukan di Portal Gudang (perlu akses portal gudang).',
                'icon'  => 'fa-boxes-stacked', 'color' => 'amber',
                'cols'  => 'lihat template di Portal Gudang › Barang',
                'link' => 'gudang.items.template', 'link_import' => 'gudang.items', 'link_export' => 'gudang.items.export',
                'count' => fn () => InventoryItem::query()->whereNull('reseller_id')->count(),
            ],
        ];

        return array_filter($links, function (array $t) {
            try {
                return Route::has($t['link']) && Route::has($t['link_import']);
            } catch (\Throwable) {
                return false;
            }
        });
    }

    // ── Profil voucher hotspot ──────────────────────────────────────────────

    private static function voucherReady(): bool
    {
        try {
            return Schema::hasTable('hotspot_voucher_profiles');
        } catch (\Throwable) {
            return false;
        }
    }

    private static function voucherRows(): array
    {
        if (!self::voucherReady()) return [];
        return HotspotVoucherProfile::with('device:id,name')->orderBy('name')->get()
            ->map(fn (HotspotVoucherProfile $p) => [
                $p->name, $p->device?->name, $p->hotspot_profile, $p->hotspot_server, $p->limit_uptime,
                $p->validity_hours, $p->quota_mb, (float) $p->price, (float) $p->mitra_price, (int) $p->code_length,
                $p->code_format, $p->prefix, $p->user_mode, $p->login_url, $p->color,
                (bool) $p->mitra_enabled, (bool) $p->is_active, $p->notes,
            ])->all();
    }

    private static function voucherTemplate(): TemplateExport
    {
        $routers = [['nama', 'host']];
        try {
            foreach (MikrotikDevice::whereNull('reseller_id')->orderBy('name')->get(['name', 'host']) as $d) {
                $routers[] = [$d->name, $d->host];
            }
        } catch (\Throwable) {
        }

        $formats = [['format_kode', 'keterangan']];
        foreach (HotspotVoucherProfile::CODE_FORMATS as $k => $v) $formats[] = [$k, $v];
        $modes = [['mode_user', 'keterangan']];
        foreach (HotspotVoucherProfile::USER_MODES as $k => $v) $modes[] = [$k, $v];

        return new TemplateExport('Profil Voucher', self::VOUCHER_HEADINGS, [
            ['Voucher 1 Hari', '', 'default', '', '1d', '', '', 5000, 4000, 6, 'num', 'HR', 'voucher', '', '#2563eb', 'ya', 'ya', ''],
            ['Voucher 1 Minggu 10GB', '', 'default', '', '1w', 168, 10240, 25000, 22000, 8, 'alnum_upper', '', 'userpass', '', '', 'ya', 'ya', 'Contoh dengan kuota'],
        ], [
            'Kolom wajib: nama. Kolom lain boleh dikosongkan (memakai nilai bawaan).',
            'Profil dicocokkan dengan NAMA (tidak membedakan huruf besar/kecil): nama sudah ada → data DIPERBARUI; belum ada → dibuat baru. Tidak ada data yang dihapus.',
            'router: nama router MikroTik ISP (lihat sheet Router). Kosong = tanpa router.',
            'hotspot_profile: nama user-profile hotspot di router (/ip hotspot user profile), bawaan "default". hotspot_server kosong = semua server.',
            'durasi: limit-uptime format RouterOS, contoh 30m, 3h, 1d, 1w2d (kosong = tanpa batas). masa_berlaku_jam: masa aktif sejak login pertama (1–87600).',
            'kuota_mb: batas kuota total dalam MB (1 GB = 1024 MB), kosong = tanpa batas.',
            'harga & harga_mitra: angka rupiah (boleh 5.000 / 5000). harga_mitra kosong = sama dengan harga.',
            'panjang_kode: 4–16 (bawaan 6). format_kode & mode_user: lihat sheet Format Kode & Mode User. prefix: maks 10 karakter huruf/angka/_/-.',
            'warna: kode hex kartu voucher, contoh #2563eb. jual_mitra & aktif: ya/tidak (bawaan ya).',
            'Import HANYA menyimpan ke database, tidak mengubah router. Generate & kirim voucher / sinkron ke MikroTik dilakukan dari halaman Voucher Hotspot.',
            'Hapus baris contoh sebelum import. File hasil Export memakai kolom yang sama, bisa diedit lalu diimport ulang.',
        ], [
            'Router'      => $routers,
            'Format Kode' => $formats,
            'Mode User'   => $modes,
        ]);
    }

    // ── Kode promo ──────────────────────────────────────────────────────────

    private static function packageNames(): array
    {
        try {
            return Package::query()->pluck('name', 'id')->all();
        } catch (\Throwable) {
            return [];
        }
    }

    private static function promoRows(): array
    {
        if (!Promo::ready()) return [];
        $pkgNames = self::packageNames();
        return PromoCoupon::query()->orderBy('code')->get()
            ->map(fn (PromoCoupon $c) => [
                $c->code, $c->name, $c->description, $c->type === 'nominal' ? 'nominal' : 'persen',
                (float) $c->value, $c->max_discount !== null ? (float) $c->max_discount : null,
                $c->valid_from?->format('Y-m-d'), $c->valid_until?->format('Y-m-d'),
                $c->quota_total, (int) $c->quota_per_customer,
                implode(', ', array_values(array_filter(array_map(fn ($id) => $pkgNames[(int) $id] ?? null, (array) $c->package_ids)))),
                (bool) $c->new_customer_only, (int) $c->months, (bool) $c->is_active,
            ])->all();
    }

    private static function promoTemplate(): TemplateExport
    {
        $packages = [['nama', 'harga']];
        try {
            foreach (Package::query()->orderByRaw('reseller_id IS NULL DESC')->orderBy('name')->get(['name', 'price']) as $p) {
                $packages[] = [$p->name, (float) $p->price];
            }
        } catch (\Throwable) {
        }

        return new TemplateExport('Kode Promo', self::PROMO_HEADINGS, [
            ['HEMAT10', 'Diskon 10% Pelanggan Baru', 'Promo pemasangan baru', 'persen', 10, 50000, '2026-12-01', '2026-12-31', 100, 1, '', 'ya', 1, 'ya'],
            ['POTONG25K', 'Potongan Rp25.000', '', 'nominal', 25000, '', '', '', '', 1, '', 'tidak', 3, 'ya'],
        ], [
            'Kolom wajib: kode, nama, nilai.',
            'kode: 3–40 karakter huruf/angka/_/- (otomatis huruf besar). Kode sudah ada → data DIPERBARUI (jumlah pemakaian tidak berubah); belum ada → dibuat baru. Tidak ada data yang dihapus.',
            'Kode yang sama dengan kode referal pelanggan akan dilewati.',
            'tipe: persen atau nominal (bawaan persen). nilai: persen 0,01–100, atau nominal rupiah. maks_potongan: batas potongan rupiah, hanya untuk tipe persen.',
            'berlaku_dari / berlaku_sampai: tanggal YYYY-MM-DD atau DD/MM/YYYY, kosong = tanpa batas.',
            'kuota_total: jumlah maksimal pemakaian (kosong = tak terbatas). kuota_per_pelanggan: 1–100 (bawaan 1).',
            'paket: nama paket dipisah koma (lihat sheet Paket), kosong = berlaku untuk semua paket.',
            'khusus_pelanggan_baru: ya/tidak (bawaan tidak). jumlah_bulan: berlaku untuk N bulan tagihan, 1–36 (bawaan 1). aktif: ya/tidak (bawaan ya).',
            'Hapus baris contoh sebelum import. File hasil Export memakai kolom yang sama, bisa diedit lalu diimport ulang.',
        ], [
            'Paket' => $packages,
        ]);
    }
}
