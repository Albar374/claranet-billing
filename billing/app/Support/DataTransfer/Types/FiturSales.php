<?php

namespace App\Support\DataTransfer\Types;

use App\Exports\Generic\RowsExport;
use App\Exports\Generic\TemplateExport;
use App\Imports\SalesTargetImport;
use App\Support\Features\SalesTarget\SalesPerformance;
use App\Support\Features\SalesTarget\SalesTarget;

/**
 * Target Sales & Papan Peringkat (1.0.64) — target bulanan per sales / per area (perusahaan aktif).
 * Capaian TIDAK diimpor (dihitung dari data pelanggan & lead). Export = target yang ada, kolom sama dengan template.
 */
class FiturSales
{
    public const MAX_EXPORT = 50000;

    public static function types(): array
    {
        return [
            'target-sales' => [
                'permission' => SalesPerformance::PERMISSION,
                'group' => 'billing', 'label' => 'Target Sales', 'title' => 'Import Target Sales',
                'desc'  => 'Target bulanan per sales atau per area: pelanggan baru, MRC baru, lead (opsional). Dicocokkan dengan periode + sales/area; sudah ada → diperbarui.',
                'icon'  => 'fa-bullseye', 'color' => 'red',
                'cols'  => 'periode*, jenis, sales, area, target_pelanggan, target_mrc, target_lead, catatan',
                'import'   => SalesTargetImport::class,
                'template' => fn () => self::template(),
                'export'   => fn () => new RowsExport('Target Sales', SalesTargetImport::HEADINGS, self::rows()),
                'count'    => fn () => SalesPerformance::ready() ? SalesTarget::query()->count() : 0,
            ],
        ];
    }

    private static function rows(): array
    {
        if (!SalesPerformance::ready()) return [];
        $areas = SalesPerformance::areas();
        $sales = SalesPerformance::salesPeople()->pluck('name', 'id')->all();
        return SalesTarget::query()->orderByDesc('period')->orderBy('scope')->orderBy('id')->limit(self::MAX_EXPORT)->get()
            ->map(fn (SalesTarget $t) => [
                $t->period, $t->scope,
                $t->scope === 'sales' ? ($sales[$t->sales_id] ?? null) : null,
                $t->scope === 'area' ? ($areas[$t->zone_id] ?? null) : null,
                (int) $t->target_customers, (float) $t->target_mrc, $t->target_leads, $t->notes,
            ])->all();
    }

    private static function template(): TemplateExport
    {
        $salesSheet = [['sales', 'status']];
        foreach (SalesPerformance::salesPeople() as $s) $salesSheet[] = [$s->name, $s->is_active ? 'aktif' : 'nonaktif'];
        $areaSheet = [['area']];
        foreach (SalesPerformance::areas() as $name) $areaSheet[] = [$name];
        $p = now()->format('Y-m');

        return new TemplateExport('Target Sales', SalesTargetImport::HEADINGS, [
            [$p, 'sales', 'Budi Sales', '', 10, 1500000, 40, 'Contoh target per sales'],
            [$p, 'area', '', 'Area Utara', 25, 3750000, '', 'Contoh target per area'],
        ], [
            'Kolom wajib: periode (YYYY-MM, mis. ' . $p . '). jenis: sales atau area (kosong = sales).',
            'jenis sales → isi kolom sales dengan nama persis seperti di menu Sales (lihat sheet Sales). jenis area → isi kolom area dengan nama zona (lihat sheet Area).',
            'target_pelanggan: jumlah pelanggan baru. target_mrc: nilai MRC baru (Rupiah, harga paket bulanan). target_lead: jumlah lead (opsional). Minimal satu target diisi.',
            'Dicocokkan dengan periode + sales/area: sudah ada → DIPERBARUI, belum ada → dibuat. Tidak ada target yang dihapus.',
            'Capaian dihitung otomatis dari data pelanggan & lead — tidak perlu diimpor.',
            'Hapus baris contoh sebelum import. File hasil Export memakai kolom yang sama, bisa diedit lalu diimport ulang.',
        ], ['Sales' => $salesSheet, 'Area' => $areaSheet]);
    }
}
