<?php

namespace App\Support\DataTransfer\Types;

use App\Exports\Generic\RowsExport;
use App\Exports\Generic\TemplateExport;
use App\Imports\Jaringan\OdcCapacityImport;
use App\Imports\Jaringan\OdpCapacityImport;
use App\Models\Odc;
use App\Models\Odp;
use App\Support\Features\Capacity\Capacity;

/**
 * Fitur jaringan 1.0.48–1.0.61 (grup "jaringan").
 *
 * Satu-satunya data setup yang layak diimport massal di area ini adalah KAPASITAS PORT ODP/ODC (Kapasitas Jaringan):
 * import KML ODP/ODC memberi kapasitas bawaan 8 port, lalu admin harus mengatur port & master ODC satu per satu.
 * Import di sini HANYA mengubah ODP/ODC milik ISP yang sudah ada (cocok by nama), tidak membuat/menghapus.
 *
 * Modul lain (IPAM, Kesehatan Integrasi, Kualitas Koneksi, Insiden Gangguan, Pelanggan Berisiko) berisi data
 * hasil hitungan/deteksi sistem → hanya EKSPOR Excel dari halaman modul masing-masing, tanpa import.
 */
class FiturJaringan
{
    private const ODP_HEADINGS = ['nama_odp', 'kapasitas_port', 'odc', 'port_terpakai'];
    private const ODC_HEADINGS = ['nama_odc', 'kapasitas_port', 'odp_terhubung'];

    public static function types(): array
    {
        return [
            'kapasitas-odp' => [
                'permission' => 'capacity.index',
                'group' => 'jaringan', 'label' => 'Kapasitas Port ODP', 'title' => 'Import Kapasitas Port ODP',
                'desc'  => 'Ubah massal jumlah port & master ODC dari ODP yang sudah ada (cocok by nama ODP). Tidak membuat ODP baru.',
                'icon'  => 'fa-circle-nodes', 'color' => 'cyan',
                'cols'  => 'nama_odp*, kapasitas_port*, odc, port_terpakai (info)',
                'import'   => OdpCapacityImport::class,
                'template' => fn () => self::odpTemplate(),
                'export'   => fn () => new RowsExport('Kapasitas ODP', self::ODP_HEADINGS, self::odpRows()),
                'count'    => fn () => Odp::query()->whereNull('reseller_id')->count(),
            ],
            'kapasitas-odc' => [
                'permission' => 'capacity.index',
                'group' => 'jaringan', 'label' => 'Kapasitas Port ODC', 'title' => 'Import Kapasitas Port ODC',
                'desc'  => 'Ubah massal jumlah port ODC yang sudah ada (cocok by nama ODC). Tidak membuat ODC baru.',
                'icon'  => 'fa-server', 'color' => 'indigo',
                'cols'  => 'nama_odc*, kapasitas_port*, odp_terhubung (info)',
                'import'   => OdcCapacityImport::class,
                'template' => fn () => self::odcTemplate(),
                'export'   => fn () => new RowsExport('Kapasitas ODC', self::ODC_HEADINGS, self::odcRows()),
                'count'    => fn () => Odc::query()->whereNull('reseller_id')->count(),
            ],
        ];
    }

    // ── ODP ─────────────────────────────────────────────────────────────────

    /** Port terpakai per ODP (pelanggan non-off lintas perusahaan, sama dengan halaman Kapasitas Jaringan). */
    private static function odpUsage(): array
    {
        try {
            return Capacity::odpUsage();
        } catch (\Throwable) {
            return [];
        }
    }

    public static function odpRows(): array
    {
        $used = self::odpUsage();
        return Odp::query()->whereNull('reseller_id')->with('odc:id,name')->orderBy('name')->get(['id', 'name', 'capacity', 'odc_id'])
            ->map(fn (Odp $o) => [$o->name, (int) $o->capacity, $o->odc?->name, (int) ($used[(int) $o->id] ?? 0)])
            ->all();
    }

    private static function odpTemplate(): TemplateExport
    {
        $odcs = [['nama_odc', 'kapasitas_port']];
        try {
            foreach (Odc::query()->whereNull('reseller_id')->orderBy('name')->get(['name', 'capacity']) as $c) {
                $odcs[] = [$c->name, (int) $c->capacity];
            }
        } catch (\Throwable) {
        }

        return new TemplateExport('Kapasitas Port ODP', self::ODP_HEADINGS, [
            ['ODP-01', 16, 'ODC-A', ''],
            ['ODP-02', 8, '', ''],
        ], [
            'Kolom wajib: nama_odp, kapasitas_port.',
            'nama_odp: nama ODP milik ISP yang SUDAH ADA (tidak membedakan huruf besar/kecil). Import ini tidak membuat ODP baru — tambah ODP di menu ODP / import KML.',
            'Bila ada lebih dari satu ODP dengan nama sama, baris ditolak — ubah ODP tersebut lewat menu ODP.',
            'kapasitas_port: jumlah port splitter, bilangan bulat 1–' . OdpCapacityImport::MAX_PORTS . '.',
            'odc: nama master ODC (lihat sheet ODC). Kosong = master ODC tidak diubah.',
            'port_terpakai: informasi dari file Export (jumlah pelanggan aktif/isolir di ODP), diabaikan saat import.',
            'Baris dengan nilai sama dengan data saat ini dilewati. Hapus baris contoh sebelum import. File hasil Export bisa diedit lalu diimport ulang.',
        ], [
            'ODC' => $odcs,
        ]);
    }

    // ── ODC ─────────────────────────────────────────────────────────────────

    public static function odcRows(): array
    {
        $linked = Odp::query()->where('is_active', true)->whereNotNull('odc_id')
            ->selectRaw('odc_id, COUNT(*) AS n')->groupBy('odc_id')->pluck('n', 'odc_id')->all();
        return Odc::query()->whereNull('reseller_id')->orderBy('name')->get(['id', 'name', 'capacity'])
            ->map(fn (Odc $c) => [$c->name, (int) $c->capacity, (int) ($linked[$c->id] ?? 0)])
            ->all();
    }

    private static function odcTemplate(): TemplateExport
    {
        return new TemplateExport('Kapasitas Port ODC', self::ODC_HEADINGS, [
            ['ODC-A', 48, ''],
            ['ODC-B', 24, ''],
        ], [
            'Kolom wajib: nama_odc, kapasitas_port.',
            'nama_odc: nama ODC milik ISP yang SUDAH ADA (tidak membedakan huruf besar/kecil). Import ini tidak membuat ODC baru.',
            'Bila ada lebih dari satu ODC dengan nama sama, baris ditolak — ubah ODC tersebut lewat menu ODC.',
            'kapasitas_port: jumlah port ODC, bilangan bulat 1–' . OdcCapacityImport::MAX_PORTS . '. Port terpakai ODC = jumlah ODP aktif yang terhubung.',
            'odp_terhubung: informasi dari file Export, diabaikan saat import.',
            'Baris dengan nilai sama dengan data saat ini dilewati. Hapus baris contoh sebelum import. File hasil Export bisa diedit lalu diimport ulang.',
        ]);
    }
}
