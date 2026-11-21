<?php

namespace App\AppModules\Portal;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\InventoryTransaction;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Basis tiket portal teknisi (TeknisiPortalController::listTicketsSharedStaff): hanya tiket yang
 * ditugaskan ke teknisi ini (pivot ticket_technicians), per tipe & status open/closed, cari nomor/judul.
 * Teknisi milik reseller hanya tiket reseller-nya (showTicket). Selalu gabung DB A & B seperti
 * listTicketsSharedStaff (companies() = semua koneksi; id tiket DB B = "b:<id>" → konteks c=b).
 * Aksi = form di halaman detail tiket web (progress, redaman, foto lapangan, ODP, barang, selesai).
 */
abstract class TeknisiTicketBase extends TeknisiBase
{
    public const STATUS = ['open' => 'Open', 'in_progress' => 'In Progress', 'resolved' => 'Resolved', 'closed' => 'Closed'];
    public const STATUS_TONE = ['open' => 'warning', 'in_progress' => 'info', 'resolved' => 'success', 'closed' => 'neutral'];
    public const PRIORITY = ['low' => 'Low', 'medium' => 'Medium', 'high' => 'High', 'critical' => 'Critical'];
    public const PRIORITY_TONE = ['low' => 'neutral', 'medium' => 'info', 'high' => 'warning', 'critical' => 'danger'];

    /** pemasangan | gangguan | survei */
    abstract protected function ticketType(): string;

    /** open | closed */
    protected function ticketStatus(): string { return 'open'; }

    public function companies(User $user): array { return self::allConnections(); }

    public function query(User $user, Request $request): Builder
    {
        $q = Ticket::query()
            ->whereIn('tickets.id', fn ($s) => $s->select('ticket_id')->from('ticket_technicians')->where('user_id', $user->id))
            ->where('tickets.type', $this->ticketType())
            ->with(['customer.package', 'customer.zone', 'prospect.package', 'prospect.zone', 'technicians', 'complaintType']);
        $this->ticketStatus() === 'open' ? $q->whereNull('tickets.closed_at') : $q->whereNotNull('tickets.closed_at');

        $rid = self::resellerIdOf($user);
        if ($rid !== null) $q->where('tickets.reseller_id', $rid);

        return $q;
    }

    public function searchable(): array { return ['ticket_number', 'title']; }
    public function defaultSort(): array { return ['created_at', 'desc']; }
    public function sortable(): array { return ['created_at' => 'Terbaru']; }

    protected static function party(Model $t): ?string
    {
        if ($t->customer) return $t->customer->name . ' (' . $t->customer->customer_id . ')';
        return $t->prospect?->name;
    }

