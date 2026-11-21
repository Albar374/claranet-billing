<?php

namespace App\AppModules\Reseller;

use App\AppModules\Action;
use App\AppModules\Field;
use App\AppModules\Reseller\Support\KanbanSupport;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Portal Reseller → Kanban Teknisi (ResellerKanbanController, route `reseller.kanban`).
 *
 * Papan native = daftar tiket gangguan + pemasangan milik reseller dengan chip "Tahap" (jumlah per tahap
 * di label) + ringkasan per tahap, urut tahap → prioritas → tertua. Ditutup hanya N hari terakhir.
 * Aksi "Pindahkan ke …" per perpindahan yang diizinkan (TicketKanban::allowedMoves 'reseller') diteruskan
 * ke POST reseller.kanban.move (JSON: to, technician_ids[], note) lewat WebProxy — validasi, progress
 * otomatis, notifikasi teknisi & 409 konflik dari service yang sama dengan papan web.
 */
class KanbanModule extends ResellerModule
{
    use KanbanSupport;

    public function key(): string { return 'reseller-kanban'; }
    public function menuRoutes(): array { return ['reseller.kanban']; }
    public function title(): string { return $this->menuItem()['label'] ?? 'Kanban Teknisi'; }
    public function icon(): string { return $this->menuItem()['icon'] ?? 'fa-table-columns'; }

    private ?array $countsCache = null;

    private function closedDays(): int
    {
        $v = $this->filterValue($this->request, 'closed_days');
        return is_numeric($v) ? max(0, min(90, (int) $v)) : 7;
    }

    /** Query dasar papan (tanpa cari/filter chip) — juga untuk hitungan per tahap. */
    private function baseQuery(?User $user = null): Builder
    {
        $q = Ticket::query()->where('tickets.reseller_id', $this->rid($user));
        return self::boardScope($q, $this->closedDays());
    }

    public function query(User $user, Request $request): Builder
    {
        return self::withRank($this->baseQuery($user))
            ->with(['customer.zone', 'prospect.zone', 'technicians', 'complaintType']);
    }

    public function defaultSort(): array { return ['kanban_rank', 'asc']; }
    public function sortable(): array { return ['kanban_rank' => 'Tahap & prioritas', 'created_at' => 'Tanggal dibuat']; }

