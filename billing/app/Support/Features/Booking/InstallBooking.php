<?php

namespace App\Support\Features\Booking;

use App\Models\InstallationRequest;
use App\Models\Regional;
use App\Models\StaffNotification;
use App\Models\User;
use App\Models\Zone;
use App\Services\CompanyContext;
use App\Services\Signup\SignupService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * BOOKING JADWAL PEMASANGAN — engine (CONTRACT B).
 *
 * Template slot mingguan (hari, jam, kuota) opsional per area (zone) / regional, dengan tim/teknisi default. Slot tersedia
 * untuk sebuah lokasi = template paling spesifik yang ada (area → regional → umum), dikurangi tanggal tutup (umum / area),
 * mulai H+booking_lead_days, kuota per (slot, tanggal) dihitung dari booking yang tidak dibatalkan.
 * reserve() / reschedule() mengunci baris slot (lockForUpdate) sebelum menghitung kuota → tidak bisa overbooking.
 *
 * Saklar: booking_enabled (default 0). Mati → availableSlots() kosong, reserve online & ubah jadwal pelanggan ditolak;
 * halaman admin tetap bisa dibuka untuk menyiapkan slot. Setelah setiap perubahan dipanggil
 * BookingNotifier::dispatch('booked'|'rescheduled'|'cancelled') (WA pelanggan, milik sisi pelanggan) + StaffNotification
 * ke teknisi/tim yang ditugaskan.
 *
 * Data dipin ke koneksi InstallationRequest (DB A) — lihat model Booking.
 */
class InstallBooking
{
    public const STATUSES = [
        'booked'      => 'Terjadwal',
        'rescheduled' => 'Dijadwal Ulang',
        'cancelled'   => 'Dibatalkan',
        'done'        => 'Selesai',
        'no_show'     => 'Tidak Hadir',
    ];

    public const STATUS_TONE = [
        'booked'      => 'info',
        'rescheduled' => 'warning',
        'cancelled'   => 'neutral',
        'done'        => 'success',
        'no_show'     => 'danger',
    ];

    /** Booking yang masih menunggu kunjungan. */
    public const ACTIVE = ['booked', 'rescheduled'];

    /** Status yang memakai kuota slot (semua kecuali dibatalkan). */
    public const USES_QUOTA = ['booked', 'rescheduled', 'done', 'no_show'];

    public const SOURCES = ['online' => 'Online', 'admin' => 'Admin', 'sales' => 'Sales', 'teknisi' => 'Teknisi'];

