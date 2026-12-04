<?php

namespace App\Support\Features\Sla;

use App\Models\Setting;
use App\Models\StaffNotification;
use App\Models\Ticket;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\WhatsappService;
use App\Support\Features\OwnerReport;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * SLA TIKET & ESKALASI — target respons & penyelesaian per jenis tiket × prioritas (tabel tickets: gangguan,
 * pemasangan, survei; kolom priority low/medium/high/critical), jam kerja (+ hari libur) atau 24/7.
 *
 * Batas waktu dihitung per tiket ke ticket_sla saat tiket dibuat/diubah (SlaTicketObserver) dan oleh
 * sla:check / sla:backfill (tiket yang dibuat tanpa event Eloquent ikut tertangkap).
 *  - Respons  = aksi pertama: status keluar dari "open", catatan progres staf/teknisi (ticket_progresses
 *               actor_type ≠ customer), atau status perjalanan teknisi (ticket_tech_status). Tiket yang langsung
 *               selesai dianggap direspons saat selesai.
 *  - Selesai  = status resolved/closed (resolved_at / closed_at tiket). Dibuka lagi → hitung lagi.
 * Tangga eskalasi (sla:check tiap 5 menit, sekali per level per tiket, hanya naik):
 *  - Level 1 : X% target (warn_percent) terpakai → teknisi tiket.
 *  - Level 2 : target terlewati → role koordinator (l2_role kebijakan / setting sla_l2_role; kosong = pemegang
 *              sla.index.edit; tetap kosong = Administrator).
 *  - Level 3 : terlewati + Y jam (l3_after_hours) → Administrator + WA ke nomor sla_wa_numbers (opsional).
 * Notifikasi grup `ticket.overdue` (NotifTicketOverdue) TIDAK diubah.
 *
 * Saklar: setting sla_enabled (default '0'). Saat mati: observer & sla:check tidak melakukan apa pun, badge di
 * detail tiket & modul aplikasi disembunyikan. Halaman admin tetap bisa dibuka untuk menyiapkan kebijakan.
 */
class Sla
{
    public const PERMISSION = 'sla.index';
    public const PERMISSION_EDIT = 'sla.index.edit';
    public const STAFF_NOTIF_TYPE = 'sla';

    public const TICKET_TYPES = ['gangguan' => 'Gangguan', 'pemasangan' => 'Pemasangan', 'survei' => 'Survei'];
    public const PRIORITIES = ['low' => 'Rendah', 'medium' => 'Normal', 'high' => 'Tinggi', 'critical' => 'Kritis'];

    public const ACTIVE = ['open', 'in_progress'];
    public const DONE = ['resolved', 'closed'];

    public const STATES = [
        'on_track' => ['label' => 'Sesuai Target', 'tone' => 'success', 'cls' => 'bg-green-100 text-green-700'],
        'at_risk'  => ['label' => 'Berisiko',      'tone' => 'warning', 'cls' => 'bg-amber-100 text-amber-700'],
        'breached' => ['label' => 'Melewati SLA',  'tone' => 'danger',  'cls' => 'bg-red-100 text-red-700'],
        'met'      => ['label' => 'Selesai Tepat', 'tone' => 'success', 'cls' => 'bg-green-100 text-green-700'],
        'missed'   => ['label' => 'Selesai Telat', 'tone' => 'danger',  'cls' => 'bg-red-100 text-red-700'],
    ];

    public const LEVELS = [1 => 'Level 1 (peringatan)', 2 => 'Level 2 (lewat target)', 3 => 'Level 3 (owner/admin)'];

    public const DEFAULTS = [
        'sla_enabled'            => '0',
        'sla_work_start'         => '08:00',
        'sla_work_end'           => '17:00',
        'sla_work_days'          => '1,2,3,4,5,6',
        'sla_holidays'           => '',
        'sla_l2_role'            => '',
        'sla_wa_enabled'         => '0',
        'sla_wa_numbers'         => '',
        'sla_escalate_max_days'  => '30',
    ];

    /** @var array<string,bool> */
    private static array $ready = [];
    private static ?BusinessCalendar $calendar = null;

    // ── Saklar & kesiapan ───────────────────────────────────────────────────
    public static function enabled(): bool
    {
        try {
            return (string) setting('sla_enabled', '0') === '1';
        } catch (\Throwable) {
            return false;
        }
    }

    public static function ready(?string $conn = null): bool
    {
        $conn ??= DB::getDefaultConnection();
        if (!empty(self::$ready[$conn])) return true;
        try {
            $s = Schema::connection($conn);
            $ok = $s->hasTable('sla_policies') && $s->hasTable('ticket_sla') && $s->hasTable('tickets');
        } catch (\Throwable) {
            return false;
        }
        if ($ok) self::$ready[$conn] = true;
        return $ok;
    }

    public static function setting(string $key): string
    {
        return (string) setting($key, self::DEFAULTS[$key] ?? '');
    }

