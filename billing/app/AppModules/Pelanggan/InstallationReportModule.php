<?php

namespace App\AppModules\Pelanggan;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Tiket Selesai → Pemasangan Selesai (TicketController::reportInstallation). Read-only:
 * daftar tiket pemasangan yang sudah ditutup + filter teknisi/zona/tanggal, aksi buka kembali.
 */
class InstallationReportModule extends TicketBase
{
    public function key(): string { return 'installation-reports'; }
    public function menuRoutes(): array { return ['reports.installation']; }
    public function title(): string { return 'Pemasangan Selesai'; }
    public function icon(): string { return 'fa-screwdriver-wrench'; }

    public function query(User $user, Request $request): Builder
    {
        $q = self::ticketQuery()
            ->with(['prospect.package', 'prospect.zone', 'technicians', 'createdBy', 'customer'])
            ->where('type', 'pemasangan')
            ->whereNotNull('closed_at')
            ->whereNull('reseller_id');
        if (($s = $this->takeSearch($request)) !== '') {
            $q->where(fn ($w) => $w->where('ticket_number', 'like', "%{$s}%")
                ->orWhereHas('prospect', fn ($p) => $p->where('name', 'like', "%{$s}%")));
        }

        return $q;
    }

    public function searchable(): array { return ['ticket_number', 'prospect.name']; }
    public function defaultSort(): array { return ['closed_at', 'desc']; }
    public function sortable(): array { return ['closed_at' => 'Tanggal ditutup', 'created_at' => 'Tanggal dibuat']; }

    public function filters(): array
    {
        return [
            $this->technicianFilter(),
            Field::make('zone_id', 'Zona')->type('select')
                ->options(fn () => Zone::where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                ->apply(fn ($q, $v) => $q->whereHas('prospect', fn ($p) => $p->where('zone_id', $v))),
            ...$this->closedDateFilters(),
        ];
    }

    public function actions(): array
    {
        return [
            Action::make('reopen', 'Buka Kembali')->route('installation-tickets.reopen')->icon('fa-rotate-left')->tone('warning')
                ->confirm('Buka kembali tiket ini? Tiket kembali ke daftar Tiket Pemasangan (status Selesai).'),
        ];
    }
}
