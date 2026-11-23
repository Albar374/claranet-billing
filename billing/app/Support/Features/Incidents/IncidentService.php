<?php

namespace App\Support\Features\Incidents;

use App\Models\Customer;
use App\Models\CustomerNotification;
use App\Models\Incident;
use App\Models\IncidentArea;
use App\Models\IncidentUpdate;
use App\Models\NetworkRouter;
use App\Models\Odc;
use App\Models\Odp;
use App\Models\OltDevice;
use App\Models\Pop;
use App\Models\Ticket;
use App\Models\Zone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Logika inti Insiden Gangguan Massal:
 *  - resolusi area (zona / POP / OLT / ODC / ODP) → pelanggan terdampak,
 *  - snapshot pelanggan terdampak (incident_customers) + zona turunan (status page),
 *  - timeline update → Notifikasi Grup + notifikasi portal + broadcast WA (job, throttled),
 *  - tautan otomatis tiket gangguan baru ke insiden aktif.
 */
class IncidentService
{
    /** Status pelanggan yang dianggap "terdampak". */
    public const CUSTOMER_STATUSES = ['active']; // status: active | inactive | off_sementara (isolir = service_status, tetap active)

    private static array $readyCache = [];

    /** Tabel insiden sudah ada di koneksi aktif? (di-cache per koneksi per proses) */
    public static function ready(): bool
    {
        $conn = DB::getDefaultConnection();
        if (!array_key_exists($conn, self::$readyCache)) {
            try {
                self::$readyCache[$conn] = Schema::hasTable('incidents') && Schema::hasTable('incident_customers');
            } catch (\Throwable) {
                self::$readyCache[$conn] = false;
            }
        }
        return self::$readyCache[$conn];
    }

    // ═════════════════════════════════════════════════════════════════════
    //  Area
    // ═════════════════════════════════════════════════════════════════════

