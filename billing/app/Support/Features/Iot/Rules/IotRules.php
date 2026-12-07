<?php

namespace App\Support\Features\Iot\Rules;

use App\Models\IotAlert;
use App\Models\IotRule;
use App\Models\Setting;
use App\Models\StaffNotification;
use App\Models\Ticket;
use App\Models\User;
use App\Services\CompanyContext;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * MODUL PERANGKAT IoT — Aturan & Peringatan.
 *
 *  - Evaluasi: listener IotReadingIngested / IotDeviceStatusChanged (register(), satu baris di AppServiceProvider)
 *    + command iot:rules-check tiap menit (durasi, offline, jendela jadwal). Data perangkat dibaca dari
 *    iot_devices (last_values / online / last_seen_at) di koneksi perusahaan perangkat.
 *  - Kondisi harus terpenuhi terus-menerus selama duration_minutes (iot_rule_states.since) → peringatan dibuka
 *    (satu peringatan terbuka per aturan × perangkat = dedup). Peringatan baru dalam cooldown_minutes sejak
 *    peringatan sebelumnya diberitahukan → dicatat tanpa notifikasi/tiket/insiden (anti-flapping).
 *  - Kondisi kembali normal + auto_resolve → peringatan selesai + pesan "pulih" ke tujuan WA & staf yang sama.
 *  - Aksi: nomor WA, grup WA (JID), tujuan notifikasi cabang perangkat (branch_notify_targets aktif cabang
 *    perangkat — semua event, unik per tujuan), notifikasi staf (role/user), tiket gangguan (tanpa pelanggan;
 *    pelanggan diisi bila lokasi perangkat = pelanggan), insiden (IncidentService, hanya lokasi POP/ODC).
 * Master: iot_enabled (default 0) + iot_rules_enabled (default 1). Tidak pernah melempar exception ke pemanggil.
 */
class IotRules
{
    public const PERMISSION = 'iot.index';
    public const STAFF_NOTIF_TYPE = 'iot_alert';

    public const READING_EVENT = 'App\\Support\\Features\\Iot\\Events\\IotReadingIngested';
    public const STATUS_EVENT  = 'App\\Support\\Features\\Iot\\Events\\IotDeviceStatusChanged';

    public const OPERATORS = [
        '>'       => 'lebih dari (>)',
        '>='      => 'minimal (≥)',
        '<'       => 'kurang dari (<)',
        '<='      => 'maksimal (≤)',
        '=='      => 'sama dengan (=)',
        '!='      => 'tidak sama dengan (≠)',
        'offline' => 'Perangkat offline',
    ];

    public const SEVERITIES = [
        'info'     => ['label' => 'Info',      'badge' => 'bg-blue-100 text-blue-700',     'tone' => 'info',    'wa' => 'ℹ️'],
        'warning'  => ['label' => 'Peringatan', 'badge' => 'bg-yellow-100 text-yellow-700', 'tone' => 'warning', 'wa' => '⚠️'],
        'critical' => ['label' => 'Kritis',    'badge' => 'bg-red-100 text-red-700',       'tone' => 'danger',  'wa' => '🚨'],
    ];

    public const STATUSES = [
        'open'         => ['label' => 'Terbuka',     'badge' => 'bg-red-100 text-red-700',       'tone' => 'danger'],
        'acknowledged' => ['label' => 'Ditangani',   'badge' => 'bg-yellow-100 text-yellow-700', 'tone' => 'warning'],
        'resolved'     => ['label' => 'Selesai',     'badge' => 'bg-green-100 text-green-700',   'tone' => 'success'],
    ];

    /** Metrik standar CONTRACT I: key => [label, satuan]. */
    public const METRICS = [
        'power_on'        => ['Relay menyala (1/0)', ''],
        'mains'           => ['Listrik PLN (1 ada / 0 padam)', ''],
        'voltage'         => ['Tegangan', 'V'],
        'current'         => ['Arus', 'A'],
        'power'           => ['Daya', 'W'],
        'energy_kwh'      => ['Energi kumulatif', 'kWh'],
        'temperature'     => ['Suhu', '°C'],
        'humidity'        => ['Kelembapan', '%'],
        'door_open'       => ['Pintu terbuka (1/0)', ''],
        'smoke'           => ['Asap (1/0)', ''],
        'water_leak'      => ['Kebocoran air (1/0)', ''],
        'battery_pct'     => ['Baterai', '%'],
        'ups_on_battery'  => ['UPS pakai baterai (1/0)', ''],
        'ups_load_pct'    => ['Beban UPS', '%'],
        'ups_runtime_min' => ['Sisa waktu UPS', 'menit'],
        'rssi'            => ['Sinyal (RSSI)', 'dBm'],
    ];

