<?php

namespace App\AppModules\Kemitraan;

use App\AppModules\Field;
use App\AppModules\Pelanggan\InstallationTicketModule;
use App\Models\Reseller;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Kemitraan → Tiket Pemasangan (KemitraanController::installationTickets): tiket pemasangan milik
 * reseller (semua status, termasuk ditutup), filter reseller/status. Ubah & aksi lewat route
 * installation-tickets.* yang sama dengan tiket pemasangan ISP.
 */
class ResellerInstallationTicketModule extends InstallationTicketModule
{
    public function key(): string { return 'kemitraan-installation-tickets'; }
    public function menuRoutes(): array { return ['kemitraan.installation-tickets']; }
    public function title(): string { return 'Tiket Pemasangan Reseller'; }
    public function icon(): string { return 'fa-screwdriver-wrench'; }

    public function query(User $user, Request $request): Builder
    {
        $sr = safe_reseller_ids();
        $q = self::ticketQuery()
            ->with(['prospect.package', 'prospect.zone', 'reseller', 'technicians', 'createdBy', 'customer'])
            ->where('type', 'pemasangan')
            ->whereNotNull('reseller_id')
            ->when($sr !== null, fn ($q) => $q->whereIn('reseller_id', $sr));

        // Web: nomor tiket atau nama calon pelanggan.
        if (($s = $this->takeSearch($request)) !== '') {
            $q->where(fn ($w) => $w->where('ticket_number', 'like', "%{$s}%")
                ->orWhereHas('prospect', fn ($p) => $p->where('name', 'like', "%{$s}%")));
        }

        return $q;
    }

    public function filters(): array
    {
        return [
            Field::make('reseller_id', 'Reseller')->type('select')
                ->options(fn () => Reseller::safeMode()->orderBy('name')->pluck('name', 'id')->all()),
            Field::make('status', 'Status')->type('select')->options(self::TICKET_STATUS),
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

    /** Form edit web mengirim reseller_id; tanpa itu TicketController::update meng-null-kan reseller tiket. */
    public function extraInput(string $mode, ?Model $model, array $data): array
    {
        return $mode === 'edit' && $model ? ['reseller_id' => $model->reseller_id] : [];
    }

    /** Tiket yang sudah ditutup hanya bisa dilihat (tombol ubah/aksi web tidak ada). */
    public function allows(string $ability, Model $m): bool
    {
        return $ability === 'delete' || $m->closed_at === null;
    }
}
