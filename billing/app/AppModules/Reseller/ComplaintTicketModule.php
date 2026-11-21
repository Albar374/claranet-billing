<?php

namespace App\AppModules\Reseller;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\ComplaintType;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Portal Reseller → Tiket Gangguan (ResellerPortalController::ticketsComplaint/showTicket).
 * Tiket reseller tipe gangguan; cari no. tiket / judul / nama pelanggan, filter open/closed.
 * Tambah (complaintStore), ubah status & teknisi (complaintUpdate, PUT), tutup, tambah progress.
 * Ubah/tutup hanya untuk tiket yang dibuat reseller ini sendiri (aturan web).
 */
class ComplaintTicketModule extends ResellerModule
{
    public const STATUS = ['open' => 'Open', 'in_progress' => 'In Progress', 'resolved' => 'Selesai', 'closed' => 'Ditutup'];
    public const TONE = ['open' => 'warning', 'in_progress' => 'info', 'resolved' => 'success', 'closed' => 'neutral'];
    public const PRIORITY = ['low' => 'Rendah', 'medium' => 'Sedang', 'high' => 'Tinggi', 'critical' => 'Kritis'];

    public function key(): string { return 'reseller-complaint-tickets'; }
    public function menuRoutes(): array { return ['reseller.tickets.complaint']; }
    public function title(): string { return 'Tiket Gangguan'; }
    public function icon(): string { return 'fa-triangle-exclamation'; }

    protected function ticketType(): string { return 'gangguan'; }

    public function query(User $user, Request $request): Builder
    {
        $q = Ticket::with(['customer', 'complaintType', 'technicians'])
            ->where('reseller_id', $this->rid($user))->where('type', $this->ticketType());
        if (($s = $this->takeSearch($request)) !== '') {
            $q->where(fn ($w) => $w->where('ticket_number', 'like', "%{$s}%")->orWhere('title', 'like', "%{$s}%")
                ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$s}%")));
        }
        return $q->latest();
    }

    public function searchable(): array { return ['ticket_number']; }

    public function filters(): array
    {
        return [
            Field::make('status', 'Status')->type('select')->options(['open' => 'Belum ditutup', 'closed' => 'Ditutup'])
                ->apply(fn ($q, $v) => $v === 'closed' ? $q->whereNotNull('closed_at') : $q->whereNull('closed_at')),
        ];
    }

    protected function subject(Model $m): ?string
    {
        return $m->customer?->name;
    }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => $m->ticket_number . ' — ' . $m->title,
            'subtitle' => collect([$this->subject($m), $m->complaintType?->name])->filter()->implode(' · ') ?: '-',
            'badge'    => ['label' => self::STATUS[$m->status] ?? ucfirst((string) $m->status), 'tone' => self::TONE[$m->status] ?? 'neutral'],
            'meta'     => collect([self::PRIORITY[$m->priority] ?? null, $m->technicians->pluck('name')->implode(', ') ?: null, Field::formatDate($m->created_at)])->filter()->implode(' · '),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('ticket_number', 'No. Tiket'),
            Field::make('title', 'Judul'),
            Field::make('status', 'Status')->type('select')->options(self::STATUS)->badge(self::TONE),
            Field::make('priority', 'Prioritas')->type('select')->options(self::PRIORITY),
            Field::make('customer', 'Pelanggan')->value(fn ($m) => $m->customer ? $m->customer->name . ' (' . $m->customer->customer_id . ')' : null),
            Field::make('complaint_type', 'Jenis Gangguan')->value(fn ($m) => $m->complaintType?->name),
            Field::make('description', 'Deskripsi')->type('textarea'),
            Field::make('technicians', 'Teknisi')->value(fn ($m) => $m->technicians->pluck('name')->implode(', ')),
            Field::make('technician_notes', 'Catatan Teknisi')->type('textarea'),
            Field::make('created_at', 'Dibuat')->type('datetime'),
            Field::make('resolved_at', 'Selesai')->type('datetime'),
            Field::make('closed_at', 'Ditutup')->type('datetime'),
        ];
    }

    public function detail(Model $m): array
    {
        $prog = $m->progresses()->get()->map(fn ($p) => self::line(
            Field::formatDate($p->created_at) . ' · ' . ($p->actor_name ?: $p->actor_type), $p->message))->all();
        return [
            'fields'   => $this->resolveFields($this->detailFields(), $m),
            'sections' => [['title' => 'Progress', 'fields' => $prog ?: [self::line('Belum ada progress', null)]]],
        ];
    }

    /**
     * Modal "Buat Tiket Gangguan" (tickets): customer_id (pelanggan aktif reseller), complaint_type_id,
     * title, description, priority, technician_ids[] (wajib bila reseller punya teknisi).
     * Edit (ticket-show): status + technician_ids[].
     */
    public function formFields(): array
    {
        return [
            Field::make('customer_id', 'Pelanggan')->type('select')->required()->remote()->on('create'),
            Field::make('complaint_type_id', 'Jenis Gangguan')->type('select')->required()->on('create')
                ->options(fn () => ComplaintType::where('is_active', true)->where('reseller_id', $this->rid())->orderBy('name')->pluck('name', 'id')->all()),
            Field::make('title', 'Judul')->required()->max(200)->on('create'),
            Field::make('description', 'Deskripsi / Keluhan')->type('textarea')->required()->max(2000)->on('create'),
            Field::make('priority', 'Prioritas')->type('select')->required()->options(self::PRIORITY)->default('medium')->on('create'),
            Field::make('status', 'Status')->type('select')->required()->options(self::STATUS)->on('edit'),
            Field::make('technician_ids', 'Teknisi')->type('multiselect')->options($this->teknisiOptions())
                ->value(fn ($m) => $m->technicians->pluck('id')->map(fn ($v) => (int) $v)->all())
                ->help('Wajib saat tambah bila Anda punya teknisi terdaftar'),
        ];
    }

    public function routes(): array
    {
        return ['store' => 'reseller.tickets.complaint.store', 'update' => 'reseller.tickets.update', 'show' => 'reseller.tickets.show'];
    }

    /** Web: edit/tutup hanya tiket gangguan buatan reseller ini. */
    public function allows(string $ability, Model $m): bool
    {
        if (in_array($ability, ['edit', 'close'], true)) {
            return (int) $m->created_by === (int) $this->user?->id && ($ability === 'edit' || $m->status !== 'closed');
        }
        return true;
    }

    public function actions(): array
    {
        return [
            Action::make('progress', 'Tambah Progress')->route('reseller.tickets.progress')->icon('fa-comment-dots')
                ->fields([Field::make('message', 'Isi Progress')->type('textarea')->required()->max(1000)]),
            Action::make('close', 'Tutup Tiket')->route('reseller.tickets.close')->icon('fa-lock')->tone('danger')
                ->confirm('Tutup tiket ini?'),
        ];
    }

    /** Pelanggan aktif reseller (dropdown modal tambah tiket). */
    public function options(string $field, string $q): array
    {
        if ($field !== 'customer_id') return [];
        return Customer::where('reseller_id', $this->rid())->where('status', 'active')
            ->when($q !== '', fn ($w) => $w->where(fn ($o) => $o->where('name', 'like', "%{$q}%")->orWhere('customer_id', 'like', "%{$q}%")))
            ->orderBy('name')->limit(50)->get(['id', 'name', 'customer_id'])
            ->map(fn ($c) => ['value' => $c->id, 'label' => $c->name . ' (' . $c->customer_id . ')'])->all();
    }
}
