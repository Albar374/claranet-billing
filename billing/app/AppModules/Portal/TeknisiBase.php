<?php

namespace App\AppModules\Portal;

use App\AppModules\Field;
use App\Models\Customer;
use App\Models\Odp;
use App\Models\User;
use App\Models\UserItemHolding;

/**
 * Basis modul portal teknisi (route `teknisi.*`, middleware portal:teknisi).
 * Helper: opsi stok yang dipegang teknisi (Stok Saya), ODP & pelanggan sesuai scope reseller teknisi.
 */
abstract class TeknisiBase extends PortalModule
{
    protected function portal(): string { return 'teknisi'; }

    /** Barang yang dipegang teknisi (qty > 0) → value = id barang (input items[][id]). */
    protected function holdingOptions(string $q = '', ?User $user = null): array
    {
        $user ??= $this->user;
        if (!$user) return [];
        return UserItemHolding::with('item.category')->where('user_id', $user->id)->where('qty', '>', 0)
            ->when($q !== '', fn ($w) => $w->whereHas('item', fn ($i) => $i->where('name', 'like', "%{$q}%")->orWhere('code', 'like', "%{$q}%")))
            ->get()->filter(fn ($h) => $h->item)
            ->map(fn ($h) => ['value' => $h->inventory_item_id, 'label' => $h->item->name . ' (' . $h->item->code . ') · dipegang ' . $h->qty
                . ($h->item->category ? ' · ' . $h->item->category->name : '')])
            ->values()->all();
    }

    /** ODP aktif (scope reseller teknisi) — sama dengan showTicket/setOdp. */
    protected function odpOptions(string $q = ''): array
    {
        $rid = $this->user ? self::resellerIdOf($this->user) : null;
        return Odp::where('is_active', true)
            ->when($rid !== null, fn ($w) => $w->where('reseller_id', $rid))
            ->when($q !== '', fn ($w) => $w->where('name', 'like', "%{$q}%"))
            ->orderBy('name')->limit(50)->get(['id', 'name'])
            ->map(fn ($o) => ['value' => $o->id, 'label' => $o->name])->all();
    }

    /** Pelanggan (scope reseller teknisi) — sama dengan transferToCustomerForm. */
    protected function customerOptions(string $q = ''): array
    {
        $rid = $this->user ? self::resellerIdOf($this->user) : null;
        return Customer::when($rid !== null, fn ($w) => $w->where('reseller_id', $rid))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('name', 'like', "%{$q}%")->orWhere('customer_id', 'like', "%{$q}%")))
            ->orderBy('name')->limit(50)->get(['id', 'name', 'customer_id'])
            ->map(fn ($c) => ['value' => $c->id, 'label' => $c->name . ' (' . $c->customer_id . ')'])->all();
    }

    /**
     * Kategori gudang sesuai pemilik stok teknisi: teknisi mitra = kategori Gudang Mitra-nya,
     * teknisi ISP = kategori gudang admin (reseller_id NULL). $key = kolom nilai opsi (id | name).
     */
    protected function categoryOptions(string $key = 'id'): array
    {
        $rid = $this->user ? self::resellerIdOf($this->user) : null;
        return \App\Models\InventoryCategory::active()
            ->when($rid !== null, fn ($q) => $q->where('reseller_id', $rid), fn ($q) => $q->whereNull('reseller_id'))
            ->orderBy('name')->pluck('name', $key)->all();
    }

    /** Field pilih barang dari Stok Saya (remote). */
    protected static function holdingField(string $key = 'item_id', string $label = 'Barang (Stok Saya)'): Field
    {
        return Field::make($key, $label)->type('select')->remote()->required();
    }

    public function options(string $field, string $q): array
    {
        return match ($field) {
            'item_id', 'new_device_id' => $this->holdingOptions($q),
            'odp_id'                   => $this->odpOptions($q),
            'customer_id'              => $this->customerOptions($q),
            default                    => [],
        };
    }
}
