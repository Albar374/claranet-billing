<?php

namespace App\Support\DataTransfer\Types;

use App\Exports\Generic\RowsExport;
use App\Exports\Generic\TemplateExport;
use App\Imports\FixedAssetImport;
use App\Support\Features\FixedAsset\Asset;
use App\Support\Features\FixedAsset\FixedAsset;

/**
 * Aset Tetap & Penyusutan (1.0.64) — register aset tetap (Pengaturan → Import Data, grup Keuangan & Akuntansi).
 * Penyusutan / pelepasan TIDAK diimpor — dibukukan oleh sistem (assets:depreciate) / halaman aset.
 * Export = register saat ini dengan kolom sama dengan template (bisa diedit lalu diimport ulang).
 */
class FiturAsetTetap
{
    public const MAX_EXPORT = 50000;

    public static function types(): array
    {
        return [
            'aset-tetap' => [
                'permission' => FixedAsset::PERMISSION,
                'group' => 'keuangan', 'label' => 'Aset Tetap', 'title' => 'Import Aset Tetap',
                'desc'  => 'Register aset tetap (kategori, perolehan, residu, umur ekonomis, metode penyusutan, lokasi POP/area/kantor, nomor seri). Dicocokkan dengan kode aset; kolom kosong tidak menimpa.',
                'icon'  => 'fa-boxes-stacked', 'color' => 'indigo',
                'cols'  => 'kode, nama*, kategori*, tanggal_perolehan*, harga_perolehan*, nilai_residu, umur_bulan*, metode, jenis_lokasi, lokasi, keterangan_lokasi, nomor_seri, catatan',
                'import'   => FixedAssetImport::class,
                'template' => fn () => self::template(),
                'export'   => fn () => new RowsExport('Aset Tetap', FixedAssetImport::HEADINGS, self::rows()),
                'count'    => fn () => FixedAsset::ready() ? Asset::query()->count() : 0,
            ],
        ];
    }

    private static function rows(): array
    {
        if (!FixedAsset::ready()) return [];
        return Asset::query()->orderBy('code')->limit(self::MAX_EXPORT)->get()->map(function (Asset $a) {
            $locName = in_array($a->location_type, ['pop', 'zone', 'office'], true) && $a->location_id
                ? (FixedAsset::locationOptions()[$a->location_type][$a->location_id] ?? '') : '';
            return [
                $a->code, $a->name, $a->category, $a->acquisition_date, (float) $a->cost, (float) $a->residual_value,
                (int) $a->useful_life_months, $a->method, $a->location_type ? FixedAsset::LOCATION_TYPES[$a->location_type] ?? $a->location_type : '',
                $locName, $a->location_note, $a->serial_number, $a->notes,
            ];
        })->all();
    }

    private static function template(): TemplateExport
    {
        $loc = FixedAsset::ready() ? FixedAsset::locationOptions() : ['pop' => [], 'zone' => [], 'office' => []];
        $names = function (array $opts) {
            $rows = [['nama']];
            foreach ($opts as $n) $rows[] = [(string) $n];
            return $rows;
        };
        $map = function (string $h1, array $m) {
            $rows = [[$h1, 'keterangan']];
            foreach ($m as $k => $v) $rows[] = [(string) $k, (string) $v];
            return $rows;
        };
        return new TemplateExport('Aset Tetap', FixedAssetImport::HEADINGS, [
            ['AT-2026-0001', 'OLT ZTE C320 POP Utama', 'olt', '2026-01-15', 45000000, 0, 60, 'straight_line', 'pop', 'POP Utama', 'Rak 1', 'ZTE123456', ''],
            ['', 'Mobil operasional teknisi', 'kendaraan', '2025-07-01', 180000000, 30000000, 96, 'double_declining', 'kantor', 'Kantor Pusat', 'B 1234 XY', '', 'Pembelian tunai'],
        ], [
            'Kolom wajib: nama, kategori, tanggal_perolehan, harga_perolehan, umur_bulan (untuk aset baru).',
            'Aset dicocokkan dengan KODE (huruf besar): sudah ada → DIPERBARUI (kolom kosong TIDAK menimpa), belum ada → dibuat. Kode kosong → otomatis AT-YYYY-####. Tidak ada data yang dihapus.',
            'Data keuangan (tanggal & harga perolehan, residu, umur, metode) aset yang sudah punya penyusutan dibukukan tidak bisa diubah.',
            'kategori: olt, router, switch, kabel_jaringan, kendaraan, server, peralatan_kantor, lainnya (atau labelnya). metode: straight_line (garis lurus) / double_declining (saldo menurun ganda).',
            'tanggal_perolehan: YYYY-MM-DD atau DD/MM/YYYY. Penyusutan dimulai bulan perolehan. harga_perolehan & nilai_residu: angka rupiah. umur_bulan: bulan (mis. 60 = 5 tahun).',
            'jenis_lokasi: pop, area, kantor, lainnya. lokasi: nama POP / area / kantor persis seperti di sheet referensi (untuk "lainnya" diisi bebas).',
            'Penyusutan & pelepasan aset tidak diimpor — dibukukan oleh sistem / dari halaman Aset Tetap.',
            'Hapus baris contoh sebelum import. File hasil Export memakai kolom yang sama, bisa diedit lalu diimport ulang.',
        ], [
            'Kategori' => $map('kategori', FixedAsset::CATEGORIES),
            'Metode'   => $map('metode', FixedAsset::METHODS),
            'POP'      => $names($loc['pop'] ?? []),
            'Area'     => $names($loc['zone'] ?? []),
            'Kantor'   => $names($loc['office'] ?? []),
        ]);
    }
}
