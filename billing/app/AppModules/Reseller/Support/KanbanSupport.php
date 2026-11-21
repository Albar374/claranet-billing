<?php

namespace App\AppModules\Reseller\Support;

use App\AppModules\Field;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Helper bersama modul native Kanban Flow Teknisi Mitra (Reseller\KanbanModule & Portal\TkKanbanModule).
 *
 * Engine native tidak punya widget papan: papan = daftar + chip filter "Tahap" (jumlah per tahap di label
 * & ringkasan). Tahap diturunkan dari status tiket (tanpa nilai status baru), sama dengan
 * App\Support\TicketKanban::stageOf: antrian (open tanpa teknisi), ditugaskan (open + teknisi),
 * dikerjakan (in_progress), selesai (resolved), ditutup (closed, N hari terakhir).
 * Aturan pindah tahap & penulisan tetap di TicketKanban (lewat route move web, WebProxy); helper ini
 * hanya punya cadangan matriks bila service belum tersedia (class_exists).
 */
trait KanbanSupport
{
    /** key => [label, tone badge aplikasi, ikon] — label disamakan dengan TicketKanban::stages() bila ada. */
    protected static function kanbanStages(): array
    {
        $base = [
            'antrian'    => ['label' => 'Antrian', 'tone' => 'neutral', 'icon' => 'fa-inbox'],
            'ditugaskan' => ['label' => 'Ditugaskan', 'tone' => 'warning', 'icon' => 'fa-user-check'],
            'dikerjakan' => ['label' => 'Dikerjakan', 'tone' => 'info', 'icon' => 'fa-person-digging'],
            'selesai'    => ['label' => 'Selesai — Cek Mitra', 'tone' => 'success', 'icon' => 'fa-circle-check'],
            'ditutup'    => ['label' => 'Ditutup', 'tone' => 'neutral', 'icon' => 'fa-lock'],
        ];
        if (class_exists(\App\Support\TicketKanban::class) && method_exists(\App\Support\TicketKanban::class, 'stages')) {
            try {
                foreach ((array) \App\Support\TicketKanban::stages() as $k => $meta) {
                    if (isset($base[$k]) && is_array($meta) && !empty($meta['label'])) $base[$k]['label'] = (string) $meta['label'];
                }
            } catch (\Throwable) {
                // service belum lengkap — pakai label bawaan
            }
        }
        return $base;
    }

    protected static function stageLabel(string $stage): string
    {
        return self::kanbanStages()[$stage]['label'] ?? ucfirst($stage);
    }

    /** Tahap tiket (aturan sama dengan SQL stageScope()). */
    protected static function stageOfTicket(Model $t): string
    {
        return match ((string) $t->status) {
            'in_progress' => 'dikerjakan',
            'resolved'    => 'selesai',
            'closed'      => 'ditutup',
            default       => self::technicianCount($t) > 0 ? 'ditugaskan' : 'antrian',
        };
    }

    private static function technicianCount(Model $t): int
    {
        if ($t->relationLoaded('technicians')) return $t->technicians->count();
        $conn = $t->getConnectionName() ?: DB::getDefaultConnection();
        return (int) DB::connection($conn)->table('ticket_technicians')->where('ticket_id', $t->id)->count();
    }

    /** Batas SLA (jam) tiket open/in_progress — setting `kanban_sla_hours` (default 24). */
    protected static function slaHours(): int
    {
        try {
            $h = (int) Setting::get('kanban_sla_hours', 24);
        } catch (\Throwable) {
            $h = 24;
        }
        return $h > 0 ? $h : 24;
    }

    protected static function isOverdue(Model $t): bool
    {
        return in_array($t->status, ['open', 'in_progress'], true) && $t->created_at
            && $t->created_at->lt(now()->subHours(self::slaHours()));
    }

    /** "2h 3j" / "3j 15m" / "12m" sejak dibuat (tiket aktif) atau sampai selesai/ditutup. */
    protected static function ageLabel(Model $t): string
    {
        if (!$t->created_at) return '-';
        $end = $t->status === 'resolved' ? ($t->resolved_at ?? now()) : ($t->status === 'closed' ? ($t->closed_at ?? $t->updated_at ?? now()) : now());
        $min = max(0, (int) $t->created_at->diffInMinutes($end, true));
        if ($min >= 1440) return intdiv($min, 1440) . 'h ' . intdiv($min % 1440, 60) . 'j';
        if ($min >= 60) return intdiv($min, 60) . 'j ' . ($min % 60) . 'm';
        return $min . 'm';
    }