    public const WEEKDAYS = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];

    private const MONTHS = [1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des'];

    public const STAFF_NOTIF_TYPE = 'booking';
    public const PERMISSION = 'booking.index';
    public const PERMISSION_EDIT = 'booking.index.edit';
    public const MAX_DAYS = 60;

    /** @var array<string, bool> */
    private static array $ready = [];
    private static ?array $zoneNames = null;
    private static ?array $regionalNames = null;

    // ── Saklar & pengaturan ──────────────────────────────────────────────────
    public static function enabled(): bool
    {
        try {
            return (string) setting('booking_enabled', '0') === '1' && self::ready();
        } catch (\Throwable) {
            return false;
        }
    }

    /** Koneksi data booking (= koneksi InstallationRequest, DB A). */
    public static function conn(): string
    {
        try {
            return (new Booking())->getConnectionName() ?: CompanyContext::CONNECTION_A;
        } catch (\Throwable) {
            return CompanyContext::CONNECTION_A;
        }
    }

    public static function ready(?string $conn = null): bool
    {
        $conn ??= self::conn();
        if (!empty(self::$ready[$conn])) return true;
        try {
            $s = Schema::connection($conn);
            $ok = $s->hasTable('install_bookings') && $s->hasTable('install_booking_slots') && $s->hasTable('install_booking_closed_dates');
        } catch (\Throwable) {
            return false;
        }
        if ($ok) self::$ready[$conn] = true;
        return $ok;
    }

    /** Booking online paling cepat H+N (0–30, default 1). */
    public static function leadDays(): int
    {
        return max(0, min(30, (int) setting('booking_lead_days', '1')));
    }

    /** Berapa hari ke depan slot ditawarkan (1–60, default 14). */
    public static function windowDays(): int
    {
        return max(1, min(self::MAX_DAYS, (int) setting('booking_window_days', '14')));
    }

    /** Batas ubah jadwal oleh pelanggan (0–10, default 2). */
    public static function maxReschedule(): int
    {
        return max(0, min(10, (int) setting('booking_max_reschedule', '2')));
    }

    /** Ubah jadwal oleh pelanggan ditolak bila jadwal tinggal < N jam (0–168, default 12). */
    public static function rescheduleMinHours(): int
    {
        return max(0, min(168, (int) setting('booking_reschedule_min_hours', '12')));
    }

    /** Radius (meter) ODP terdekat untuk menentukan area dari koordinat (100–20000, default 1500). */
    public static function zoneRadius(): int
    {
        return max(100, min(20000, (int) setting('booking_zone_radius_m', '1500')));
    }

    public static function notifyTechnician(): bool
    {
        return (string) setting('booking_notify_technician', '1') === '1';
    }

    // ── Label ────────────────────────────────────────────────────────────────
    /** "Senin, 1 Des 2026 · 08:00–10:00" (tanpa ketergantungan locale server). */
    public static function label(string $date, string $start, string $end): string
    {
        return self::dateLabel($date) . ' · ' . $start . '–' . $end;
    }

    public static function dateLabel(string $date): string
    {
        try {
            $d = Carbon::parse($date);
        } catch (\Throwable) {
            return $date;
        }
        return self::WEEKDAYS[$d->dayOfWeekIso] . ', ' . $d->day . ' ' . self::MONTHS[$d->month] . ' ' . $d->year;
    }

    /** @return array<int, string> zone id => nama (DB booking) */
    public static function zoneNames(): array
    {
        if (self::$zoneNames !== null) return self::$zoneNames;
        try {
            return self::$zoneNames = Zone::on(self::conn())->orderBy('name')->pluck('name', 'id')->all();
        } catch (\Throwable) {
            return self::$zoneNames = [];
        }
    }

    /** @return array<int, string> regional id => nama (DB booking) */
    public static function regionalNames(): array
    {
        if (self::$regionalNames !== null) return self::$regionalNames;
        try {
            return self::$regionalNames = Regional::on(self::conn())->orderBy('name')->pluck('name', 'id')->all();
        } catch (\Throwable) {
            return self::$regionalNames = [];
        }
    }

    public static function flushCache(): void
    {
        self::$zoneNames = null;
        self::$regionalNames = null;
    }

    // ── Area ─────────────────────────────────────────────────────────────────
    /**
     * Area (zone) dari zoneId atau koordinat (ODP aktif terdekat ber-zone dalam booking_zone_radius_m).
     * @return array{id:int, regional_id:?int}|null
     */
    public static function resolveZone(?float $lat, ?float $lng, ?int $zoneId): ?array
    {
        $conn = self::conn();
        try {
            if ($zoneId) {
                $z = Zone::on($conn)->whereKey($zoneId)->first(['id', 'regional_id']);
                return $z ? ['id' => (int) $z->id, 'regional_id' => $z->regional_id ? (int) $z->regional_id : null] : ['id' => $zoneId, 'regional_id' => null];
            }
            if ($lat === null || $lng === null) return null;
            $row = DB::connection($conn)->table('odps')
                ->selectRaw('zone_id, ROUND(6371000 * acos(LEAST(1, GREATEST(-1,
                    cos(radians(?)) * cos(radians(latitude)) * cos(radians(longitude) - radians(?)) +
                    sin(radians(?)) * sin(radians(latitude))))), 0) as distance', [$lat, $lng, $lat])
                ->whereNotNull('zone_id')->whereNotNull('latitude')->whereNotNull('longitude')->where('is_active', true)
                ->orderBy('distance')->first();
            if (!$row || $row->distance === null || (float) $row->distance > self::zoneRadius()) return null;
            $regional = Zone::on($conn)->whereKey((int) $row->zone_id)->value('regional_id');
            return ['id' => (int) $row->zone_id, 'regional_id' => $regional ? (int) $regional : null];
        } catch (\Throwable $e) {
            Log::info('[Booking] resolve area gagal: ' . $e->getMessage());
            return $zoneId ? ['id' => $zoneId, 'regional_id' => null] : null;
        }
    }

    /**
     * Template slot aktif yang berlaku untuk area: slot area tsb bila ada; jika tidak, slot regional area tsb; jika tidak,
     * slot umum (tanpa area & regional).
     */
    public static function applicableSlots(?array $zone): Collection
    {
        $all = BookingSlot::where('is_active', true)->orderBy('weekday')->orderBy('start_time')->get();
        if ($zone) {
            $z = $all->where('zone_id', $zone['id']);
            if ($z->isNotEmpty()) return $z->values();
            if (!empty($zone['regional_id'])) {
                $r = $all->whereNull('zone_id')->where('regional_id', $zone['regional_id']);
                if ($r->isNotEmpty()) return $r->values();
            }
        }
        return $all->whereNull('zone_id')->whereNull('regional_id')->values();
    }

    /** Tanggal tutup (Y-m-d) dalam rentang: umum + area tsb. */
    public static function closedDates(string $from, string $to, ?int $zoneId): array
    {
        return BookingClosedDate::whereDate('date', '>=', $from)->whereDate('date', '<=', $to)
            ->where(fn ($w) => $zoneId ? $w->whereNull('zone_id')->orWhere('zone_id', $zoneId) : $w->whereNull('zone_id'))
            ->get(['date'])->map(fn ($c) => $c->date->toDateString())->unique()->values()->all();
    }

    public static function isClosed(string $date, ?int $zoneId): bool
    {
        return in_array($date, self::closedDates($date, $date, $zoneId), true);
    }

    /** Jumlah booking pemakai kuota per "slot_id|Y-m-d" dalam rentang. */
    private static function usage(array $slotIds, string $from, string $to): array
    {
        if (!$slotIds) return [];
        return Booking::whereIn('slot_id', $slotIds)->whereIn('status', self::USES_QUOTA)
            ->whereDate('booking_date', '>=', $from)->whereDate('booking_date', '<=', $to)
            ->selectRaw('slot_id, booking_date, COUNT(*) as n')->groupBy('slot_id', 'booking_date')->get()
            ->mapWithKeys(fn ($r) => [(int) $r->slot_id . '|' . Carbon::parse($r->booking_date)->toDateString() => (int) $r->n])->all();
    }

    // ── CONTRACT B ───────────────────────────────────────────────────────────
    /**
     * Slot tersedia mulai max($from, hari ini + lead days) selama $days hari.
     * @return array<int, array{date:string, slot_id:int, start:string, end:string, label:string, remaining:int}>
     */
    public static function availableSlots(?float $lat, ?float $lng, ?int $zoneId, Carbon $from, int $days = 14): array
    {
        if (!self::enabled()) return [];
        try {
            return self::slotsFor(self::resolveZone($lat, $lng, $zoneId), $from, $days, self::leadDays());
        } catch (\Throwable $e) {
            Log::warning('[Booking] availableSlots gagal: ' . $e->getMessage());
            return [];
        }
    }

    /** Inti availableSlots (dipakai juga booking manual admin, tanpa saklar & lead $lead hari). */
    public static function slotsFor(?array $zone, Carbon $from, int $days, int $lead): array
    {
        $days = max(1, min(self::MAX_DAYS, $days));
        $now = Carbon::now(config('app.timezone'));
        $start = Carbon::parse($from->toDateString(), config('app.timezone'))->startOfDay();
        $earliest = $now->copy()->startOfDay()->addDays(max(0, $lead));
        if ($start->lt($earliest)) $start = $earliest;
        $end = $start->copy()->addDays($days - 1);

        $templates = self::applicableSlots($zone);
        if ($templates->isEmpty()) return [];
        $zoneId = $zone['id'] ?? null;
        $closed = array_flip(self::closedDates($start->toDateString(), $end->toDateString(), $zoneId));
        $used = self::usage($templates->pluck('id')->all(), $start->toDateString(), $end->toDateString());

        $out = [];
        for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
            $date = $d->toDateString();
            if (isset($closed[$date])) continue;
            $best = [];
            foreach ($templates as $t) {
                if ((int) $t->weekday !== $d->dayOfWeekIso) continue;
                $slotStart = Carbon::parse($date . ' ' . $t->start_time, config('app.timezone'));
                if ($slotStart->lte($now)) continue;
                $key = $t->id . '|' . $date;
                $remaining = (int) $t->quota - (int) ($used[$key] ?? 0);
                if ($remaining <= 0) continue;
                // Beberapa template ber-jam sama (mis. dua tim) → satu pilihan, slot dengan sisa terbanyak.
                $k = $t->start_time . '-' . $t->end_time;
                if (isset($best[$k]) && $best[$k]['remaining'] >= $remaining) continue;
                $best[$k] = [
                    'date'      => $date,
                    'slot_id'   => (int) $t->id,
                    'start'     => (string) $t->start_time,
                    'end'       => (string) $t->end_time,
                    'label'     => self::label($date, (string) $t->start_time, (string) $t->end_time),
                    'remaining' => $remaining,
                ];
            }
            ksort($best);
            foreach ($best as $row) $out[] = $row;
        }
        return $out;
    }

    /**
     * Pesan slot untuk request pemasangan. $source online|admin|sales|teknisi. Online wajib fitur aktif & >= H+lead days;
     * sumber lain (staf) cukup tabel siap & tanggal >= hari ini.
     * @throws BookingException slot penuh / tutup / tidak valid / request sudah punya jadwal aktif
     */
    public static function reserve(InstallationRequest $req, string $date, int $slotId, string $source = 'online'): Booking
    {
        if (!self::ready()) throw new BookingException('Fitur jadwal pemasangan belum siap.');
        $source = array_key_exists($source, self::SOURCES) ? $source : 'online';
        if ($source === 'online' && !self::enabled()) throw new BookingException('Pemilihan jadwal pemasangan sedang tidak tersedia.');
        if (in_array((string) $req->status, ['rejected'], true)) throw new BookingException('Request pemasangan ini sudah ditolak.');

        $pin = SignupService::parsePin($req->maps_pin);
        // Staf saja (pelanggan = publik / token Sanctum, bukan user web).
        $by = $source !== 'online' && auth()->guard('web')->check() ? auth()->guard('web')->id() : null;

        $booking = DB::connection(self::conn())->transaction(function () use ($req, $date, $slotId, $source, $pin, $by) {
            $slot = self::lockSlot($slotId);
            if (Booking::where('installation_request_id', $req->id)->whereIn('status', self::ACTIVE)->lockForUpdate()->first(['id'])) {
                throw new BookingException('Request ini sudah punya jadwal pemasangan aktif. Gunakan ubah jadwal.');
            }
            $zoneId = $slot->zone_id ?: (self::resolveZone($pin[0] ?? null, $pin[1] ?? null, null)['id'] ?? null);
            $date = self::validateSlotDate($slot, $date, $zoneId, $source === 'online' ? self::leadDays() : 0);
            self::assertQuota($slot, $date);

            return Booking::create([
                'installation_request_id' => $req->id,
                'slot_id'          => $slot->id,
                'booking_date'     => $date,
                'start_time'       => $slot->start_time,
                'end_time'         => $slot->end_time,
                'zone_id'          => $zoneId,
                'status'           => 'booked',
                'token'            => self::newToken(),
                'source'           => $source,
                'reschedule_count' => 0,
                'assigned_user_id' => $slot->assigned_user_id,
                'assigned_role'    => $slot->assigned_user_id ? null : $slot->team_role,
                'customer_name'    => mb_substr((string) $req->name, 0, 150),
                'customer_phone'   => mb_substr((string) $req->whatsapp, 0, 30),
                'created_by'       => $by,
            ]);
        });

        self::notifyStaff($booking, 'Jadwal pemasangan baru', 'Pemasangan ' . $booking->customer_name . ' — ' . $booking->scheduleLabel() . '.');
        self::dispatchEvent('booked', $booking);
        return $booking;
    }

    /** Cari booking dari token self-service di semua DB perusahaan (pola Investor::findByToken). */
    public static function findByToken(string $token): ?Booking
    {
        if (!preg_match('/^[A-Za-z0-9]{40}$/', $token)) return null;
        try {
            $conns = app(CompanyContext::class)->allConnections();
        } catch (\Throwable) {
            $conns = [CompanyContext::CONNECTION_A];
        }
        $conns = array_values(array_unique(array_merge([self::conn()], $conns)));
        foreach ($conns as $conn) {
            try {
                if (!config("database.connections.{$conn}") || !self::ready($conn)) continue;
                $b = Booking::on($conn)->where('token', $token)->first();
                if ($b) return $b;
            } catch (\Throwable) {
                // koneksi tidak tersedia → coba berikutnya
            }
        }
        return null;
    }

    /**
     * Ubah jadwal. $by = 'customer' (halaman self-service: wajib fitur aktif, batas booking_max_reschedule, ditolak bila
     * jadwal lama tinggal < booking_reschedule_min_hours jam, minimal H+lead days) atau nama/id staf (tanpa batas tsb).
     * @throws BookingException
     */
    public static function reschedule(Booking $b, string $date, int $slotId, string $by = 'customer'): Booking
    {
        if (!self::ready()) throw new BookingException('Fitur jadwal pemasangan belum siap.');
        $isCustomer = $by === 'customer';
        if ($isCustomer && !self::enabled()) throw new BookingException('Ubah jadwal sedang tidak tersedia. Silakan hubungi kami.');

        $booking = DB::connection(self::conn())->transaction(function () use ($b, $date, $slotId, $by, $isCustomer) {
            $slot = self::lockSlot($slotId);
            $cur = Booking::whereKey($b->id)->lockForUpdate()->first();
            if (!$cur) throw new BookingException('Jadwal pemasangan tidak ditemukan.');
            if (!$cur->isActive()) throw new BookingException('Jadwal ini sudah ' . strtolower($cur->statusLabel()) . ' dan tidak bisa diubah.');

            if ($isCustomer) {
                $max = self::maxReschedule();
                if ((int) $cur->reschedule_count >= $max) {
                    throw new BookingException($max > 0
                        ? "Jadwal sudah diubah {$cur->reschedule_count} kali (maksimal {$max}). Silakan hubungi kami untuk perubahan lagi."
                        : 'Jadwal tidak dapat diubah sendiri. Silakan hubungi kami.');
                }
                $startsAt = $cur->startsAt();
                $minH = self::rescheduleMinHours();
                if ($startsAt && Carbon::now(config('app.timezone'))->addHours($minH)->gt($startsAt)) {
                    throw new BookingException("Jadwal tidak bisa diubah kurang dari {$minH} jam sebelum kunjungan. Silakan hubungi kami.");
                }
            }

            $zoneId = $slot->zone_id ?: $cur->zone_id;
            $date = self::validateSlotDate($slot, $date, $zoneId, $isCustomer ? self::leadDays() : 0);
            if ((int) $cur->slot_id === (int) $slot->id && $cur->booking_date->toDateString() === $date) {
                throw new BookingException('Jadwal baru sama dengan jadwal sekarang.');
            }
            self::assertQuota($slot, $date, $cur->id);

            // Penugasan masih default slot lama (bukan diatur manual) → ikut default slot baru.
            $old = $cur->slot_id && (int) $cur->slot_id !== (int) $slot->id ? BookingSlot::find($cur->slot_id) : null;
            $followsSlot = $old
                && (int) $cur->assigned_user_id === (int) $old->assigned_user_id
                && (string) $cur->assigned_role === (string) ($old->assigned_user_id ? '' : $old->team_role);
            $cur->fill([
                'slot_id'          => $slot->id,
                'booking_date'     => $date,
                'start_time'       => $slot->start_time,
                'end_time'         => $slot->end_time,
                'zone_id'          => $zoneId,
                'status'           => 'rescheduled',
                'reschedule_count' => (int) $cur->reschedule_count + 1,
                'rescheduled_by'   => mb_substr($by, 0, 50),
                'rescheduled_at'   => now(),
            ]);
            if ($followsSlot) {
                $cur->assigned_user_id = $slot->assigned_user_id;
                $cur->assigned_role = $slot->assigned_user_id ? null : $slot->team_role;
            }
            $cur->save();
            return $cur;
        });

        $b->setRawAttributes($booking->getAttributes(), true);
        self::notifyStaff($booking, 'Jadwal pemasangan diubah', 'Pemasangan ' . $booking->customer_name . ' dipindah ke ' . $booking->scheduleLabel()
            . ($isCustomer ? ' (oleh pelanggan).' : '.'));
        self::dispatchEvent('rescheduled', $booking);
        return $booking;
    }

    /** Batalkan booking aktif. $by = 'customer' | nama staf. @throws BookingException */
    public static function cancel(Booking $b, string $by, ?string $reason = null): void
    {
        if (!self::ready()) throw new BookingException('Fitur jadwal pemasangan belum siap.');
        if ($by === 'customer' && !self::enabled()) throw new BookingException('Pembatalan jadwal sedang tidak tersedia. Silakan hubungi kami.');

        $booking = DB::connection(self::conn())->transaction(function () use ($b, $by, $reason) {
            $cur = Booking::whereKey($b->id)->lockForUpdate()->first();
            if (!$cur) throw new BookingException('Jadwal pemasangan tidak ditemukan.');
            if (!$cur->isActive()) throw new BookingException('Jadwal ini sudah ' . strtolower($cur->statusLabel()) . '.');
            $cur->fill([
                'status'        => 'cancelled',
                'cancelled_by'  => mb_substr($by, 0, 50),
                'cancel_reason' => $reason !== null && trim($reason) !== '' ? mb_substr(trim($reason), 0, 255) : null,
                'cancelled_at'  => now(),
            ])->save();
            return $cur;
        });

        $b->setRawAttributes($booking->getAttributes(), true);
        self::notifyStaff($booking, 'Jadwal pemasangan dibatalkan', 'Pemasangan ' . $booking->customer_name . ' (' . $booking->scheduleLabel() . ') dibatalkan'
            . ($by === 'customer' ? ' oleh pelanggan' : '') . ($booking->cancel_reason ? ': ' . $booking->cancel_reason : '') . '.');
        self::dispatchEvent('cancelled', $booking);
    }

    public static function selfServiceUrl(Booking $b): string
    {
        if (Route::has('booking.public.show')) {
            try {
                return route('booking.public.show', $b->token);
            } catch (\Throwable) {
                // jatuh ke URL langsung
            }
        }
        return url('/jadwal-pasang/' . $b->token);
    }

    // ── Admin ────────────────────────────────────────────────────────────────
    /** Tandai selesai dipasang / tidak hadir (pelanggan tidak di tempat). */
    public static function markDone(Booking $b, ?User $by = null): Booking
    {
        return self::close($b, 'done', $by);
    }

    public static function markNoShow(Booking $b, ?User $by = null, ?string $note = null): Booking
    {
        return self::close($b, 'no_show', $by, $note);
    }

    private static function close(Booking $b, string $status, ?User $by, ?string $note = null): Booking
    {
        if (!self::ready()) throw new BookingException('Fitur jadwal pemasangan belum siap.');
        return DB::connection(self::conn())->transaction(function () use ($b, $status, $by, $note) {
            $cur = Booking::whereKey($b->id)->lockForUpdate()->first();
            if (!$cur) throw new BookingException('Jadwal pemasangan tidak ditemukan.');
            if (!$cur->isActive()) throw new BookingException('Jadwal ini sudah ' . strtolower($cur->statusLabel()) . '.');
            $attrs = ['status' => $status];
            if ($status === 'done') {
                $attrs += ['done_at' => now(), 'done_by' => $by?->id];
            } else {
                $attrs += ['no_show_at' => now()];
            }
            if ($note !== null && trim($note) !== '') {
                $attrs['notes'] = mb_substr(trim(($cur->notes ? $cur->notes . "\n" : '') . trim($note)), 0, 2000);
            }
            $cur->fill($attrs)->save();
            return $cur;
        });
    }

    /** Tugaskan teknisi (perorangan mengalahkan tim) + notifikasi ke penanggung jawab baru. */
    public static function assign(Booking $b, ?int $userId, ?string $role): Booking
    {
        if (!$b->isActive()) throw new BookingException('Jadwal ini sudah ditutup.');
        $role = $userId ? null : (trim((string) $role) ?: null);
        $b->forceFill(['assigned_user_id' => $userId ?: null, 'assigned_role' => $role])->save();
        self::notifyStaff($b, 'Tugas pemasangan terjadwal', 'Pemasangan ' . $b->customer_name . ' — ' . $b->scheduleLabel() . '.');
        return $b;
    }

    /** Booking aktif terakhir untuk request (null bila tidak ada). */
    public static function activeFor(InstallationRequest $req): ?Booking
    {
        if (!self::ready()) return null;
        return Booking::where('installation_request_id', $req->id)->whereIn('status', self::ACTIVE)->latest('id')->first();
    }

    // ── Template slot & tanggal tutup ───────────────────────────────────────
    /** Simpan template slot. $data: weekday, start_time, end_time, quota, zone_id?, regional_id?, team_role?, assigned_user_id?, is_active, notes?. */
    public static function saveSlot(array $data, ?BookingSlot $slot = null): BookingSlot
    {
        $weekday = (int) ($data['weekday'] ?? 0);
        if (!isset(self::WEEKDAYS[$weekday])) throw new BookingException('Pilih hari slot.');
        $start = self::normTime((string) ($data['start_time'] ?? ''));
        $end = self::normTime((string) ($data['end_time'] ?? ''));
        if (!$start || !$end) throw new BookingException('Jam mulai & selesai wajib berformat HH:MM.');
        if ($end <= $start) throw new BookingException('Jam selesai harus setelah jam mulai.');
        $zoneId = (int) ($data['zone_id'] ?? 0) ?: null;
        $regionalId = $zoneId ? null : ((int) ($data['regional_id'] ?? 0) ?: null);
        $userId = (int) ($data['assigned_user_id'] ?? 0) ?: null;
        $role = $userId ? null : (trim((string) ($data['team_role'] ?? '')) ?: null);

        $attrs = [
            'weekday'          => $weekday,
            'start_time'       => $start,
            'end_time'         => $end,
            'quota'            => max(1, min(999, (int) ($data['quota'] ?? 1))),
            'zone_id'          => $zoneId,
            'regional_id'      => $regionalId,
            'team_role'        => $role ? mb_substr($role, 0, 100) : null,
            'assigned_user_id' => $userId,
            'is_active'        => (bool) ($data['is_active'] ?? true),
            'notes'            => isset($data['notes']) && trim((string) $data['notes']) !== '' ? mb_substr(trim((string) $data['notes']), 0, 255) : null,
        ];
        if ($slot) {
            $slot->fill($attrs)->save();
            return $slot;
        }
        return BookingSlot::create($attrs);
    }

    /** Hapus slot: tanpa riwayat booking → dihapus; ada booking → dinonaktifkan (booking tetap). */
    public static function deleteSlot(BookingSlot $slot): string
    {
        if (Booking::where('slot_id', $slot->id)->exists()) {
            $slot->update(['is_active' => false]);
            return 'deactivated';
        }
        $slot->delete();
        return 'deleted';
    }

    public static function addClosedDate(string $date, ?int $zoneId, ?string $reason, ?User $by = null): BookingClosedDate
    {
        try {
            $d = Carbon::parse($date)->toDateString();
        } catch (\Throwable) {
            throw new BookingException('Tanggal tidak valid.');
        }
        $exists = BookingClosedDate::whereDate('date', $d)
            ->when($zoneId, fn ($q) => $q->where('zone_id', $zoneId), fn ($q) => $q->whereNull('zone_id'))->first();
        if ($exists) {
            $exists->update(['reason' => $reason ? mb_substr($reason, 0, 150) : $exists->reason]);
            return $exists;
        }
        return BookingClosedDate::create([
            'date' => $d, 'zone_id' => $zoneId ?: null, 'reason' => $reason ? mb_substr($reason, 0, 150) : null, 'created_by' => $by?->id,
        ]);
    }

    /** Booking aktif yang terdampak tanggal tutup (untuk peringatan admin). */
    public static function affectedByClosed(BookingClosedDate $c): int
    {
        return Booking::whereIn('status', self::ACTIVE)->whereDate('booking_date', $c->date->toDateString())
            ->when($c->zone_id, fn ($q) => $q->where('zone_id', $c->zone_id))->count();
    }

    /** Boleh mengelola booking (Administrator / Developer / booking.index.edit). */
    public static function canManage(?User $u): bool
    {
        if (!$u) return false;
        try {
            $ctx = app(\App\Services\DeveloperRoleContextService::class);
            if ($ctx->canUseDeveloperBypass($u) || $u->hasRole('Administrator')) return true;
            return $ctx->canAccessPermission($u, self::PERMISSION_EDIT);
        } catch (\Throwable) {
            return false;
        }
    }

    /** Data kotak "Jadwal Pemasangan" di detail request (null = jangan tampil). */
    public static function requestPanel(InstallationRequest $req, ?User $u): ?array
    {
        try {
            if (!self::enabled()) return null;
            $active = self::activeFor($req);
            $last = $active ?: Booking::where('installation_request_id', $req->id)->latest('id')->first();
            $canManage = self::canManage($u);
            $choices = [];
            if (!$active && $canManage && (string) $req->status !== 'rejected') {
                $pin = SignupService::parsePin($req->maps_pin);
                $choices = self::slotsFor(self::resolveZone($pin[0] ?? null, $pin[1] ?? null, null), Carbon::now(), self::windowDays(), 0);
            }
            return ['active' => $active, 'last' => $last, 'canManage' => $canManage, 'choices' => $choices];
        } catch (\Throwable $e) {
            Log::info('[Booking] panel request gagal: ' . $e->getMessage());
            return null;
        }
    }

    // ── Cakupan teknisi ──────────────────────────────────────────────────────
    public static function roleNames(User $u): array
    {
        try {
            return $u->getRoleNames()->map(fn ($n) => (string) $n)->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /** Booking milik teknisi: ditugaskan langsung, atau ke tim (role) teknisi tanpa orang tertentu. */
    public static function scopeAssigned(Builder $q, User $u, string $table = 'install_bookings'): void
    {
        $roles = self::roleNames($u) ?: ['__tanpa_role__'];
        $q->where(function ($w) use ($u, $roles, $table) {
            $w->where("{$table}.assigned_user_id", $u->id)
              ->orWhere(fn ($r) => $r->whereNull("{$table}.assigned_user_id")->whereIn("{$table}.assigned_role", $roles));
        });
    }

    public static function isAssigned(User $u, Booking $b): bool
    {
        if ($b->assigned_user_id) return (int) $b->assigned_user_id === (int) $u->id;
        if ($b->assigned_role) return in_array($b->assigned_role, self::roleNames($u), true);
        return false;
    }

    /** User id penanggung jawab: perorangan, atau anggota aktif role tim. */
    public static function assigneeIds(Booking $b): array
    {
        if ($b->assigned_user_id) return [(int) $b->assigned_user_id];
        if (!$b->assigned_role) return [];
        try {
            $role = $b->assigned_role;
            return User::query()->where('is_active', true)
                ->whereHas('roles', fn ($r) => $r->where('name', $role))
                ->limit(200)->pluck('id')->map(fn ($v) => (int) $v)->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /** Ringkasan hari: total aktif, selesai, tidak hadir, dibatalkan, belum ditugaskan. */
    public static function daySummary(string $date): array
    {
        $rows = Booking::whereDate('booking_date', $date)->get(['id', 'status', 'assigned_user_id', 'assigned_role']);
        return [
            'active'     => $rows->whereIn('status', self::ACTIVE)->count(),
            'done'       => $rows->where('status', 'done')->count(),
            'no_show'    => $rows->where('status', 'no_show')->count(),
            'cancelled'  => $rows->where('status', 'cancelled')->count(),
            'unassigned' => $rows->whereIn('status', self::ACTIVE)->filter(fn ($b) => !$b->assigned_user_id && !$b->assigned_role)->count(),
        ];
    }

    // ── Helper ───────────────────────────────────────────────────────────────
    public static function normTime(string $t): ?string
    {
        $t = trim($t);
        if (!preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?$/', $t, $m)) return null;
        $h = (int) $m[1]; $i = (int) $m[2];
        if ($h > 23 || $i > 59) return null;
        return sprintf('%02d:%02d', $h, $i);
    }

    public static function newToken(): string
    {
        do {
            $token = Str::random(40);
        } while (Booking::where('token', $token)->exists());
        return $token;
    }

    private static function lockSlot(int $slotId): BookingSlot
    {
        $slot = BookingSlot::whereKey($slotId)->lockForUpdate()->first();
        if (!$slot || !$slot->is_active) throw new BookingException('Slot jadwal tidak tersedia. Silakan pilih slot lain.');
        return $slot;
    }

    /** Validasi tanggal untuk slot: format, hari slot, tidak lewat, minimal H+$lead, tidak tutup. Mengembalikan Y-m-d. */
    private static function validateSlotDate(BookingSlot $slot, string $date, ?int $zoneId, int $lead): string
    {
        try {
            $d = Carbon::createFromFormat('Y-m-d', trim($date), config('app.timezone'))->startOfDay();
        } catch (\Throwable) {
            throw new BookingException('Tanggal jadwal tidak valid.');
        }
        $date = $d->toDateString();
        if ($d->dayOfWeekIso !== (int) $slot->weekday) {
            throw new BookingException('Slot ' . $slot->timeLabel() . ' hanya tersedia hari ' . $slot->weekdayLabel() . '.');
        }
        $now = Carbon::now(config('app.timezone'));
        if (Carbon::parse($date . ' ' . $slot->start_time, config('app.timezone'))->lte($now)) {
            throw new BookingException('Slot tersebut sudah lewat. Silakan pilih jadwal lain.');
        }
        if ($lead > 0 && $d->lt($now->copy()->startOfDay()->addDays($lead))) {
            throw new BookingException('Jadwal paling cepat ' . $lead . ' hari dari sekarang.');
        }
        if ($d->gt($now->copy()->startOfDay()->addDays(self::MAX_DAYS + max(0, $lead)))) {
            throw new BookingException('Tanggal jadwal terlalu jauh.');
        }
        if (self::isClosed($date, $zoneId)) {
            throw new BookingException('Tanggal ' . self::dateLabel($date) . ' tutup / libur. Silakan pilih tanggal lain.');
        }
        return $date;
    }

    /** Kuota slot pada tanggal (dipanggil setelah slot dikunci). */
    private static function assertQuota(BookingSlot $slot, string $date, ?int $exceptBookingId = null): void
    {
        $used = Booking::where('slot_id', $slot->id)->whereDate('booking_date', $date)->whereIn('status', self::USES_QUOTA)
            ->when($exceptBookingId, fn ($q) => $q->whereKeyNot($exceptBookingId))->count();
        if ($used >= (int) $slot->quota) {
            throw new BookingException('Slot ' . self::label($date, (string) $slot->start_time, (string) $slot->end_time) . ' sudah penuh. Silakan pilih slot lain.');
        }
    }

    private static function dispatchEvent(string $event, Booking $b): void
    {
        try {
            if (class_exists(BookingNotifier::class) && method_exists(BookingNotifier::class, 'dispatch')) {
                BookingNotifier::dispatch($event, $b);
            }
        } catch (\Throwable $e) {
            Log::warning("[Booking] notifier {$event} #{$b->id}: " . $e->getMessage());
        }
    }

    /** StaffNotification ke penanggung jawab booking (setting booking_notify_technician). */
    public static function notifyStaff(Booking $b, string $title, string $body): int
    {
        if (!self::notifyTechnician()) return 0;
        $n = 0;
        foreach (array_values(array_unique(self::assigneeIds($b))) as $uid) {
            try {
                $u = User::find($uid);
                $url = null;
                if ($u && $u->isPortalOnly()) {
                    $url = Route::has('teknisi.booking.index') ? route('teknisi.booking.index', ['date' => $b->booking_date?->toDateString()]) : null;
                } elseif (Route::has('booking.show')) {
                    $url = route('booking.show', $b->id);
                }
                StaffNotification::create([
                    'user_id' => $uid,
                    'type'    => self::STAFF_NOTIF_TYPE,
                    'title'   => mb_substr($title, 0, 190),
                    'body'    => mb_substr($body, 0, 500),
                    'url'     => $url,
                ]);
                $n++;
            } catch (\Throwable $e) {
                Log::info('[Booking] notifikasi staf gagal user=' . $uid . ': ' . $e->getMessage());
            }
        }
        return $n;
    }
}