    public const DEVICE_TYPES = [
        'relay' => 'Relay', 'plug' => 'Smart plug', 'power_meter' => 'Power meter', 'sensor_th' => 'Sensor suhu/kelembapan',
        'sensor_door' => 'Sensor pintu', 'sensor_smoke' => 'Sensor asap', 'sensor_water' => 'Sensor air', 'ups' => 'UPS',
        'generic' => 'Lainnya',
    ];

    public const LOCATION_TYPES = [
        'pop' => 'POP', 'odc' => 'ODC', 'odp' => 'ODP', 'office' => 'Kantor', 'customer' => 'Pelanggan', 'other' => 'Lainnya',
    ];

    public const DAYS = [1 => 'Sen', 2 => 'Sel', 3 => 'Rab', 4 => 'Kam', 5 => 'Jum', 6 => 'Sab', 7 => 'Min'];

    private const TICKET_PRIORITY = ['info' => 'low', 'warning' => 'high', 'critical' => 'critical'];

    /** Batas perangkat per aturan per putaran rules-check. */
    private const DEVICE_CAP = 2000;

    private static array $ready = [];
    /** @var array<string, array{conn:string,id:int}> antrean evaluasi request HTTP (diproses saat terminating) */
    private static array $pending = [];
    private static bool $hooked = false;

    // ── Saklar ─────────────────────────────────────────────────────────────

    public static function enabled(): bool
    {
        try {
            $iot = class_exists(\App\Support\Features\Iot\Iot::class)
                ? (bool) \App\Support\Features\Iot\Iot::enabled()
                : (string) Setting::get('iot_enabled', '0') === '1';
            return $iot && (string) Setting::get('iot_rules_enabled', '1') === '1';
        } catch (\Throwable) {
            return false;
        }
    }

    public static function ready(?string $conn = null): bool
    {
        $conn = $conn ?: DB::getDefaultConnection();
        if (!empty(self::$ready[$conn])) return true;
        try {
            $s = Schema::connection($conn);
            $ok = $s->hasTable('iot_rules') && $s->hasTable('iot_alerts') && $s->hasTable('iot_rule_states') && $s->hasTable('iot_devices');
        } catch (\Throwable) {
            $ok = false;
        }
        if ($ok) self::$ready[$conn] = true;
        return $ok;
    }

    /** Koneksi perusahaan untuk command (single-company → hanya A). */
    public static function connections(): array
    {
        return CompanyContext::singleCompany()
            ? [CompanyContext::CONNECTION_A]
            : [CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B];
    }

    /** Hanya untuk tes. */
    public static function resetForTests(): void
    {
        self::$pending = [];
        self::$hooked = false;
    }

    // ── Listener (dipanggil sekali dari AppServiceProvider::boot) ─────────────

    public static function register(): void
    {
        try {
            Event::listen(self::READING_EVENT, fn ($e) => self::onEvent($e));
            Event::listen(self::STATUS_EVENT, fn ($e) => self::onEvent($e));
        } catch (\Throwable $e) {
            Log::warning('[IotRules] register gagal: ' . $e->getMessage());
        }
    }

    public static function onEvent($event): void
    {
        try {
            if (!is_object($event) || !self::enabled()) return;
            $device = null;
            if (isset($event->device) && $event->device instanceof Model) {
                $device = $event->device;
            } else {
                foreach (get_object_vars($event) as $v) {
                    if ($v instanceof Model) { $device = $v; break; }
                }
            }
            if (!$device || !$device->getKey()) return;
            $conn = $device->getConnectionName() ?: DB::getDefaultConnection();
            $id = (int) $device->getKey();

            if (app()->runningInConsole()) {
                self::evaluateDevice($conn, $id);
                return;
            }
            // Request HTTP (webhook) → evaluasi + kirim setelah response.
            self::$pending[$conn . ':' . $id] = ['conn' => $conn, 'id' => $id];
            if (!self::$hooked) {
                self::$hooked = true;
                app()->terminating(function () {
                    $items = self::$pending;
                    self::$pending = [];
                    self::$hooked = false;
                    foreach ($items as $it) self::evaluateDevice($it['conn'], $it['id']);
                });
            }
        } catch (\Throwable $e) {
            Log::warning('[IotRules] listener gagal: ' . $e->getMessage());
        }
    }

    // ── Evaluasi ────────────────────────────────────────────────────────────

