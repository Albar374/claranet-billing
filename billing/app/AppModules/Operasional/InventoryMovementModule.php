<?php

namespace App\AppModules\Operasional;

use App\AppModules\Field;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\ItemRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Inventaris → Perpindahan Barang (InventoryController::movements). Hanya baca.
 * Alur "Jenis / Dari / Ke" = invMovementContext() di inventory/movements.blade.php.
 */
class InventoryMovementModule extends InventoryTransactionBase
{
    public function key(): string { return 'inventory-movements'; }
    public function menuRoutes(): array { return ['inventory.movements']; }
    public function title(): string { return 'Perpindahan Barang'; }
    public function icon(): string { return 'fa-arrow-right-arrow-left'; }

    public function query(User $user, Request $request): Builder
    {
        return InventoryTransaction::with(['item:id,code,name,location', 'creator:id,name', 'relatedCustomer:id,name']);
    }

    public function searchable(): array { return ['item.name', 'item.code', 'sn', 'reference_number']; }

    public function filters(): array
    {
        return [
            Field::make('type', 'Jenis')->type('select')->options(self::TYPES),
            Field::make('date_from', 'Dari Tanggal')->type('date')->apply(fn ($q, $v) => $q->whereDate('created_at', '>=', $v)),
            Field::make('date_to', 'Sampai Tanggal')->type('date')->apply(fn ($q, $v) => $q->whereDate('created_at', '<=', $v)),
        ];
    }

    /** [jenis, tone, dari, ke] seperti invMovementContext(). */
    public static function context(InventoryTransaction $t): array
    {
        static $gudang = null;
        $gudang ??= InventoryItem::whereNotNull('location')->where('location', '!=', '')
            ->groupBy('location')->orderByRaw('COUNT(*) DESC')->limit(1)->pluck('location')->first() ?: 'Gudang Pusat';
        $notes = (string) $t->notes;
        $cust = $t->relatedCustomer?->name;
        $loc = 'Gudang: ' . ($t->item?->location ?: $gudang);
        $dari = preg_match('/\[Dari Gudang:\s*([^\]]+)\]/i', $notes, $m) ? 'Gudang: ' . trim($m[1]) : $loc;
        $tujuan = preg_match('/\[Tujuan Gudang:\s*([^\]]+)\]/i', $notes, $m) ? 'Gudang: ' . trim($m[1]) : $loc;

        switch ($t->type) {
            case 'in':
                $ret = str_contains((string) $t->reason, 'Dikembalikan') || str_contains((string) $t->reason, 'Pengembalian');
                return $ret ? ['Kembali ke Stok', 'info', $cust ? 'Pelanggan: ' . $cust : 'Teknisi', $tujuan]
                    : ['Barang Masuk', 'success', $t->reason ?: 'Supplier/Pihak Luar', $tujuan];
            case 'adjustment':
                if (preg_match('/Dari:\s*(.+?)\s*→\s*(.+?)(?:\n|$)/u', $notes, $m)) {
                    return ['Pindah Gudang', 'info', 'Gudang: ' . trim($m[1]), 'Gudang: ' . trim($m[2])];
                }
                return ['Penyesuaian', 'info', '—', $tujuan];
            case 'out':
                if ($t->related_type === User::class) {
                    return ['Ke Teknisi', 'info', $dari, 'Teknisi: ' . (User::whereKey($t->related_id)->value('name') ?? '—')];
                }
                if ($t->related_type && str_contains($t->related_type, 'Customer')) {
                    return ['Ke Pelanggan', 'info', 'Teknisi: ' . ($t->creator?->name ?? '—'), 'Pelanggan: ' . ($cust ?? '—')];
                }
                return ['Barang Keluar', 'warning', $dari, $t->reason ?: 'Dipakai internal'];
            case 'damaged':
                return ['Rusak', 'danger', $dari, 'Data Barang Rusak'];
            case 'check':
                return ['Perlu Dicek', 'warning', $dari, 'Data Pengecekan'];
        }
        return ['Lainnya', 'neutral', '—', '—'];
    }

    public function row(Model $model): array
    {
        [$kind, $tone, $from, $to] = self::context($model);
        return [
            'id'       => $model->id,
            'title'    => $model->item?->name ?? '—',
            'subtitle' => $model->reference_number . ' · ' . $from . ' → ' . $to,
            'badge'    => ['label' => $kind, 'tone' => $tone],
            'meta'     => 'Qty ' . $model->quantity . ' · ' . self::approvalLabel($model) . ' · ' . Field::formatDate($model->created_at),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('created_at', 'Tanggal')->type('datetime'),
            Field::make('reference_number', 'Ref'),
            Field::make('item', 'Barang')->value(fn ($m) => $m->item ? $m->item->name . ' (' . $m->item->code . ')' : null),
            Field::make('quantity', 'Qty')->type('number'),
            Field::make('kind', 'Jenis')->value(fn ($m) => self::context($m)[0]),
            Field::make('approval', 'Status')->value(fn ($m) => self::approvalLabel($m)),
            Field::make('from', 'Dari')->value(fn ($m) => self::context($m)[2]),
            Field::make('to', 'Ke')->value(fn ($m) => self::context($m)[3]),
            Field::make('sn', 'SN'),
            Field::make('creator', 'Oleh')->value(fn ($m) => $m->creator?->name),
            Field::make('approver', 'Approver')->value(function ($m) {
                if (!preg_match('/REQ-[0-9\-]+/', (string) $m->notes, $rm)) return null;
                $r = ItemRequest::with('approver:id,name')->where('reference_number', $rm[0])->first();
                return $r?->approver ? $r->approver->name . ' · ' . $r->reference_number : null;
            }),
            Field::make('rejected_reason', 'Alasan Ditolak'),
            Field::make('notes', 'Keterangan')->type('textarea'),
        ];
    }
}
