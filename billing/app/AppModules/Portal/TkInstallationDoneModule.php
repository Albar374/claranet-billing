<?php

namespace App\AppModules\Portal;

use App\AppModules\ContractActions;
use App\AppModules\Field;

/**
 * Teknisi → Laporan → Pemasangan Selesai (installationTicketsDone: pemasangan sudah ditutup admin).
 * Hanya baca; filter tanggal ditutup. Kontrak berlangganan yang belum ditandatangani tetap bisa
 * dibuka/dikirim ulang (fitur kontrak aktif).
 */
class TkInstallationDoneModule extends TeknisiTicketBase
{
    use ContractActions;

    public function key(): string { return 'tk-installation-done'; }
    public function menuRoutes(): array { return ['teknisi.tickets.installation.done']; }
    public function title(): string { return 'Pemasangan Selesai'; }
    public function icon(): string { return 'fa-circle-check'; }
    protected function ticketType(): string { return 'pemasangan'; }
    protected function ticketStatus(): string { return 'closed'; }

    public function sortable(): array { return ['created_at' => 'Terbaru', 'closed_at' => 'Tanggal ditutup']; }

    public function filters(): array
    {
        return [
            Field::make('date_from', 'Ditutup dari')->type('date')->apply(fn ($q, $v) => $q->whereDate('tickets.closed_at', '>=', $v)),
            Field::make('date_to', 'Ditutup sampai')->type('date')->apply(fn ($q, $v) => $q->whereDate('tickets.closed_at', '<=', $v)),
        ];
    }

    public function detailFields(): array
    {
        $fields = parent::detailFields();
        array_splice($fields, 11, 0, [Field::make('technician_rx', 'Redaman (dBm)')->type('number')]);
        return array_merge($fields, $this->contractFields());
    }

    public function actions(): array
    {
        return $this->contractActions('teknisi.tickets.contract.open', 'teknisi.tickets.contract.send');
    }
}
