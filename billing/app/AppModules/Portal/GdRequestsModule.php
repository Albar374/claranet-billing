<?php

namespace App\AppModules\Portal;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\ItemRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Gudang → Permintaan Teknisi (requests / request-show / approve / reject). Daftar per status
 * (default Menunggu, sama dengan web). Setujui = semua qty diminta (approved[lineId]); SN ONT
 * diisi per baris barang (sns[lineId]). Tolak = alasan wajib.
 */
class GdRequestsModule extends GudangBase
{
    public const STATUS = ['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak', 'delivered' => 'Terkirim', 'cancelled' => 'Dibatalkan'];
    public const STATUS_TONE = ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger', 'delivered' => 'success', 'cancelled' => 'neutral'];

    public function key(): string { return 'gd-requests'; }
    public function menuRoutes(): array { return ['gudang.requests.index']; }
    public function title(): string { return 'Permintaan Teknisi'; }
    public function icon(): string { return 'fa-inbox'; }

    public function query(User $user, Request $request): Builder
    {
        $q = ItemRequest::with(['requester', 'items.item.category', 'approver']);
        if ($this->isListing($request)) $q->where('item_requests.status', $this->filterValue($request, 'status') ?: 'pending');
        return $q;
    }

    public function searchable(): array { return ['reference_number', 'requester.name']; }
    public function defaultSort(): array { return ['created_at', 'desc']; }

    public function filters(): array
    {
        return [self::readFilter(Field::make('status', 'Status')->type('select')->options(self::STATUS)->default('pending'))];
    }

    private static function summary(Model $m): string
    {
        return $m->items->map(fn ($i) => ($i->item?->name ?? '-') . ' × ' . ($i->qty_approved ?? $i->qty_requested))->implode(', ');
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->reference_number . ' · ' . ($model->requester?->name ?? '-'),
            'subtitle' => self::summary($model) ?: null,
            'badge'    => self::badgeOf(self::STATUS, self::STATUS_TONE, $model->status),
            'meta'     => Field::formatDate($model->created_at),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('reference_number', 'No. Referensi'),
            Field::make('requester_name', 'Teknisi')->value(fn ($m) => $m->requester?->name),
            Field::make('status', 'Status')->type('select')->options(self::STATUS)->badge(self::STATUS_TONE),
            Field::make('notes', 'Catatan')->type('textarea'),
            Field::make('approver_name', 'Diproses oleh')->value(fn ($m) => $m->approver?->name),
            Field::make('approved_at', 'Disetujui')->type('datetime'),
            Field::make('rejected_reason', 'Alasan Ditolak')->type('textarea'),
            Field::make('created_at', 'Diajukan')->type('datetime'),
        ];
    }

    public function detail(Model $model): array
    {
        return parent::detail($model) + ['sections' => [
            ['title' => 'Barang Diminta', 'fields' => $model->items->map(fn ($i) => self::line(
                ($i->item?->name ?? '-') . ($i->item?->category ? ' · ' . $i->item->category->name : ''), $i->qty_requested,
                'Diminta ' . $i->qty_requested . ' · stok gudang ' . ($i->item?->stock_current ?? 0) . ($i->qty_approved !== null ? ' · disetujui ' . $i->qty_approved : '')
            ))->values()->all()],
        ]];
    }

    public function actions(): array
    {
        $m = $this->contextModel();
        $snFields = [];
        foreach ($m?->items ?? [] as $line) {
            if (strtoupper($line->item?->category?->name ?? '') !== 'ONT') continue;
            $snFields[] = Field::make('sn_' . $line->id, 'SN ' . ($line->item?->name ?? 'barang') . ' (' . $line->qty_requested . ' unit)')
                ->type('textarea')->required()->max(2000)->help('Pisahkan dengan koma, harus tersedia di gudang');
        }
        return [
            Action::make('approve', 'Setujui')->route('gudang.requests.approve')->icon('fa-check')->tone('success')
                ->visible(fn ($m) => $m && $m->status === 'pending')
                ->fields(array_merge($snFields, [Field::make('notes', 'Catatan')->type('textarea')->max(500)]))
                ->input(function ($m, $d) {
                    $approved = $sns = [];
                    foreach ($m->items as $line) {
                        $approved[$line->id] = (int) $line->qty_requested;
                        if (!empty($d['sn_' . $line->id])) $sns[$line->id] = $d['sn_' . $line->id];
                    }
                    return ['approved' => $approved, 'sns' => $sns];
                })
                ->confirm('Setujui permintaan & serahkan semua barang yang diminta ke teknisi?'),
            Action::make('reject', 'Tolak')->route('gudang.requests.reject')->icon('fa-xmark')->tone('danger')
                ->visible(fn ($m) => $m && $m->status === 'pending')
                ->fields([Field::make('rejected_reason', 'Alasan Penolakan')->type('textarea')->required()->max(500)]),
        ];
    }
}
