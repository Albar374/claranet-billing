<?php

namespace App\AppModules\Operasional;

use App\AppModules\Field;
use App\Models\ItemRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Inventaris → Permintaan Teknisi (InventoryController::technicianRequests): lihat + hapus. */
class InventoryRequestModule extends OperasionalModule
{
    public const STATUSES = ['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak', 'delivered' => 'Terkirim'];
    public const TONES = ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger', 'delivered' => 'info', 'cancelled' => 'neutral'];

    public function key(): string { return 'inventory-teknisi-requests'; }
    public function menuRoutes(): array { return ['inventory.teknisi-requests']; }
    public function title(): string { return 'Permintaan Teknisi'; }
    public function icon(): string { return 'fa-clipboard-list'; }

    public function query(User $user, Request $request): Builder
    {
        return ItemRequest::with(['requester', 'items.item', 'approver']);
    }

    public function defaultSort(): array { return ['created_at', 'desc']; }
    public function sortable(): array { return ['created_at' => 'Tanggal']; }
    public function searchable(): array { return ['reference_number', 'requester.name']; }

    public function filters(): array
    {
        return [Field::make('status', 'Status')->type('select')->options(self::STATUSES)];
    }

    private static function itemsLabel(Model $m): string
    {
        return $m->items->map(fn ($i) => ($i->item?->name ?? '?') . ' ×' . $i->qty_requested)->implode(', ') ?: '-';
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->reference_number,
            'subtitle' => ($model->requester?->name ?? '—') . ' · ' . self::itemsLabel($model),
            'badge'    => self::statusBadge($model->status, self::STATUSES + ['cancelled' => 'Dibatalkan'], self::TONES),
            'meta'     => Field::formatDate($model->created_at),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('reference_number', 'No. Permintaan'),
            Field::make('requester', 'Teknisi')->value(fn ($m) => $m->requester?->name),
            Field::make('status', 'Status')->type('select')->options(self::STATUSES)->badge(self::TONES),
            Field::make('created_at', 'Tanggal')->type('datetime'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('reference_number', 'No. Permintaan'),
            Field::make('requester', 'Teknisi')->value(fn ($m) => $m->requester?->name),
            Field::make('status', 'Status')->type('select')->options(self::STATUSES + ['cancelled' => 'Dibatalkan'])->badge(self::TONES),
            Field::make('location_from', 'Dari Lokasi'),
            Field::make('notes', 'Catatan')->type('textarea'),
            Field::make('approver', 'Disetujui Oleh')->value(fn ($m) => $m->approver?->name),
            Field::make('approved_at', 'Disetujui')->type('datetime'),
            Field::make('rejected_reason', 'Alasan Ditolak'),
            Field::make('created_at', 'Tanggal')->type('datetime'),
        ];
    }

    public function detail(Model $model): array
    {
        return parent::detail($model) + ['sections' => [
            ['title' => 'Barang Diminta', 'fields' => $model->items->map(fn ($i) => self::line(
                ($i->item?->name ?? '?') . ($i->item?->code ? ' (' . $i->item->code . ')' : ''),
                'Diminta ' . $i->qty_requested . ($model->status !== 'pending' && $i->qty_approved !== null ? ' · disetujui ' . $i->qty_approved : '') . ($i->notes ? ' · ' . $i->notes : '')
            ))->values()->all()],
        ]];
    }

    public function routes(): array
    {
        return ['destroy' => 'inventory.teknisi-requests.destroy'];
    }
}
