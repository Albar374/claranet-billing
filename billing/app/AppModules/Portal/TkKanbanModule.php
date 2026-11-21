<?php

namespace App\AppModules\Portal;

use App\AppModules\Action;
use App\AppModules\Field;
use App\AppModules\Reseller\Support\KanbanSupport;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Teknisi → Papan Tugas (TeknisiKanbanController, route `teknisi.kanban`).
 *
 * Papan native = daftar tiket gangguan + pemasangan yang DITUGASKAN ke teknisi ini (scope sama dengan
 * TeknisiTicketBase: pivot ticket_technicians, teknisi mitra hanya tiket reseller-nya, gabung DB A & B)
 * dengan chip "Tahap" (Ditugaskan / Dikerjakan / Selesai / Ditutup N hari, jumlah di label) + ringkasan.
 * Aksi:
 *  - "Mulai Kerjakan" (ditugaskan → dikerjakan) → POST teknisi.kanban.move {to: dikerjakan} (cadangan:
 *    teknisi.tickets.start bila route papan belum ada).
 *  - "Selesaikan" (dikerjakan → selesai) = form penyelesaian yang sudah ada (teknisi.tickets.close —
 *    syarat foto/redaman/jenis gangguan divalidasi web), bukan pindah langsung (papan web: need_form).
 *  - Form lapangan per jenis tiket (progress, foto, ODP, barang, redaman, jenis perbaikan, ganti perangkat)
 *    dipinjam dari TkComplaintModule / TkInstallationModule dengan syarat jenis tiket.
 */
class TkKanbanModule extends TeknisiTicketBase
{
    use KanbanSupport;

    public function key(): string { return 'tk-kanban'; }
    public function menuRoutes(): array { return ['teknisi.kanban']; }
    public function title(): string { return $this->menuItem()['label'] ?? 'Papan Tugas'; }
    public function icon(): string { return $this->menuItem()['icon'] ?? 'fa-table-columns'; }
    protected function ticketType(): string { return 'gangguan'; } // tidak dipakai — query() memuat kedua jenis

    private ?array $countsCache = null;
    private ?array $actionsCache = null;

    private function closedDays(): int
    {
        $v = $this->request ? $this->filterValue($this->request, 'closed_days') : null;
        return is_numeric($v) ? max(0, min(30, (int) $v)) : 3;
    }

    /** Query dasar: tiket yang ditugaskan ke user ini (+ scope reseller teknisi mitra), tahap papan. */
    private function baseQuery(User $user): Builder
    {
        $q = Ticket::query()
            ->whereIn('tickets.id', fn ($s) => $s->select('ticket_id')->from('ticket_technicians')->where('user_id', $user->id));
        $rid = self::resellerIdOf($user);
        if ($rid !== null) $q->where('tickets.reseller_id', $rid);
        return self::boardScope($q, $this->closedDays());
    }

    public function query(User $user, Request $request): Builder
    {
        return self::withRank($this->baseQuery($user))
            ->with(['customer.package', 'customer.zone', 'customer.odp', 'prospect.package', 'prospect.zone', 'prospect.odp',
                'technicians', 'complaintType', 'repairTypes', 'odp']);
    }

    public function searchable(): array { return ['ticket_number', 'title', 'customer.name', 'prospect.name']; }
    public function defaultSort(): array { return ['kanban_rank', 'asc']; }
    public function sortable(): array { return ['kanban_rank' => 'Tahap & prioritas', 'created_at' => 'Tanggal dibuat']; }

    private function counts(): array
    {
        if ($this->countsCache !== null || !$this->user) return $this->countsCache ?? [];
        $user = $this->user;
        return $this->countsCache = $this->stageCounts(fn () => $this->baseQuery($user), $this->companies($user));
    }

    /** Tahap yang relevan untuk teknisi (antrian = belum ada teknisi → tidak pernah muncul di sini). */
    private const TK_STAGES = ['ditugaskan', 'dikerjakan', 'selesai', 'ditutup'];

    public function filters(): array
    {
        return [
            Field::make('stage', 'Tahap')->type('select')
                ->options(function () {
                    $c = $this->user ? $this->counts() : null;
                    return array_intersect_key(self::stageOptions($c ?: null), array_flip(self::TK_STAGES));
                })
                ->apply(fn ($q, $v) => self::stageScope($q, (string) $v)),
            Field::make('type', 'Jenis')->type('select')->options(['gangguan' => 'Gangguan', 'pemasangan' => 'Pemasangan'])
                ->apply(fn ($q, $v) => $q->where('tickets.type', $v)),
            Field::make('priority', 'Prioritas')->type('select')->options(self::PRIORITY)
                ->apply(fn ($q, $v) => $q->where('tickets.priority', $v)),
            Field::make('only_overdue', 'Hanya terlambat (SLA)')->type('toggle')
                ->apply(fn ($q, $v) => filter_var($v, FILTER_VALIDATE_BOOLEAN) ? self::overdueScope($q) : $q),
            // Dibaca di baseQuery() (batas tahap Ditutup), bukan where tambahan.
            Field::make('closed_days', 'Ditutup')->type('select')->default('3')
                ->options(['0' => 'Sembunyikan', '3' => '3 hari terakhir', '7' => '7 hari terakhir', '30' => '30 hari terakhir'])
                ->apply(fn ($q) => $q),
        ];
    }