    /**
     * Normalisasi input area: ['zone'=>[1,2], 'odp'=>[5]] → list [type,id,name] yang valid.
     * @return array<int, array{area_type:string, area_id:int, area_name:string}>
     */
    public function resolveAreas(array $input): array
    {
        $map = ['zone' => Zone::class, 'pop' => Pop::class, 'olt' => OltDevice::class, 'odc' => Odc::class, 'odp' => Odp::class];
        $out = [];
        foreach ($map as $type => $cls) {
            $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($input[$type] ?? [])))));
            if (!$ids) continue;
            foreach ($cls::whereIn('id', $ids)->get(['id', 'name']) as $row) {
                $out[] = ['area_type' => $type, 'area_id' => (int) $row->id, 'area_name' => mb_substr((string) $row->name, 0, 150)];
            }
        }
        return $out;
    }

    /** Pecah area menjadi set id per jenis (termasuk turunan POP→OLT→ODC→ODP). */
    public function expandAreas(iterable $areas): array
    {
        $z = $p = $o = $c = $d = [];
        foreach ($areas as $a) {
            $a = (array) (is_object($a) && method_exists($a, 'toArray') ? $a->toArray() : $a);
            $id = (int) $a['area_id'];
            match ($a['area_type']) {
                'zone' => $z[] = $id, 'pop' => $p[] = $id, 'olt' => $o[] = $id, 'odc' => $c[] = $id, 'odp' => $d[] = $id,
                default => null,
            };
        }
        if ($p) {
            $routerIds = NetworkRouter::whereIn('pop_id', $p)->pluck('id')->all();
            if ($routerIds) $o = array_merge($o, OltDevice::whereIn('router_id', $routerIds)->pluck('id')->all());
        }
        $o = array_values(array_unique(array_map('intval', $o)));
        if ($o) $c = array_merge($c, Odc::whereIn('olt_device_id', $o)->pluck('id')->all());
        $c = array_values(array_unique(array_map('intval', $c)));
        if ($c) $d = array_merge($d, Odp::whereIn('odc_id', $c)->pluck('id')->all());
        $d = array_values(array_unique(array_map('intval', $d)));

        return ['zone' => array_values(array_unique($z)), 'pop' => $p, 'olt' => $o, 'odc' => $c, 'odp' => $d];
    }

    /** Query pelanggan terdampak untuk set area (atau seluruh jaringan). */
    public function customerQuery(bool $global, iterable $areas): Builder
    {
        $q = Customer::query()->whereIn('status', self::CUSTOMER_STATUSES);
        if ($global) return $q;

        $x = $this->expandAreas($areas);
        if (!$x['zone'] && !$x['olt'] && !$x['odp']) {
            return $q->whereRaw('1 = 0');
        }
        return $q->where(function ($w) use ($x) {
            if ($x['zone']) $w->orWhereIn('zone_id', $x['zone']);
            if ($x['olt'])  $w->orWhereIn('olt_device_id', $x['olt']);
            if ($x['odp'])  $w->orWhereIn('odp_id', $x['odp']);
        });
    }

    /** Zona turunan dari area (untuk komponen status page). Global → null. */
    public function deriveZoneIds(bool $global, iterable $areas): ?array
    {
        if ($global) return null;
        $x = $this->expandAreas($areas);
        $zones = $x['zone'];
        if ($x['olt']) $zones = array_merge($zones, OltDevice::whereIn('id', $x['olt'])->whereNotNull('zone_id')->pluck('zone_id')->all());
        if ($x['odc']) $zones = array_merge($zones, Odc::whereIn('id', $x['odc'])->whereNotNull('zone_id')->pluck('zone_id')->all());
        if ($x['odp']) $zones = array_merge($zones, Odp::whereIn('id', $x['odp'])->whereNotNull('zone_id')->pluck('zone_id')->all());
        return array_values(array_unique(array_map('intval', $zones)));
    }

    // ═════════════════════════════════════════════════════════════════════
    //  Simpan insiden
    // ═════════════════════════════════════════════════════════════════════

    /**
     * Buat insiden + update pertama. $data: title, description, severity, status, is_global,
     * is_public, started_at, eta_at, areas (array per jenis), message, notify_wa.
     */
    public function create(array $data, ?int $userId = null): Incident
    {
        $areas = $this->resolveAreas((array) ($data['areas'] ?? []));

        $incident = DB::transaction(function () use ($data, $areas, $userId) {
            $status = $data['status'] ?? 'investigating';
            $incident = Incident::create([
                'title'       => $data['title'],
                'description' => $data['description'] ?? null,
                'severity'    => $data['severity'] ?? 'major',
                'status'      => $status,
                'is_global'   => (bool) ($data['is_global'] ?? false),
                'is_public'   => (bool) ($data['is_public'] ?? true),
                'started_at'  => $data['started_at'] ?? now(),
                'eta_at'      => $data['eta_at'] ?? null,
                'resolved_at' => $status === 'resolved' ? now() : null,
                'created_by'  => $userId,
                'updated_by'  => $userId,
            ]);
            $incident->code = 'INC-' . now()->format('ymd') . '-' . str_pad((string) $incident->id, 4, '0', STR_PAD_LEFT);
            $incident->save();
            foreach ($areas as $a) {
                IncidentArea::create($a + ['incident_id' => $incident->id]);
            }
            $this->syncAffected($incident);
            return $incident;
        });

        $update = IncidentUpdate::create([
            'incident_id' => $incident->id,
            'status'      => $incident->status,
            'message'     => trim((string) ($data['message'] ?? '')) ?: ($incident->description ?: 'Kami sedang menangani gangguan ini.'),
            'notify_wa'   => (bool) ($data['notify_wa'] ?? false),
            'created_by'  => $userId,
        ]);

        $this->afterUpdate($incident, $update, 'incident.created');
        return $incident;
    }

    /** Edit data insiden (tanpa membuat entri timeline). Area berubah → snapshot dihitung ulang. */
    public function edit(Incident $incident, array $data, ?int $userId = null): Incident
    {
        DB::transaction(function () use ($incident, $data, $userId) {
            $incident->fill([
                'title'       => $data['title'],
                'description' => $data['description'] ?? null,
                'severity'    => $data['severity'] ?? $incident->severity,
                'is_global'   => (bool) ($data['is_global'] ?? false),
                'is_public'   => (bool) ($data['is_public'] ?? false),
                'started_at'  => $data['started_at'] ?? $incident->started_at,
                'eta_at'      => $data['eta_at'] ?? null,
                'updated_by'  => $userId,
            ])->save();

            $incident->areas()->delete();
            foreach ($this->resolveAreas((array) ($data['areas'] ?? [])) as $a) {
                IncidentArea::create($a + ['incident_id' => $incident->id]);
            }
            $this->syncAffected($incident->fresh());
        });
        return $incident->fresh();
    }

    /** Tambah update timeline (status baru + pesan). */
    public function addUpdate(Incident $incident, string $status, ?string $message, bool $notifyWa, ?string $etaAt = null, ?int $userId = null): IncidentUpdate
    {
        $wasResolved = $incident->status === 'resolved';

        $incident->status     = $status;
        $incident->updated_by = $userId;
        if ($etaAt !== null) $incident->eta_at = $etaAt ?: null;
        if ($status === 'resolved' && !$wasResolved) $incident->resolved_at = now();
        if ($status !== 'resolved') $incident->resolved_at = null;
        $incident->save();

        // Insiden dibuka lagi → perbarui snapshot (pelanggan baru di area ikut terdampak).
        if ($wasResolved && $status !== 'resolved') $this->syncAffected($incident);

        $update = IncidentUpdate::create([
            'incident_id' => $incident->id,
            'status'      => $status,
            'message'     => trim((string) $message) ?: null,
            'notify_wa'   => $notifyWa,
            'created_by'  => $userId,
        ]);

        $event = ($status === 'resolved' && !$wasResolved) ? 'incident.resolved' : 'incident.updated';
        $this->afterUpdate($incident, $update, $event);
        return $update;
    }

    /** Hitung ulang snapshot pelanggan terdampak + zona turunan + tautkan tiket gangguan terbuka. */
    public function syncAffected(Incident $incident): int
    {
        $incident->loadMissing('areas');
        $areas = $incident->areas->map(fn ($a) => ['area_type' => $a->area_type, 'area_id' => $a->area_id])->all();

        DB::table('incident_customers')->where('incident_id', $incident->id)->delete();
        $q = $this->customerQuery((bool) $incident->is_global, $areas)
            ->toBase()->select([DB::raw((int) $incident->id . ' as incident_id'), 'id']);
        DB::table('incident_customers')->insertUsing(['incident_id', 'customer_id'], $q);

        $count = DB::table('incident_customers')->where('incident_id', $incident->id)->count();
        $incident->forceFill([
            'affected_count' => $count,
            'zone_ids'       => $this->deriveZoneIds((bool) $incident->is_global, $areas),
        ])->save();

        // Tiket gangguan yang masih terbuka dari pelanggan terdampak (dibuat sejak insiden mulai) → tautkan.
        if ($incident->isActive()) {
            $since = ($incident->started_at ?? $incident->created_at ?? now())->copy()->subHours(2);
            $ticketIds = Ticket::where('type', 'gangguan')
                ->whereNull('closed_at')
                ->whereNotIn('status', ['resolved', 'done', 'closed', 'cancelled'])
                ->where('created_at', '>=', $since)
                ->whereIn('customer_id', DB::table('incident_customers')->where('incident_id', $incident->id)->select('customer_id'))
                ->pluck('id');
            foreach ($ticketIds as $tid) {
                $this->linkTicketToIncident((int) $incident->id, (int) $tid, 'auto');
            }
        }
        return $count;
    }

    public function linkTicketToIncident(int $incidentId, int $ticketId, string $by = 'auto'): bool
    {
        return DB::table('incident_tickets')->insertOrIgnore([
            'incident_id' => $incidentId, 'ticket_id' => $ticketId, 'linked_by' => $by, 'created_at' => now(),
        ]) > 0;
    }

    /** Hook Ticket::created — tiket gangguan pelanggan di area insiden aktif → tautkan otomatis. */
    public function autoLinkTicket(Ticket $ticket): int
    {
        if (!self::ready() || !$ticket->customer_id || (string) $ticket->type !== 'gangguan') return 0;
        $ids = $this->activeIncidentIdsForCustomer((int) $ticket->customer_id);
        foreach ($ids as $id) {
            $this->linkTicketToIncident($id, (int) $ticket->id, 'auto');
        }
        return count($ids);
    }

    /** ID insiden aktif yang mengenai pelanggan (snapshot atau global). */
    public function activeIncidentIdsForCustomer(int $customerId): array
    {
        return Incident::active()
            ->where(fn ($w) => $w->where('is_global', true)
                ->orWhereIn('id', DB::table('incident_customers')->where('customer_id', $customerId)->select('incident_id')))
            ->pluck('id')->map(fn ($v) => (int) $v)->all();
    }

    /** Insiden aktif (publik) untuk pelanggan — dipakai banner portal. */
    public function activeIncidentsForCustomer(Customer $customer)
    {
        if (!self::ready()) return collect();
        return Incident::active()
            ->where(fn ($w) => $w->where('is_global', true)
                ->orWhereIn('id', DB::table('incident_customers')->where('customer_id', $customer->id)->select('incident_id')))
            ->with(['updates' => fn ($q) => $q->limit(1)])
            ->orderByDesc('started_at')
            ->get();
    }

    // ═════════════════════════════════════════════════════════════════════
    //  Notifikasi
    // ═════════════════════════════════════════════════════════════════════

    private function afterUpdate(Incident $incident, IncidentUpdate $update, string $event): void
    {
        $this->notifyGroup($incident, $update, $event);

        // Notifikasi portal + broadcast WA (job; WA hanya bila dicentang).
        try {
            if ($update->notify_wa) $update->update(['wa_state' => 'queued']);
            $conn = DB::getDefaultConnection();
            if (config('queue.default') === 'sync') {
                SendIncidentBroadcastJob::dispatchAfterResponse($update->id, $conn);
            } else {
                SendIncidentBroadcastJob::dispatch($update->id, $conn);
            }
        } catch (\Throwable $e) {
            Log::warning('Insiden: gagal antre broadcast — ' . $e->getMessage());
        }
    }

    public function groupVars(Incident $incident, ?IncidentUpdate $update = null): array
    {
        return [
            'kode'      => $incident->code ?: ('#' . $incident->id),
            'judul'     => $incident->title,
            'tingkat'   => $incident->severityLabel(),
            'status'    => $incident->statusLabel(),
            'area'      => $incident->areaSummary(),
            'jumlah'    => number_format((int) $incident->affected_count, 0, ',', '.'),
            'estimasi'  => $incident->eta_at ? $incident->eta_at->isoFormat('D MMM YYYY, HH:mm') : '-',
            'mulai'     => ($incident->started_at ?? $incident->created_at)?->isoFormat('D MMM YYYY, HH:mm') ?? '-',
            'durasi'    => $this->humanDuration($incident),
            'pesan'     => $update?->message ?: '-',
        ];
    }

    private function notifyGroup(Incident $incident, IncidentUpdate $update, string $event): void
    {
        if (!class_exists(\App\Services\GroupNotifier::class)) return;
        try {
            $url = null;
            try { $url = route('incidents.show', $incident); } catch (\Throwable) {}
            \App\Services\GroupNotifier::notify($event, [
                'vars'         => $this->groupVars($incident, $update),
                'url'          => $url,
                'subject_type' => 'Incident',
                'subject_id'   => (int) $incident->id,
                'dedupe_key'   => "incident:{$incident->id}:{$update->id}",
            ]);
        } catch (\Throwable $e) {
            Log::warning('Insiden: GroupNotifier gagal — ' . $e->getMessage());
        }
    }

    /** Pesan WA untuk pelanggan (template setting incident_wa_template / incident_wa_template_resolved). */
    public function waMessage(Incident $incident, IncidentUpdate $update, Customer $customer): string
    {
        $resolved = $update->status === 'resolved';
        $tpl = trim((string) setting($resolved ? 'incident_wa_template_resolved' : 'incident_wa_template', ''));
        if ($tpl === '') {
            $tpl = $resolved
                ? "✅ *Gangguan Telah Pulih — {nama_isp}*\n\nYth. {nama},\nGangguan \"{judul}\" di area Anda telah selesai ditangani.\n{pesan}\n\nBila koneksi belum normal, silakan restart modem atau hubungi kami.\nInfo: {link}\n\nTerima kasih atas kesabaran Anda 🙏"
                : "⚠️ *Info Gangguan — {nama_isp}*\n\nYth. {nama},\nSaat ini terjadi gangguan: *{judul}*\nStatus: *{status}*\n{pesan}\nEstimasi selesai: {estimasi}\n\nPantau perkembangan: {link}\nMohon maaf atas ketidaknyamanannya 🙏";
        }
        $link = '';
        try { $link = route('status.incident', $incident); } catch (\Throwable) {}
        $vars = $this->groupVars($incident, $update) + [
            'nama'         => $customer->name,
            'id_pelanggan' => $customer->customer_id,
            'nama_isp'     => (string) setting('company_name', config('app.name')),
            'link'         => $link,
        ];
        return strtr($tpl, collect($vars)->mapWithKeys(fn ($v, $k) => ['{' . $k . '}' => (string) $v])->all());
    }

    /**
     * Notifikasi portal (lonceng) + feed aplikasi pelanggan untuk semua pelanggan terdampak (snapshot
     * incident_customers) — bulk insert lewat CustomerNotifier::sendMany.
     *   outage_started  — update pertama insiden / insiden dibuka lagi (push FCM bila dikonfigurasi)
     *   outage_resolved — insiden selesai (push FCM bila dikonfigurasi)
     *   incident        — update lanjutan lainnya (hanya lonceng/feed, tanpa push; sama seperti sebelumnya)
     */
    public function portalNotify(Incident $incident, IncidentUpdate $update): int
    {
        if (!Schema::hasTable('customer_notifications')) return 0;

        $resolved = $update->status === 'resolved';
        $prevStatus = IncidentUpdate::where('incident_id', $incident->id)->where('id', '<', $update->id)
            ->orderByDesc('id')->value('status');
        $started = !$resolved && ($prevStatus === null || $prevStatus === 'resolved');
        $type = $resolved ? 'outage_resolved' : ($started ? 'outage_started' : 'incident');

        $title = $resolved ? 'Gangguan Telah Pulih' : 'Info Gangguan: ' . mb_substr($incident->title, 0, 150);
        $body  = mb_substr(($update->message ?: $incident->statusLabel()), 0, 480);
        $url   = null;
        try { $url = mb_substr(route('status.incident', $incident), 0, 300); } catch (\Throwable) {}

        $ids = (function () use ($incident) {
            foreach (DB::table('incident_customers')->where('incident_id', $incident->id)->orderBy('customer_id')
                ->lazy(500) as $r) {
                yield (int) $r->customer_id;
            }
        })();

        return \App\Support\Features\CustomerNotifier::sendMany($ids, $type, $title, $body, $url,
            ['screen' => 'outage', 'id' => (int) $incident->id], $type !== 'incident', DB::getDefaultConnection(),
            // Update lanjutan boleh berdekatan (mis. "ditemukan" lalu "pemantauan") → jangan dianggap duplikat.
            $type !== 'incident');
    }

    public function humanDuration(Incident $incident): string
    {
        $start = $incident->started_at ?? $incident->created_at;
        if (!$start) return '-';
        $mins = (int) $start->diffInMinutes($incident->resolved_at ?? now());
        if ($mins < 60) return $mins . ' menit';
        $h = intdiv($mins, 60);
        if ($h < 24) return $h . ' jam ' . ($mins % 60) . ' menit';
        return intdiv($h, 24) . ' hari ' . ($h % 24) . ' jam';
    }
}
