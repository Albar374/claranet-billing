<?php

namespace App\AppModules\Kemitraan;

use App\AppModules\Field;
use App\AppModules\Pelanggan\TroubleTicketModule;
use App\Models\Reseller;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Kemitraan → Tiket Gangguan (KemitraanController::complaintTickets): tiket non-pemasangan milik
 * reseller (semua status), filter reseller/status/prioritas. Tiket dibuat reseller dari portalnya,
 * jadi di sini tanpa tambah; ubah/hapus & aksi lewat route tickets.* yang sama dengan tiket ISP.
 */
class ResellerComplaintTicketModule extends TroubleTicketModule
{
    public function key(): string { return 'kemitraan-complaint-tickets'; }
    public function menuRoutes(): array { return ['kemitraan.complaint-tickets']; }
    public function title(): string { return 'Tiket Gangguan Reseller'; }
    public function icon(): string { return 'fa-ticket'; }

    public function query(User $user, Request $request): Builder
    {
        $sr = safe_reseller_ids();
        $q = self::ticketQuery()
            ->with(['customer.package', 'customer.zone', 'reseller', 'complaintType', 'technicians', 'createdBy', 'resolvedBy'])
            ->where(fn ($w) => $w->whereNull('type')->orWhere('type', '!=', 'pemasangan'))
            ->whereNotNull('reseller_id')
            ->when($sr !== null, fn ($q) => $q->whereIn('reseller_id', $sr));

        // Web: nomor tiket, judul, nama pelanggan.
        if (($s = $this->takeSearch($request)) !== '') {
            $q->where(fn ($w) => $w->where('ticket_number', 'like', "%{$s}%")->orWhere('title', 'like', "%{$s}%")
                ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$s}%")));
        }

        return $q;
    }

    public function filters(): array
    {
        return [
            Field::make('reseller_id', 'Reseller')->type('select')
                ->options(fn () => Reseller::safeMode()->orderBy('name')->pluck('name', 'id')->all()),
            Field::make('status', 'Status')->type('select')->options(self::TICKET_STATUS),
            $this->priorityFilter(),
        ];
    }

    public function row(Model $model): array
    {
        $row = parent::row($model);
        $row['meta'] = trim(($model->reseller?->name ? $model->reseller->name . ' · ' : '') . $row['meta']);
        return $row;
    }

    public function detailFields(): array
    {
        $f = parent::detailFields();
        array_splice($f, 2, 0, [Field::make('reseller', 'Reseller')->value(fn ($m) => $m->reseller?->name)]);
        return $f;
    }

    /** Form edit saja (field pelanggan tidak diubah dari sini). */
    public function formFields(): array
    {
        return array_values(array_map(fn (Field $f) => $f->on('edit'), array_filter(parent::formFields(),
            fn (Field $f) => !in_array($f->key(), ['auto_assign', 'send_notification'], true))));
    }

    public function routes(): array
    {
        return ['update' => 'tickets.update', 'destroy' => 'tickets.destroy'];
    }

    /** Form edit web mengirim reseller_id; tanpa itu TicketController::update meng-null-kan reseller tiket. */
    public function extraInput(string $mode, ?Model $model, array $data): array
    {
        return $mode === 'edit' && $model ? ['reseller_id' => $model->reseller_id] : [];
    }

    /** Tiket yang sudah ditutup hanya bisa dilihat/dihapus. */
    public function allows(string $ability, Model $m): bool
    {
        return $ability === 'delete' || $m->closed_at === null;
    }
}
