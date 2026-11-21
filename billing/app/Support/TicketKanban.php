<?php

namespace App\Support;

use App\Models\PointLog;
use App\Models\Reseller;
use App\Models\Ticket;
use App\Models\TicketProgress;
use App\Models\User;
use App\Services\AppNotificationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

/**
 * Kanban Flow Teknisi Mitra — tahap papan DITURUNKAN dari status tiket (tanpa nilai status baru):
 *
 *   antrian    : status=open, belum ada teknisi
 *   ditugaskan : status=open, ≥1 teknisi
 *   dikerjakan : status=in_progress
 *   selesai    : status=resolved (teknisi selesai, menunggu cek/tutup mitra)
 *   ditutup    : status=closed
 *
 * Perpindahan kartu divalidasi di server per aktor (reseller | teknisi | admin), ditulis dalam
 * transaksi (lockForUpdate) + catatan TicketProgress. Notifikasi grup (GroupNotifier) jalan lewat
 * hook model Ticket/TicketProgress; notifikasi teknisi/mitra lewat ResellerTeknisiNotifier —
 * controller TIDAK perlu (dan tidak boleh) mengirim ulang.
 */
class TicketKanban
{
    public const STAGES = ['antrian', 'ditugaskan', 'dikerjakan', 'selesai', 'ditutup'];
    public const ACTORS = ['reseller', 'teknisi', 'admin'];
    public const TYPES  = ['gangguan', 'pemasangan'];

    /** Maksimal kartu per kolom (count tetap penuh). */
    public const CARD_LIMIT = 100;

    // ── Meta ────────────────────────────────────────────────────────────────

    public static function stages(): array
    {
        return [
            'antrian'    => ['key' => 'antrian',    'label' => 'Antrian',             'color' => 'slate',   'icon' => 'fas fa-inbox',          'hint' => 'Belum ada teknisi'],
            'ditugaskan' => ['key' => 'ditugaskan', 'label' => 'Ditugaskan',          'color' => 'amber',   'icon' => 'fas fa-user-check',     'hint' => 'Teknisi sudah ditugaskan, belum mulai'],
            'dikerjakan' => ['key' => 'dikerjakan', 'label' => 'Dikerjakan',          'color' => 'blue',    'icon' => 'fas fa-person-digging', 'hint' => 'Teknisi sedang mengerjakan'],
            'selesai'    => ['key' => 'selesai',    'label' => 'Selesai — Cek Mitra', 'color' => 'emerald', 'icon' => 'fas fa-clipboard-check','hint' => 'Teknisi selesai, menunggu cek & tutup mitra'],
            'ditutup'    => ['key' => 'ditutup',    'label' => 'Ditutup',             'color' => 'gray',    'icon' => 'fas fa-circle-check',   'hint' => 'Tiket ditutup'],
        ];
    }

    public static function slaHours(): int
    {
        $v = (int) setting('kanban_sla_hours', 24);
        return $v > 0 ? $v : 24;
    }

    public static function stageOf(Ticket $t): string
    {
        return match ($t->status) {
            'closed'      => 'ditutup',
            'resolved'    => 'selesai',
            'in_progress' => 'dikerjakan',
            default       => self::technicianIds($t) ? 'ditugaskan' : 'antrian',
        };
    }

    /**
     * Matriks perpindahan per aktor (statis, untuk UI). Batasan per tiket (jenis, kepemilikan,
     * aktivasi) tetap lewat allowedMoves().
     */
    public static function moveRules(string $actor): array
    {
        $mitra = [
            'antrian>ditugaskan'    => ['label' => 'Tugaskan teknisi',            'needs_teknisi' => true,  'needs_note' => false],
            'antrian>dikerjakan'    => ['label' => 'Tugaskan & mulai kerjakan',   'needs_teknisi' => true,  'needs_note' => false],
            'antrian>ditutup'       => ['label' => 'Batalkan / tutup langsung',   'needs_teknisi' => false, 'needs_note' => true, 'gangguan_only' => true],
            'ditugaskan>antrian'    => ['label' => 'Lepas penugasan',             'needs_teknisi' => false, 'needs_note' => false],
            'ditugaskan>ditugaskan' => ['label' => 'Ganti teknisi',               'needs_teknisi' => true,  'needs_note' => false],
            'ditugaskan>dikerjakan' => ['label' => 'Mulai kerjakan (atas nama teknisi)', 'needs_teknisi' => false, 'needs_note' => false],
            'ditugaskan>ditutup'    => ['label' => 'Batalkan / tutup langsung',   'needs_teknisi' => false, 'needs_note' => true, 'gangguan_only' => true],
            'dikerjakan>ditugaskan' => ['label' => 'Kembalikan ke Ditugaskan',    'needs_teknisi' => false, 'needs_note' => true],
            'dikerjakan>ditutup'    => ['label' => 'Tutup langsung',              'needs_teknisi' => false, 'needs_note' => true, 'gangguan_only' => true],
            'selesai>dikerjakan'    => ['label' => 'Tolak / minta revisi',        'needs_teknisi' => false, 'needs_note' => true],
            'selesai>ditutup'       => ['label' => 'Tutup tiket',                 'needs_teknisi' => false, 'needs_note' => false],
        ];
        $teknisi = [
            'ditugaskan>dikerjakan' => ['label' => 'Mulai kerjakan',              'needs_teknisi' => false, 'needs_note' => false],
            'dikerjakan>selesai'    => ['label' => 'Selesaikan (isi form)',       'needs_teknisi' => false, 'needs_note' => false, 'need_form' => true],
        ];
        $rules = match ($actor) {
            'reseller', 'admin' => $mitra,
            'teknisi'           => $teknisi,
            default             => [],
        };
        foreach ($rules as &$r) {
            $r += ['need_form' => false, 'gangguan_only' => false];
        }
        return $rules;
    }

