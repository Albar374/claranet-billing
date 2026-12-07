<?php

namespace App\Support\Features\Dispatch;

use App\Models\Ticket;
use App\Models\TicketProgress;
use App\Models\User;
use App\Services\CompanyContext;
use App\Support\Features\CustomerNotifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * SMART DISPATCH — saran teknisi terdekat & paling longgar untuk tiket, auto-assign tiket gangguan
 * baru (opsional), dan alur perjalanan teknisi "Berangkat" (on_the_way) / "Tiba di lokasi" (arrived)
 * dengan notifikasi ETA ke pelanggan (lonceng/aplikasi + WhatsApp).
 *
 * Lokasi teknisi (terbaru HARI INI, sumber mana pun): status perjalanan (ticket_tech_status),
 * GPS browser (system_logs.latitude/longitude, Monitoring Aktivitas), titik absensi HRIS
 * (hr_attendance_records via hr_employees.user_id). Bila tidak ada → lokasi kantor/home base
 * karyawan (hr_employees.office_location_id → hr_office_locations). Koordinat tiket = customer
 * (gangguan) atau prospect (pemasangan).
 *
 * Skor = jarak_km (tanpa lokasi = NO_LOCATION_KM) + tiket_aktif × dispatch_load_weight_km.
 * Kandidat = User::assignableTeknisi(..., reseller tiket) — aturan scope teknisi ISP/mitra yang sama
 * dengan penugasan manual (TicketController::guardTeknisiScope).
 *
 * Saklar (setting):
 *   dispatch_enabled          (default 1) — kotak Saran Teknisi + tombol Berangkat/Tiba
 *   dispatch_auto_assign      (default 0) — tiket gangguan baru tanpa teknisi → saran teratas
 *   dispatch_notify_customer  (default 1) — notifikasi OTW / tiba ke pelanggan
 *   dispatch_speed_kmh        (default 25) — kecepatan rata-rata untuk ETA default
 *   dispatch_load_weight_km   (default 3)  — bobot 1 tiket aktif setara N km
 *
 * Status teknisi untuk API (C4): assigned | on_the_way | arrived | working | done.
 */
class SmartDispatch
{
    public const TABLE = 'ticket_tech_status';
    public const TYPE_TICKET = 'ticket';
    public const STATUSES = ['assigned', 'on_the_way', 'arrived', 'working', 'done'];
    public const NO_LOCATION_KM = 50.0;
    public const DEFAULT_ETA = 30;

    /** @var array<string,bool> */
    private static array $ready = [];

    // ── Saklar ───────────────────────────────────────────────────────────────

    public static function enabled(): bool
    {
        return (string) setting('dispatch_enabled', '1') !== '0';
    }

    public static function autoAssignEnabled(): bool
    {
        return self::enabled() && (string) setting('dispatch_auto_assign', '0') === '1';
    }

    public static function notifyCustomerEnabled(): bool
    {
        return (string) setting('dispatch_notify_customer', '1') !== '0';
    }

    public static function speedKmh(): float
    {
        $v = (float) setting('dispatch_speed_kmh', '25');
        return $v >= 1 ? $v : 25.0;
    }

    public static function loadWeightKm(): float
    {
        $v = (float) setting('dispatch_load_weight_km', '3');
        return $v >= 0 ? $v : 3.0;
    }

    public static function ready(?string $conn = null): bool
    {
        $conn ??= DB::getDefaultConnection();
        if (!array_key_exists($conn, self::$ready)) {
            try {
                self::$ready[$conn] = Schema::connection($conn)->hasTable(self::TABLE);
            } catch (\Throwable) {
                return false;
            }
        }
        return self::$ready[$conn];
    }

    public static function flushCache(): void
    {
        self::$ready = [];
    }

    public static function connOf(Ticket $t): string
    {
        return $t->getConnectionName() ?: DB::getDefaultConnection();
    }

