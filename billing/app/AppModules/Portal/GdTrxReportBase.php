<?php

namespace App\AppModules\Portal;

use App\AppModules\Field;
use App\Models\Customer;
use App\Models\InventoryTransaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Basis laporan transaksi gudang (GudangPortalController::trxReport): transaksi satu jenis yang
 * disetujui & tidak ditolak, barang gudang admin; cari barang/SN/ref + rentang tanggal.
 * Total qty hasil filter tampil di detail (section Ringkasan). Hanya baca.
 */
abstract class GdTrxReportBase extends GudangBase
{
    abstract protected function trxType(): string;
    /** Hanya yang belum dikembalikan (rusak/dicek). */
    protected function activeOnly(): bool { return false; }
    /** Hanya ke pelanggan. */
    protected function customerOnly(): bool { return false; }

    public function query(User $user, Request $request): Builder
    {
        $q = InventoryTransaction::with(['item:id,code,name,inventory_category_id', 'item.category:id,name', 'relatedCustomer:id,name', 'creator:id,name'])
            ->where('inventory_transactions.type', $this->trxType())
            ->whereHas('item', fn ($i) => $i->whereNull('reseller_id'))
            ->whereNotNull('approved_at')->whereNull('rejected_at');
        if ($this->activeOnly()) $q->whereNull('returned_at');
        if ($this->customerOnly()) $q->where('related_type', Customer::class);
        self::trxSearch($q, $this->takeSearch($request));
        return $q;
    }

    public function searchable(): array { return ['reference_number', 'sn']; }
    public function defaultSort(): array { return ['created_at', 'desc']; }

    public function filters(): array
    {
        return [
            Field::make('date_from', 'Dari Tanggal')->type('date')->apply(fn ($q, $v) => $q->whereDate('inventory_transactions.created_at', '>=', $v)),
            Field::make('date_to', 'Sampai Tanggal')->type('date')->apply(fn ($q, $v) => $q->whereDate('inventory_transactions.created_at', '<=', $v)),
        ];
    }

    public function row(Model $model): array { return $this->trxRow($model); }
    public function detailFields(): array { return $this->trxDetailFields(); }

    public function detail(Model $model): array
    {
        $q = $this->query($this->user, $this->request);
        foreach ($this->filters() as $f) {
            $v = $this->filterValue($this->request, $f->key());
            if ($v !== null && $v !== '') ($f->applier())($q, $v);
        }
        return parent::detail($model) + ['sections' => [
            ['title' => 'Ringkasan Laporan', 'fields' => [
                self::line('Total entri', $q->count()),
                self::line('Total qty', (int) (clone $q)->sum('quantity')),
            ]],
        ]];
    }
}