    public static function moveRule(string $from, string $to, string $actor, ?Ticket $t = null): ?array
    {
        $rule = self::moveRules($actor)["{$from}>{$to}"] ?? null;
        if (!$rule) return null;
        if ($t && $rule['gangguan_only'] && $t->type !== 'gangguan') return null;
        // Tiket ISP: teknisi hanya boleh "selesaikan" (mulai kerja tiket ISP tetap alur lama).
        if ($t && $actor === 'teknisi' && $to === 'dikerjakan' && !$t->reseller_id) return null;
        return $rule;
    }

    public static function allowedMoves(Ticket $t, string $actor, ?User $u = null): array
    {
        if (!in_array($t->type, self::TYPES, true)) return [];
        if (self::authorizationError($t, $actor, $u) !== null) return [];
        $from = self::stageOf($t);
        $out = [];
        foreach (self::STAGES as $to) {
            if (self::moveRule($from, $to, $actor, $t)) $out[] = $to;
        }
        return $out;
    }

    // ── Papan ───────────────────────────────────────────────────────────────

    /**
     * @param int|null $resellerId    null = tiket ISP (reseller_id IS NULL)
     * @param int|null $teknisiUserId hanya tiket yang ditugaskan ke user ini
     */
    public static function board(?int $resellerId, array $f = [], ?int $teknisiUserId = null): array
    {
        $sla        = self::slaHours();
        $closedDays = array_key_exists('closed_days', $f) && $f['closed_days'] !== null && $f['closed_days'] !== ''
            ? max(0, (int) $f['closed_days']) : 7;
        $wanted     = !empty($f['stages']) ? array_values(array_intersect(self::STAGES, (array) $f['stages'])) : self::STAGES;
        $meta       = self::stages();

        $base = self::baseQuery($resellerId, $f, $teknisiUserId);

        $stages = [];
        $allCards = [];
        foreach (self::STAGES as $key) {
            if (!in_array($key, $wanted, true) || ($key === 'ditutup' && $closedDays === 0)) {
                $stages[$key] = ['meta' => $meta[$key], 'count' => 0, 'cards' => []];
                continue;
            }
            $q = self::applyStage(clone $base, $key, $closedDays);
            $count = (clone $q)->count();

            if ($key === 'ditutup') {
                $q->orderByRaw('COALESCE(closed_at, updated_at) DESC');
            } else {
                $q->orderByRaw("FIELD(priority, 'critical', 'high', 'medium', 'low') ASC")->orderBy('created_at');
            }
            $tickets = $q->with(self::cardRelations())->limit(self::CARD_LIMIT)->get();
            $stages[$key] = ['meta' => $meta[$key], 'count' => $count, 'tickets' => $tickets];
            foreach ($tickets as $t) $allCards[] = $t;
        }

        self::preloadLastProgress(collect($allCards));

        foreach ($stages as $key => $s) {
            if (isset($s['tickets'])) {
                $stages[$key]['cards'] = $s['tickets']->map(fn (Ticket $t) => self::card($t))->values()->all();
                unset($stages[$key]['tickets']);
            }
        }

        return [
            'stages'       => $stages,
            'teknisi'      => $resellerId ? self::teknisiOptions($resellerId) : [],
            'summary'      => self::summary($resellerId, $f, $teknisiUserId, $sla),
            'sla_hours'    => $sla,
            'generated_at' => now()->toIso8601String(),
        ];
    }

