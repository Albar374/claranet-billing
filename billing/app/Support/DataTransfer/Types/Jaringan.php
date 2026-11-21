<?php

namespace App\Support\DataTransfer\Types;

use App\Exports\AddonTemplateExport;
use App\Exports\ComplaintTypeTemplateExport;
use App\Exports\Generic\RowsExport;
use App\Exports\RepairTypeTemplateExport;
use App\Exports\VlanTemplateExport;
use App\Exports\ZoneTemplateExport;
use App\Imports\AddonImport;
use App\Imports\ComplaintTypeImport;
use App\Imports\RepairTypeImport;
use App\Imports\VlanImport;
use App\Imports\ZoneImport;
use App\Models\Addon;
use App\Models\ComplaintType;
use App\Models\RepairType;
use App\Models\Vlan;
use App\Models\Zone;

/**
 * Master Jaringan & Tiket — 5 jenis import lama (importer & template lama), ditambah Export data.
 * Import admin = data ISP (reseller_id NULL) → export & jumlah memakai scope yang sama.
 * Kolom export = heading template lama tanpa '*' (WithHeadingRow men-slug "nama*" → "nama").
 */
class Jaringan
{
    public static function types(): array
    {
        return [
            'vlan' => [
                'group' => 'jaringan', 'label' => 'VLAN', 'title' => 'Import VLAN',
                'desc'  => 'Import data VLAN jaringan.',
                'icon'  => 'fa-diagram-project', 'color' => 'blue',
                'cols'  => 'vlan_id*, nama*, deskripsi, aktif',
                'import'   => VlanImport::class,
                'template' => fn () => new VlanTemplateExport(),
                'export'   => fn () => new RowsExport('VLAN', ['vlan_id', 'nama', 'deskripsi', 'aktif'],
                    Vlan::query()->whereNull('reseller_id')->orderBy('vlan_id')->get()
                        ->map(fn ($v) => [$v->vlan_id, $v->name, $v->description, (bool) $v->is_active])),
                'count'    => fn () => Vlan::query()->whereNull('reseller_id')->count(),
            ],
            'zona' => [
                'group' => 'jaringan', 'label' => 'Zona', 'title' => 'Import Zona',
                'desc'  => 'Import zona layanan/coverage area.',
                'icon'  => 'fa-map-marker-alt', 'color' => 'green',
                'cols'  => 'nama*, deskripsi, aktif',
                'import'   => ZoneImport::class,
                'template' => fn () => new ZoneTemplateExport(),
                'export'   => fn () => new RowsExport('Zona', ['nama', 'deskripsi', 'aktif'],
                    Zone::query()->whereNull('reseller_id')->orderBy('name')->get()
                        ->map(fn ($z) => [$z->name, $z->description, (bool) $z->is_active])),
                'count'    => fn () => Zone::query()->whereNull('reseller_id')->count(),
            ],
            'addon' => [
                'group' => 'jaringan', 'label' => 'Addon', 'title' => 'Import Addon',
                'desc'  => 'Import layanan tambahan/add-on paket.',
                'icon'  => 'fa-puzzle-piece', 'color' => 'purple',
                'cols'  => 'nama*, deskripsi, harga, urutan, aktif',
                'import'   => AddonImport::class,
                'template' => fn () => new AddonTemplateExport(),
                'export'   => fn () => new RowsExport('Addon', ['nama', 'deskripsi', 'harga', 'urutan', 'aktif'],
                    Addon::query()->whereNull('reseller_id')->orderBy('sort_order')->orderBy('name')->get()
                        ->map(fn ($a) => [$a->name, $a->description, (float) $a->price, (int) $a->sort_order, (bool) $a->is_active])),
                'count'    => fn () => Addon::query()->whereNull('reseller_id')->count(),
            ],
            'jenis-gangguan' => [
                'group' => 'jaringan', 'label' => 'Jenis Gangguan', 'title' => 'Import Jenis Gangguan',
                'desc'  => 'Import kategori jenis tiket gangguan.',
                'icon'  => 'fa-triangle-exclamation', 'color' => 'red',
                'cols'  => 'nama*, deskripsi, warna, aktif, tampil_di_app',
                'import'   => ComplaintTypeImport::class,
                'template' => fn () => new ComplaintTypeTemplateExport(),
                'export'   => fn () => new RowsExport('Jenis Gangguan', ['nama', 'deskripsi', 'warna', 'aktif', 'tampil_di_app'],
                    ComplaintType::query()->whereNull('reseller_id')->orderBy('name')->get()
                        ->map(fn ($c) => [$c->name, $c->description, $c->color, (bool) $c->is_active, (bool) $c->show_in_app])),
                'count'    => fn () => ComplaintType::query()->whereNull('reseller_id')->count(),
            ],
            'jenis-perbaikan' => [
                'group' => 'jaringan', 'label' => 'Jenis Perbaikan', 'title' => 'Import Jenis Perbaikan',
                'desc'  => 'Import jenis perbaikan untuk tiket teknisi.',
                'icon'  => 'fa-wrench', 'color' => 'amber',
                'cols'  => 'nama*, deskripsi, poin, ganti_perangkat, aktif',
                'import'   => RepairTypeImport::class,
                'template' => fn () => new RepairTypeTemplateExport(),
                'export'   => fn () => new RowsExport('Jenis Perbaikan', ['nama', 'deskripsi', 'poin', 'ganti_perangkat', 'aktif'],
                    RepairType::query()->orderBy('name')->get()
                        ->map(fn ($r) => [$r->name, $r->description, (int) $r->points, (bool) $r->is_device_swap, (bool) $r->is_active])),
                'count'    => fn () => RepairType::query()->count(),
            ],
        ];
    }
}
