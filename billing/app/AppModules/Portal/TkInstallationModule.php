<?php

namespace App\AppModules\Portal;

use App\AppModules\Action;
use App\AppModules\ContractActions;
use App\AppModules\Field;

/**
 * Teknisi → Tiket Pemasangan (installationTickets: pemasangan, belum ditutup).
 * Aksi: progress, redaman (dBm), foto lapangan, set ODP, input barang, tandai selesai,
 * kontrak berlangganan (link tanda tangan / kirim WA — bila fitur kontrak aktif & pelanggan sudah dibuat).
 */
class TkInstallationModule extends TeknisiTicketBase
{
    use ContractActions;

    public function key(): string { return 'tk-installation'; }
    public function menuRoutes(): array { return ['teknisi.tickets.installation']; }
    public function title(): string { return 'Tiket Pemasangan'; }
    public function icon(): string { return 'fa-screwdriver-wrench'; }
    protected function ticketType(): string { return 'pemasangan'; }

    public function query(\App\Models\User $user, \Illuminate\Http\Request $request): \Illuminate\Database\Eloquent\Builder
    {
        return parent::query($user, $request)->with(['odp', 'prospect.odp']);
    }

    public function detailFields(): array
    {
        $fields = parent::detailFields();
        array_splice($fields, 11, 0, [
            Field::make('odp', 'ODP')->value(fn ($m) => $m->odp?->name ?? $m->prospect?->odp?->name),
            Field::make('technician_rx', 'Redaman (dBm)')->type('number'),
            Field::make('technician_rx_at', 'Redaman diinput')->type('datetime'),
        ]);
        return array_merge($fields, $this->contractFields());
    }

    public function actions(): array
    {
        return [
            $this->startAction(),
            $this->progressAction(),
            Action::make('rx', 'Input Redaman')->route('teknisi.tickets.rx')->icon('fa-signal')
                ->visible(fn ($m) => self::isOpen($m))
                ->fields([Field::make('technician_rx', 'Redaman (dBm)')->type('number')->required()->min(-50)->max(-1)
                    ->placeholder('-19.5')->help('Nilai negatif antara -50 dan -1 dBm')]),
            $this->fieldPhotosAction(),
            $this->setOdpAction(),
            $this->itemsAction(),
            $this->closeAction(),
            ...$this->contractActions('teknisi.tickets.contract.open', 'teknisi.tickets.contract.send'),
        ];
    }
}