    public static function card(Ticket $t): array
    {
        $t->loadMissing(self::cardRelations());
        $stage  = self::stageOf($t);
        $c      = $t->customer;
        $p      = $t->prospect;
        $sla    = self::slaHours();
        $active = in_array($t->status, ['open', 'in_progress'], true);

        $end        = $active ? now() : ($t->resolved_at ?? $t->closed_at ?? $t->updated_at ?? now());
        $ageMinutes = $t->created_at ? max(0, (int) $t->created_at->diffInMinutes($end, true)) : 0;

        $last = $t->relationLoaded('kanbanLastProgress')
            ? $t->getRelation('kanbanLastProgress')
            : TicketProgress::on(self::conn($t))->where('ticket_id', $t->id)->latest('id')->first();

        $zone = $c?->zone?->name ?? $p?->zone?->name;
        $odp  = $t->odp?->name ?? $c?->odp?->name ?? $p?->odp?->name;

        return [
            'id'             => $t->id,
            'number'         => $t->ticket_number,
            'title'          => $t->title,
            'type'           => $t->type,
            'type_label'     => $t->type === 'pemasangan' ? 'Pemasangan' : 'Gangguan',
            'type_icon'      => $t->type === 'pemasangan' ? 'fas fa-screwdriver-wrench' : 'fas fa-triangle-exclamation',
            'priority'       => $t->priority,
            'priority_label' => self::priorityLabel($t->priority),
            'priority_color' => $t->priority_color,
            'stage'          => $stage,
            'status'         => $t->status,
            'reseller_id'    => $t->reseller_id ? (int) $t->reseller_id : null,
            'company'        => self::conn($t) === \App\Services\CompanyContext::CONNECTION_B ? 'b' : 'a',
            'customer'       => [
                'name'    => $c?->name ?? $p?->name ?? '—',
                'phone'   => $c?->whatsapp ?: ($c?->phone ?: ($p?->whatsapp ?: ($p?->phone ?: null))),
                'address' => $c?->installation_address ?: ($c?->address ?: ($p?->installation_address ?: ($p?->address ?: null))),
                'zone'    => $zone,
                'odp'     => $odp,
                'lat'     => $c?->latitude ?: ($p?->latitude ?: null),
                'lng'     => $c?->longitude ?: ($p?->longitude ?: null),
            ],
            'technicians'    => $t->technicians->map(fn ($u) => [
                'id' => (int) $u->id, 'name' => $u->name, 'initials' => self::initials($u->name),
            ])->values()->all(),
            'age_minutes'    => $ageMinutes,
            'age_label'      => self::durationLabel($ageMinutes),
            'overdue'        => $active && $ageMinutes > $sla * 60,
            'last_progress'  => $last ? [
                'text'     => mb_strimwidth((string) $last->message, 0, 140, '…'),
                'by'       => $last->actor_name,
                'at_label' => $last->created_at?->copy()->locale('id')->diffForHumans(),
            ] : null,
            'photos'         => count(self::photoList($t)),
            'created_label'  => $t->created_at?->isoFormat('D MMM YYYY, HH:mm'),
            'created_at'     => $t->created_at?->toIso8601String(),
            'urls'           => self::urls($t),
            'activated'      => $t->type === 'pemasangan' ? self::isActivated($t) : null,
        ];
    }

    public static function detail(Ticket $t, string $actor, ?User $u = null): array
    {
        $card    = self::card($t);
        $allowed = self::allowedMoves($t, $actor, $u);
        $moves   = [];
        foreach ($allowed as $to) $moves[$to] = self::moveRule($card['stage'], $to, $actor, $t);

        $progress = TicketProgress::on(self::conn($t))->where('ticket_id', $t->id)
            ->orderByDesc('id')->limit(10)->get()
            ->map(fn ($p) => [
                'text'       => (string) $p->message,
                'by'         => $p->actor_name,
                'actor_type' => $p->actor_type,
                'at_label'   => $p->created_at?->isoFormat('D MMM YYYY, HH:mm'),
            ])->values()->all();

        return $card + [
            'allowed'        => $allowed,
            'moves'          => $moves,
            'progress'       => $progress,
            'photos_list'    => self::photoList($t),
            'description'    => $t->description,
            'complaint_type' => $t->complaintType?->name,
        ];
    }

    // ── Teknisi ─────────────────────────────────────────────────────────────

    /** Teknisi AKTIF milik reseller + jumlah tiket aktif (open/in_progress) mereka. */
    public static function teknisiOptions(int $resellerId): array
    {
        $r = Reseller::find($resellerId);
        if (!$r) return [];
        try {
            $techs = $r->teknisi()->where('users.is_active', true)->orderBy('users.name')->get(['users.id', 'users.name']);
        } catch (\Throwable $e) {
            Log::warning('[Kanban] daftar teknisi gagal: ' . $e->getMessage(), ['reseller_id' => $resellerId]);
            return [];
        }
        $counts = self::techCounts($r, $techs->pluck('id')->all());
        return $techs->map(fn ($u) => [
            'id'           => (int) $u->id,
            'name'         => $u->name,
            'initials'     => self::initials($u->name),
            'active_count' => (int) (($counts[(int) $u->id]->ditugaskan ?? 0) + ($counts[(int) $u->id]->dikerjakan ?? 0)),
        ])->values()->all();
    }