    public static function settings(): array
    {
        $out = [];
        foreach (self::DEFAULTS as $k => $d) $out[$k] = self::setting($k);
        return $out;
    }

    public static function saveSettings(array $in): void
    {
        $bool = fn ($v) => in_array((string) $v, ['1', 'on', 'true'], true) ? '1' : '0';
        $time = fn ($v, $d) => preg_match('/^\d{2}:\d{2}$/', (string) $v) ? (string) $v : $d;
        $days = implode(',', BusinessCalendar::parseDays(implode(',', (array) ($in['sla_work_days'] ?? []))));
        Setting::set('sla_enabled', $bool($in['sla_enabled'] ?? '0'), 'SLA Tiket & Eskalasi aktif', 'boolean', 'sla');
        Setting::set('sla_work_start', $time($in['sla_work_start'] ?? '', '08:00'), 'Jam kerja SLA mulai', 'text', 'sla');
        Setting::set('sla_work_end', $time($in['sla_work_end'] ?? '', '17:00'), 'Jam kerja SLA selesai', 'text', 'sla');
        Setting::set('sla_work_days', $days !== '' ? $days : '1,2,3,4,5,6', 'Hari kerja SLA (ISO 1=Senin)', 'text', 'sla');
        Setting::set('sla_holidays', mb_substr(trim((string) ($in['sla_holidays'] ?? '')), 0, 5000), 'Hari libur SLA (Y-m-d per baris)', 'text', 'sla');
        Setting::set('sla_l2_role', mb_substr(trim((string) ($in['sla_l2_role'] ?? '')), 0, 100), 'Role eskalasi level 2 (koordinator)', 'text', 'sla');
        Setting::set('sla_wa_enabled', $bool($in['sla_wa_enabled'] ?? '0'), 'Kirim WA eskalasi level 3', 'boolean', 'sla');
        Setting::set('sla_wa_numbers', mb_substr(trim((string) ($in['sla_wa_numbers'] ?? '')), 0, 1000), 'Nomor WA eskalasi level 3', 'text', 'sla');
        Setting::set('sla_escalate_max_days', (string) max(1, min(365, (int) ($in['sla_escalate_max_days'] ?? 30))), 'Eskalasi hanya tiket berumur ≤ N hari', 'number', 'sla');
        self::$calendar = null;
    }

    public static function calendar(): BusinessCalendar
    {
        return self::$calendar ??= BusinessCalendar::fromSettings();
    }

    /** Kosongkan cache statis (uji / setelah ubah pengaturan). */
    public static function flush(): void
    {
        self::$calendar = null;
        self::$ready = [];
    }

    /** Koneksi perusahaan yang siap (tabel ada). */
    public static function connections(): array
    {
        $conns = CompanyContext::singleCompany()
            ? [CompanyContext::CONNECTION_A]
            : [CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B];
        $out = [];
        foreach (array_unique($conns) as $conn) {
            try {
                if (!config("database.connections.{$conn}")) continue;
                DB::connection($conn)->getPdo();
                if (self::ready($conn)) $out[] = $conn;
            } catch (\Throwable) {
                continue;
            }
        }
        return $out;
    }

    /** Jalankan $fn dengan koneksi default = $conn (model fitur & StaffNotification memakai koneksi default). */
    public static function onConnection(string $conn, callable $fn): mixed
    {
        $original = DB::getDefaultConnection();
        try {
            DB::setDefaultConnection($conn);
            return $fn();
        } finally {
            DB::setDefaultConnection($original);
        }
    }

    // ── Kebijakan ───────────────────────────────────────────────────────────
    public static function policies(?string $conn = null): Collection
    {
        $conn ??= DB::getDefaultConnection();
        return SlaPolicy::on($conn)->where('is_active', true)->orderBy('id')->get();
    }

    /** Kebijakan paling spesifik untuk tiket (jenis+prioritas > jenis > prioritas > umum); seri → id terkecil. */
    public static function matchPolicy(Ticket $t, Collection $policies): ?SlaPolicy
    {
        $best = null;
        foreach ($policies as $p) {
            if ($p->ticket_type && $p->ticket_type !== (string) $t->type) continue;
            if ($p->priority && $p->priority !== (string) $t->priority) continue;
            if ($best === null || $p->specificity() > $best->specificity()) $best = $p;
        }
        return $best;
    }

    public static function dueAt(SlaPolicy $p, Carbon $start, int $minutes): Carbon
    {
        return $p->business_hours ? self::calendar()->addMinutes($start, $minutes) : $start->copy()->addMinutes($minutes);
    }

    // ── Perhitungan per tiket ───────────────────────────────────────────────
    private static function connOf(Ticket $t): string
    {
        return $t->getConnectionName() ?: DB::getDefaultConnection();
    }