    /** Evaluasi semua aturan aktif yang mencakup satu perangkat. */
    public static function evaluateDevice(string $conn, int $deviceId, ?Carbon $now = null): void
    {
        try {
            if (!self::ready($conn)) return;
            $device = self::device($conn, $deviceId);
            if (!$device) return;
            $now = $now ?: now();
            foreach (IotRule::on($conn)->where('is_active', true)->get() as $rule) {
                if (!self::matches($rule, $device)) continue;
                self::evaluate($conn, $rule, $device, $now);
            }
        } catch (\Throwable $e) {
            Log::warning('[IotRules] evaluasi perangkat gagal: ' . $e->getMessage());
        }
    }

    /**
     * Putaran iot:rules-check untuk satu koneksi: semua aturan aktif × perangkat cakupannya.
     * @return array{rules:int, devices:int, opened:int, resolved:int}
     */
    public static function check(string $conn, ?Carbon $now = null): array
    {
        $res = ['rules' => 0, 'devices' => 0, 'opened' => 0, 'resolved' => 0];
        if (!self::ready($conn)) return $res;
        $now = $now ?: now();
        $before = self::counts($conn);
        foreach (IotRule::on($conn)->where('is_active', true)->get() as $rule) {
            $res['rules']++;
            try {
                foreach (self::devicesFor($conn, $rule) as $device) {
                    $res['devices']++;
                    self::evaluate($conn, $rule, $device, $now);
                }
            } catch (\Throwable $e) {
                Log::warning("[IotRules] aturan #{$rule->id} gagal: " . $e->getMessage());
            }
        }
        $after = self::counts($conn);
        $res['opened'] = max(0, $after['all'] - $before['all']);
        $res['resolved'] = max(0, $after['resolved'] - $before['resolved']);
        return $res;
    }

    private static function counts(string $conn): array
    {
        try {
            $q = DB::connection($conn)->table('iot_alerts');
            return ['all' => (clone $q)->count(), 'resolved' => (clone $q)->where('status', 'resolved')->count()];
        } catch (\Throwable) {
            return ['all' => 0, 'resolved' => 0];
        }
    }

    /** Baris perangkat (stdClass) + last_values ter-decode. */
    public static function device(string $conn, int $id): ?object
    {
        $d = DB::connection($conn)->table('iot_devices')->where('id', $id)->first();
        return $d ? self::normalizeDevice($d) : null;
    }

    private static function normalizeDevice(object $d): object
    {
        $vals = $d->last_values ?? null;
        if (is_string($vals)) $vals = json_decode($vals, true);
        $d->last_values = is_array($vals) ? $vals : [];
        $d->online = (bool) ($d->online ?? false);
        $d->is_active = (bool) ($d->is_active ?? true);
        return $d;
    }

    /** Perangkat aktif dalam cakupan aturan. */
    public static function devicesFor(string $conn, IotRule $rule): \Illuminate\Support\Collection
    {
        $q = DB::connection($conn)->table('iot_devices')->where('is_active', true);
        if ($rule->device_id) $q->where('id', $rule->device_id);
        if ($rule->device_type) $q->where('type', $rule->device_type);
        if ($rule->location_type) {
            $q->where('location_type', $rule->location_type);
            if ($rule->location_id) $q->where('location_id', $rule->location_id);
        }
        return $q->orderBy('id')->limit(self::DEVICE_CAP)->get()->map(fn ($d) => self::normalizeDevice($d));
    }

    public static function matches(IotRule $rule, object $device): bool
    {
        if (!$device->is_active) return false;
        if ($rule->device_id && (int) $rule->device_id !== (int) $device->id) return false;
        if ($rule->device_type && (string) $rule->device_type !== (string) ($device->type ?? '')) return false;
        if ($rule->location_type) {
            if ((string) $rule->location_type !== (string) ($device->location_type ?? '')) return false;
            if ($rule->location_id && (int) $rule->location_id !== (int) ($device->location_id ?? 0)) return false;
        }
        return true;
    }

    /** Jendela jadwal aktif? schedule kosong = selalu. mode inside = hanya di jendela; outside = di luar jendela. */
    public static function inSchedule(?array $schedule, Carbon $now): bool
    {
        if (!$schedule || empty($schedule['from']) || empty($schedule['to'])) return true;
        $days = array_map('intval', (array) ($schedule['days'] ?? []));
        if (!$days) $days = [1, 2, 3, 4, 5, 6, 7];
        $t = $now->format('H:i');
        $from = (string) $schedule['from'];
        $to = (string) $schedule['to'];
        $inTime = $from <= $to ? ($t >= $from && $t < $to) : ($t >= $from || $t < $to);
        $inside = $inTime && in_array((int) $now->dayOfWeekIso, $days, true);
        return ($schedule['mode'] ?? 'inside') === 'outside' ? !$inside : $inside;
    }