    /** Beban kerja per teknisi mitra (termasuk teknisi nonaktif, ditandai is_active). */
    public static function teknisiWorkload(int $resellerId): array
    {
        $r = Reseller::find($resellerId);
        if (!$r) return [];
        try {
            $techs = $r->teknisi()->orderBy('users.name')->get(['users.id', 'users.name', 'users.phone', 'users.is_active']);
        } catch (\Throwable $e) {
            Log::warning('[Kanban] workload teknisi gagal: ' . $e->getMessage(), ['reseller_id' => $resellerId]);
            return [];
        }
        $counts = self::techCounts($r, $techs->pluck('id')->all());
        return $techs->map(function ($u) use ($counts) {
            $c = $counts[(int) $u->id] ?? null;
            return [
                'id'                => (int) $u->id,
                'name'              => $u->name,
                'initials'          => self::initials($u->name),
                'phone'             => $u->phone,
                'is_active'         => (bool) $u->is_active,
                'ditugaskan'        => (int) ($c->ditugaskan ?? 0),
                'dikerjakan'        => (int) ($c->dikerjakan ?? 0),
                'selesai_bulan_ini' => (int) ($c->selesai_bulan_ini ?? 0),
                'overdue'           => (int) ($c->overdue ?? 0),
            ];
        })->values()->all();
    }

    /** Reseller id aktor: reseller → pemilik akun; teknisi → mitra teknisi (null = ISP); admin → null. */
    public static function resellerIdForUser(User $u, string $actor): ?int
    {
        if ($actor === 'reseller') {
            $id = Reseller::where('user_id', $u->id)->value('id');
            return $id ? (int) $id : null;
        }
        if ($actor === 'teknisi') {
            return method_exists($u, 'resellerIdAsTeknisi') ? $u->resellerIdAsTeknisi() : null;
        }
        return null;
    }

    // ── Pindah kartu ────────────────────────────────────────────────────────

