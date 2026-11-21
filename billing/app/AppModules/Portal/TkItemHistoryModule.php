<?php

namespace App\AppModules\Portal;

use App\AppModules\Field;
use App\AppModules\Portal\Rows\ItemHistoryRow;
use App\Models\Customer;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\ItemRequest;
use App\Models\ItemRequestItem;
use App\Models\User;
use App\Models\UserItemHolding;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Teknisi → Laporan → Riwayat Barang (itemHistory). Web menggabungkan 3 sumber di PHP lalu paginasi
 * manual; di sini digabung dengan UNION (subquery `item_history`) supaya paginasi engine tetap jalan:
 * permintaan disetujui, penyerahan ke gudang yang disetujui (rusak/cek/kembalikan), barang ke pelanggan.
 * Filter jenis & bulan (default bulan ini), cari ref/SN/nama/kode barang. Hanya baca.
 */
class TkItemHistoryModule extends TeknisiBase
{
    public const KIND = ['request' => 'Permintaan', 'return' => 'Kembalikan', 'damaged' => 'Rusak', 'check' => 'Perlu Cek', 'customer' => 'Ke Pelanggan'];
    public const KIND_TONE = ['request' => 'info', 'return' => 'success', 'damaged' => 'danger', 'check' => 'warning', 'customer' => 'info'];

    public function key(): string { return 'tk-item-history'; }
    public function menuRoutes(): array { return ['teknisi.reports.item-history']; }
    public function title(): string { return 'Riwayat Barang'; }
    public function icon(): string { return 'fa-clock-rotate-left'; }

    /** Bulan filter (Y-m, default bulan ini) → [awal, akhir]. */
    private function month(Request $request): array
    {
        $m = (string) ($this->filterValue($request, 'month') ?: now()->format('Y-m'));
        try {
            $start = \Carbon\Carbon::createFromFormat('Y-m', $m)->startOfMonth();
        } catch (\Throwable) {
            $start = now()->startOfMonth();
        }
        return [$start, (clone $start)->endOfMonth()];
    }

