<?php

namespace App\Support\DataTransfer\Types;

use App\Exports\Generic\RowsExport;
use App\Exports\Generic\TemplateExport;
use App\Imports\CustomerGroupMemberImport;
use App\Models\CustomerGroup;
use App\Support\Features\CustomerGroups;
use Illuminate\Support\Facades\DB;

/**
 * Pelanggan & Penjualan (fitur 1.0.48+): keanggotaan Akun Induk (import/template/export).
 * Data per perusahaan aktif (koneksi default), sama seperti halaman Akun Induk.
 *
 * Sengaja TANPA import: respon survei CSAT/NPS, request pemasangan, kredit berhenti langganan
 * (data transaksional yang dibuat sistem) — ketiganya punya tombol "Ekspor Excel" di halaman modulnya.
 */
class FiturPelanggan
{
    public const MEMBER_HEADINGS = [
        'akun_induk', 'customer_id', 'nama_pelanggan', 'mode_tagihan', 'kirim_wa_anggota',
        'nama_pic', 'telepon_pic', 'email_pic', 'npwp', 'alamat',
    ];

    /** Batas baris ekspor. */
    private const MAX_ROWS = 50000;

    public static function types(): array
    {
        return [
            'akun-induk-anggota' => [
                'permission' => 'customer-groups.index',
                'group' => 'billing', 'label' => 'Anggota Akun Induk', 'title' => 'Import Anggota Akun Induk',
                'desc'  => 'Keanggotaan akun induk (corporate / multi-lokasi) per ID Pelanggan. Akun induk yang belum ada dibuat otomatis.',
                'icon'  => 'fa-sitemap', 'color' => 'indigo',
                'cols'  => 'akun_induk*, customer_id, mode_tagihan, kirim_wa_anggota, nama_pic, telepon_pic, email_pic, npwp, alamat',
                'import'   => CustomerGroupMemberImport::class,
                'template' => fn () => self::memberTemplate(),
                'export'   => fn () => new RowsExport('Anggota Akun Induk', self::MEMBER_HEADINGS, self::memberRows()),
                'count'    => fn () => CustomerGroups::ready() ? DB::table('customer_group_members')->count() : 0,
            ],
        ];
    }

    /**
     * Baris ekspor keanggotaan (kolom = MEMBER_HEADINGS). Akun induk tanpa anggota tetap ditulis
     * (customer_id kosong) agar datanya ikut tercatat; import ulang baris seperti itu hanya memperbarui data akun induk.
     */
    public static function memberRows(): array
    {
        if (!CustomerGroups::ready()) return [];
        $out = [];
        CustomerGroup::query()->orderBy('name')->orderBy('id')
            ->with(['members' => fn ($q) => $q->select('customers.id', 'customers.customer_id', 'customers.name')->orderBy('customers.name')])
            ->chunk(200, function ($groups) use (&$out) {
                foreach ($groups as $g) {
                    $base = [
                        'mode' => $g->billing_mode === 'separate' ? 'terpisah' : 'gabungan',
                        'notify' => (bool) $g->notify_members,
                    ];
                    $members = $g->members->isEmpty() ? [null] : $g->members->all();
                    foreach ($members as $m) {
                        $out[] = [
                            $g->name, $m?->customer_id, $m?->name, $base['mode'], $base['notify'],
                            $g->pic_name, $g->pic_phone, $g->pic_email, $g->npwp, $g->address,
                        ];
                        if (count($out) >= self::MAX_ROWS) return false;
                    }
                }
            });
        return $out;
    }

    private static function memberTemplate(): TemplateExport
    {
        $groups = [['akun_induk', 'mode_tagihan', 'nama_pic', 'jumlah_anggota']];
        try {
            if (CustomerGroups::ready()) {
                foreach (CustomerGroup::query()->withCount('members')->orderBy('name')->limit(500)->get() as $g) {
                    $groups[] = [$g->name, $g->billing_mode === 'separate' ? 'terpisah' : 'gabungan', $g->pic_name, (int) $g->members_count];
                }
            }
        } catch (\Throwable) {
        }

        return new TemplateExport('Anggota Akun Induk', self::MEMBER_HEADINGS, [
            ['Kos Melati', 'C0001', 'Kamar 1 Kos Melati', 'gabungan', 'tidak', 'Bu Melati', '081234567890', '', '', 'Jl. Melati No. 5'],
            ['Kos Melati', 'C0002', 'Kamar 2 Kos Melati', '', '', '', '', '', '', ''],
            ['PT Contoh Korporat', 'C0105', 'Cabang Utara', 'terpisah', 'ya', 'Pak Budi', '081299990000', 'budi@contoh.co.id', '01.234.567.8-901.000', 'Jl. Industri 1'],
        ], [
            'Kolom wajib: akun_induk (nama akun induk). customer_id = ID Pelanggan yang dijadikan anggota (lihat menu Pelanggan); kosongkan untuk hanya membuat/memperbarui data akun induk. nama_pelanggan hanya keterangan, tidak diimport.',
            'Akun induk dicocokkan dengan NAMA (tanpa beda huruf besar/kecil): belum ada → dibuat baru (mode bawaan gabungan, WA anggota tetap dikirim); sudah ada → kolom akun induk yang DIISI memperbarui datanya.',
            'mode_tagihan: gabungan (satu tagihan gabungan ke PIC) atau terpisah. kirim_wa_anggota: ya/tidak — "tidak" + mode gabungan = WA invoice per layanan tidak dikirim ke anggota.',
            'Cukup isi data akun induk pada satu baris; baris lain dengan akun induk sama boleh hanya berisi akun_induk + customer_id.',
            'Satu pelanggan hanya boleh menjadi anggota SATU akun induk. Pelanggan yang sudah anggota akun induk lain ditolak (keluarkan dulu dari halaman Akun Induk); yang sudah anggota akun induk yang sama dilewati.',
            'Import tidak mengeluarkan anggota & tidak menghapus akun induk. Data mengikuti perusahaan yang sedang aktif.',
            'Hapus baris contoh sebelum import. File hasil Export memakai kolom yang sama, bisa diedit lalu diimport ulang.',
        ], [
            'Akun Induk' => $groups,
        ]);
    }
}