    // ── Geometri ─────────────────────────────────────────────────────────────

    /** Jarak great-circle (km). */
    public static function haversine(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
        return $r * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /** ETA (menit) dari jarak pada kecepatan dispatch_speed_kmh, minimal 5 menit. */
    public static function etaFromDistance(?float $km): int
    {
        if ($km === null) return self::DEFAULT_ETA;
        return max(5, (int) ceil($km / self::speedKmh() * 60));
    }

    private static function coord($lat, $lng): ?array
    {
        if (!is_numeric($lat) || !is_numeric($lng)) return null;
        $lat = (float) $lat;
        $lng = (float) $lng;
        if (($lat == 0.0 && $lng == 0.0) || abs($lat) > 90 || abs($lng) > 180) return null;
        return ['lat' => $lat, 'lng' => $lng];
    }

    /** Koordinat lokasi tiket: pelanggan, atau calon pelanggan untuk tiket pemasangan. */
    public static function ticketCoords(Ticket $t): ?array
    {
        try {
            if ($t->customer_id && ($c = $t->customer)) {
                if ($xy = self::coord($c->latitude, $c->longitude)) return $xy;
            }
            if ($t->prospect_id && ($p = $t->prospect)) {
                if ($xy = self::coord($p->latitude ?? null, $p->longitude ?? null)) return $xy;
            }
        } catch (\Throwable) {
        }
        return null;
    }

    // ── Data teknisi ─────────────────────────────────────────────────────────

    /** @return string[] koneksi perusahaan yang tersedia */
    private static function connections(?string $first = null): array
    {
        try {
            $all = app(CompanyContext::class)->allConnections();
        } catch (\Throwable) {
            $all = [CompanyContext::CONNECTION_A];
        }
        return array_values(array_unique(array_filter(array_merge([$first], $all))));
    }

    /**
     * Jumlah tiket aktif (open / in_progress, belum ditutup) per teknisi di semua perusahaan.
     * @param int[] $userIds
     * @return array<int,int>
     */
    public static function loads(array $userIds): array
    {
        $out = array_fill_keys($userIds, 0);
        if (!$userIds) return $out;
        foreach (self::connections() as $conn) {
            try {
                $rows = DB::connection($conn)->table('ticket_technicians as tt')
                    ->join('tickets as t', 't.id', '=', 'tt.ticket_id')
                    ->whereIn('tt.user_id', $userIds)
                    ->whereIn('t.status', ['open', 'in_progress'])
                    ->whereNull('t.closed_at')
                    ->groupBy('tt.user_id')
                    ->selectRaw('tt.user_id as uid, COUNT(*) as c')
                    ->get();
                foreach ($rows as $r) $out[(int) $r->uid] = ($out[(int) $r->uid] ?? 0) + (int) $r->c;
            } catch (\Throwable) {
                // koneksi B tidak tersedia
            }
        }
        return $out;
    }

    /**
     * Lokasi terakhir teknisi hari ini (atau home base).
     * @param int[] $userIds
     * @return array<int,array{lat:float,lng:float,source:string,at:?string}>
     */
    public static function lastLocations(array $userIds): array
    {
        $best = [];
        if (!$userIds) return $best;
        $today = now()->startOfDay();
        $offer = function (int $uid, $lat, $lng, string $source, $at) use (&$best) {
            $xy = self::coord($lat, $lng);
            if (!$xy) return;
            $at = $at ? (string) $at : null;
            if (!isset($best[$uid]) || ($at !== null && ($best[$uid]['at'] === null || strcmp($at, $best[$uid]['at']) > 0))) {
                $best[$uid] = $xy + ['source' => $source, 'at' => $at];
            }
        };

        foreach (self::connections() as $conn) {
            // 1. Status perjalanan (Berangkat/Tiba) hari ini.
            try {
                if (self::ready($conn)) {
                    DB::connection($conn)->table(self::TABLE)
                        ->whereIn('user_id', $userIds)->whereNotNull('lat')->whereNotNull('lng')
                        ->where('created_at', '>=', $today)
                        ->orderBy('created_at')
                        ->get(['user_id', 'lat', 'lng', 'created_at'])
                        ->each(fn ($r) => $offer((int) $r->user_id, $r->lat, $r->lng, 'perjalanan', $r->created_at));
                }
            } catch (\Throwable) {
            }
            // 2. GPS browser (Monitoring Aktivitas).
            try {
                DB::connection($conn)->table('system_logs')
                    ->whereIn('user_id', $userIds)->whereNotNull('latitude')->whereNotNull('longitude')
                    ->where('created_at', '>=', $today)
                    ->orderByDesc('id')->limit(500)
                    ->get(['user_id', 'latitude', 'longitude', 'created_at'])
                    ->each(fn ($r) => $offer((int) $r->user_id, $r->latitude, $r->longitude, 'gps', $r->created_at));
            } catch (\Throwable) {
            }
            // 3. Titik absensi HRIS hari ini.
            try {
                DB::connection($conn)->table('hr_attendance_records as a')
                    ->join('hr_employees as e', 'e.id', '=', 'a.employee_id')
                    ->whereIn('e.user_id', $userIds)
                    ->where('a.captured_at', '>=', $today)
                    ->get(['e.user_id', 'a.latitude', 'a.longitude', 'a.captured_at'])
                    ->each(fn ($r) => $offer((int) $r->user_id, $r->latitude, $r->longitude, 'absensi', $r->captured_at));
            } catch (\Throwable) {
            }
        }

        // 4. Home base: lokasi kantor karyawan (tanpa waktu → hanya bila belum ada lokasi hari ini).
        $missing = array_values(array_diff($userIds, array_keys($best)));
        if ($missing) {
            foreach (self::connections() as $conn) {
                try {
                    DB::connection($conn)->table('hr_employees as e')
                        ->join('hr_office_locations as o', 'o.id', '=', 'e.office_location_id')
                        ->whereIn('e.user_id', $missing)
                        ->get(['e.user_id', 'o.latitude', 'o.longitude'])
                        ->each(function ($r) use (&$best) {
                            $uid = (int) $r->user_id;
                            if (!isset($best[$uid]) && ($xy = self::coord($r->latitude, $r->longitude))) {
                                $best[$uid] = $xy + ['source' => 'kantor', 'at' => null];
                            }
                        });
                } catch (\Throwable) {
                }
            }
        }
        return $best;
    }

    // ── Saran ────────────────────────────────────────────────────────────────

    /** ID teknisi yang sudah ditugaskan ke tiket. */
    public static function assignedIds(Ticket $t): array
    {
        try {
            return DB::connection(self::connOf($t))->table('ticket_technicians')
                ->where('ticket_id', $t->id)->pluck('user_id')->map(fn ($v) => (int) $v)->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Teknisi yang disarankan untuk tiket, urut skor terkecil.
     *
     * @return array<int,array{id:int,name:string,phone:?string,distance_km:?float,load:int,source:?string,eta_minutes:int,score:float}>
     */
    public static function suggest(Ticket $ticket, int $limit = 3, bool $excludeAssigned = true): array
    {
        try {
            $resellerId = $ticket->reseller_id ? (int) $ticket->reseller_id : null;
            $cands = \App\Support\Features\Branch\BranchStaff::preferred(User::assignableTeknisi(['id', 'name', 'phone'], $resellerId), \App\Support\Features\Branch\BranchStaff::branchIdForTicket($ticket)); // MULTI CABANG
        } catch (\Throwable $e) {
            Log::info('[SmartDispatch] kandidat gagal: ' . $e->getMessage());
            return [];
        }
        if ($excludeAssigned && $ticket->id) {
            $assigned = self::assignedIds($ticket);
            $cands = $cands->reject(fn ($u) => in_array((int) $u->id, $assigned, true))->values();
        }
        if ($cands->isEmpty()) return [];

        $ids = $cands->pluck('id')->map(fn ($v) => (int) $v)->all();
        $loads = self::loads($ids);
        $locs = self::lastLocations($ids);
        $target = self::ticketCoords($ticket);
        $weight = self::loadWeightKm();

        $rows = [];
        foreach ($cands as $u) {
            $uid = (int) $u->id;
            $loc = $locs[$uid] ?? null;
            $dist = ($target && $loc) ? round(self::haversine($loc['lat'], $loc['lng'], $target['lat'], $target['lng']), 2) : null;
            $load = (int) ($loads[$uid] ?? 0);
            $rows[] = [
                'id'          => $uid,
                'name'        => (string) $u->name,
                'phone'       => $u->phone ?? null,
                'distance_km' => $dist,
                'load'        => $load,
                'source'      => $loc['source'] ?? null,
                'eta_minutes' => self::etaFromDistance($dist),
                'score'       => round(($dist ?? self::NO_LOCATION_KM) + $load * $weight, 3),
            ];
        }
        usort($rows, fn ($a, $b) => [$a['score'], $a['load'], $a['name']] <=> [$b['score'], $b['load'], $b['name']]);
        return array_slice($rows, 0, max(1, $limit));
    }

    // ── Auto-assign ──────────────────────────────────────────────────────────

    /**
     * Tiket gangguan baru tanpa teknisi → tugaskan saran teratas (bila dispatch_auto_assign = 1).
     * Tidak pernah melempar exception. Return id teknisi yang ditugaskan, atau null.
     */
    public static function autoAssign(Ticket $ticket): ?int
    {
        try {
            if (!self::autoAssignEnabled()) return null;
            if ($ticket->type !== null && $ticket->type !== 'gangguan') return null;
            if (in_array($ticket->status, ['resolved', 'closed'], true) || $ticket->closed_at) return null;
            if (self::assignedIds($ticket)) return null;
            // Pelanggan mitra pada tiket tanpa reseller_id → scope teknisi ambigu, biarkan admin.
            if (!$ticket->reseller_id && $ticket->customer_id && $ticket->customer?->reseller_id) return null;

            $top = self::suggest($ticket, 1)[0] ?? null;
            if (!$top) return null;

            $ticket->syncTechnicians([$top['id']]);
            $conn = self::connOf($ticket);
            try {
                $p = new TicketProgress();
                $p->setConnection($conn);
                $p->forceFill([
                    'ticket_id'  => $ticket->id,
                    'actor_type' => 'admin',
                    'actor_id'   => null,
                    'actor_name' => 'Smart Dispatch',
                    'message'    => 'Teknisi ditugaskan otomatis: ' . $top['name']
                        . ($top['distance_km'] !== null ? ' (±' . $top['distance_km'] . ' km, ' : ' (')
                        . $top['load'] . ' tiket aktif).',
                ])->save();
            } catch (\Throwable) {
            }
            try {
                $ticket->unsetRelation('technicians');
                app(\App\Services\WhatsappService::class)->sendTicketTechNotification($ticket, [$top['id']]);
            } catch (\Throwable $e) {
                Log::info('[SmartDispatch] WA teknisi gagal: ' . $e->getMessage());
            }
            return $top['id'];
        } catch (\Throwable $e) {
            Log::warning('[SmartDispatch] auto-assign gagal tiket=' . $ticket->id . ': ' . $e->getMessage());
            return null;
        }
    }

    // ── Status perjalanan teknisi ────────────────────────────────────────────

    /** Baris status terakhir tiket (opsional: status tertentu). */
    public static function latestRow(Ticket $t, ?string $status = null): ?object
    {
        $conn = self::connOf($t);
        if (!self::ready($conn)) return null;
        try {
            return DB::connection($conn)->table(self::TABLE)
                ->where('ticket_type', self::TYPE_TICKET)->where('ticket_id', $t->id)
                ->when($status, fn ($q) => $q->where('status', $status))
                ->orderByDesc('created_at')->orderByDesc('id')->first();
        } catch (\Throwable) {
            return null;
        }
    }

    /** Status teknisi untuk tampilan & API: done > on_the_way > arrived/working > assigned. */
    public static function statusFor(Ticket $t, ?object $row = null): string
    {
        if (in_array($t->status, ['resolved', 'closed'], true) || $t->closed_at) return 'done';
        $s = $row->status ?? null;
        if ($s === 'on_the_way') return 'on_the_way';
        if ($s === 'arrived') return $t->status === 'in_progress' ? 'working' : 'arrived';
        if ($s === 'working' || $t->status === 'in_progress') return 'working';
        return 'assigned';
    }

    /**
     * Catat Berangkat (on_the_way) / Tiba (arrived) + progres tiket + notifikasi pelanggan.
     * Return baris yang disimpan, atau null bila tabel belum ada.
     */
    public static function record(Ticket $t, User $tech, string $status, ?int $eta = null, ?float $lat = null, ?float $lng = null): ?array
    {
        if (!in_array($status, ['on_the_way', 'arrived'], true)) return null;
        $conn = self::connOf($t);
        if (!self::ready($conn)) return null;

        $xy = self::coord($lat, $lng);
        if ($status === 'on_the_way') {
            $eta = $eta !== null && $eta > 0 ? min($eta, 1440) : self::defaultEta($t, (int) $tech->id, $xy);
        } else {
            $eta = null;
        }
        $row = [
            'ticket_type' => self::TYPE_TICKET,
            'ticket_id'   => $t->id,
            'user_id'     => (int) $tech->id,
            'status'      => $status,
            'eta_minutes' => $eta,
            'lat'         => $xy['lat'] ?? null,
            'lng'         => $xy['lng'] ?? null,
            'created_at'  => now(),
        ];
        DB::connection($conn)->table(self::TABLE)->insert($row);

        try {
            $p = new TicketProgress();
            $p->setConnection($conn);
            $p->forceFill([
                'ticket_id'  => $t->id,
                'actor_type' => 'technician',
                'actor_id'   => $tech->id,
                'actor_name' => $tech->name,
                'message'    => $status === 'on_the_way'
                    ? "Teknisi berangkat menuju lokasi (perkiraan tiba ±{$eta} menit)."
                    : 'Teknisi sudah tiba di lokasi.',
            ])->save();
        } catch (\Throwable) {
        }

        self::notifyCustomer($t, $tech, $status, $eta);
        return $row;
    }

    /** ETA default: jarak lokasi (GPS kiriman / lokasi terakhir) ke pelanggan pada dispatch_speed_kmh. */
    public static function defaultEta(Ticket $t, int $userId, ?array $from = null): int
    {
        $target = self::ticketCoords($t);
        $from ??= self::lastLocations([$userId])[$userId] ?? null;
        if (!$target || !$from) return self::DEFAULT_ETA;
        return self::etaFromDistance(self::haversine($from['lat'], $from['lng'], $target['lat'], $target['lng']));
    }

    /** Notifikasi OTW / tiba ke pelanggan: lonceng + aplikasi (CustomerNotifier) + WhatsApp. */
    public static function notifyCustomer(Ticket $t, User $tech, string $status, ?int $eta): void
    {
        if (!self::notifyCustomerEnabled()) return;
        $conn = self::connOf($t);
        $name = (string) $tech->name;
        $otw = $status === 'on_the_way';
        $type = $otw ? 'ticket_tech_otw' : 'ticket_tech_arrived';
        $title = $otw ? 'Teknisi menuju lokasi' : 'Teknisi sudah tiba';
        $body = $otw
            ? "Teknisi {$name} sedang menuju lokasi Anda, perkiraan tiba ±{$eta} menit."
            : "Teknisi {$name} sudah tiba di lokasi Anda.";

        $customer = null;
        try {
            $customer = $t->customer_id ? $t->customer : null;
        } catch (\Throwable) {
        }

        if ($customer) {
            // URL sama dengan notifikasi tiket lain (…/pelanggan/tiket/{id}) — daftar notifikasi
            // aplikasi menurunkan id tiket dari url (endpoint daftar tidak mengirim target).
            try {
                $url = Route::has('pelanggan.tickets.show') ? route('pelanggan.tickets.show', $t->id) : url('/pelanggan/tiket/' . $t->id);
            } catch (\Throwable) {
                $url = '/pelanggan/tiket/' . $t->id;
            }
            CustomerNotifier::send((int) $customer->id, $type, $title, $body, $url,
                ['screen' => 'ticket', 'id' => (int) $t->id], true, $conn,
                ['ticket_id' => (string) $t->id, 'ticket_number' => (string) $t->ticket_number]);
        }

        // WhatsApp: pelanggan, atau calon pelanggan (tiket pemasangan).
        if (!setting('whatsapp_enabled')) return;
        try {
            $phone = (string) ($customer?->whatsapp ?: ($t->prospect_id ? ($t->prospect?->whatsapp ?? '') : ''));
            if ($phone === '') return;
            $hello = 'Halo ' . ($customer?->name ?? $t->prospect?->name ?? 'Pelanggan') . ', ';
            $msg = $hello . lcfirst($body) . "\nTiket: {$t->ticket_number}\nTerima kasih.";
            app(\App\Services\WhatsappService::class)->send($phone, $msg, null, $type);
        } catch (\Throwable $e) {
            Log::info('[SmartDispatch] WA pelanggan gagal: ' . $e->getMessage());
        }
    }

    // ── API / tampilan pelanggan (kontrak C4) ────────────────────────────────

    public static function normalizePhone(?string $phone): ?string
    {
        $d = preg_replace('/\D+/', '', (string) $phone);
        if ($d === '') return null;
        if (str_starts_with($d, '0')) $d = '62' . substr($d, 1);
        elseif (str_starts_with($d, '8')) $d = '62' . $d;
        return $d;
    }

    /**
     * Info teknisi untuk pelanggan:
     * null | {name, phone, status, eta_minutes, on_the_way_at}.
     */
    public static function technicianInfo(Ticket $t): ?array
    {
        try {
            $techs = $t->relationLoaded('technicians') ? $t->technicians : $t->technicians()->get();
            if (!$techs || $techs->isEmpty()) return null;

            $row = self::latestRow($t);
            $tech = ($row ? $techs->firstWhere('id', (int) $row->user_id) : null) ?? $techs->first();
            $otw = self::latestRow($t, 'on_the_way');
            if ($otw && (int) $otw->user_id !== (int) $tech->id) $otw = null;

            return [
                'name'          => (string) $tech->name,
                'phone'         => self::normalizePhone($tech->phone ?? null),
                'status'        => self::statusFor($t, $row),
                'eta_minutes'   => $otw && $otw->eta_minutes !== null ? (int) $otw->eta_minutes : null,
                'on_the_way_at' => $otw && $otw->created_at ? \Illuminate\Support\Carbon::parse($otw->created_at)->toIso8601String() : null,
            ];
        } catch (\Throwable $e) {
            Log::info('[SmartDispatch] technicianInfo gagal: ' . $e->getMessage());
            return null;
        }
    }

    /** Label status Indonesia. */
    public static function statusLabel(string $s): string
    {
        return match ($s) {
            'on_the_way' => 'Menuju lokasi',
            'arrived'    => 'Tiba di lokasi',
            'working'    => 'Sedang dikerjakan',
            'done'       => 'Selesai',
            default      => 'Ditugaskan',
        };
    }
}