    /**
     * Hitung (ulang) baris ticket_sla untuk tiket. Tanpa kebijakan yang cocok → baris dihapus (tiket tanpa SLA).
     * Waktu respons/selesai yang sudah tercatat dipertahankan; level eskalasi tidak di-reset.
     */
    public static function compute(Ticket $t, ?Collection $policies = null, ?Carbon $now = null): ?TicketSla
    {
        $conn = self::connOf($t);
        if (!self::ready($conn) || !$t->id) return null;
        $now ??= now();
        $policies ??= self::policies($conn);
        $existing = TicketSla::on($conn)->where('ticket_id', $t->id)->first();

        $p = self::matchPolicy($t, $policies);
        if (!$p) {
            $existing?->delete();
            return null;
        }

        $start = Carbon::parse($t->created_at ?? $now);
        $respMin = $p->responseMinutes();
        $resMin = $p->resolveMinutes();
        $warn = $p->warnPercent();

        $s = $existing ?? new TicketSla();
        $s->setConnection($conn);
        $s->ticket_id = $t->id;
        $s->policy_id = $p->id;
        $s->response_due_at = self::dueAt($p, $start, $respMin);
        $s->resolve_due_at = self::dueAt($p, $start, $resMin);
        $s->response_warn_at = self::dueAt($p, $start, (int) round($respMin * $warn / 100));
        $s->resolve_warn_at = self::dueAt($p, $start, (int) round($resMin * $warn / 100));

        $done = in_array((string) $t->status, self::DONE, true);
        $resolved = $done ? ($s->resolved_at ?? $t->resolved_at ?? $t->closed_at ?? $now) : null;
        $s->resolved_at = $resolved ? Carbon::parse($resolved) : null;
        if (!$s->responded_at) {
            $s->responded_at = self::detectResponse($t, $conn) ?? $s->resolved_at;
        }
        self::refreshBreaches($s, $now);
        $s->save();
        return $s;
    }

    /**
     * compute() untuk tiket yang BELUM punya baris (backfill / fitur baru diaktifkan): level eskalasi awal langsung
     * diset ke level saat ini TANPA notifikasi, supaya tiket lama tidak memicu banjir eskalasi sekaligus.
     */
    public static function computeBaseline(Ticket $t, ?Collection $policies = null, ?Carbon $now = null): ?TicketSla
    {
        $now ??= now();
        $conn = self::connOf($t);
        $isNew = !TicketSla::on($conn)->where('ticket_id', $t->id)->exists();
        $s = self::compute($t, $policies, $now);
        if ($s && $isNew && !$s->resolved_at) {
            $policy = $s->policy_id ? SlaPolicy::on($conn)->find($s->policy_id) : null;
            $lvl = self::targetLevel($s, $policy, $now);
            if ($lvl > 0) {
                $s->escalation_level = $lvl;
                $s->save();
            }
        }
        return $s;
    }

    /** Aksi pertama staf/teknisi pada tiket (lihat docblock kelas). */
    public static function detectResponse(Ticket $t, ?string $conn = null): ?Carbon
    {
        $conn ??= self::connOf($t);
        $cands = [];
        try {
            $s = Schema::connection($conn);
            if ($s->hasTable('ticket_progresses')) {
                $v = DB::connection($conn)->table('ticket_progresses')->where('ticket_id', $t->id)
                    ->where('actor_type', '!=', 'customer')->min('created_at');
                if ($v) $cands[] = Carbon::parse($v);
            }
            if ($s->hasTable('ticket_tech_status')) {
                $v = DB::connection($conn)->table('ticket_tech_status')->where('ticket_type', 'ticket')
                    ->where('ticket_id', $t->id)->min('created_at');
                if ($v) $cands[] = Carbon::parse($v);
            }
        } catch (\Throwable) {
            // tabel opsional
        }
        if (!$cands && (string) $t->status !== 'open' && $t->updated_at) {
            // Status sudah bukan open tetapi tidak ada jejak lain (data lama) → perkiraan: perubahan terakhir.
            $cands[] = Carbon::parse($t->updated_at);
        }
        if (!$cands) return null;
        usort($cands, fn ($a, $b) => $a->getTimestamp() <=> $b->getTimestamp());
        return $cands[0];
    }

    public static function refreshBreaches(TicketSla $s, ?Carbon $now = null): void
    {
        $now ??= now();
        $s->response_breached = $s->response_due_at
            ? ($s->responded_at ? $s->responded_at->gt($s->response_due_at) : $now->gt($s->response_due_at))
            : false;
        $s->resolve_breached = $s->resolve_due_at
            ? ($s->resolved_at ? $s->resolved_at->gt($s->resolve_due_at) : $now->gt($s->resolve_due_at))
            : false;
    }

    // ── Event tiket (observer) ──────────────────────────────────────────────
    public static function onCreated(Ticket $t): void
    {
        if (!self::enabled() || !self::ready(self::connOf($t))) return;
        try {
            self::compute($t);
        } catch (\Throwable $e) {
            Log::info('[SLA] hitung tiket baru gagal #' . $t->id . ': ' . $e->getMessage());
        }
    }