    /**
     * Kondisi aturan untuk perangkat. @return array{0: ?bool, 1: ?float, 2: ?Carbon}
     * [terpenuhi (null = tidak diketahui → status tidak diubah), nilai, petunjuk "sejak"].
     */
    public static function condition(IotRule $rule, object $device, Carbon $now): array
    {
        if (!self::inSchedule($rule->schedule, $now)) return [false, null, null];

        if ($rule->operator === 'offline') {
            if ($device->online) return [false, null, null];
            $hint = null;
            try { if (!empty($device->last_seen_at)) $hint = Carbon::parse($device->last_seen_at); } catch (\Throwable) {}
            return [true, null, $hint];
        }

        // Nilai perangkat offline = basi → jangan ubah status.
        if (!$device->online || !$rule->metric) return [null, null, null];
        $raw = $device->last_values[$rule->metric] ?? null;
        if ($raw === null || !is_numeric($raw)) return [null, null, null];
        $v = (float) $raw;
        $thr = (float) $rule->threshold;
        $ok = match ($rule->operator) {
            '>'  => $v > $thr,
            '>=' => $v >= $thr,
            '<'  => $v < $thr,
            '<=' => $v <= $thr,
            '==' => abs($v - $thr) < 1e-9,
            '!=' => abs($v - $thr) >= 1e-9,
            default => false,
        };
        return [$ok, $v, null];
    }

    public static function evaluate(string $conn, IotRule $rule, object $device, Carbon $now): void
    {
        try {
            [$cond, $value, $hint] = self::condition($rule, $device, $now);
            if ($cond === null) return;

            $alert = IotAlert::on($conn)->where('rule_id', $rule->id)->where('device_id', $device->id)
                ->whereIn('status', ['open', 'acknowledged'])->orderByDesc('id')->first();
            $states = DB::connection($conn)->table('iot_rule_states');

            if ($cond) {
                if ($alert) {
                    if ($value !== null && (float) $alert->last_value !== $value) {
                        $alert->forceFill(['last_value' => $value])->saveQuietly();
                    }
                    return;
                }
                $state = (clone $states)->where('rule_id', $rule->id)->where('device_id', $device->id)->first();
                if ($state && $state->since) {
                    $since = Carbon::parse($state->since);
                } else {
                    $since = ($hint && $hint->lessThan($now)) ? $hint->copy() : $now->copy();
                    (clone $states)->updateOrInsert(
                        ['rule_id' => $rule->id, 'device_id' => $device->id],
                        ['since' => $since, 'created_at' => $now, 'updated_at' => $now]
                    );
                }
                if ($now->getTimestamp() - $since->getTimestamp() >= max(0, (int) $rule->duration_minutes) * 60) {
                    self::open($conn, $rule, $device, $value, $since, $now);
                }
                return;
            }

            (clone $states)->where('rule_id', $rule->id)->where('device_id', $device->id)->delete();
            if ($alert && $rule->auto_resolve) {
                self::resolve($conn, $alert, $now, true, $rule, $device);
            }
        } catch (\Throwable $e) {
            Log::warning("[IotRules] evaluasi aturan #{$rule->id} perangkat #{$device->id} gagal: " . $e->getMessage());
        }
    }

    // ── Buka / selesai ──────────────────────────────────────────────────────

    private static function open(string $conn, IotRule $rule, object $device, ?float $value, Carbon $since, Carbon $now): void
    {
        $lock = null;
        try {
            $lock = Cache::lock("iot-rule:{$conn}:{$rule->id}:{$device->id}", 30);
            if (!$lock->get()) return; // proses lain sedang membuka peringatan yang sama
        } catch (\Throwable) {
            $lock = null; // cache tanpa dukungan lock → lanjut tanpa kunci
        }
        try {
            $exists = IotAlert::on($conn)->where('rule_id', $rule->id)->where('device_id', $device->id)
                ->whereIn('status', ['open', 'acknowledged'])->exists();
            if ($exists) return;

            $cooldown = max(0, (int) $rule->cooldown_minutes);
            $recent = $cooldown > 0 && IotAlert::on($conn)->where('rule_id', $rule->id)->where('device_id', $device->id)
                ->whereNotNull('notified_at')->where('notified_at', '>=', $now->copy()->subMinutes($cooldown))->exists();

            $alert = new IotAlert();
            $alert->setConnection($conn);
            $alert->forceFill([
                'rule_id' => $rule->id, 'device_id' => $device->id, 'status' => 'open', 'severity' => $rule->severity ?: 'warning',
                'message' => Str::limit(self::conditionText($rule, $value), 490), 'started_at' => $since, 'last_value' => $value,
            ])->save();
            self::timeline($conn, (int) $device->id, 'Peringatan: ' . $rule->name . ' — ' . $alert->message, ['alert_id' => $alert->id, 'rule_id' => $rule->id]);

            if ($recent) return; // cooldown: dicatat tanpa notifikasi/aksi

            $updates = ['notified_at' => $now];
            self::notify($conn, $rule, $device, $alert, 'alert');
            if ($rule->action('create_ticket')) {
                $tid = self::createTicket($conn, $rule, $device, $alert);
                if ($tid) $updates['ticket_id'] = $tid;
            }
            if ($rule->action('create_incident')) {
                $iid = self::createIncident($conn, $rule, $device, $alert);
                if ($iid) $updates['incident_id'] = $iid;
            }
            $alert->forceFill($updates)->saveQuietly();
        } catch (\Throwable $e) {
            Log::warning("[IotRules] buka peringatan gagal: " . $e->getMessage());
        } finally {
            try { $lock?->release(); } catch (\Throwable) {}
        }
    }

