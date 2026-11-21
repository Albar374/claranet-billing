<?php

namespace App\AppModules\Portal;

use App\AppModules\Field;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\User;

/**
 * Basis modul portal gudang (route `gudang.*`, middleware portal:gudang). Inventory di-pin ke DB A
 * dan hanya barang gudang admin (reseller_id NULL) — sama dengan GudangPortalController.
 */
abstract class GudangBase extends PortalModule
{
    public const TRX_TYPES = ['in' => 'Masuk', 'out' => 'Keluar', 'damaged' => 'Rusak', 'check' => 'Perlu Cek', 'adjustment' => 'Penyesuaian'];
    public const TRX_TONE = ['in' => 'success', 'out' => 'info', 'damaged' => 'danger', 'check' => 'warning', 'adjustment' => 'neutral'];

    protected function portal(): string { return 'gudang'; }

    protected static function categoryOptions(): \Closure
    {
        return fn () => InventoryCategory::active()->whereNull('reseller_id')->orderBy('name')->pluck('name', 'id')->all();
    }

    /** Barang gudang admin (remote select) — label dengan stok. */
    protected static function itemOptions(string $q, bool $inStock = false): array
    {
        return InventoryItem::whereNull('reseller_id')->where('is_active', true)
            ->when($inStock, fn ($w) => $w->where('stock_current', '>', 0))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('name', 'like', "%{$q}%")->orWhere('code', 'like', "%{$q}%")))
            ->orderBy('name')->limit(50)->get(['id', 'code', 'name', 'unit', 'stock_current'])
            ->map(fn ($it) => ['value' => $it->id, 'label' => $it->name . ' (' . $it->code . ') · stok ' . $it->stock_current . ' ' . $it->unit])->all();
    }

    protected static function teknisiOptions(): \Closure
    {
        // Gudang ISP: teknisi mitra (reseller_teknisi) tidak ikut — stok mereka dari Gudang Mitra.
        return fn () => User::roleInsensitive(User::TEKNISI_ROLE)->whereNotIn('users.id', User::teknisiMitraUserIds())
            ->orderBy('name')->pluck('name', 'id')->all();
    }

    /** Nama pihak terkait transaksi (pelanggan / teknisi / project). */
    protected static function relatedName($t): ?string
    {
        if ($t->related_type === \App\Models\Customer::class) return $t->relatedCustomer?->name ? 'Pelanggan: ' . $t->relatedCustomer->name : 'Pelanggan';
        if ($t->related_type === User::class) return ($n = User::whereKey($t->related_id)->value('name')) ? 'Teknisi: ' . $n : 'Teknisi';
        return null;
    }

    protected function trxDetailFields(): array
    {
        return [
            Field::make('reference_number', 'No. Referensi'),
            Field::make('type', 'Jenis')->type('select')->options(self::TRX_TYPES)->badge(self::TRX_TONE),
            Field::make('item_name', 'Barang')->value(fn ($m) => $m->item?->name),
            Field::make('item_code', 'Kode')->value(fn ($m) => $m->item?->code),
            Field::make('category', 'Kategori')->value(fn ($m) => $m->item?->category?->name),
            Field::make('quantity', 'Jumlah')->type('number'),
            Field::make('stock_change', 'Stok')->value(fn ($m) => $m->stock_before . ' → ' . $m->stock_after),
            Field::make('sn', 'Serial Number'),
            Field::make('related', 'Terkait')->value(fn ($m) => self::relatedName($m)),
            Field::make('reason', 'Alasan / Keterangan'),
            Field::make('notes', 'Catatan')->type('textarea'),
            Field::make('creator_name', 'Dibuat oleh')->value(fn ($m) => $m->creator?->name),
            Field::make('created_at', 'Tanggal')->type('datetime'),
            Field::make('approved_at', 'Disetujui')->type('datetime'),
        ];
    }

    protected function trxRow($m): array
    {
        return [
            'id'       => $m->id,
            'title'    => ($m->item?->name ?? '-') . ' × ' . $m->quantity,
            'subtitle' => collect([$m->reference_number, self::relatedName($m)])->filter()->implode(' · '),
            'badge'    => self::badgeOf(self::TRX_TYPES, self::TRX_TONE, $m->type),
            'meta'     => collect([$m->sn ? 'SN ' . $m->sn : null, $m->reason, Field::formatDate($m->created_at)])->filter()->implode(' · '),
        ];
    }

    /** Cari barang (nama/kode) + SN + no. referensi — pola GudangPortalController. */
    protected static function trxSearch($q, string $s, bool $snRef = true): void
    {
        if ($s === '') return;
        $q->where(function ($w) use ($s, $snRef) {
            $w->whereHas('item', fn ($i) => $i->where('name', 'like', "%{$s}%")->orWhere('code', 'like', "%{$s}%"));
            if ($snRef) $w->orWhere('sn', 'like', "%{$s}%")->orWhere('reference_number', 'like', "%{$s}%");
        });
    }
}
