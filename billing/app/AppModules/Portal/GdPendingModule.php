<?php

namespace App\AppModules\Portal;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\InventoryTransaction;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Gudang → Menunggu Persetujuan (pendingReports / approveReport / rejectReport): penyerahan teknisi
 * (rusak / perlu cek / kembalikan) yang belum disetujui/ditolak. Tolak = alasan wajib (qty kembali ke teknisi).
 */
class GdPendingModule extends GudangBase
{
    public function key(): string { return 'gd-pending'; }
    public function menuRoutes(): array { return ['gudang.reports.pending']; }
    public function title(): string { return 'Menunggu Persetujuan'; }
    public function icon(): string { return 'fa-hourglass-half'; }

    public function query(User $user, Request $request): Builder
    {
        $q = InventoryTransaction::with(['item.category', 'creator'])
            ->where(fn ($w) => $w->whereIn('type', ['damaged', 'check'])->orWhere(fn ($ww) => $ww->where('type', 'in')->where('reason', 'like', '%teknisi%')))
            ->where('related_type', User::class)
            ->whereHas('item', fn ($i) => $i->whereNull('reseller_id'))
            ->whereNull('approved_at')->whereNull('rejected_at');
        self::trxSearch($q, $this->takeSearch($request));
        return $q;
    }

    public function searchable(): array { return ['reference_number', 'sn']; }
    public function defaultSort(): array { return ['created_at', 'desc']; }

    public function row(Model $model): array
    {
        $row = $this->trxRow($model);
        if ($model->type === 'in') $row['badge'] = ['label' => 'Kembalikan', 'tone' => 'success'];
        return $row;
    }

    public function detailFields(): array
    {
        return array_merge($this->trxDetailFields(), [
            Field::make('ticket_customer', 'Pelanggan (ganti perangkat)')->value(function ($m) {
                if (!preg_match('/Ref tiket:\s*(TKT-[\w-]+)/i', (string) $m->notes, $x)) return null;
                return Ticket::with('customer')->where('ticket_number', $x[1])->first()?->customer?->name;
            }),
        ]);
    }

    public function actions(): array
    {
        return [
            Action::make('approve', 'Setujui')->route('gudang.reports.approve')->icon('fa-check')->tone('success')
                ->confirm('Setujui penyerahan barang ini?'),
            Action::make('reject', 'Tolak')->route('gudang.reports.reject')->icon('fa-xmark')->tone('danger')
                ->fields([Field::make('rejected_reason', 'Alasan Penolakan')->type('textarea')->required()->max(500)]),
        ];
    }
}
