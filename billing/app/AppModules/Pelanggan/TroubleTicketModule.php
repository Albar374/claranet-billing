<?php

namespace App\AppModules\Pelanggan;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\ComplaintType;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Tiket → Tiket Gangguan (TicketController::index/store/update/troubleShow).
 * Tiket aktif non-pemasangan milik ISP; teknisi hanya melihat tiket yang ditugaskan.
 * Aksi: ubah status, tambah progres, tutup (status Resolved), kirim WA teknisi/pelanggan.
 */
class TroubleTicketModule extends TicketBase
{
    public function key(): string { return 'tickets'; }
    public function menuRoutes(): array { return ['tickets.index']; }
    public function title(): string { return 'Tiket Gangguan'; }
    public function icon(): string { return 'fa-ticket'; }

    public function query(User $user, Request $request): Builder
    {
        $q = self::ticketQuery()
            ->with(['customer.package', 'customer.zone', 'technicians', 'reseller', 'complaintType', 'createdBy', 'resolvedBy'])
            ->where(fn ($q) => $q->whereNull('type')->orWhere('type', '!=', 'pemasangan'))
            ->whereNull('closed_at')
            ->whereNull('reseller_id');
        $this->scopeTechnician($q, $user);
        $this->applyTicketSearch($q, $this->takeSearch($request), description: true, prospect: false);

        return $q;
    }

    public function filters(): array
    {
        return [
            Field::make('status', 'Status')->type('select')->options(self::TICKET_STATUS),
            $this->priorityFilter(),
            Field::make('complaint_type_id', 'Jenis Gangguan')->type('select')
                ->options(fn () => ComplaintType::where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()),
            $this->technicianFilter(),
        ];
    }

    /** Input sama dengan modal tiket (tickets/index.blade.php) & form edit trouble-show. */
    public function formFields(): array
    {
        return [
            Field::make('customer_id', 'Pelanggan')->type('select')->remote()
                ->value(fn ($m) => $m->customer_id)
                ->display(fn ($v, $m) => self::customerLabel($m?->customer) ?? '-')
                ->help('Cari nama / ID / WhatsApp pelanggan'),
            Field::make('title', 'Judul')->required()->max(200),
            Field::make('complaint_type_id', 'Jenis Gangguan')->type('select')
                ->options(fn () => ComplaintType::where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()),
            Field::make('priority', 'Prioritas')->type('select')->required()->options(self::PRIORITY)->default('medium'),
            Field::make('status', 'Status')->type('select')->required()->options(self::TICKET_STATUS)->on('edit'),
            Field::make('technician_ids', 'Teknisi')->type('multiselect')->options($this->technicianOptions())
                ->value(fn ($m) => $m->technicians->pluck('id')->all()),
            Field::make('auto_assign', 'Auto-assign teknisi (beban paling sedikit)')->type('toggle')->default(false)->on('create'),
            Field::make('description', 'Deskripsi')->type('textarea'),
            Field::make('technician_notes', 'Catatan Teknisi')->type('textarea')->on('edit'),
            Field::make('photo_progress_1', 'Foto Progres 1')->type('image')->on('edit'),
            Field::make('photo_progress_2', 'Foto Progres 2')->type('image')->on('edit'),
            Field::make('send_notification', 'Kirim notifikasi WhatsApp')->type('toggle')->default(false)->on('create')
                ->help('Sama dengan tombol "Buat & Kirim Notifikasi"'),
        ];
    }

    public function routes(): array
    {
        return ['store' => 'tickets.store', 'update' => 'tickets.update', 'destroy' => 'tickets.destroy'];
    }

    public function options(string $field, string $q): array
    {
        return $field === 'customer_id' ? $this->customerOptions($q) : [];
    }

    public function actions(): array
    {
        return [
            $this->statusAction('tickets.update'),
            Action::make('progress', 'Tambah Progres')->route('tickets.progress')->icon('fa-comment-dots')->tone('primary')
                ->fields([Field::make('message', 'Isi Progres')->type('textarea')->required()->max(1000)]),
            Action::make('close', 'Tutup Tiket')->route('tickets.close')->icon('fa-circle-check')->tone('success')
                ->visible(fn ($m) => $m && $m->status === 'resolved')
                ->confirm('Tutup tiket ini dan pindahkan ke laporan gangguan?'),
            ...$this->notifyActions('tickets'),
        ];
    }
}