    public static function onUpdated(Ticket $t): void
    {
        if (!self::enabled() || !self::ready(self::connOf($t))) return;
        try {
            $conn = self::connOf($t);
            if ($t->wasChanged('type') || $t->wasChanged('priority')) {
                self::compute($t);
                return;
            }
            if (!$t->wasChanged('status')) return;
            $s = TicketSla::on($conn)->where('ticket_id', $t->id)->first();
            if (!$s) {
                self::compute($t);
                return;
            }
            $now = now();
            $old = (string) $t->getOriginal('status');
            $new = (string) $t->status;
            if (!$s->responded_at && $old === 'open' && $new !== 'open') $s->responded_at = $now;
            if (in_array($new, self::DONE, true)) {
                if (!$s->resolved_at) $s->resolved_at = $t->resolved_at ?? $t->closed_at ?? $now;
                if (!$s->responded_at) $s->responded_at = $s->resolved_at;
            } elseif (in_array($old, self::DONE, true)) {
                $s->resolved_at = null; // dibuka lagi
            }
            self::refreshBreaches($s, $now);
            $s->save();
        } catch (\Throwable $e) {
            Log::info('[SLA] perbarui tiket gagal #' . $t->id . ': ' . $e->getMessage());
        }
    }

    // ── Status papan ────────────────────────────────────────────────────────
    public static function stateOf(TicketSla $s, ?Carbon $now = null): string
    {
        $now ??= now();
        if ($s->resolved_at) {
            return ($s->resolve_breached || $s->response_breached) ? 'missed' : 'met';
        }
        $respOpen = !$s->responded_at;
        if (($respOpen && $s->response_due_at && $now->gt($s->response_due_at))
            || ($s->resolve_due_at && $now->gt($s->resolve_due_at))
            || $s->response_breached) {
            return 'breached';
        }
        if (($respOpen && $s->response_warn_at && $now->gte($s->response_warn_at))
            || ($s->resolve_warn_at && $now->gte($s->resolve_warn_at))) {
            return 'at_risk';
        }
        return 'on_track';
    }

    /** Terapkan filter status papan pada query ticket_sla (tiket aktif). */
    public static function applyState(Builder $q, string $state, ?Carbon $now = null): void
    {
        $n = ($now ?? now())->toDateTimeString();
        $breached = function ($w) use ($n) {
            $w->where(fn ($x) => $x->whereNull('ticket_sla.responded_at')->where('ticket_sla.response_due_at', '<', $n))
              ->orWhere('ticket_sla.resolve_due_at', '<', $n)
              ->orWhere('ticket_sla.response_breached', true);
        };
        $risk = function ($w) use ($n) {
            $w->where(fn ($x) => $x->whereNull('ticket_sla.responded_at')->where('ticket_sla.response_warn_at', '<=', $n))
              ->orWhere('ticket_sla.resolve_warn_at', '<=', $n);
        };
        match ($state) {
            'breached' => $q->where($breached),
            'at_risk'  => $q->whereNot($breached)->where($risk),
            'on_track' => $q->whereNot($breached)->whereNot($risk),
            default    => null,
        };
    }

    /** Query papan: ticket_sla + tiket aktif (koneksi default = perusahaan aktif). */
    public static function boardQuery(array $f = []): Builder
    {
        $q = TicketSla::query()
            ->join('tickets', 'tickets.id', '=', 'ticket_sla.ticket_id')
            ->whereIn('tickets.status', self::ACTIVE)
            ->whereNull('ticket_sla.resolved_at')
            ->select('ticket_sla.*', 'tickets.ticket_number', 'tickets.title as ticket_title', 'tickets.type as ticket_type',
                'tickets.priority as ticket_priority', 'tickets.status as ticket_status', 'tickets.created_at as ticket_created_at',
                'tickets.customer_id as ticket_customer_id');
        $type = (string) ($f['type'] ?? '');
        if (isset(self::TICKET_TYPES[$type])) $q->where('tickets.type', $type);
        $prio = (string) ($f['priority'] ?? '');
        if (isset(self::PRIORITIES[$prio])) $q->where('tickets.priority', $prio);
        if ($uid = (int) ($f['technician'] ?? 0)) {
            $q->whereExists(fn ($w) => $w->select(DB::raw(1))->from('ticket_technicians')
                ->whereColumn('ticket_technicians.ticket_id', 'tickets.id')->where('ticket_technicians.user_id', $uid));
        }
        if ($s = trim((string) ($f['search'] ?? ''))) {
            $like = '%' . addcslashes($s, '%_\\') . '%';
            $q->where(fn ($w) => $w->where('tickets.ticket_number', 'like', $like)->orWhere('tickets.title', 'like', $like));
        }
        $state = (string) ($f['state'] ?? '');
        if (in_array($state, ['on_track', 'at_risk', 'breached'], true)) self::applyState($q, $state);
        return $q;
    }

    /** Jumlah tiket aktif per status papan. */
    public static function boardCounts(array $f = []): array
    {
        $out = [];
        foreach (['on_track', 'at_risk', 'breached'] as $st) {
            $out[$st] = (clone self::boardQuery(array_merge($f, ['state' => $st])))->count();
        }
        return $out;
    }