    /**
     * @param array $opts from (stage), technician_ids (int[]), note (string)
     * @return array ok, message, card, need_form, conflict, code (+ action_url bila ada tindakan lanjutan)
     */
    public static function move(Ticket $t, string $to, string $actor, User $u, array $opts = []): array
    {
        if (!in_array($actor, self::ACTORS, true)) return self::fail('Aktor tidak valid.', 422);
        if (!in_array($to, self::STAGES, true))    return self::fail('Tahap tujuan tidak valid.', 422);

        $conn    = self::conn($t);
        $note    = trim((string) ($opts['note'] ?? ''));
        $techIn  = array_values(array_unique(array_filter(array_map('intval', (array) ($opts['technician_ids'] ?? [])))));
        $from    = $opts['from'] ?? null;
        $after   = []; // closure notifikasi setelah commit

        try {
            $res = DB::connection($conn)->transaction(function () use ($t, $to, $actor, $u, $conn, $note, $techIn, $from, &$after) {
                /** @var Ticket|null $fresh */
                $fresh = Ticket::on($conn)->whereKey($t->getKey())->lockForUpdate()->first();
                if (!$fresh) return self::fail('Tiket tidak ditemukan.', 404);
                $fresh->load('technicians');

                if ($err = self::authorizationError($fresh, $actor, $u)) return self::fail($err, 403);
                if (!in_array($fresh->type, self::TYPES, true)) return self::fail('Jenis tiket ini tidak ada di papan.', 422);

                $current = self::stageOf($fresh);
                if ($from !== null && $from !== '' && $from !== $current) {
                    return self::fail('Tiket sudah dipindah oleh pengguna lain. Kartu diperbarui.', 409, [
                        'conflict' => true, 'card' => self::card($fresh),
                    ]);
                }

                $rule = self::moveRule($current, $to, $actor, $fresh);
                if (!$rule) {
                    $labels = self::stages();
                    return self::fail("Tidak bisa memindah dari {$labels[$current]['label']} ke {$labels[$to]['label']}.", 422, ['card' => self::card($fresh)]);
                }

                // Teknisi → Selesai wajib lewat form penyelesaian (foto/ODP/SN/redaman).
                if ($rule['need_form']) {
                    return ['ok' => false, 'message' => 'Lengkapi form penyelesaian tiket.', 'card' => self::card($fresh),
                            'need_form' => ResellerTeknisiNotifier::teknisiUrl($fresh) . '#selesaikan', 'conflict' => false, 'code' => 200];
                }

                if ($rule['needs_note'] && $note === '') return self::fail('Catatan wajib diisi untuk perpindahan ini.', 422);

                $prevIds = self::technicianIds($fresh);
                $newIds  = null; // null = penugasan tidak berubah
                if ($rule['needs_teknisi'] || ($techIn && in_array($to, ['ditugaskan', 'dikerjakan'], true) && $actor !== 'teknisi')) {
                    if (!$techIn) return self::fail('Pilih minimal satu teknisi.', 422);
                    $valid = self::validResellerTechIds((int) $fresh->reseller_id, $techIn, $conn);
                    if (count($valid) !== count($techIn)) return self::fail('Teknisi tidak valid / nonaktif / bukan teknisi mitra ini.', 422);
                    $newIds = $valid;
                }

                // Pemasangan hanya bisa ditutup setelah pelanggan diaktifkan.
                if ($to === 'ditutup' && $fresh->type === 'pemasangan') {
                    if (!self::isActivated($fresh)) {
                        return self::fail('Aktifkan pelanggan dulu sebelum menutup tiket pemasangan.', 422, [
                            'card' => self::card($fresh), 'action_url' => self::urls($fresh)[$actor === 'admin' ? 'admin' : 'reseller'],
                        ]);
                    }
                    if ($msg = \App\Http\Controllers\TicketController::installationCloseBlockedReason($fresh)) {
                        return self::fail($msg, 422, ['card' => self::card($fresh)]);
                    }
                }

                $who = self::actorName($actor, $u, $fresh);

                // ── Terapkan ──
                if ($newIds !== null) {
                    $fresh->syncTechnicians($newIds);
                    if ($fresh->type === 'pemasangan' && $fresh->prospect && !in_array((int) $fresh->prospect->technician_id, $newIds, true)) {
                        $fresh->prospect->update(['technician_id' => $newIds[0]]);
                    }
                    $fresh->unsetRelation('technicians');
                }

                $update = [];
                switch ($to) {
                    case 'antrian':
                        $fresh->syncTechnicians([]);
                        $fresh->unsetRelation('technicians');
                        $update = ['status' => 'open'];
                        break;
                    case 'ditugaskan':
                        $update = ['status' => 'open'];
                        break;
                    case 'dikerjakan':
                        $update = ['status' => 'in_progress'];
                        if ($current === 'selesai') {
                            // Revisi: buka lagi penyelesaian supaya teknisi bisa menyelesaikan ulang,
                            // dan cabut poin penyelesaian sebelumnya (diberikan lagi saat selesai ulang).
                            $update += ['resolved_at' => null, 'resolved_by' => null];
                            PointLog::on($conn)->where('pointable_type', Ticket::class)
                                ->where('pointable_id', $fresh->id)->delete();
                        }
                        break;
                    case 'ditutup':
                        $update = ['status' => 'closed', 'closed_at' => now(), 'resolved_at' => $fresh->resolved_at ?? now()];
                        break;
                }
                if ($update) $fresh->update($update);

                $fresh->load('technicians');
                $techNames = $fresh->technicians->pluck('name')->implode(', ');
                $labels    = self::stages();
                $msg = "Dipindah ke {$labels[$to]['label']} oleh {$who}";
                if (in_array($to, ['ditugaskan', 'dikerjakan'], true) && $newIds !== null && $techNames !== '') {
                    $msg .= " (teknisi: {$techNames})";
                }
                $msg .= '.';
                if ($note !== '') $msg .= ' Catatan: ' . $note;

                (new TicketProgress)->setConnection($conn)->fill([
                    'ticket_id'  => $fresh->id,
                    'actor_type' => match ($actor) { 'teknisi' => 'technician', 'reseller' => 'reseller', default => 'admin' },
                    'actor_id'   => $u->id,
                    'actor_name' => $who,
                    'message'    => mb_substr($msg, 0, 1000),
                ])->save();

                // ── Notifikasi (setelah commit) ──
                $added   = $newIds !== null ? array_values(array_diff($newIds, $prevIds)) : [];
                $current0 = $current;
                $after[] = function () use ($fresh, $to, $actor, $u, $note, $added, $current0, $who) {
                    $reseller = $fresh->reseller_id ? Reseller::find($fresh->reseller_id) : null;
                    if ($added && $to !== 'ditutup') {
                        ResellerTeknisiNotifier::assigned($fresh, $added, $reseller);
                    }
                    if ($actor === 'teknisi') {
                        if ($to === 'dikerjakan') ResellerTeknisiNotifier::ticketUpdated($fresh, 'started', $u, $note ?: null);
                        return;
                    }
                    if ($actor === 'admin' && $fresh->reseller_id) {
                        $event = match ($to) { 'ditutup' => 'closed', 'dikerjakan' => 'in_progress', default => 'progress' };
                        ResellerTeknisiNotifier::ticketUpdated($fresh, $event, $u, $note ?: null);
                    }
                    // Kabari teknisi (in-app) saat dikembalikan / revisi / ditutup / mulai atas nama.
                    $notify = array_values(array_diff(self::technicianIds($fresh), $added));
                    $title  = match (true) {
                        $current0 === 'selesai' && $to === 'dikerjakan'    => 'Revisi Tiket ' . $fresh->ticket_number,
                        $current0 === 'dikerjakan' && $to === 'ditugaskan' => 'Tiket Dikembalikan ' . $fresh->ticket_number,
                        $to === 'dikerjakan'                               => 'Tiket Dimulai ' . $fresh->ticket_number,
                        $to === 'ditutup'                                  => 'Tiket Ditutup ' . $fresh->ticket_number,
                        default                                            => null,
                    };
                    if ($notify && $title) {
                        try {
                            app(AppNotificationService::class)->notifyTechnicians($notify, 'progress_added', $title,
                                "{$who}: " . ($note !== '' ? mb_strimwidth($note, 0, 160, '…') : self::stages()[$to]['label']),
                                ResellerTeknisiNotifier::teknisiUrl($fresh));
                        } catch (\Throwable $e) {
                            Log::warning('[Kanban] notif teknisi gagal: ' . $e->getMessage(), ['ticket_id' => $fresh->id]);
                        }
                    }
                };

                $fresh->unsetRelation('kanbanLastProgress');
                return ['ok' => true, 'message' => 'Tiket dipindah ke ' . $labels[$to]['label'] . '.', 'card' => self::card($fresh),
                        'need_form' => null, 'conflict' => false, 'code' => 200];
            });
        } catch (\Throwable $e) {
            Log::error('[Kanban] pindah tiket gagal: ' . $e->getMessage(), ['ticket_id' => $t->id, 'to' => $to, 'actor' => $actor]);
            return self::fail('Gagal memindah tiket: ' . $e->getMessage(), 500);
        }

        if ($res['ok']) {
            foreach ($after as $fn) {
                try { $fn(); } catch (\Throwable $e) {
                    Log::warning('[Kanban] notifikasi gagal: ' . $e->getMessage(), ['ticket_id' => $t->id]);
                }
            }
        }
        return $res;
    }

