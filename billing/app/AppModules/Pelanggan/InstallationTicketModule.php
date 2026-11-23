<?php

namespace App\AppModules\Pelanggan;

use App\AppModules\Action;
use App\AppModules\ContractActions;
use App\AppModules\Field;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Tiket → Tiket Pemasangan (TicketController::installationIndex/installationShow).
 * Ubah tiket (judul/deskripsi/prioritas/status/teknisi/catatan) lewat installation-tickets.update;
 * aksi ubah status, atur teknisi, tutup, pending, kirim WA. Aktivasi layanan (data teknis
 * MikroTik/OLT + provisioning) & upload foto lapangan tetap di web.
 */
class InstallationTicketModule extends TicketBase
{
    use ContractActions;

    public function key(): string { return 'installation-tickets'; }
    public function menuRoutes(): array { return ['installation-tickets.index']; }
    public function title(): string { return 'Tiket Pemasangan'; }
    public function icon(): string { return 'fa-screwdriver-wrench'; }

    public function query(User $user, Request $request): Builder
    {
        $q = self::ticketQuery()
            ->with(['prospect.package', 'prospect.zone', 'technicians', 'reseller', 'createdBy', 'customer'])
            ->where('type', 'pemasangan')
            ->whereNull('closed_at')
            ->whereNull('reseller_id');
        $this->scopeTechnician($q, $user);
        $this->applyTicketSearch($q, $this->takeSearch($request));

        return $q;
    }

    public function filters(): array
    {
        return [
            Field::make('status', 'Status')->type('select')->options(self::TICKET_STATUS),
            Field::make('month', 'Bulan Dibuat')->type('date')->help('Pilih tanggal mana saja di bulan tsb')
                ->apply(fn ($q, $v) => $q->whereYear('created_at', substr($v, 0, 4))->whereMonth('created_at', substr($v, 5, 2))),
            $this->technicianFilter(),
        ];
    }

    public function detailFields(): array
    {
        $f = parent::detailFields();
        array_splice($f, 10, 0, [
            Field::make('prospect_pppoe', 'PPPoE Username')->value(fn ($m) => $m->customer?->pppoe_username ?? $m->prospect?->pppoe_username),
            Field::make('prospect_status', 'Status Calon Pelanggan')->type('select')->options(ProspectBase::STATUS)->value(fn ($m) => $m->prospect?->status),
            Field::make('technician_rx', 'Redaman Teknisi (dBm)')->type('number'),
            Field::make('photo_modem', 'Foto Modem/ONT')->type('image')->value(fn ($m) => $m->photo_modem ? asset('storage/' . $m->photo_modem) : null),
            Field::make('photo_odp', 'Foto ODP')->type('image')->value(fn ($m) => $m->photo_odp ? asset('storage/' . $m->photo_odp) : null),
            Field::make('photo_speedtest', 'Foto Speedtest')->type('image')->value(fn ($m) => $m->photo_speedtest ? asset('storage/' . $m->photo_speedtest) : null),
        ]);

        return array_merge($f, $this->contractFields());
    }

    /** Form edit (modal "Edit Tiket" di tickets/installation.blade.php). */
    public function formFields(): array
    {
        return [
            Field::make('title', 'Judul')->required()->max(200)->on('edit'),
            Field::make('description', 'Deskripsi')->type('textarea')->on('edit'),
            Field::make('priority', 'Prioritas')->type('select')->required()->options(self::PRIORITY)->on('edit'),
            Field::make('status', 'Status')->type('select')->required()->options(self::TICKET_STATUS)->on('edit'),
            Field::make('technician_ids', 'Teknisi')->type('multiselect')->options($this->technicianOptions())->on('edit')
                ->value(fn ($m) => $m->technicians->pluck('id')->all()),
            Field::make('technician_notes', 'Catatan Teknisi')->type('textarea')->on('edit'),
        ];
    }

    public function routes(): array
    {
        return ['update' => 'installation-tickets.update', 'destroy' => 'installation-tickets.destroy', 'show' => 'installation-tickets.show'];
    }

    public function actions(): array
    {
        return [
            $this->statusAction('installation-tickets.update'),
            $this->technicianAction('installation-tickets.technicians'),
            Action::make('close', 'Tutup Tiket')->route('installation-tickets.close')->icon('fa-circle-check')->tone('success')
                ->visible(fn ($m) => $m && $m->prospect?->status === 'activated')
                ->confirm('Tutup tiket pemasangan ini dan pindahkan ke laporan pemasangan?'),
            Action::make('pending', 'Pending Tiket')->route('installation-tickets.pending')->icon('fa-pause')->tone('warning')
                ->visible(fn ($m) => $m && $m->prospect && $m->prospect->status !== 'activated')
                ->confirm('Batalkan tiket & pindahkan calon pelanggan ke Pelanggan Pending?'),
            ...$this->notifyActions('installation-tickets'),
            ...$this->contractActions('installation-tickets.contract.open', 'installation-tickets.contract.send'),
        ];
    }
}