    /** Tiket aktif tanpa SLA (belum dihitung / tanpa kebijakan cocok). */
    public static function unmeasuredCount(): int
    {
        try {
            return Ticket::query()->whereIn('status', self::ACTIVE)
                ->whereNotExists(fn ($w) => $w->select(DB::raw(1))->from('ticket_sla')->whereColumn('ticket_sla.ticket_id', 'tickets.id'))
                ->count();
        } catch (\Throwable) {
            return 0;
        }
    }

    /** Sisa / lewat waktu dalam teks singkat ("sisa 2j 10m" / "lewat 35m"). */
    public static function humanLeft(?Carbon $due, ?Carbon $now = null): string
    {
        if (!$due) return '—';
        $now ??= now();
        $sec = $due->getTimestamp() - $now->getTimestamp();
        $txt = self::duration(abs($sec) / 60);
        return $sec >= 0 ? 'sisa ' . $txt : 'lewat ' . $txt;
    }

    public static function duration(?float $minutes): string
    {
        if ($minutes === null) return '—';
        $m = (int) round($minutes);
        if ($m < 60) return $m . 'm';
        $h = intdiv($m, 60);
        if ($h < 48) return $h . 'j' . ($m % 60 ? ' ' . ($m % 60) . 'm' : '');
        return intdiv($h, 24) . 'h ' . ($h % 24) . 'j';
    }

