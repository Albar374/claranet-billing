<?php

namespace App\AppModules\Pelanggan;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\ComplaintType;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Tiket Selesai → Gangguan Selesai (TicketController::reportTrouble). Read-only:
 * tiket non-pemasangan yang sudah ditutup + filter, aksi buka kembali.
 */
class TroubleReportModule extends TicketBase
{
    public function key(): string { return 'trouble-reports'; }
    public function menuRoutes(): array { return ['reports.trouble']; }
    public function title(): string { return 'Gangguan Selesai'; }
    public function icon(): string { return 'fa-triangle-exclamation'; }

    public function query(User $user, Request $request): Builder
    {
        $q = self::ticketQuery()
            ->with(['customer', 'technicians', 'complaintType', 'createdBy'])
            ->where(fn ($w) => $w->whereNull('type')->orWhere('type', '!=', 'pemasangan'))
            ->whereNotNull('closed_at')
            ->whereNull('reseller_id');
        if (($s = $this->takeSearch($request)) !== '') {
            $q->where(fn ($w) => $w->where('ticket_number', 'like', "%{$s}%")->orWhere('title', 'like', "%{$s}%")
                ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$s}%")));
        }

        return $q;
    }

    public function searchable(): array { return ['ticket_number', 'title', 'customer.name']; }
    public function defaultSort(): array { return ['closed_at', 'desc']; }
    public function sortable(): array { return ['closed_at' => 'Tanggal ditutup', 'created_at' => 'Tanggal dibuat', 'priority' => 'Prioritas']; }

    public function filters(): array
    {
        return [
            Field::make('status', 'Status')->type('select')->options(self::TICKET_STATUS),
            $this->priorityFilter(),
            Field::make('complaint_type_id', 'Jenis Gangguan')->type('select')
                ->options(fn () => ComplaintType::where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()),
            $this->technicianFilter(),
            ...$this->closedDateFilters(),
        ];
    }

    public function actions(): array
    {
        return [
            Action::make('reopen', 'Buka Kembali')->route('tickets.reopen')->icon('fa-rotate-left')->tone('warning')
                ->confirm('Buka kembali tiket ini? Tiket kembali ke daftar Tiket Gangguan (status Selesai).'),
        ];
    }
}
