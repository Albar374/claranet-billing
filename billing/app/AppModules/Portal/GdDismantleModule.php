<?php

namespace App\AppModules\Portal;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\CustomerDismantle;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Gudang → Dismantle Alat (dismantle / resolveDismantleAction): dismantle pelanggan per status alat
 * (default Sedang Diproses), cari nama pelanggan. Detail = tiket dismantle; aksi terima/tolak
 * pengembalian alat untuk tiket berstatus "Menunggu Serah Gudang".
 */
class GdDismantleModule extends GudangBase
{
    public const EQUIP = ['not_taken' => 'Belum Diambil', 'in_progress' => 'Sedang Diproses', 'taken' => 'Sudah Diambil'];
    public const EQUIP_TONE = ['not_taken' => 'neutral', 'in_progress' => 'info', 'taken' => 'success'];

    public function key(): string { return 'gd-dismantle'; }
    public function menuRoutes(): array { return ['gudang.dismantle']; }
    public function title(): string { return 'Dismantle Alat'; }
    public function icon(): string { return 'fa-truck-ramp-box'; }

    public function query(User $user, Request $request): Builder
    {
        $q = CustomerDismantle::with(['customer', 'tickets.technician'])
            ->join('customers', 'customers.id', '=', 'customer_dismantles.customer_id')
            ->select('customer_dismantles.*', 'customers.name as customer_name');
        if ($this->isListing($request)) {
            $q->where('customer_dismantles.equipment_status', $this->filterValue($request, 'equipment_status') ?: 'in_progress');
        }
        if (($s = $this->takeSearch($request)) !== '') $q->where('customers.name', 'like', "%$s%");
        return $q;
    }

    public function searchable(): array { return ['customer_name']; }
    public function defaultSort(): array { return ['requested_at', 'desc']; }

    public function filters(): array
    {
        return [self::readFilter(Field::make('equipment_status', 'Status Alat')->type('select')->options(self::EQUIP)->default('in_progress'))];
    }

    private static function pendingReturn(?Model $m)
    {
        return $m?->tickets->firstWhere('status', 'pending_return');
    }

    public function row(Model $model): array
    {
        $pr = self::pendingReturn($model);
        return [
            'id'       => $model->id,
            'title'    => $model->customer_name ?? $model->customer?->name ?? '-',
            'subtitle' => collect([$model->customer?->customer_id, $model->reason_label])->filter()->implode(' · '),
            'badge'    => $pr ? ['label' => 'Menunggu Serah Gudang', 'tone' => 'warning'] : self::badgeOf(self::EQUIP, self::EQUIP_TONE, $model->equipment_status),
            'meta'     => collect([$model->total_arrears > 0 ? 'Tunggakan ' . Field::formatMoney($model->total_arrears) : null,
                $model->requested_at ? 'Dibuat ' . Field::formatDate($model->requested_at, 'date') : null])->filter()->implode(' · ') ?: null,
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('customer_name', 'Pelanggan'),
            Field::make('customer_code', 'ID Pelanggan')->value(fn ($m) => $m->customer?->customer_id),
            Field::make('customer_address', 'Alamat')->type('textarea')->value(fn ($m) => $m->customer?->address),
            Field::make('reason_label', 'Alasan'),
            Field::make('total_arrears', 'Tunggakan')->money(),
            Field::make('equipment_status', 'Status Alat')->type('select')->options(self::EQUIP)->badge(self::EQUIP_TONE),
            Field::make('notes', 'Catatan')->type('textarea'),
            Field::make('requested_at', 'Diajukan')->type('datetime'),
            Field::make('taken_at', 'Alat Diambil')->type('datetime'),
        ];
    }

    public function detail(Model $model): array
    {
        return parent::detail($model) + ['sections' => [
            ['title' => 'Tiket Dismantle', 'fields' => $model->tickets->map(fn ($t) => self::line(
                $t->ticket_number . ' · ' . ($t->status_label ?? $t->status), $t->status,
                collect([$t->technician?->name, $t->pickup_action === 'kembalikan_gudang' ? 'Kembalikan ke gudang' : ($t->pickup_action === 'stok_saya' ? 'Stok teknisi' : null),
                    $t->pickup_notes, $t->pickup_at ? 'Diambil ' . Field::formatDate($t->pickup_at) : null])->filter()->implode(' · ') ?: '-'
            ))->values()->all()],
        ]];
    }

    public function actions(): array
    {
        return [
            Action::make('resolve', 'Proses Pengembalian Alat')->route('gudang.dismantle.ticket.resolve')->icon('fa-warehouse')
                ->params(fn ($m) => [self::pendingReturn($m)?->id])
                ->visible(fn ($m) => (bool) self::pendingReturn($m))
                ->fields([
                    Field::make('resolution', 'Keputusan')->type('select')->required()->default('approved')
                        ->options(['approved' => 'Terima — alat masuk gudang', 'rejected' => 'Tolak — teknisi pilih ulang']),
                    Field::make('resolution_notes', 'Catatan')->type('textarea')->max(500),
                ]),
        ];
    }
}