    public static function ticketUrl(int $ticketId, string $type, ?User $for = null): ?string
    {
        try {
            if ($for && $for->isPortalOnly()) {
                return Route::has('teknisi.tickets.show') ? route('teknisi.tickets.show', $ticketId) : null;
            }
            $r = match ($type) {
                'pemasangan' => 'installation-tickets.show',
                'survei'     => 'survey-tickets.show',
                default      => 'tickets.detail',
            };
            return Route::has($r) ? route($r, $ticketId) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    // ── sla:check ───────────────────────────────────────────────────────────
    /**
     * Satu putaran untuk satu koneksi: hitung SLA tiket aktif yang belum punya baris, perbarui status pelanggaran,
     * lalu naikkan level eskalasi (sekali per level). Idempoten. Dipanggil dengan koneksi default = $conn.
     * @return array{created:int, updated:int, escalated:int, notified:int}
     */
    public static function check(string $conn, ?Carbon $now = null, int $limit = 500): array
    {
        $now ??= now();
        $res = ['created' => 0, 'updated' => 0, 'escalated' => 0, 'notified' => 0];
        if (!self::ready($conn)) return $res;

        return self::onConnection($conn, function () use ($conn, $now, $limit, $res) {
            $policies = self::policies($conn);
            if ($policies->isEmpty()) return $res;

            // 1) Tiket aktif tanpa baris SLA (dibuat sebelum fitur aktif / insert tanpa event).
            $missing = Ticket::on($conn)->whereIn('status', self::ACTIVE)
                ->where('created_at', '>=', $now->copy()->subDays(90))
                ->whereNotExists(fn ($w) => $w->select(DB::raw(1))->from('ticket_sla')->whereColumn('ticket_sla.ticket_id', 'tickets.id'))
                ->orderBy('id')->limit($limit)->get();
            foreach ($missing as $t) {
                try {
                    if (self::computeBaseline($t, $policies, $now)) $res['created']++;
                } catch (\Throwable $e) {
                    Log::info("[SLA] {$conn} hitung #{$t->id} gagal: " . $e->getMessage());
                }
            }

            // 2) Baris aktif: sinkron status tiket (selesai di luar event) + pelanggaran + eskalasi.
            $maxAge = max(1, (int) self::setting('sla_escalate_max_days'));
            $rows = TicketSla::on($conn)->whereNull('resolved_at')->orderBy('resolve_due_at')->limit($limit * 4)->get();
            if ($rows->isEmpty()) return $res;
            $tickets = Ticket::on($conn)->whereIn('id', $rows->pluck('ticket_id')->all())->get()->keyBy('id');
            $byId = $policies->keyBy('id');
            $extra = SlaPolicy::on($conn)->whereIn('id', $rows->pluck('policy_id')->filter()->unique()->diff($byId->keys())->all())->get();
            foreach ($extra as $p) $byId[$p->id] = $p; // kebijakan nonaktif tetap dipakai untuk tiket lama

            foreach ($rows as $s) {
                $t = $tickets[$s->ticket_id] ?? null;
                if (!$t) {
                    $s->delete();
                    continue;
                }
                $dirty = false;
                if (in_array((string) $t->status, self::DONE, true)) {
                    $s->resolved_at = $t->resolved_at ?? $t->closed_at ?? $now;
                    if (!$s->responded_at) $s->responded_at = $s->resolved_at;
                    $dirty = true;
                } elseif (!$s->responded_at && (string) $t->status !== 'open') {
                    $s->responded_at = self::detectResponse($t, $conn) ?? $now;
                    $dirty = true;
                }
                $before = [$s->response_breached, $s->resolve_breached];
                self::refreshBreaches($s, $now);
                if ($before !== [$s->response_breached, $s->resolve_breached]) $dirty = true;

                if (!$s->resolved_at && $t->created_at && Carbon::parse($t->created_at)->gte($now->copy()->subDays($maxAge))) {
                    $p = $byId[$s->policy_id] ?? null;
                    $target = self::targetLevel($s, $p, $now);
                    if ($target > (int) $s->escalation_level) {
                        $res['notified'] += self::escalate($s, $t, $p, $target, $conn, $now);
                        $s->escalation_level = $target;
                        $s->last_escalated_at = $now;
                        $res['escalated']++;
                        $dirty = true;
                    }
                }
                if ($dirty) {
                    $s->save();
                    $res['updated']++;
                }
            }
            return $res;
        });
    }

    /** Level eskalasi yang seharusnya untuk baris aktif saat $now (0–3). */
    public static function targetLevel(TicketSla $s, ?SlaPolicy $p, Carbon $now): int
    {
        $deadlines = [];
        if (!$s->responded_at && $s->response_due_at) $deadlines[] = [$s->response_due_at, $s->response_warn_at];
        if ($s->resolve_due_at) $deadlines[] = [$s->resolve_due_at, $s->resolve_warn_at];
        $level = 0;
        $earliestBreach = null;
        foreach ($deadlines as [$due, $warn]) {
            if ($now->gt($due)) {
                $level = max($level, 2);
                if (!$earliestBreach || $due->lt($earliestBreach)) $earliestBreach = $due;
            } elseif ($warn && $now->gte($warn)) {
                $level = max($level, 1);
            }
        }
        if ($earliestBreach) {
            $after = $p ? $p->l3AfterMinutes() : 240;
            if ($now->gte($earliestBreach->copy()->addMinutes($after))) $level = 3;
        }
        return $level;
    }

    /** Kirim notifikasi level eskalasi. @return int jumlah notifikasi staf + WA terkirim. */
    public static function escalate(TicketSla $s, Ticket $t, ?SlaPolicy $p, int $level, string $conn, Carbon $now): int
    {
        $techIds = self::technicianIds($t, $conn);
        $company = $conn === CompanyContext::CONNECTION_B ? CompanyContext::COMPANY_B : CompanyContext::COMPANY_A;
        $ids = match ($level) {
            1       => $techIds,
            2       => self::level2Ids($p, $company),
            default => array_merge(self::level2Ids($p, $company), self::adminIds($company)),
        };

        $type = self::TICKET_TYPES[$t->type] ?? ucfirst((string) $t->type);
        $useResponse = !$s->responded_at && $s->response_due_at
            && (!$s->resolve_due_at || $s->response_due_at->lte($s->resolve_due_at));
        $due = $useResponse ? $s->response_due_at : $s->resolve_due_at;
        $what = $useResponse ? 'respons' : 'penyelesaian';
        $title = match ($level) {
            1       => "SLA hampir habis: {$t->ticket_number}",
            2       => "SLA terlewati: {$t->ticket_number}",
            default => "Eskalasi SLA (level 3): {$t->ticket_number}",
        };
        $body = "Tiket {$type} \"" . mb_substr((string) $t->title, 0, 80) . "\" — target {$what} "
            . ($due ? $due->format('d/m H:i') : '-') . ' (' . self::humanLeft($due, $now) . ').';

        $n = 0;
        foreach (array_values(array_unique(array_filter(array_map('intval', $ids)))) as $uid) {
            try {
                $u = User::find($uid);
                StaffNotification::create([
                    'user_id' => $uid,
                    'type'    => self::STAFF_NOTIF_TYPE,
                    'title'   => mb_substr($title, 0, 190),
                    'body'    => mb_substr($body, 0, 500),
                    'url'     => self::ticketUrl((int) $t->id, (string) $t->type, $u),
                ]);
                $n++;
            } catch (\Throwable $e) {
                Log::info('[SLA] notifikasi staf gagal user=' . $uid . ': ' . $e->getMessage());
            }
        }

        if ($level >= 3) $n += self::sendWa($t, $s, $title . "\n" . $body);
        return $n;
    }

    private static function sendWa(Ticket $t, TicketSla $s, string $text): int
    {
        if (self::setting('sla_wa_enabled') !== '1') return 0;
        if (!OwnerReport::waReady()) return 0;
        $raw = self::setting('sla_wa_numbers');
        if (trim($raw) === '') $raw = (string) setting('owner_report_wa_numbers', '');
        $numbers = OwnerReport::parseNumbers($raw);
        if (!$numbers) return 0;
        $company = '';
        if (!CompanyContext::singleCompany()) {
            $conn = $t->getConnectionName() ?: DB::getDefaultConnection();
            $company = ' — ' . (CompanyContext::nameFor($conn === CompanyContext::CONNECTION_B ? CompanyContext::COMPANY_B : CompanyContext::COMPANY_A) ?? '');
        }
        $msg = "*Eskalasi SLA Tiket*{$company}\n\n" . str_replace("\n", "\n\n", $text);
        $wa = app(WhatsappService::class);
        $sent = 0;
        foreach ($numbers as $num) {
            try {
                if ($wa->send($num, $msg)) $sent++;
            } catch (\Throwable $e) {
                Log::warning("[SLA] WA eskalasi {$num} gagal: " . $e->getMessage());
            }
        }
        return $sent;
    }

    // ── Penerima ────────────────────────────────────────────────────────────
    public static function technicianIds(Ticket $t, ?string $conn = null): array
    {
        $conn ??= self::connOf($t);
        $ids = [];
        try {
            $ids = DB::connection($conn)->table('ticket_technicians')->where('ticket_id', $t->id)
                ->pluck('user_id')->map(fn ($v) => (int) $v)->all();
        } catch (\Throwable) {
            // tabel pivot tidak ada
        }
        $legacy = (int) ($t->getAttribute('assigned_to') ?? 0);
        if ($legacy) $ids[] = $legacy;
        return array_values(array_unique($ids));
    }

    private static function activeUsers(int $company): Builder
    {
        return User::query()->where('is_active', true)
            ->where(fn ($w) => $w->whereNull('company_id')->orWhere('company_id', $company));
    }

    public static function roleUserIds(string $role, int $company): array
    {
        try {
            return self::activeUsers($company)->whereHas('roles', fn ($r) => $r->where('name', $role))
                ->limit(200)->pluck('id')->map(fn ($v) => (int) $v)->all();
        } catch (\Throwable) {
            return [];
        }
    }

    public static function adminIds(int $company): array
    {
        return self::roleUserIds('Administrator', $company);
    }

    public static function level2Ids(?SlaPolicy $p, int $company): array
    {
        $role = trim((string) ($p?->l2_role ?: self::setting('sla_l2_role')));
        $ids = [];
        if ($role !== '') {
            $ids = self::roleUserIds($role, $company);
        } else {
            try {
                $ids = self::activeUsers($company)
                    ->whereHas('roles', fn ($r) => $r->where('name', '!=', 'Administrator')
                        ->whereHas('permissions', fn ($x) => $x->where('name', self::PERMISSION_EDIT)))
                    ->limit(200)->pluck('id')->map(fn ($v) => (int) $v)->all();
            } catch (\Throwable) {
                $ids = [];
            }
        }
        return $ids ?: self::adminIds($company);
    }

    // ── Laporan ─────────────────────────────────────────────────────────────
    public const GROUPS = ['technician' => 'Teknisi', 'area' => 'Area (Zona)', 'type' => 'Jenis Tiket'];

    /**
     * Baris detail tiket yang dibuat pada bulan $month (Y-m) dan punya SLA (koneksi default = perusahaan aktif).
     * @return array<int, array>
     */
    public static function reportRows(string $month, int $max = 20000): array
    {
        try {
            $m = Carbon::createFromFormat('Y-m', $month)->startOfMonth();
        } catch (\Throwable) {
            $m = now()->startOfMonth();
        }
        $hasZones = Schema::hasTable('zones') && Schema::hasTable('customers');
        $q = DB::table('ticket_sla')
            ->join('tickets', 'tickets.id', '=', 'ticket_sla.ticket_id')
            ->where('tickets.created_at', '>=', $m->toDateTimeString())
            ->where('tickets.created_at', '<', $m->copy()->addMonth()->toDateTimeString())
            ->select('ticket_sla.*', 'tickets.ticket_number', 'tickets.title', 'tickets.type', 'tickets.priority',
                'tickets.status', 'tickets.created_at as ticket_created_at');
        if ($hasZones) {
            $q->leftJoin('customers', 'customers.id', '=', 'tickets.customer_id')
              ->leftJoin('zones', 'zones.id', '=', 'customers.zone_id')
              ->addSelect('zones.name as zone_name');
        }
        $rows = $q->orderBy('tickets.created_at')->limit($max)->get();

        $techMap = [];
        if ($rows->isNotEmpty()) {
            try {
                $pivot = DB::table('ticket_technicians')->whereIn('ticket_id', $rows->pluck('ticket_id')->all())->get(['ticket_id', 'user_id']);
                $names = User::whereIn('id', $pivot->pluck('user_id')->unique()->all())->pluck('name', 'id');
                foreach ($pivot as $p) {
                    $techMap[(int) $p->ticket_id][(int) $p->user_id] = (string) ($names[$p->user_id] ?? ('#' . $p->user_id));
                }
            } catch (\Throwable) {
                // tanpa pivot
            }
        }

        $now = now();
        $out = [];
        foreach ($rows as $r) {
            $created = Carbon::parse($r->ticket_created_at);
            $respDue = $r->response_due_at ? Carbon::parse($r->response_due_at) : null;
            $resDue = $r->resolve_due_at ? Carbon::parse($r->resolve_due_at) : null;
            $resp = $r->responded_at ? Carbon::parse($r->responded_at) : null;
            $res = $r->resolved_at ? Carbon::parse($r->resolved_at) : null;
            $out[] = [
                'ticket_id'      => (int) $r->ticket_id,
                'ticket_number'  => $r->ticket_number,
                'title'          => $r->title,
                'type'           => (string) $r->type,
                'priority'       => (string) $r->priority,
                'status'         => (string) $r->status,
                'zone'           => $r->zone_name ?? null,
                'technicians'    => $techMap[(int) $r->ticket_id] ?? [],
                'created_at'     => $created,
                'response_due'   => $respDue,
                'responded_at'   => $resp,
                'resolve_due'    => $resDue,
                'resolved_at'    => $res,
                'resp_eval'      => $resp !== null || ($respDue && $now->gt($respDue)),
                'resp_met'       => $resp !== null && $respDue && $resp->lte($respDue),
                'res_eval'       => $res !== null || ($resDue && $now->gt($resDue)),
                'res_met'        => $res !== null && $resDue && $res->lte($resDue),
                'resp_minutes'   => $resp ? max(0, ($resp->getTimestamp() - $created->getTimestamp()) / 60) : null,
                'res_minutes'    => $res ? max(0, ($res->getTimestamp() - $created->getTimestamp()) / 60) : null,
                'escalation'     => (int) $r->escalation_level,
            ];
        }
        return $out;
    }

    /** Ringkasan kepatuhan per grup (technician | area | type). */
    public static function report(string $month, string $group = 'technician'): array
    {
        $group = isset(self::GROUPS[$group]) ? $group : 'technician';
        $buckets = [];
        $add = function (string $key, string $label, array $r) use (&$buckets) {
            $b = $buckets[$key] ?? ['key' => $key, 'label' => $label, 'total' => 0, 'open' => 0, 'resp_eval' => 0, 'resp_met' => 0,
                'res_eval' => 0, 'res_met' => 0, 'resp_sum' => 0.0, 'resp_n' => 0, 'res_sum' => 0.0, 'res_n' => 0];
            $b['total']++;
            if (!$r['resolved_at']) $b['open']++;
            if ($r['resp_eval']) { $b['resp_eval']++; if ($r['resp_met']) $b['resp_met']++; }
            if ($r['res_eval']) { $b['res_eval']++; if ($r['res_met']) $b['res_met']++; }
            if ($r['resp_minutes'] !== null) { $b['resp_sum'] += $r['resp_minutes']; $b['resp_n']++; }
            if ($r['res_minutes'] !== null) { $b['res_sum'] += $r['res_minutes']; $b['res_n']++; }
            $buckets[$key] = $b;
        };
        $all = self::reportRows($month);
        foreach ($all as $r) {
            if ($group === 'technician') {
                if (!$r['technicians']) $add('0', 'Belum ada teknisi', $r);
                foreach ($r['technicians'] as $uid => $name) $add((string) $uid, $name, $r);
            } elseif ($group === 'area') {
                $add('z:' . ($r['zone'] ?? ''), $r['zone'] ?: 'Tanpa zona', $r);
            } else {
                $add($r['type'], self::TICKET_TYPES[$r['type']] ?? ucfirst($r['type']), $r);
            }
        }
        $fin = function (array $b) {
            $b['resp_pct'] = $b['resp_eval'] ? round($b['resp_met'] * 100 / $b['resp_eval'], 1) : null;
            $b['res_pct'] = $b['res_eval'] ? round($b['res_met'] * 100 / $b['res_eval'], 1) : null;
            $b['resp_avg'] = $b['resp_n'] ? $b['resp_sum'] / $b['resp_n'] : null;
            $b['res_avg'] = $b['res_n'] ? $b['res_sum'] / $b['res_n'] : null;
            return $b;
        };
        $rows = array_map($fin, array_values($buckets));
        usort($rows, fn ($a, $b) => [$b['total'], $a['label']] <=> [$a['total'], $b['label']]);

        // Total keseluruhan (per tiket, bukan per teknisi).
        $sum = ['key' => 'all', 'label' => 'Semua tiket', 'total' => 0, 'open' => 0, 'resp_eval' => 0, 'resp_met' => 0,
            'res_eval' => 0, 'res_met' => 0, 'resp_sum' => 0.0, 'resp_n' => 0, 'res_sum' => 0.0, 'res_n' => 0];
        foreach ($all as $r) {
            $sum['total']++;
            if (!$r['resolved_at']) $sum['open']++;
            if ($r['resp_eval']) { $sum['resp_eval']++; if ($r['resp_met']) $sum['resp_met']++; }
            if ($r['res_eval']) { $sum['res_eval']++; if ($r['res_met']) $sum['res_met']++; }
            if ($r['resp_minutes'] !== null) { $sum['resp_sum'] += $r['resp_minutes']; $sum['resp_n']++; }
            if ($r['res_minutes'] !== null) { $sum['res_sum'] += $r['res_minutes']; $sum['res_n']++; }
        }
        return ['rows' => $rows, 'total' => $fin($sum), 'details' => $all];
    }
}