    /** Selesaikan peringatan. $notify = kirim pesan "pulih" (hanya bila peringatan pernah diberitahukan). */
    public static function resolve(string $conn, IotAlert $alert, ?Carbon $now = null, bool $notify = true, ?IotRule $rule = null, ?object $device = null): void
    {
        try {
            $now = $now ?: now();
            $alert->forceFill(['status' => 'resolved', 'resolved_at' => $now])->saveQuietly();
            DB::connection($conn)->table('iot_rule_states')->where('rule_id', $alert->rule_id)->where('device_id', $alert->device_id)->delete();
            $rule = $rule ?: IotRule::on($conn)->find($alert->rule_id);
            $device = $device ?: self::device($conn, (int) $alert->device_id);
            self::timeline($conn, (int) $alert->device_id, 'Pulih: ' . ($rule?->name ?? 'aturan #' . $alert->rule_id), ['alert_id' => $alert->id]);
            if (!$notify || !$alert->notified_at || !$rule || !$device) return;

            self::notify($conn, $rule, $device, $alert, 'recovery');
            if ($alert->incident_id) self::incidentRecovered($conn, (int) $alert->incident_id, $rule, $device);
        } catch (\Throwable $e) {
            Log::warning('[IotRules] selesaikan peringatan gagal: ' . $e->getMessage());
        }
    }

    // ── Pesan & aksi ────────────────────────────────────────────────────────

    public static function metricLabel(?string $metric): string
    {
        return $metric ? (self::METRICS[$metric][0] ?? $metric) : '-';
    }

    public static function formatValue(?string $metric, $value): string
    {
        if ($value === null || $value === '') return '-';
        $unit = $metric ? (self::METRICS[$metric][1] ?? '') : '';
        $s = rtrim(rtrim(number_format((float) $value, 2, ',', '.'), '0'), ',');
        return $unit !== '' ? "{$s} {$unit}" : $s;
    }

    /** Teks kondisi aturan, mis. "Suhu > 40 °C" atau "Perangkat offline ≥ 10 menit". */
    public static function ruleText(IotRule $rule): string
    {
        if ($rule->operator === 'offline') {
            return 'Perangkat offline' . ($rule->duration_minutes ? " ≥ {$rule->duration_minutes} menit" : '');
        }
        $op = ['>' => '>', '>=' => '≥', '<' => '<', '<=' => '≤', '==' => '=', '!=' => '≠'][$rule->operator] ?? $rule->operator;
        return self::metricLabel($rule->metric) . " {$op} " . self::formatValue($rule->metric, $rule->threshold)
            . ($rule->duration_minutes ? " selama ≥ {$rule->duration_minutes} menit" : '');
    }

    public static function conditionText(IotRule $rule, ?float $value): string
    {
        $txt = self::ruleText($rule);
        if ($value !== null) $txt .= ' (nilai: ' . self::formatValue($rule->metric, $value) . ')';
        return $txt;
    }

    public static function scheduleText(?array $s): string
    {
        if (!$s || empty($s['from']) || empty($s['to'])) return 'Setiap saat';
        $days = array_map('intval', (array) ($s['days'] ?? []));
        $dayTxt = (!$days || count($days) === 7) ? 'setiap hari' : implode(', ', array_map(fn ($d) => self::DAYS[$d] ?? $d, $days));
        $win = "{$dayTxt} {$s['from']}–{$s['to']}";
        return (($s['mode'] ?? 'inside') === 'outside' ? 'Di luar ' : 'Hanya ') . $win;
    }