    // ── Internal ────────────────────────────────────────────────────────────

    private static function fail(string $message, int $code, array $extra = []): array
    {
        return array_merge(['ok' => false, 'message' => $message, 'card' => null, 'need_form' => null, 'conflict' => false, 'code' => $code], $extra);
    }

    /** Pesan error otorisasi aktor terhadap tiket, null = boleh. */
    private static function authorizationError(Ticket $t, string $actor, ?User $u): ?string
    {
        if (!in_array($actor, self::ACTORS, true)) return 'Aktor tidak valid.';
        if ($actor === 'admin') {
            return $t->reseller_id ? null : 'Papan kanban hanya untuk tiket mitra.';
        }
        if (!$u) return 'Tidak terautentikasi.';

        if ($actor === 'reseller') {
            $rid = self::resellerIdForUser($u, 'reseller');
            if (!$rid || (int) $t->reseller_id !== $rid) return 'Tiket ini bukan milik mitra Anda.';
            // Tiket yang ditugaskan admin ke teknisi ISP tetap read-only bagi mitra
            // (sama dengan ResellerPortalController::resellerCanManageTicket).
            $assigned = self::technicianIds($t);
            if ($assigned && !($t->created_by !== null && (int) $t->created_by === (int) $u->id)) {
                $mine = self::validResellerTechIds($rid, $assigned, self::conn($t), false);
                if (count(array_diff($assigned, $mine)) > 0) return 'Tiket ini dikelola admin — Anda tidak bisa mengubahnya.';
            }
            return null;
        }

        // teknisi
        if (!in_array((int) $u->id, self::technicianIds($t), true)) return 'Tiket ini tidak ditugaskan ke Anda.';
        $rid = self::resellerIdForUser($u, 'teknisi');
        if ($rid !== null && (int) $t->reseller_id !== $rid) return 'Tiket ini bukan milik mitra Anda.';
        return null;
    }

