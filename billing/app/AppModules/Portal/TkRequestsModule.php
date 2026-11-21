<?php

namespace App\AppModules\Portal;

use App\AppModules\Field;
use App\Models\InventoryItem;
use App\Models\ItemRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Teknisi → Permintaan Barang (requests / request-create / cancelRequest): permintaan milik teknisi.
 * Buat = items[][id|qty] (sampai 3 barang per permintaan di aplikasi) + catatan; hapus = batalkan
 * (hanya saat masih menunggu gudang).
 */
class TkRequestsModule extends TeknisiBase
{
    public const STATUS = ['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak', 'delivered' => 'Terkirim', 'cancelled' => 'Dibatalkan'];
    public const STATUS_TONE = ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger', 'delivered' => 'success', 'cancelled' => 'neutral'];

    public function key(): string { return 'tk-requests'; }
    public function menuRoutes(): array { return ['teknisi.requests.index']; }
    public function title(): string { return 'Permintaan Barang'; }
    public function icon(): string { return 'fa-paper-plane'; }

    public function query(User $user, Request $request): Builder
    {
        $q = ItemRequest::with(['items.item', 'approver'])->where('item_requests.requester_id', $user->id);
        if (($s = $this->takeSearch($request)) !== '') {
            $q->where(fn ($w) => $w->where('reference_number', 'like', "%{$s}%")
                ->orWhereHas('items.item', fn ($i) => $i->where('name', 'like', "%{$s}%")->orWhere('code', 'like', "%{$s}%")));
        }
        return $q;
    }

    public function searchable(): array { return ['reference_number']; }
    public function defaultSort(): array { return ['created_at', 'desc']; }

    public function filters(): array
    {
        return [
            Field::make('status', 'Status')->type('select')->options(self::STATUS),
            Field::make('date_from', 'Dari Tanggal')->type('date')->apply(fn ($q, $v) => $q->whereDate('item_requests.created_at', '>=', $v)),
            Field::make('date_to', 'Sampai Tanggal')->type('date')->apply(fn ($q, $v) => $q->whereDate('item_requests.created_at', '<=', $v)),
        ];
    }

    private static function summary(Model $m): string
    {
        return $m->items->map(fn ($i) => ($i->item?->name ?? '-') . ' × ' . ($i->qty_approved ?? $i->qty_requested))->implode(', ');
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->reference_number,
            'subtitle' => self::summary($model) ?: null,
            'badge'    => self::badgeOf(self::STATUS, self::STATUS_TONE, $model->status),
            'meta'     => Field::formatDate($model->created_at),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('reference_number', 'No. Referensi'),
            Field::make('status', 'Status')->type('select')->options(self::STATUS)->badge(self::STATUS_TONE),
            Field::make('notes', 'Catatan')->type('textarea'),
            Field::make('approver_name', 'Diproses oleh')->value(fn ($m) => $m->approver?->name),
            Field::make('approved_at', 'Disetujui')->type('datetime'),
            Field::make('rejected_at', 'Ditolak / Dibatalkan')->type('datetime'),
            Field::make('rejected_reason', 'Alasan Ditolak')->type('textarea'),
            Field::make('created_at', 'Diajukan')->type('datetime'),
        ];
    }

    public function detail(Model $model): array
    {
        return parent::detail($model) + ['sections' => [
            ['title' => 'Barang', 'fields' => $model->items->map(fn ($i) => self::line(
                $i->item?->name ?? '-', $i->qty_requested,
                'Diminta ' . $i->qty_requested . ($i->qty_approved !== null ? ' · Disetujui ' . $i->qty_approved : '')
            ))->values()->all()],
        ]];
    }

    public function formFields(): array
    {
        $f = [];
        for ($i = 1; $i <= 3; $i++) {
            $f[] = Field::make("item_{$i}", "Barang {$i}")->type('select')->remote()->required($i === 1)->on('create')
                ->help($i === 1 && $this->isMitra() ? 'Teknisi mitra menerima barang langsung dari Gudang Mitra — tidak meminta ke gudang pusat.' : null);
            $f[] = Field::make("qty_{$i}", "Jumlah {$i}")->type('number')->min(1)->required($i === 1)->default($i === 1 ? 1 : null)
                ->on('create')->showIf("item_{$i}", '!=', null);
        }
        $f[] = Field::make('notes', 'Catatan')->type('textarea')->max(500)->on('create');
        return $f;
    }

    /** Web: items[][id|qty] + notes. */
    public function toWebInput(array $data, string $mode, ?Model $model = null): array
    {
        $items = [];
        for ($i = 1; $i <= 3; $i++) {
            $id = $data["item_{$i}"] ?? null;
            if ($id === null || $id === '') continue;
            $items[] = ['id' => $id, 'qty' => $data["qty_{$i}"] ?? null];
        }
        return ['items' => $items, 'notes' => $data['notes'] ?? null];
    }

    public function routes(): array
    {
        return ['store' => 'teknisi.requests.store', 'destroy' => 'teknisi.requests.cancel'];
    }

    public function allows(string $ability, Model $model): bool
    {
        return $ability === 'delete' ? $model->status === 'pending' : true;
    }

    private function isMitra(): bool
    {
        return $this->user !== null && self::resellerIdOf($this->user) !== null;
    }

    /** Barang gudang admin yang aktif (createRequest) + stok tersedia. Teknisi mitra: tidak ada (stok dari Gudang Mitra). */
    public function options(string $field, string $q): array
    {
        if (!str_starts_with($field, 'item_')) return parent::options($field, $q);
        if ($this->isMitra()) return [];
        return InventoryItem::active()->whereNull('reseller_id')
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('name', 'like', "%{$q}%")->orWhere('code', 'like', "%{$q}%")))
            ->orderBy('name')->limit(50)->get(['id', 'code', 'name', 'unit', 'stock_current'])
            ->map(fn ($it) => ['value' => $it->id, 'label' => $it->name . ' (' . $it->code . ') · stok ' . $it->stock_current . ' ' . $it->unit])->all();
    }
}