    /** Dijalankan engine per koneksi (A & B) lalu dijumlah — jadi hitung dari koneksi aktif saja. */
    public function listSummary(Builder $q, User $user): array
    {
        $c = $this->stageCounts(fn () => $this->baseQuery($user));
        $out = [];
        foreach (['ditugaskan', 'dikerjakan', 'selesai'] as $s) {
            $out[] = ['label' => self::stageLabel($s), 'value' => $c[$s] ?? 0, 'type' => 'number', 'tone' => self::kanbanStages()[$s]['tone']];
        }
        $out[] = ['label' => 'Terlambat', 'value' => $c['overdue'] ?? 0, 'type' => 'number', 'tone' => ($c['overdue'] ?? 0) > 0 ? 'danger' : 'neutral'];
        return $out;
    }

    public function row(Model $model): array
    {
        $row = $this->kanbanRow($model);
        $party = self::partyOf($model);
        if ($party?->address) $row['meta'] = trim($row['meta'] . ' · ' . $party->address, ' ·');
        return $row;
    }

    public function listFields(): array
    {
        return [
            Field::make('ticket_number', 'No. Tiket'),
            Field::make('title', 'Judul'),
            Field::make('party', 'Pelanggan')->value(fn ($m) => self::party($m)),
            Field::make('kanban_stage', 'Tahap')->value(fn ($m) => self::stageLabel(self::stageOfTicket($m))),
            Field::make('priority', 'Prioritas')->type('select')->options(self::PRIORITY)->badge(self::PRIORITY_TONE),
        ];
    }

    public function detailFields(): array
    {
        $fields = parent::detailFields();
        // Setelah No. Tiket & Judul: Tahap, Jenis, Umur; lalu info khusus jenis tiket.
        array_splice($fields, 2, 0, self::kanbanFields());
        $fields[] = Field::make('complaint_type', 'Jenis Gangguan')->value(fn ($m) => $m->type === 'gangguan' ? $m->complaintType?->name : null);
        $fields[] = Field::make('odp', 'ODP')->value(fn ($m) => $m->odp?->name ?? $m->customer?->odp?->name ?? $m->prospect?->odp?->name);
        $fields[] = Field::make('technician_rx', 'Redaman (dBm)')->type('number');
        return $fields;
    }

    public function detail(Model $model): array
    {
        $out = parent::detail($model);
        // Progress terbaru dulu (papan) menggantikan section "Progres" urut lama.
        $out['sections'] = array_values(array_filter($out['sections'] ?? [], fn ($s) => ($s['title'] ?? '') !== 'Progres'));
        array_unshift($out['sections'], self::progressSection($model));
        return $out;
    }

    // ── Aksi ─────────────────────────────────────────────────────────────────
    public function actions(): array
    {
        if ($this->actionsCache !== null) return $this->actionsCache;

        $start = \Illuminate\Support\Facades\Route::has('teknisi.kanban.move')
            ? Action::make('start', 'Mulai Kerjakan')->route('teknisi.kanban.move')->input(fn ($m, $d) => ['to' => 'dikerjakan'])
            : Action::make('start', 'Mulai Kerjakan')->route('teknisi.tickets.start');
        $start->icon('fa-person-walking-arrow-right')->tone('primary')
            ->visible(fn ($m, $u = null) => self::canMove($m, $u ?? $this->user, 'teknisi', ['ditugaskan'], 'dikerjakan'))
            ->confirm('Mulai mengerjakan tiket ini? Mitra akan diberi tahu bahwa Anda menuju lokasi.');

        $finish = Action::make('close', 'Selesaikan')->route('teknisi.tickets.close')->icon('fa-circle-check')->tone('success')
            // Tiket ISP (tanpa reseller) tidak punya "Mulai Kerjakan" (startTicket khusus mitra) → boleh langsung dari Ditugaskan.
            ->visible(fn ($m) => $m && $m->resolved_at === null && $m->closed_at === null
                && (self::stageOfTicket($m) === 'dikerjakan' || (!$m->reseller_id && $m->status === 'open')))
            ->confirm('Tandai tiket ini selesai? Pastikan foto/redaman/barang sudah diisi. Mitra akan mengecek hasilnya.');

        $out = ['start' => $start];
        foreach ($this->typeActions() as $key => $a) $out[$key] = $a;
        $out['close'] = $finish;

        return $this->actionsCache = array_values($out);
    }

    /**
     * Aksi form lapangan dari modul tiket per jenis (tanpa start/close — diganti aksi papan). Aksi dengan
     * key sama di kedua modul (progress, set-odp, items) digabung: syarat tampil mengikuti jenis tiket.
     * @return array<string, Action>
     */
    private function typeActions(): array
    {
        $sources = ['gangguan' => new TkComplaintModule(), 'pemasangan' => new TkInstallationModule()];
        $byKey = [];
        foreach ($sources as $type => $mod) {
            if ($this->user && $this->request) $mod->bind($this->user, $this->request);
            foreach ($mod->actions() as $a) {
                if (in_array($a->key(), ['start', 'close'], true)) continue;
                $byKey[$a->key()]['action'] ??= $a;
                $byKey[$a->key()]['visible'][$type] = self::visibleOf($a);
            }
        }
        $out = [];
        foreach ($byKey as $key => $entry) {
            $checks = $entry['visible'];
            $out[$key] = $entry['action']->visible(function ($m, $u = null) use ($checks) {
                if (!$m || !array_key_exists($m->type, $checks)) return false;
                $fn = $checks[$m->type];
                return $fn ? (bool) $fn($m, $u) : true;
            });
        }
        return $out;
    }

    /** Syarat tampil asli aksi (null = selalu). */
    private static function visibleOf(Action $a): ?\Closure
    {
        return (fn () => $this->visibleUsing)->call($a);
    }

    public function options(string $field, string $q): array
    {
        return parent::options($field, $q);
    }
}