    /** ID teknisi (reseller_teknisi) yang valid untuk reseller; $activeOnly → hanya user aktif. */
    private static function validResellerTechIds(int $resellerId, array $ids, string $conn, bool $activeOnly = true): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (!$resellerId || !$ids) return [];
        $valid = DB::connection($conn)->table('reseller_teknisi')
            ->where('reseller_id', $resellerId)->whereIn('user_id', $ids)
            ->pluck('user_id')->map(fn ($v) => (int) $v)->all();
        if ($activeOnly && $valid) {
            $valid = User::whereIn('id', $valid)->where('is_active', true)->pluck('id')->map(fn ($v) => (int) $v)->all();
        }
        return array_values(array_intersect($ids, $valid));
    }

    private static function technicianIds(Ticket $t): array
    {
        if ($t->relationLoaded('technicians')) {
            return $t->technicians->pluck('id')->map(fn ($v) => (int) $v)->values()->all();
        }
        return DB::connection(self::conn($t))->table('ticket_technicians')
            ->where('ticket_id', $t->id)->pluck('user_id')->map(fn ($v) => (int) $v)->values()->all();
    }

    private static function conn(Ticket $t): string
    {
        return $t->getConnectionName() ?: DB::getDefaultConnection();
    }

    private static function cardRelations(): array
    {
        return ['customer.zone', 'customer.odp', 'prospect.zone', 'prospect.odp', 'odp', 'technicians'];
    }

    private static function baseQuery(?int $resellerId, array $f, ?int $teknisiUserId): Builder
    {
        $q = Ticket::query()->whereIn('tickets.type', self::TYPES);
        $resellerId ? $q->where('tickets.reseller_id', $resellerId) : $q->whereNull('tickets.reseller_id');

        $techFilter = function (Builder $q, int $uid) {
            $q->whereExists(fn ($s) => $s->selectRaw('1')->from('ticket_technicians')
                ->whereColumn('ticket_technicians.ticket_id', 'tickets.id')
                ->where('ticket_technicians.user_id', $uid));
        };
        if ($teknisiUserId) $techFilter($q, $teknisiUserId);
        if (!empty($f['teknisi_id'])) $techFilter($q, (int) $f['teknisi_id']);

        if (!empty($f['type']) && in_array($f['type'], self::TYPES, true)) $q->where('tickets.type', $f['type']);
        if (!empty($f['priority']) && in_array($f['priority'], ['low', 'medium', 'high', 'critical'], true)) {
            $q->where('tickets.priority', $f['priority']);
        }
        if (!empty($f['zone_id'])) {
            $zid = (int) $f['zone_id'];
            $q->where(fn ($w) => $w->whereHas('customer', fn ($c) => $c->where('zone_id', $zid))
                                   ->orWhereHas('prospect', fn ($p) => $p->where('zone_id', $zid)));
        }
        if (isset($f['q']) && trim((string) $f['q']) !== '') {
            $s = '%' . trim((string) $f['q']) . '%';
            $q->where(fn ($w) => $w->where('tickets.ticket_number', 'like', $s)
                ->orWhere('tickets.title', 'like', $s)
                ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $s)->orWhere('whatsapp', 'like', $s)->orWhere('customer_id', 'like', $s))
                ->orWhereHas('prospect', fn ($p) => $p->where('name', 'like', $s)->orWhere('whatsapp', 'like', $s)));
        }
        if (!empty($f['only_overdue']) && filter_var($f['only_overdue'], FILTER_VALIDATE_BOOLEAN)) {
            $q->whereIn('tickets.status', ['open', 'in_progress'])
              ->where('tickets.created_at', '<', now()->subHours(self::slaHours()));
        }
        return $q;
    }

    private static function applyStage(Builder $q, string $key, int $closedDays): Builder
    {
        $hasTech = fn ($s) => $s->selectRaw('1')->from('ticket_technicians')->whereColumn('ticket_technicians.ticket_id', 'tickets.id');
        return match ($key) {
            'antrian'    => $q->where('tickets.status', 'open')->whereNotExists($hasTech),
            'ditugaskan' => $q->where('tickets.status', 'open')->whereExists($hasTech),
            'dikerjakan' => $q->where('tickets.status', 'in_progress'),
            'selesai'    => $q->where('tickets.status', 'resolved'),
            'ditutup'    => $q->where('tickets.status', 'closed')
                              ->whereRaw('COALESCE(tickets.closed_at, tickets.updated_at) >= ?', [now()->subDays($closedDays)->toDateTimeString()]),
        };
    }

    private static function summary(?int $resellerId, array $f, ?int $teknisiUserId, int $sla): array
    {
        $f2 = $f;
        unset($f2['only_overdue']);
        $base = self::baseQuery($resellerId, $f2, $teknisiUserId);
        $today = now()->startOfDay()->toDateTimeString();
        $avg = (clone $base)->whereNotNull('tickets.resolved_at')
            ->where('tickets.resolved_at', '>=', now()->subDays(30)->toDateTimeString())
            ->selectRaw('AVG(TIMESTAMPDIFF(MINUTE, tickets.created_at, tickets.resolved_at)) AS m')->value('m');
        return [
            'open'              => (clone $base)->whereIn('tickets.status', ['open', 'in_progress'])->count(),
            'overdue'           => (clone $base)->whereIn('tickets.status', ['open', 'in_progress'])
                                       ->where('tickets.created_at', '<', now()->subHours($sla))->count(),
            'done_today'        => (clone $base)->whereIn('tickets.status', ['resolved', 'closed'])
                                       ->whereRaw('COALESCE(tickets.resolved_at, tickets.closed_at) >= ?', [$today])->count(),
            'avg_resolve_hours' => $avg !== null ? round(((float) $avg) / 60, 1) : null,
        ];
    }

    /** Hitungan per teknisi (tiket milik reseller): ditugaskan/dikerjakan/selesai_bulan_ini/overdue. */
    private static function techCounts(Reseller $r, array $ids): array
    {
        if (!$ids) return [];
        try {
            $conn = $r->getConnectionName() ?: DB::getDefaultConnection();
            $rows = DB::connection($conn)->table('ticket_technicians as tt')
                ->join('tickets as t', 't.id', '=', 'tt.ticket_id')
                ->where('t.reseller_id', $r->id)
                ->whereIn('t.type', self::TYPES)
                ->whereIn('tt.user_id', $ids)
                ->groupBy('tt.user_id')
                ->selectRaw("tt.user_id,
                    SUM(CASE WHEN t.status = 'open' THEN 1 ELSE 0 END) AS ditugaskan,
                    SUM(CASE WHEN t.status = 'in_progress' THEN 1 ELSE 0 END) AS dikerjakan,
                    SUM(CASE WHEN t.status IN ('resolved','closed') AND COALESCE(t.resolved_at, t.closed_at) >= ? THEN 1 ELSE 0 END) AS selesai_bulan_ini,
                    SUM(CASE WHEN t.status IN ('open','in_progress') AND t.created_at < ? THEN 1 ELSE 0 END) AS overdue",
                    [now()->startOfMonth()->toDateTimeString(), now()->subHours(self::slaHours())->toDateTimeString()])
                ->get();
            $out = [];
            foreach ($rows as $row) $out[(int) $row->user_id] = $row;
            return $out;
        } catch (\Throwable $e) {
            Log::warning('[Kanban] hitung teknisi gagal: ' . $e->getMessage(), ['reseller_id' => $r->id]);
            return [];
        }
    }

    private static function preloadLastProgress(\Illuminate\Support\Collection $tickets): void
    {
        if ($tickets->isEmpty()) return;
        $conn = self::conn($tickets->first());
        $ids  = $tickets->pluck('id')->unique()->values()->all();
        $last = TicketProgress::on($conn)->whereIn('id', function ($s) use ($ids) {
            $s->selectRaw('MAX(id)')->from('ticket_progresses')->whereIn('ticket_id', $ids)->groupBy('ticket_id');
        })->get()->keyBy('ticket_id');
        foreach ($tickets as $t) {
            $t->setRelation('kanbanLastProgress', $last->get($t->id));
        }
    }

    private static function photoList(Ticket $t): array
    {
        $fields = [
            'photo_progress_1' => 'Jalur FO', 'photo_progress_2' => 'Progress 2', 'photo_modem' => 'Modem/ONT',
            'photo_odp' => 'ODP', 'photo_fo_power' => 'FO/Power', 'photo_speedtest' => 'Speedtest',
        ];
        $out = [];
        foreach ($fields as $f => $label) {
            if (!empty($t->{$f})) $out[] = ['label' => $label, 'url' => storage_url($t->{$f})];
        }
        return $out;
    }

    private static function isActivated(Ticket $t): bool
    {
        if ($t->type !== 'pemasangan') return true;
        if ($t->customer_id) return true;
        return $t->prospect?->status === 'activated';
    }

    private static function urls(Ticket $t): array
    {
        $admin = '#';
        if ($t->type === 'pemasangan' && Route::has('installation-tickets.show')) {
            $admin = route('installation-tickets.show', $t);
        } elseif ($t->type === 'gangguan' && Route::has('tickets.detail')) {
            $admin = route('tickets.detail', $t);
        }
        return [
            'reseller' => $t->reseller_id ? ResellerTeknisiNotifier::resellerUrl($t) : '#',
            'teknisi'  => ResellerTeknisiNotifier::teknisiUrl($t),
            'admin'    => $admin,
        ];
    }

    private static function actorName(string $actor, User $u, Ticket $t): string
    {
        if ($actor === 'reseller') {
            return Reseller::where('user_id', $u->id)->value('name') ?: $u->name;
        }
        return $u->name ?: 'Pengguna';
    }

    private static function priorityLabel(?string $p): string
    {
        return match ($p) {
            'low' => 'Rendah', 'medium' => 'Normal', 'high' => 'Tinggi', 'critical' => 'Kritis',
            default => (string) $p,
        };
    }

    public static function initials(?string $name): string
    {
        $parts = preg_split('/\s+/', trim((string) $name)) ?: [];
        $ini = '';
        foreach (array_slice(array_filter($parts), 0, 2) as $w) $ini .= mb_strtoupper(mb_substr($w, 0, 1));
        return $ini ?: '?';
    }

    public static function durationLabel(int $minutes): string
    {
        if ($minutes < 60) return $minutes . 'm';
        $d = intdiv($minutes, 1440);
        $h = intdiv($minutes % 1440, 60);
        $m = $minutes % 60;
        if ($d > 0) return $d . ' hari ' . $h . 'j';
        return $h . 'j ' . $m . 'm';
    }
}