    protected static function typeLabel(?string $type): string
    {
        return match ($type) { 'gangguan' => 'Gangguan', 'pemasangan' => 'Pemasangan', default => ucfirst((string) $type) };
    }

    protected static function priorityLabel(?string $p): ?string
    {
        return ['low' => 'Rendah', 'medium' => 'Sedang', 'high' => 'Tinggi', 'critical' => 'Kritis'][$p] ?? null;
    }

    /** Pelanggan (gangguan) atau calon pelanggan (pemasangan). */
    protected static function partyOf(Model $t): ?Model
    {
        return $t->customer ?? $t->prospect;
    }

    /** Pemasangan: pelanggan sudah dibuat/diaktifkan (syarat tutup dari Selesai). */
    protected static function isActivated(Model $t): bool
    {
        if ($t->type !== 'pemasangan') return true;
        return (bool) $t->customer_id || ($t->prospect && $t->prospect->status === 'activated');
    }

    // ── Query ────────────────────────────────────────────────────────────────
    /** Tiket papan: gangguan + pemasangan aktif, ditambah yang ditutup dalam $closedDays hari terakhir. */
    protected static function boardScope(Builder $q, int $closedDays): Builder
    {
        $cutoff = now()->subDays(max(0, $closedDays));
        return $q->whereIn('tickets.type', ['gangguan', 'pemasangan'])
            ->where(fn ($w) => $w->whereIn('tickets.status', ['open', 'in_progress', 'resolved'])
                ->orWhere(fn ($c) => $c->where('tickets.status', 'closed')
                    ->whereRaw('COALESCE(tickets.closed_at, tickets.updated_at) >= ?', [$cutoff])));
    }

    protected static function stageScope(Builder $q, string $stage): Builder
    {
        $has = fn ($s) => $s->selectRaw('1')->from('ticket_technicians')->whereColumn('ticket_technicians.ticket_id', 'tickets.id');
        return match ($stage) {
            'antrian'    => $q->where('tickets.status', 'open')->whereNotExists($has),
            'ditugaskan' => $q->where('tickets.status', 'open')->whereExists($has),
            'dikerjakan' => $q->where('tickets.status', 'in_progress'),
            'selesai'    => $q->where('tickets.status', 'resolved'),
            'ditutup'    => $q->where('tickets.status', 'closed'),
            default      => $q,
        };
    }

    protected static function overdueScope(Builder $q): Builder
    {
        return $q->whereIn('tickets.status', ['open', 'in_progress'])->where('tickets.created_at', '<', now()->subHours(self::slaHours()));
    }

    /**
     * Kolom urut `kanban_rank` = tahap*10 + prioritas (kritis dulu) → papan dibaca kiri-ke-kanan,
     * lalu id (≈ tertua dulu). Dipakai defaultSort (juga urut di memori saat gabung DB A & B).
     */
    protected static function withRank(Builder $q): Builder
    {
        return $q->select('tickets.*')->selectRaw(
            "(CASE WHEN tickets.status = 'open' AND NOT EXISTS (SELECT 1 FROM ticket_technicians tt WHERE tt.ticket_id = tickets.id) THEN 1"
            . " WHEN tickets.status = 'open' THEN 2 WHEN tickets.status = 'in_progress' THEN 3 WHEN tickets.status = 'resolved' THEN 4 ELSE 5 END) * 10"
            . " + (CASE tickets.priority WHEN 'critical' THEN 0 WHEN 'high' THEN 1 WHEN 'medium' THEN 2 ELSE 3 END) AS kanban_rank"
        );
    }

    /** Jumlah per tahap (+ overdue) dari query dasar papan. $conns = koneksi yang dijumlah ([] = default). */
    protected function stageCounts(\Closure $baseQuery, array $conns = []): array
    {
        $out = array_fill_keys(array_keys(self::kanbanStages()), 0) + ['overdue' => 0];
        $run = function () use ($baseQuery, &$out) {
            foreach (array_keys(self::kanbanStages()) as $s) {
                $out[$s] += (clone self::stageScope($baseQuery(), $s))->count();
            }
            $out['overdue'] += self::overdueScope($baseQuery())->count();
        };
        if (count($conns) < 2) {
            $run();
            return $out;
        }
        $prevConn = DB::getDefaultConnection();
        $prevConfig = config('database.default');
        foreach ($conns as $c) {
            try {
                DB::setDefaultConnection($c);
                config(['database.default' => $c]);
                $run();
            } catch (\Throwable) {
                // DB perusahaan lain tak terjangkau — lewati
            } finally {
                DB::setDefaultConnection($prevConn);
                config(['database.default' => $prevConfig]);
            }
        }
        return $out;
    }