    public static function scopeText(IotRule $rule, ?string $conn = null): string
    {
        $parts = [];
        if ($rule->device_id) {
            $name = null;
            try { $name = DB::connection($conn ?: DB::getDefaultConnection())->table('iot_devices')->where('id', $rule->device_id)->value('name'); } catch (\Throwable) {}
            $parts[] = 'Perangkat ' . ($name ?: '#' . $rule->device_id);
        }
        if ($rule->device_type) $parts[] = self::DEVICE_TYPES[$rule->device_type] ?? $rule->device_type;
        if ($rule->location_type) {
            $parts[] = $rule->location_id
                ? self::locationLabel($conn ?: DB::getDefaultConnection(), $rule->location_type, (int) $rule->location_id)
                : 'Semua ' . (self::LOCATION_TYPES[$rule->location_type] ?? $rule->location_type);
        }
        return $parts ? implode(' · ', $parts) : 'Semua perangkat';
    }

    public static function locationLabel(string $conn, ?string $type, ?int $id): string
    {
        if (!$type) return '-';
        $label = self::LOCATION_TYPES[$type] ?? ucfirst($type);
        if (!$id) return $label;
        // POP/ODC/ODP = data jaringan bersama (koneksi mysql); kantor = cabang (branches) & pelanggan = koneksi perusahaan
        // (sama dengan IotAdminView::locationNames).
        $map = ['pop' => ['mysql', 'pops'], 'odc' => ['mysql', 'odcs'], 'odp' => ['mysql', 'odps'],
                'office' => [$conn, 'branches'], 'customer' => [$conn, 'customers']];
        $name = null;
        if (isset($map[$type])) {
            try { $name = DB::connection($map[$type][0])->table($map[$type][1])->where('id', $id)->value('name'); } catch (\Throwable) {}
        }
        return $label . ' ' . ($name ?: '#' . $id);
    }

    private static function message(string $conn, IotRule $rule, object $device, IotAlert $alert, string $kind): string
    {
        $sev = self::SEVERITIES[$rule->severity] ?? self::SEVERITIES['warning'];
        $loc = self::locationLabel($conn, $device->location_type ?? null, isset($device->location_id) ? (int) $device->location_id : null);
        $isp = (string) setting('company_name', config('app.name'));
        $started = $alert->started_at ? $alert->started_at->isoFormat('D MMM YYYY, HH:mm') : now()->isoFormat('D MMM YYYY, HH:mm');
        if ($kind === 'recovery') {
            $dur = $alert->started_at
                ? max(1, (int) round((($alert->resolved_at ?? now())->getTimestamp() - $alert->started_at->getTimestamp()) / 60))
                : null;
            return "✅ *IoT Pulih* — {$isp}\n\nAturan: *{$rule->name}*\nPerangkat: {$device->name}\nLokasi: {$loc}"
                . "\nSejak: {$started}" . ($dur ? "\nDurasi gangguan: ±{$dur} menit" : '')
                . "\nPulih: " . ($alert->resolved_at ?? now())->isoFormat('D MMM YYYY, HH:mm');
        }
        return "{$sev['wa']} *Peringatan IoT — {$sev['label']}* — {$isp}\n\nAturan: *{$rule->name}*\nPerangkat: {$device->name}"
            . "\nLokasi: {$loc}\nKondisi: {$alert->message}\nSejak: {$started}";
    }

    /** Kirim WA (nomor, grup, tujuan cabang) + notifikasi staf. @return array{wa:int, staff:int} */
    private static function notify(string $conn, IotRule $rule, object $device, IotAlert $alert, string $kind): array
    {
        $res = ['wa' => 0, 'staff' => 0];
        $msg = self::message($conn, $rule, $device, $alert, $kind);

        foreach (self::waTargets($conn, $rule, $device) as [$type, $value]) {
            try {
                $sender = app(IotAlertSender::class);
                $ok = $type === 'group' ? $sender->toGroup($value, $msg) : $sender->toNumber($value, $msg);
                if ($ok) $res['wa']++;
            } catch (\Throwable $e) {
                Log::info('[IotRules] kirim WA gagal: ' . $e->getMessage());
            }
        }

        $title = ($kind === 'recovery' ? 'IoT pulih: ' : 'Peringatan IoT: ') . $rule->name . ' — ' . $device->name;
        $res['staff'] = self::staffNotify(self::staffIds($rule), $title, $kind === 'recovery' ? 'Kondisi kembali normal.' : (string) $alert->message);
        return $res;
    }

