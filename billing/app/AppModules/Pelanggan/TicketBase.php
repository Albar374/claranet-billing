<?php

namespace App\AppModules\Pelanggan;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\Ticket;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Basis modul tabel `tickets` (gangguan, pemasangan, survei, laporan selesai): baris, detail
 * (pelanggan/calon pelanggan, teknisi, progres), opsi teknisi & aksi umum.
 */
abstract class TicketBase extends PelangganModule
{
    public const TYPES = ['pemasangan' => 'Pemasangan', 'survei' => 'Survei', 'gangguan' => 'Gangguan'];

    /** Nama pihak tiket: pelanggan (hasil aktivasi) atau calon pelanggan. */
    protected static function party(Model $t): ?string
    {
        if ($t->customer) return $t->customer->name . ' (' . $t->customer->customer_id . ')';
        return $t->prospect?->name;
    }

    /** Pencarian TicketController: nomor/judul (+deskripsi), pelanggan, calon pelanggan, teknisi. */
    protected function applyTicketSearch(Builder $q, string $s, bool $description = false, bool $customer = true, bool $prospect = true, bool $technician = true): void
    {
        if ($s === '') return;
        $q->where(function ($w) use ($s, $description, $customer, $prospect, $technician) {
            $w->where('ticket_number', 'like', "%{$s}%")->orWhere('title', 'like', "%{$s}%");
            if ($description) $w->orWhere('description', 'like', "%{$s}%");
            if ($prospect) $w->orWhereHas('prospect', fn ($p) => $p->where('name', 'like', "%{$s}%")->orWhere('whatsapp', 'like', "%{$s}%"));
            if ($customer) $w->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$s}%")
                ->orWhere('customer_id', 'like', "%{$s}%")->orWhere('whatsapp', 'like', "%{$s}%"));
            if ($technician) $w->orWhereHas('technicians', fn ($t) => $t->where('users.name', 'like', "%{$s}%"));
        });
    }

    /** Teknisi tiket ditugaskan ke user (portal teknisi = hanya tiket sendiri). */
    protected function scopeTechnician(Builder $q, $user): void
    {
        if ($this->isTechnician($user)) {
            $q->whereHas('technicians', fn ($t) => $t->where('users.id', $user->id));
        }
    }

    public function searchable(): array { return ['ticket_number', 'title']; }
    public function defaultSort(): array { return ['created_at', 'desc']; }
    public function sortable(): array { return ['created_at' => 'Terbaru', 'priority' => 'Prioritas', 'ticket_number' => 'No. Tiket']; }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->ticket_number . ' · ' . $model->title,
            'subtitle' => self::party($model),
            'badge'    => ['label' => self::TICKET_STATUS[$model->status] ?? (string) $model->status, 'tone' => self::TICKET_STATUS_TONE[$model->status] ?? 'neutral'],
            'meta'     => collect([
                self::PRIORITY[$model->priority] ?? null,
                'Teknisi: ' . self::names($model->technicians),
                Field::formatDate($model->created_at),
            ])->filter()->implode(' · '),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('ticket_number', 'No. Tiket'),
            Field::make('title', 'Judul'),
            Field::make('party', 'Pelanggan')->value(fn ($m) => self::party($m)),
            Field::make('priority', 'Prioritas')->type('select')->options(self::PRIORITY)->badge(self::PRIORITY_TONE),
            Field::make('status', 'Status')->type('select')->options(self::TICKET_STATUS)->badge(self::TICKET_STATUS_TONE),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('ticket_number', 'No. Tiket'),
            Field::make('title', 'Judul'),
            Field::make('status', 'Status')->type('select')->options(self::TICKET_STATUS)->badge(self::TICKET_STATUS_TONE),
            Field::make('priority', 'Prioritas')->type('select')->options(self::PRIORITY)->badge(self::PRIORITY_TONE),
            Field::make('complaint_type', 'Jenis Gangguan')->value(fn ($m) => $m->complaintType?->name),
            Field::make('party', 'Pelanggan')->value(fn ($m) => self::party($m)),
            Field::make('party_phone', 'WhatsApp')->type('phone')->value(fn ($m) => $m->customer?->whatsapp ?? $m->prospect?->whatsapp),
            Field::make('party_address', 'Alamat')->type('textarea')->value(fn ($m) => $m->customer?->address ?? $m->prospect?->address),
            Field::make('party_package', 'Paket')->value(fn ($m) => ($m->customer?->package ?? $m->prospect?->package)?->name),
            Field::make('party_zone', 'Zona')->value(fn ($m) => ($m->customer?->zone ?? $m->prospect?->zone)?->name),
            Field::make('technicians', 'Teknisi')->value(fn ($m) => self::names($m->technicians)),
            Field::make('description', 'Deskripsi')->type('textarea'),
            Field::make('technician_notes', 'Catatan Teknisi')->type('textarea'),
            Field::make('created_by_name', 'Dibuat oleh')->value(fn ($m) => $m->createdBy?->name),
            Field::make('created_at', 'Dibuat')->type('datetime'),
            Field::make('resolved_at', 'Diselesaikan')->type('datetime'),
            Field::make('resolved_by_name', 'Diselesaikan oleh')->value(fn ($m) => $m->resolvedBy?->name),
            Field::make('closed_at', 'Ditutup')->type('datetime'),
        ];
    }

    public function detail(Model $model): array
    {
        $model->loadMissing(['customer.package', 'customer.zone', 'prospect.package', 'prospect.zone', 'technicians', 'complaintType', 'createdBy', 'resolvedBy', 'progresses']);
        $out = parent::detail($model);
        $out['sections'] = [
            ['title' => 'Progres', 'fields' => $model->progresses->map(fn ($p) => self::line(
                Field::formatDate($p->created_at) . ' · ' . ($p->actor_name ?: '-'), $p->message
            ))->values()->all()],
        ];

        return $out;
    }

    protected function priorityFilter(): Field
    {
        return Field::make('priority', 'Prioritas')->type('select')->options(self::PRIORITY);
    }

    protected function technicianFilter(): Field
    {
        return Field::make('technician_id', 'Teknisi')->type('select')->options($this->technicianOptions())
            ->apply(fn ($q, $v) => $q->whereHas('technicians', fn ($t) => $t->where('users.id', $v)));
    }

    /** Filter tanggal ditutup dari/sampai (laporan selesai). */
    protected function closedDateFilters(): array
    {
        return [
            Field::make('date_from', 'Ditutup dari')->type('date')->apply(fn ($q, $v) => $q->whereDate('closed_at', '>=', $v)),
            Field::make('date_to', 'Ditutup sampai')->type('date')->apply(fn ($q, $v) => $q->whereDate('closed_at', '<=', $v)),
        ];
    }

    /** Aksi teknisi: PUT {prefix}.technicians (installation/survey). */
    protected function technicianAction(string $route): Action
    {
        return Action::make('technicians', 'Atur Teknisi')->route($route)->method('PUT')->icon('fa-user-gear')->tone('primary')
            ->fields([Field::make('technician_ids', 'Teknisi')->type('multiselect')->options($this->technicianOptions())])
            ->input(fn ($m, $data) => array_key_exists('technician_ids', $data) ? [] : ['technician_ids' => $m->technicians->pluck('id')->all()]);
    }

    /**
     * Ubah status cepat lewat {prefix}.update (PUT). Validasi admin web mewajibkan judul & prioritas,
     * jadi nilai saat ini ikut dikirim; tanpa technician_ids → penugasan teknisi tidak disentuh.
     */
    protected function statusAction(string $route): Action
    {
        return Action::make('status', 'Ubah Status')->route($route)->method('PUT')->icon('fa-arrows-rotate')->tone('primary')
            ->fields([
                Field::make('status', 'Status')->type('select')->required()->options(self::TICKET_STATUS),
                Field::make('technician_notes', 'Catatan Teknisi')->type('textarea'),
            ])
            ->input(fn ($m, $data) => [
                'title'            => $m->title,
                'priority'         => $m->priority ?: 'medium',
                'description'      => $m->description,
                'technician_notes' => array_key_exists('technician_notes', $data) ? $data['technician_notes'] : $m->technician_notes,
            ]);
    }

    protected function notifyActions(string $prefix): array
    {
        return [
            Action::make('notify-tech', 'Kirim WA Teknisi')->route($prefix . '.notify-tech')->icon('fa-whatsapp')->tone('neutral')
                ->confirm('Kirim notifikasi WhatsApp ke teknisi tiket ini?'),
            Action::make('notify-customer', 'Kirim WA Pelanggan')->route($prefix . '.notify-customer')->icon('fa-whatsapp')->tone('neutral')
                ->confirm('Kirim notifikasi WhatsApp ke pelanggan tiket ini?'),
        ];
    }

    protected static function ticketQuery(): Builder
    {
        return Ticket::query();
    }
}