    /** Opsi chip tahap: "Antrian (3)". */
    protected static function stageOptions(?array $counts): array
    {
        $out = [];
        foreach (self::kanbanStages() as $k => $meta) {
            $out[$k] = $meta['label'] . ($counts !== null ? ' (' . ($counts[$k] ?? 0) . ')' : '');
        }
        return $out;
    }

    // ── Aturan pindah ────────────────────────────────────────────────────────
    /** Tahap tujuan yang boleh (TicketKanban::allowedMoves; cadangan = matriks desain). */
    protected static function movesFor(Model $t, string $actor, ?User $u): array
    {
        if ($t instanceof Ticket && class_exists(\App\Support\TicketKanban::class) && method_exists(\App\Support\TicketKanban::class, 'allowedMoves')) {
            try {
                return array_values((array) \App\Support\TicketKanban::allowedMoves($t, $actor, $u));
            } catch (\Throwable) {
                return [];
            }
        }
        $stage = self::stageOfTicket($t);
        if ($actor === 'teknisi') {
            return match ($stage) { 'ditugaskan' => ['dikerjakan'], 'dikerjakan' => ['selesai'], default => [] };
        }
        $gangguan = $t->type === 'gangguan';
        return match ($stage) {
            'antrian'    => array_merge(['ditugaskan', 'dikerjakan'], $gangguan ? ['ditutup'] : []),
            'ditugaskan' => array_merge(['antrian', 'ditugaskan', 'dikerjakan'], $gangguan ? ['ditutup'] : []),
            'dikerjakan' => array_merge(['ditugaskan'], $gangguan ? ['ditutup'] : []),
            'selesai'    => ['dikerjakan', 'ditutup'],
            default      => [],
        };
    }

    /** Aksi pindah boleh: tahap asal cocok & tujuan diizinkan untuk aktor. */
    protected static function canMove(?Model $t, ?User $u, string $actor, array $fromStages, string $to): bool
    {
        if (!$t) return false;
        return in_array(self::stageOfTicket($t), $fromStages, true) && in_array($to, self::movesFor($t, $actor, $u), true);
    }

    // ── Tampilan ─────────────────────────────────────────────────────────────
    protected function kanbanRow(Model $t): array
    {
        $stage = self::stageOfTicket($t);
        $meta = self::kanbanStages()[$stage] ?? ['label' => $stage, 'tone' => 'neutral'];
        $overdue = self::isOverdue($t);
        $party = self::partyOf($t);
        $techs = $t->relationLoaded('technicians') ? $t->technicians->pluck('name')->filter()->implode(', ') : '';

        return [
            'id'       => $t->id,
            'title'    => $t->ticket_number . ' · ' . $t->title,
            'subtitle' => collect([$party?->name, $party?->zone?->name ?? null])->filter()->implode(' · ') ?: '-',
            'badge'    => ['label' => $overdue ? $meta['label'] . ' · Terlambat' : $meta['label'], 'tone' => $overdue ? 'danger' : $meta['tone']],
            'meta'     => collect([
                self::typeLabel($t->type),
                self::priorityLabel($t->priority),
                $techs !== '' ? $techs : ($stage === 'antrian' ? 'Belum ada teknisi' : null),
                self::ageLabel($t),
            ])->filter()->implode(' · '),
        ];
    }

    /** Field papan umum (detail). */
    protected static function kanbanFields(): array
    {
        return [
            Field::make('kanban_stage', 'Tahap')->value(fn ($m) => self::stageLabel(self::stageOfTicket($m))),
            Field::make('kanban_type', 'Jenis')->value(fn ($m) => self::typeLabel($m->type)),
            Field::make('kanban_age', 'Umur Tiket')->value(fn ($m) => self::ageLabel($m) . (self::isOverdue($m) ? ' (melewati SLA ' . self::slaHours() . ' jam)' : '')),
        ];
    }

    /** Section "Progress" (terbaru dulu, 20 entri). */
    protected static function progressSection(Model $t): array
    {
        $rows = $t->progresses()->get()->sortByDesc('created_at')->take(20)->map(fn ($p) => [
            'label' => Field::formatDate($p->created_at) . ' · ' . ($p->actor_name ?: ($p->actor_type ?: '-')),
            'value' => $p->message,
            'display' => (string) ($p->message ?: '-'),
        ])->values()->all();
        return ['title' => 'Progress', 'fields' => $rows ?: [['label' => 'Belum ada progress', 'value' => null, 'display' => '-']]];
    }
}