    /** @return array<int, array{0:string,1:string}> [jenis group|number, tujuan] unik. */
    public static function waTargets(string $conn, IotRule $rule, object $device): array
    {
        $out = [];
        foreach ((array) $rule->action('wa_numbers', []) as $n) {
            $n = self::normalizeNumber((string) $n);
            if (strlen($n) >= 9) $out['number|' . $n] = ['number', $n];
        }
        foreach ((array) $rule->action('wa_groups', []) as $g) {
            $g = trim((string) $g);
            if ($g !== '') $out['group|' . $g] = ['group', $g];
        }
        if ($rule->action('branch_targets') && !empty($device->branch_id)) {
            try {
                if (Schema::connection($conn)->hasTable('branch_notify_targets')) {
                    $rows = DB::connection($conn)->table('branch_notify_targets')->where('branch_id', $device->branch_id)
                        ->where('is_active', true)->get(['target_type', 'value']);
                    foreach ($rows as $r) {
                        $type = $r->target_type === 'group' ? 'group' : 'number';
                        $out[$type . '|' . $r->value] = [$type, (string) $r->value];
                    }
                }
            } catch (\Throwable) {
            }
        }
        return array_values($out);
    }

    /** User aktif penerima notifikasi staf (role + user terpilih, RBAC di mysql). */
    public static function staffIds(IotRule $rule): array
    {
        $ids = array_map('intval', (array) $rule->action('staff_users', []));
        foreach ((array) $rule->action('staff_roles', []) as $role) {
            try {
                $ids = array_merge($ids, User::withRoleScoped((string) $role, ['id'])->pluck('id')->map(fn ($v) => (int) $v)->all());
            } catch (\Throwable) {
            }
        }
        $ids = array_values(array_unique(array_filter($ids)));
        if (!$ids) return [];
        try {
            return User::on('mysql')->whereIn('id', $ids)->where('is_active', true)->pluck('id')->map(fn ($v) => (int) $v)->all();
        } catch (\Throwable) {
            return $ids;
        }
    }

    private static function staffNotify(array $userIds, string $title, string $body): int
    {
        $n = 0;
        $url = Route::has('iot.alerts.index') ? route('iot.alerts.index') : null;
        foreach ($userIds as $uid) {
            try {
                $sn = new StaffNotification();
                $sn->setConnection('mysql');
                $sn->forceFill(['user_id' => $uid, 'type' => self::STAFF_NOTIF_TYPE, 'title' => mb_substr($title, 0, 190),
                    'body' => mb_substr($body, 0, 500), 'url' => $url])->save();
                $n++;
            } catch (\Throwable $e) {
                Log::info('[IotRules] notifikasi staf gagal: ' . $e->getMessage());
            }
        }
        return $n;
    }

    /**
     * Tiket gangguan internal (tanpa pelanggan; pelanggan diisi bila lokasi perangkat = pelanggan, ODP diisi bila
     * lokasi = ODP). Gagal → notifikasi staf (penerima aturan, atau Administrator) agar tetap ditindaklanjuti.
     */
    private static function createTicket(string $conn, IotRule $rule, object $device, IotAlert $alert): ?int
    {
        try {
            return self::onConnection($conn, function () use ($conn, $rule, $device, $alert) {
                $data = [
                    'ticket_number' => Ticket::generateNumber(),
                    'type'          => 'gangguan',
                    'title'         => Str::limit('[IoT] ' . $rule->name . ' — ' . $device->name, 195, ''),
                    'description'   => "Tiket otomatis dari peringatan IoT.\nPerangkat: {$device->name}\nLokasi: "
                        . self::locationLabel($conn, $device->location_type ?? null, isset($device->location_id) ? (int) $device->location_id : null)
                        . "\nKondisi: {$alert->message}\nSejak: " . ($alert->started_at?->isoFormat('D MMM YYYY, HH:mm') ?? '-'),
                    'priority'      => self::TICKET_PRIORITY[$rule->severity] ?? 'high',
                    'status'        => 'open',
                    'created_by'    => null,
                ];
                $locType = $device->location_type ?? null;
                $locId = (int) ($device->location_id ?? 0);
                if ($locType === 'customer' && $locId && DB::table('customers')->where('id', $locId)->exists()) {
                    $data['customer_id'] = $locId;
                    $rid = DB::table('customers')->where('id', $locId)->value('reseller_id');
                    if ($rid) $data['reseller_id'] = $rid;
                }
                if ($locType === 'odp' && $locId && Schema::hasColumn('tickets', 'odp_id')) $data['odp_id'] = $locId;
                return (int) Ticket::create($data)->id;
            });
        } catch (\Throwable $e) {
            Log::warning('[IotRules] buat tiket gagal: ' . $e->getMessage());
            $ids = self::staffIds($rule);
            if (!$ids) {
                try { $ids = User::withRoleScoped('Administrator', ['id'])->pluck('id')->map(fn ($v) => (int) $v)->all(); } catch (\Throwable) {}
            }
            self::staffNotify($ids, 'Tiket IoT gagal dibuat: ' . $rule->name . ' — ' . $device->name,
                'Peringatan IoT tidak bisa dijadikan tiket otomatis. Buat tiket manual. Kondisi: ' . $alert->message);
            return null;
        }
    }