    public function query(User $user, Request $request): Builder
    {
        $kind = (string) ($this->filterValue($request, 'kind') ?: 'all');
        $s = $this->takeSearch($request);
        [$from, $to] = $this->month($request);
        $itemIds = fn () => InventoryItem::query()->select('id')->where(fn ($i) => $i->where('name', 'like', "%{$s}%")->orWhere('code', 'like', "%{$s}%"));
        $parts = [];

        // 1) Permintaan barang yang disetujui
        if (in_array($kind, ['all', 'request'], true)) {
            $q = ItemRequestItem::query()->join('item_requests', 'item_requests.id', '=', 'item_request_items.item_request_id')
                ->where('item_requests.requester_id', $user->id)->where('item_requests.status', 'approved')
                ->whereBetween('item_requests.approved_at', [$from, $to])
                ->selectRaw("CONCAT('r', item_request_items.id) as id, 'request' as kind, item_requests.approved_at as date,
                    item_requests.reference_number as ref, item_request_items.inventory_item_id as inventory_item_id,
                    COALESCE(item_request_items.qty_approved, item_request_items.qty_requested) as qty, NULL as sn,
                    item_requests.notes as notes, item_requests.approver_id as approver_id, NULL as customer_id");
            if ($s !== '') {
                $q->where(fn ($w) => $w->where('item_requests.reference_number', 'like', "%{$s}%")
                    ->orWhereIn('item_request_items.inventory_item_id', $itemIds()));
            }
            $parts[] = $q->toBase();
        }

        // 2) Penyerahan ke gudang yang disetujui — damaged / check / return ('in' + teknisi)
        $types = match ($kind) { 'all' => ['damaged', 'check', 'in'], 'damaged' => ['damaged'], 'check' => ['check'], 'return' => ['in'], default => [] };
        if ($types) {
            $q = InventoryTransaction::query()->whereIn('type', $types)
                ->where('related_type', User::class)->where('related_id', $user->id)
                ->where(fn ($w) => $w->whereIn('type', ['damaged', 'check'])->orWhere(fn ($ww) => $ww->where('type', 'in')->where('reason', 'like', '%teknisi%')))
                ->whereNotNull('approved_at')->whereBetween('approved_at', [$from, $to])
                ->selectRaw("CONCAT('t', id) as id, CASE WHEN type = 'in' THEN 'return' ELSE type END as kind, approved_at as date,
                    reference_number as ref, inventory_item_id, quantity as qty, sn, notes, approved_by as approver_id, NULL as customer_id");
            if ($s !== '') {
                $q->where(fn ($w) => $w->where('reference_number', 'like', "%{$s}%")->orWhere('sn', 'like', "%{$s}%")
                    ->orWhereIn('inventory_item_id', $itemIds()));
            }
            $parts[] = $q->toBase();
        }

        // 3) Barang terpasang di pelanggan (tanpa approval)
        if (in_array($kind, ['all', 'customer'], true)) {
            $q = InventoryTransaction::query()->where('type', 'out')->where('related_type', Customer::class)
                ->where('created_by', $user->id)->whereBetween('created_at', [$from, $to])
                ->selectRaw("CONCAT('c', id) as id, 'customer' as kind, created_at as date, reference_number as ref,
                    inventory_item_id, quantity as qty, sn, notes, NULL as approver_id, related_id as customer_id");
            if ($s !== '') {
                $q->where(fn ($w) => $w->where('reference_number', 'like', "%{$s}%")->orWhere('sn', 'like', "%{$s}%")
                    ->orWhereIn('inventory_item_id', $itemIds()));
            }
            $parts[] = $q->toBase();
        }

        if (!$parts) {
            $parts[] = DB::connection('mysql')->query()->selectRaw("NULL as id, NULL as kind, NULL as date, NULL as ref, NULL as inventory_item_id,
                NULL as qty, NULL as sn, NULL as notes, NULL as approver_id, NULL as customer_id")->whereRaw('1 = 0');
        }
        $union = array_shift($parts);
        foreach ($parts as $p) $union->unionAll($p);

        return ItemHistoryRow::query()->fromSub($union, 'item_history')->with(['item.category', 'approver', 'customer']);
    }

    public function searchable(): array { return ['ref', 'sn']; }
    public function defaultSort(): array { return ['date', 'desc']; }
    public function sortable(): array { return ['date' => 'Tanggal']; }

    public function filters(): array
    {
        return [
            self::readFilter(Field::make('kind', 'Jenis')->type('select')->options(self::KIND)),
            self::readFilter(Field::make('month', 'Bulan')->type('select')->options(fn () => self::monthOptions())->default(now()->format('Y-m'))),
        ];
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => ($model->item?->name ?? '-') . ' × ' . $model->qty,
            'subtitle' => $model->ref,
            'badge'    => self::badgeOf(self::KIND, self::KIND_TONE, $model->kind),
            'meta'     => collect([$model->sn ? 'SN ' . $model->sn : null, $model->customer?->name, Field::formatDate($model->date)])->filter()->implode(' · '),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('kind', 'Jenis')->type('select')->options(self::KIND)->badge(self::KIND_TONE),
            Field::make('date', 'Tanggal')->type('datetime'),
            Field::make('ref', 'No. Referensi'),
            Field::make('item_name', 'Barang')->value(fn ($m) => $m->item?->name),
            Field::make('item_code', 'Kode')->value(fn ($m) => $m->item?->code),
            Field::make('category', 'Kategori')->value(fn ($m) => $m->item?->category?->name),
            Field::make('qty', 'Jumlah')->type('number'),
            Field::make('sn', 'Serial Number'),
            Field::make('customer_name', 'Pelanggan')->value(fn ($m) => $m->customer?->name),
            Field::make('approver_name', 'Disetujui oleh')->value(fn ($m) => $m->approver?->name),
            Field::make('notes', 'Catatan')->type('textarea'),
        ];
    }

    /** Ringkasan bulan (stats web) di detail. */
    public function detail(Model $model): array
    {
        $u = $this->user;
        [$from, $to] = $this->month($this->request);
        $stats = [
            'Dari gudang'  => ItemRequestItem::whereHas('request', fn ($q) => $q->where('requester_id', $u->id)->where('status', 'approved')->whereBetween('approved_at', [$from, $to]))
                ->sum(DB::raw('COALESCE(qty_approved, qty_requested)')),
            'Ke gudang'    => InventoryTransaction::where('related_type', User::class)->where('related_id', $u->id)->where('type', 'in')->where('reason', 'like', '%teknisi%')->whereBetween('approved_at', [$from, $to])->sum('quantity'),
            'Ke pelanggan' => InventoryTransaction::where('related_type', Customer::class)->where('type', 'out')->where('created_by', $u->id)->whereBetween('created_at', [$from, $to])->sum('quantity'),
            'Rusak'        => InventoryTransaction::where('related_type', User::class)->where('related_id', $u->id)->where('type', 'damaged')->whereBetween('approved_at', [$from, $to])->sum('quantity'),
            'Perlu cek'    => InventoryTransaction::where('related_type', User::class)->where('related_id', $u->id)->where('type', 'check')->whereBetween('approved_at', [$from, $to])->sum('quantity'),
            'Dipegang saat ini' => UserItemHolding::where('user_id', $u->id)->sum('qty'),
        ];
        return parent::detail($model) + ['sections' => [
            ['title' => 'Ringkasan ' . $from->locale('id')->isoFormat('MMMM YYYY'), 'fields' => collect($stats)->map(fn ($v, $k) => self::line($k, (int) $v, self::num($v)))->values()->all()],
        ]];
    }
}