    public function handleSearch(Builder $q, string $term): bool
    {
        $like = '%' . addcslashes($term, '%_\\') . '%';
        $q->where(fn ($w) => $w->where('tickets.ticket_number', 'like', $like)->orWhere('tickets.title', 'like', $like)
            ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $like)->orWhere('whatsapp', 'like', $like)->orWhere('customer_id', 'like', $like))
            ->orWhereHas('prospect', fn ($p) => $p->where('name', 'like', $like)->orWhere('whatsapp', 'like', $like)));
        return true;
    }

    private function counts(): array
    {
        return $this->countsCache ??= $this->stageCounts(fn () => $this->baseQuery());
    }

    public function filters(): array
    {
        return [
            Field::make('stage', 'Tahap')->type('select')
                ->options(fn () => self::stageOptions($this->user ? $this->counts() : null))
                ->apply(fn ($q, $v) => self::stageScope($q, (string) $v)),
            Field::make('type', 'Jenis')->type('select')->options(['gangguan' => 'Gangguan', 'pemasangan' => 'Pemasangan'])
                ->apply(fn ($q, $v) => $q->where('tickets.type', $v)),
            Field::make('teknisi_id', 'Teknisi')->type('select')->options(fn () => $this->user ? ($this->teknisiOptions(false))() : [])
                ->apply(fn ($q, $v) => $q->whereIn('tickets.id', fn ($s) => $s->select('ticket_id')->from('ticket_technicians')->where('user_id', (int) $v))),
            Field::make('priority', 'Prioritas')->type('select')->options(ComplaintTicketModule::PRIORITY)
                ->apply(fn ($q, $v) => $q->where('tickets.priority', $v)),
            Field::make('zone_id', 'Zona')->type('select')
                ->options(fn () => $this->user ? Zone::where('reseller_id', $this->rid())->orderBy('name')->pluck('name', 'id')->all() : [])
                ->apply(fn ($q, $v) => $q->where(fn ($w) => $w->whereHas('customer', fn ($c) => $c->where('zone_id', (int) $v))
                    ->orWhereHas('prospect', fn ($p) => $p->where('zone_id', (int) $v)))),
            Field::make('only_overdue', 'Hanya terlambat (SLA)')->type('toggle')
                ->apply(fn ($q, $v) => filter_var($v, FILTER_VALIDATE_BOOLEAN) ? self::overdueScope($q) : $q),
            // Dibaca di baseQuery() (batas tahap Ditutup), bukan sebagai where tambahan.
            Field::make('closed_days', 'Ditutup')->type('select')->default('7')
                ->options(['3' => '3 hari terakhir', '7' => '7 hari terakhir', '14' => '14 hari terakhir', '30' => '30 hari terakhir'])
                ->apply(fn ($q) => $q),
        ];
    }

    public function listSummary(Builder $q, User $user): array
    {
        $c = $this->counts();
        $out = [];
        foreach (['antrian', 'ditugaskan', 'dikerjakan', 'selesai'] as $s) {
            $out[] = ['label' => self::stageLabel($s), 'value' => $c[$s] ?? 0, 'type' => 'number', 'tone' => self::kanbanStages()[$s]['tone']];
        }
        $out[] = ['label' => 'Terlambat', 'value' => $c['overdue'] ?? 0, 'type' => 'number', 'tone' => ($c['overdue'] ?? 0) > 0 ? 'danger' : 'neutral'];
        return $out;
    }

    public function row(Model $m): array
    {
        return $this->kanbanRow($m);
    }

    public function listFields(): array
    {
        return [
            Field::make('ticket_number', 'No. Tiket'),
            Field::make('title', 'Judul'),
            Field::make('kanban_stage', 'Tahap')->value(fn ($m) => self::stageLabel(self::stageOfTicket($m))),
            Field::make('priority', 'Prioritas')->type('select')->options(ComplaintTicketModule::PRIORITY),
            Field::make('technicians', 'Teknisi')->value(fn ($m) => $m->technicians->pluck('name')->implode(', ')),
        ];
    }

    public function detailFields(): array
    {
        $p = fn ($m) => self::partyOf($m);
        return array_merge([
            Field::make('ticket_number', 'No. Tiket'),
            Field::make('title', 'Judul'),
        ], self::kanbanFields(), [
            Field::make('priority', 'Prioritas')->type('select')->options(ComplaintTicketModule::PRIORITY),
            Field::make('party', 'Pelanggan')->value(fn ($m) => $p($m)?->name),
            Field::make('party_phone', 'WhatsApp')->type('phone')->value(fn ($m) => $p($m)?->whatsapp),
            Field::make('party_address', 'Alamat')->type('textarea')->value(fn ($m) => $p($m)?->address),
            Field::make('party_zone', 'Zona')->value(fn ($m) => $p($m)?->zone?->name),
            Field::make('complaint_type', 'Jenis Gangguan')->value(fn ($m) => $m->complaintType?->name),
            Field::make('technicians', 'Teknisi')->value(fn ($m) => $m->technicians->pluck('name')->implode(', ') ?: 'Belum ditugaskan'),
            Field::make('description', 'Deskripsi')->type('textarea'),
            Field::make('technician_notes', 'Catatan Teknisi')->type('textarea'),
            Field::make('activation', 'Pelanggan')->value(fn ($m) => $m->type === 'pemasangan'
                ? (self::isActivated($m) ? 'Sudah diaktifkan' : 'Belum diaktifkan — aktifkan pelanggan sebelum menutup tiket') : null),
            Field::make('created_at', 'Dibuat')->type('datetime'),
            Field::make('resolved_at', 'Selesai')->type('datetime'),
            Field::make('closed_at', 'Ditutup')->type('datetime'),
        ]);
    }

    public function detail(Model $m): array
    {
        return [
            'fields'   => $this->resolveFields($this->detailFields(), $m),
            'sections' => [self::progressSection($m)],
        ];
    }

    // ── Aksi pindah tahap (POST reseller.kanban.move) ─────────────────────────
    private function move(string $key, string $label, array $from, string $to): Action
    {
        return Action::make($key, $label)->route('reseller.kanban.move')
            ->visible(fn ($m, $u = null) => self::canMove($m, $u ?? $this->user, 'reseller', $from, $to))
            ->input(fn ($m, $d) => ['to' => $to]);
    }

    private static function noteField(bool $required, string $label = 'Catatan'): Field
    {
        $f = Field::make('note', $label)->type('textarea')->max(1000);
        return $required ? $f->required() : $f->help('Opsional — dicatat di progress tiket');
    }

    private function teknisiField(): Field
    {
        return Field::make('technician_ids', 'Teknisi')->type('multiselect')->required()
            ->options(fn () => $this->user ? ($this->teknisiOptions())() : [])
            ->value(fn ($m) => $m->technicians->pluck('id')->map(fn ($v) => (int) $v)->all())
            ->help('Teknisi aktif milik Anda');
    }

    public function actions(): array
    {
        $installOpen = fn ($m) => $m && $m->type === 'pemasangan' && !$m->closed_at;

        return [
            $this->move('assign', 'Tugaskan Teknisi', ['antrian'], 'ditugaskan')->icon('fa-user-plus')
                ->fields([$this->teknisiField(), self::noteField(false)]),
            // Ganti teknisi = pindah ditugaskan → ditugaskan; tampil walau allowedMoves tidak memuat tahap sendiri.
            $this->move('reassign', 'Ganti Teknisi', ['ditugaskan'], 'ditugaskan')->icon('fa-user-gear')
                ->visible(fn ($m, $u = null) => $m && self::stageOfTicket($m) === 'ditugaskan' && self::movesFor($m, 'reseller', $u ?? $this->user) !== [])
                ->fields([$this->teknisiField(), self::noteField(false)]),
            $this->move('unassign', 'Kembalikan ke Antrian', ['ditugaskan'], 'antrian')->icon('fa-inbox')->tone('warning')
                ->confirm('Lepas semua teknisi dan kembalikan tiket ke Antrian?')->fields([self::noteField(false)]),
            $this->move('start', 'Tandai Dikerjakan', ['antrian', 'ditugaskan'], 'dikerjakan')->icon('fa-person-digging')
                ->fields([self::noteField(false)]),
            $this->move('return', 'Kembalikan ke Ditugaskan', ['dikerjakan'], 'ditugaskan')->icon('fa-rotate-left')->tone('warning')
                ->fields([self::noteField(true, 'Alasan dikembalikan')]),
            $this->move('reject', 'Tolak / Minta Revisi', ['selesai'], 'dikerjakan')->icon('fa-rotate-left')->tone('warning')
                ->fields([self::noteField(true, 'Yang perlu diperbaiki teknisi')]),
            $this->move('close', 'Tutup Tiket', ['selesai'], 'ditutup')->icon('fa-lock')->tone('success')
                ->confirm('Tutup tiket ini? Pastikan pekerjaan teknisi sudah dicek.')->fields([self::noteField(false)]),
            $this->move('cancel', 'Tutup Langsung / Batalkan', ['antrian', 'ditugaskan', 'dikerjakan'], 'ditutup')->icon('fa-ban')->tone('danger')
                ->fields([self::noteField(true, 'Alasan ditutup')]),
            Action::make('progress', 'Tambah Progress')->route('reseller.tickets.progress')->icon('fa-comment-dots')
                ->visible(fn ($m) => $m && !$m->closed_at && $m->status !== 'closed')
                ->fields([Field::make('message', 'Isi Progress')->type('textarea')->required()->max(1000)]),
            // Pemasangan di Selesai: aktifkan pelanggan dulu (syarat tutup) — sama dengan modul Tiket Pemasangan.
            Action::make('convert-customer', 'Aktifkan Pelanggan')->route('reseller.installation.convert-customer')->icon('fa-user-check')->tone('success')
                ->visible(fn ($m) => $installOpen($m) && $m->activated_at && $m->prospect && $m->prospect->status !== 'activated')
                ->fields([Field::make('join_date', 'Tanggal Bergabung')->type('date')->required()->default(now()->format('Y-m-d'))]),
        ];
    }
}