    /** Insiden gangguan massal untuk POP/ODC lokasi perangkat (internal, tanpa broadcast WA pelanggan). */
    private static function createIncident(string $conn, IotRule $rule, object $device, IotAlert $alert): ?int
    {
        $type = $device->location_type ?? null;
        $id = (int) ($device->location_id ?? 0);
        if (!in_array($type, ['pop', 'odc'], true) || !$id) return null;
        if (!class_exists(\App\Support\Features\Incidents\IncidentService::class)) return null;
        try {
            return self::onConnection($conn, function () use ($conn, $rule, $device, $alert, $type, $id) {
                if (!\App\Support\Features\Incidents\IncidentService::ready()) return null;
                $loc = self::locationLabel($conn, $type, $id);
                $incident = app(\App\Support\Features\Incidents\IncidentService::class)->create([
                    'title'       => Str::limit($rule->name . ' — ' . $loc, 190, ''),
                    'description' => "Dibuat otomatis dari peringatan IoT ({$device->name}): {$alert->message}",
                    'severity'    => $rule->severity === 'critical' ? 'critical' : 'major',
                    'status'      => 'investigating',
                    'is_global'   => false,
                    'is_public'   => false,
                    'started_at'  => $alert->started_at ?? now(),
                    'areas'       => [$type => [$id]],
                    'message'     => "Terdeteksi oleh perangkat IoT {$device->name}: {$alert->message}",
                    'notify_wa'   => false,
                ]);
                return (int) $incident->id;
            });
        } catch (\Throwable $e) {
            Log::warning('[IotRules] buat insiden gagal: ' . $e->getMessage());
            return null;
        }
    }

    /** Kondisi pulih → tambah update "Pemantauan" pada insiden yang masih aktif (tidak ditutup otomatis). */
    private static function incidentRecovered(string $conn, int $incidentId, IotRule $rule, object $device): void
    {
        if (!class_exists(\App\Models\Incident::class) || !class_exists(\App\Support\Features\Incidents\IncidentService::class)) return;
        try {
            self::onConnection($conn, function () use ($incidentId, $rule, $device) {
                $incident = \App\Models\Incident::find($incidentId);
                if (!$incident || $incident->status === 'resolved') return;
                app(\App\Support\Features\Incidents\IncidentService::class)->addUpdate(
                    $incident, 'monitoring', "Perangkat IoT {$device->name}: kondisi \"{$rule->name}\" sudah pulih. Sedang dipantau.", false
                );
            });
        } catch (\Throwable $e) {
            Log::info('[IotRules] update insiden gagal: ' . $e->getMessage());
        }
    }

    /** Catat ke linimasa perangkat (iot_events, milik inti IoT) bila tabelnya ada. */
    private static function timeline(string $conn, int $deviceId, string $message, array $data = []): void
    {
        try {
            if (!Schema::connection($conn)->hasTable('iot_events')) return;
            DB::connection($conn)->table('iot_events')->insert([
                'device_id' => $deviceId, 'type' => 'alert', 'message' => mb_substr($message, 0, 250),
                'data' => json_encode($data), 'created_at' => now(),
            ]);
        } catch (\Throwable) {
        }
    }

    private static function onConnection(string $conn, \Closure $fn): mixed
    {
        // Inti IoT menyetel koneksi default + CompanyContext sekaligus; fallback: koneksi default saja.
        if (method_exists(\App\Support\Features\Iot\Iot::class, 'onConnection')) {
            return \App\Support\Features\Iot\Iot::onConnection($conn, fn () => $fn());
        }
        $original = DB::getDefaultConnection();
        try {
            DB::setDefaultConnection($conn);
            return $fn();
        } finally {
            DB::setDefaultConnection($original);
        }
    }

    /** Normalisasi nomor WA: hanya digit, awalan 0 → 62. */
    public static function normalizeNumber(string $v): string
    {
        $d = preg_replace('/\D/', '', $v);
        if (str_starts_with($d, '0')) $d = '62' . substr($d, 1);
        return $d;
    }
}