    public function filters(): array
    {
        return [
            Field::make('priority', 'Prioritas')->type('select')->options(self::PRIORITY),
            Field::make('status', 'Status')->type('select')->options(self::STATUS),
        ];
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->ticket_number . ' · ' . $model->title,
            'subtitle' => self::party($model),
            'badge'    => self::badgeOf(self::STATUS, self::STATUS_TONE, $model->status),
            'meta'     => collect([
                self::PRIORITY[$model->priority] ?? null,
                ($model->customer ?? $model->prospect)?->address,
                Field::formatDate($this->ticketStatus() === 'closed' ? $model->closed_at : $model->created_at),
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
            Field::make('status', 'Status')->type('select')->options(self::STATUS)->badge(self::STATUS_TONE),
        ];
    }

    protected function partyFields(): array
    {
        $e = fn ($m) => $m->customer ?? $m->prospect;
        return [
            Field::make('party', 'Pelanggan')->value(fn ($m) => self::party($m)),
            Field::make('party_phone', 'WhatsApp')->type('phone')->value(fn ($m) => $e($m)?->whatsapp),
            Field::make('party_address', 'Alamat')->type('textarea')->value(fn ($m) => $e($m)?->address),
            Field::make('party_location', 'Lokasi')->type('location')->value(fn ($m) => self::latLng($e($m)?->latitude, $e($m)?->longitude)),
            Field::make('party_package', 'Paket')->value(fn ($m) => $e($m)?->package?->name),
            Field::make('party_zone', 'Zona')->value(fn ($m) => $e($m)?->zone?->name),
            Field::make('pppoe_username', 'Username PPPoE')->value(fn ($m) => $e($m)?->pppoe_username),
        ];
    }

    public function detailFields(): array
    {
        return array_merge([
            Field::make('ticket_number', 'No. Tiket'),
            Field::make('title', 'Judul'),
            Field::make('status', 'Status')->type('select')->options(self::STATUS)->badge(self::STATUS_TONE),
            Field::make('priority', 'Prioritas')->type('select')->options(self::PRIORITY)->badge(self::PRIORITY_TONE),
        ], $this->partyFields(), [
            Field::make('technicians', 'Teknisi')->value(fn ($m) => self::names($m->technicians)),
            Field::make('description', 'Deskripsi')->type('textarea'),
            Field::make('technician_notes', 'Catatan Teknisi')->type('textarea'),
            Field::make('created_at', 'Dibuat')->type('datetime'),
            Field::make('resolved_at', 'Diselesaikan')->type('datetime'),
            Field::make('closed_at', 'Ditutup')->type('datetime'),
        ], $this->photoFields());
    }

    /** Foto lapangan tiket (kolom tickets). */
    protected function photoFields(): array
    {
        $out = [];
        foreach (['photo_progress_1' => 'Foto Progress', 'photo_modem' => 'Foto Modem', 'photo_odp' => 'Foto ODP',
                     'photo_fo_power' => 'Foto Power FO', 'photo_speedtest' => 'Foto Speedtest'] as $col => $label) {
            $out[] = Field::make($col, $label)->type('image')->value(fn ($m) => self::photo($m->$col));
        }
        return $out;
    }

    public function detail(Model $model): array
    {
        $model->loadMissing(['progresses']);
        $out = parent::detail($model);
        $out['sections'] = [
            ['title' => 'Progres', 'fields' => $model->progresses->map(fn ($p) => self::line(
                Field::formatDate($p->created_at) . ' · ' . ($p->actor_name ?: '-'), $p->message
            ))->values()->all()],
            ['title' => 'Barang Terpasang', 'fields' => $this->ticketItems($model)->map(fn ($t) => self::line(
                ($t->item?->name ?? '-') . ' × ' . $t->quantity, $t->sn, ($t->sn ? 'SN ' . $t->sn . ' · ' : '') . Field::formatDate($t->created_at)
            ))->values()->all()],
        ];
        return $out;
    }

    /** Barang yang sudah diinput untuk tiket (sama dengan showTicket). */
    protected function ticketItems(Model $ticket)
    {
        if (!$ticket->customer_id && !$ticket->prospect_id) return collect();
        return InventoryTransaction::with('item')
            ->where('notes', 'like', '%' . $ticket->ticket_number . '%')
            ->where(function ($q) use ($ticket) {
                if ($ticket->customer_id) {
                    $q->orWhere(fn ($qq) => $qq->where('related_type', \App\Models\Customer::class)->where('related_id', $ticket->customer_id));
                }
                if ($ticket->prospect_id) {
                    $q->orWhere(fn ($qq) => $qq->where('related_type', \App\Models\ProspectCustomer::class)->where('related_id', $ticket->prospect_id));
                }
            })->get();
    }

    // ── Aksi (form di halaman detail tiket teknisi) ───────────────────────────
    protected static function isOpen(?Model $m): bool
    {
        return $m && $m->status !== 'closed' && $m->closed_at === null;
    }

    /** Tiket mitra: "Mulai Kerjakan" (open → in_progress + progress otomatis + kabari mitra) — teknisi.tickets.start. */
    protected function startAction(): Action
    {
        return Action::make('start', 'Mulai Kerjakan')->route('teknisi.tickets.start')->icon('fa-person-walking-arrow-right')->tone('primary')
            ->visible(fn ($m) => self::isOpen($m) && $m->reseller_id && $m->status === 'open'
                && \Illuminate\Support\Facades\Route::has('teknisi.tickets.start'))
            ->confirm('Mulai mengerjakan tiket ini? Mitra akan diberi tahu bahwa Anda menuju lokasi.');
    }

    protected function progressAction(): Action
    {
        return Action::make('progress', 'Tambah Progress')->route('teknisi.tickets.progress')->icon('fa-comment-dots')
            ->visible(fn ($m) => self::isOpen($m))
            ->fields([Field::make('message', 'Isi Progress')->type('textarea')->required()->max(1000)]);
    }

    protected function fieldPhotosAction(): Action
    {
        $f = [];
        foreach (['photo_progress_1' => 'Foto Progress', 'photo_modem' => 'Foto Modem', 'photo_odp' => 'Foto ODP',
                     'photo_fo_power' => 'Foto Power FO', 'photo_speedtest' => 'Foto Speedtest'] as $col => $label) {
            $f[] = Field::make($col, $label)->type('image')->help('Maks 5 MB');
        }
        return Action::make('field-photos', 'Foto Lapangan')->route('teknisi.tickets.field-photos')->icon('fa-camera')
            ->visible(fn ($m) => self::isOpen($m))->fields($f);
    }

    protected function setOdpAction(): Action
    {
        return Action::make('set-odp', 'Set ODP')->route('teknisi.tickets.set-odp')->icon('fa-code-branch')
            ->visible(fn ($m) => self::isOpen($m))
            ->fields([Field::make('odp_id', 'ODP')->type('select')->remote()->help('Kosongkan untuk melepas ODP')]);
    }

    /** Input barang dari Stok Saya (web: items[][id|qty|sn] — satu barang per kirim). */
    protected function itemsAction(): Action
    {
        return Action::make('items', 'Input Barang')->route('teknisi.tickets.items')->icon('fa-box')
            ->visible(fn ($m) => self::isOpen($m) && ($m->customer_id || ($m->type === 'pemasangan' && $m->prospect_id)))
            ->fields([
                self::holdingField(),
                Field::make('qty', 'Jumlah')->type('number')->required()->min(1)->default(1),
                Field::make('sn', 'Serial Number')->max(2000)->help('Wajib untuk ONT, pisahkan koma sejumlah qty'),
                Field::make('notes', 'Catatan')->type('textarea')->max(500),
            ])
            ->input(fn ($m, $d) => ['items' => [['id' => $d['item_id'] ?? null, 'qty' => $d['qty'] ?? null, 'sn' => $d['sn'] ?? null]]]);
    }

    protected function closeAction(): Action
    {
        return Action::make('close', 'Tandai Selesai')->route('teknisi.tickets.close')->icon('fa-circle-check')->tone('success')
            ->visible(fn ($m) => self::isOpen($m) && $m->resolved_at === null)
            ->confirm('Tandai tiket ini selesai? Admin yang akan menutup tiket.');
    }
}
