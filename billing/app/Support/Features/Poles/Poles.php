<?php

namespace App\Support\Features\Poles;

use App\Models\FinanceAccount;
use App\Models\FinanceCategory;
use App\Models\FinanceTransaction;
use App\Models\Odc;
use App\Models\Odp;
use App\Models\Regional;
use App\Models\Setting;
use App\Models\StaffNotification;
use App\Models\User;
use App\Models\Zone;
use App\Services\CompanyContext;
use App\Services\WhatsappService;
use App\Support\Features\OwnerReport;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * SEWA TIANG & IZIN JARINGAN — registri tiang (pemilik PLN/Telkom/Pemda/Sendiri/Lainnya, titik GPS, foto, tautan
 * ODP/ODC, zona/regional), kontrak sewa tiang (harga per tiang per periode, jatuh tempo berikutnya, pembayaran +
 * bukti, opsional dicatat sebagai pengeluaran Transaksi Kas seperti pembayaran bagi hasil investor), izin jaringan
 * (jenis, penerbit, nomor, masa berlaku, dokumen, cakupan area/tiang) dan pengingat.
 *
 * Pengingat: poles:remind (harian, semua perusahaan) — StaffNotification ke Administrator + pemilik poles.index.edit,
 * dan ringkasan WA opsional ke poles_wa_numbers, N hari (poles_remind_days, default 30) sebelum jatuh tempo sewa /
 * habis masa izin, serta sekali lagi saat lewat. Idempoten per tanggal (reminded_for / overdue_notified_for).
 *
 * Berkas (foto tiang, bukti bayar, dokumen izin) disimpan di disk `private` dan hanya disajikan lewat action
 * controller berizin (poles.files.show / teknisi.poles.photo).
 *
 * Saklar: setting poles_enabled (default '0'). Saat mati: pengingat berhenti, menu & modul aplikasi teknisi
 * disembunyikan. Halaman admin tetap bisa dibuka untuk menyiapkan data. Tabel per perusahaan.
 */
class Poles
{
    public const OWNER_TYPES = [
        'pln'     => 'PLN',
        'telkom'  => 'Telkom',
        'pemda'   => 'Pemda',
        'sendiri' => 'Milik Sendiri',
        'lainnya' => 'Lainnya',
    ];

    public const POLE_STATUSES = [
        'active'  => 'Terpasang',
        'planned' => 'Rencana',
        'damaged' => 'Rusak',
        'removed' => 'Dicabut',
    ];

    public const POLE_STATUS_TONE = [
        'active'  => 'success',
        'planned' => 'info',
        'damaged' => 'danger',
        'removed' => 'neutral',
    ];

    /** Warna penanda peta per status. */
    public const POLE_STATUS_COLOR = [
        'active'  => '#16a34a',
        'planned' => '#2563eb',
        'damaged' => '#dc2626',
        'removed' => '#6b7280',
    ];

    public const PERIODS = ['monthly' => 'Bulanan', 'yearly' => 'Tahunan'];

    public const LEASE_STATUSES = ['active' => 'Aktif', 'ended' => 'Berakhir', 'cancelled' => 'Dibatalkan'];

    public const PERMIT_TYPES = [
        'tiang'         => 'Izin Pemasangan Tiang',
        'galian'        => 'Izin Galian / Kabel Tanah',
        'crossing'      => 'Izin Crossing / Perlintasan',
        'pemda'         => 'Rekomendasi Pemda / Desa',
        'penyelenggara' => 'Izin Penyelenggara (Kominfo/NIB)',
        'lainnya'       => 'Lainnya',
    ];

    public const PERMIT_SCOPES = ['all' => 'Seluruh jaringan', 'area' => 'Area (zona / regional)', 'poles' => 'Tiang tertentu'];

    public const PAYMENT_METHODS = ['transfer' => 'Transfer', 'cash' => 'Tunai', 'other' => 'Lainnya'];

    public const STATE_LABELS = [
        'overdue'   => 'Lewat jatuh tempo',
        'due_soon'  => 'Segera jatuh tempo',
        'ok'        => 'Aman',
        'ended'     => 'Berakhir',
        'cancelled' => 'Dibatalkan',
        'expired'   => 'Kedaluwarsa',
        'expiring'  => 'Segera habis',
        'valid'     => 'Berlaku',
        'revoked'   => 'Dicabut',
        'no_expiry' => 'Tanpa batas',
    ];

    public const STATE_CLASSES = [
        'overdue'   => 'bg-red-100 text-red-700',
        'expired'   => 'bg-red-100 text-red-700',
        'due_soon'  => 'bg-yellow-100 text-yellow-800',
        'expiring'  => 'bg-yellow-100 text-yellow-800',
        'ok'        => 'bg-green-100 text-green-700',
        'valid'     => 'bg-green-100 text-green-700',
        'no_expiry' => 'bg-blue-100 text-blue-700',
        'ended'     => 'bg-gray-100 text-gray-600',
        'cancelled' => 'bg-gray-100 text-gray-600',
        'revoked'   => 'bg-gray-100 text-gray-600',
    ];

    public const DISK = 'private';
    public const STAFF_NOTIF_TYPE = 'poles';
    public const PERMISSION = 'poles.index';
    public const PERMISSION_EDIT = 'poles.index.edit';
    public const IMPORT_MAX_ROWS = 5000;
    public const CSV_COLUMNS = ['code', 'owner_type', 'owner_name', 'latitude', 'longitude', 'address', 'zone', 'status', 'notes'];

    /** @var array<string, bool> */
    private static array $ready = [];

    // ── Saklar & pengaturan ──────────────────────────────────────────────────
    public static function enabled(): bool
    {
        try {
            return (string) setting('poles_enabled', '0') === '1' && self::ready();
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
            $ok = $s->hasTable('poles') && $s->hasTable('pole_leases') && $s->hasTable('pole_lease_items')
                && $s->hasTable('pole_lease_payments') && $s->hasTable('pole_permits') && $s->hasTable('pole_permit_items');
        } catch (\Throwable) {
            return false;
        }
        if ($ok) self::$ready[$conn] = true;
        return $ok;
    }

    /** Pengingat N hari sebelum jatuh tempo sewa / habis izin (1–180, default 30). */
    public static function remindDays(): int
    {
        try {
            return max(1, min(180, (int) setting('poles_remind_days', '30')));
        } catch (\Throwable) {
            return 30;
        }
    }

    public static function settings(): array
    {
        return [
            'poles_enabled'     => (string) setting('poles_enabled', '0') === '1',
            'poles_remind_days' => self::remindDays(),
            'poles_wa_numbers'  => (string) setting('poles_wa_numbers', ''),
        ];
    }

    public static function saveSettings(array $data): void
    {
        Setting::set('poles_enabled', !empty($data['poles_enabled']) ? '1' : '0', 'Sewa Tiang & Izin Jaringan aktif', 'boolean', 'poles');
        Setting::set('poles_remind_days', (string) max(1, min(180, (int) ($data['poles_remind_days'] ?? 30))),
            'Sewa Tiang: pengingat N hari sebelum jatuh tempo sewa / habis izin', 'number', 'poles');
        Setting::set('poles_wa_numbers', trim(mb_substr((string) ($data['poles_wa_numbers'] ?? ''), 0, 500)),
            'Sewa Tiang: nomor WA penerima pengingat (pisah koma)', 'text', 'poles');
    }

    // ── Opsi form ────────────────────────────────────────────────────────────
    /** @return array<int, string> */
    public static function zoneOptions(): array
    {
        try {
            return Zone::query()->orderBy('name')->limit(3000)->pluck('name', 'id')->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /** @return array<int, string> */
    public static function regionalOptions(): array
    {
        try {
            return Schema::hasTable('regionals') ? Regional::query()->orderBy('name')->limit(1000)->pluck('name', 'id')->all() : [];
        } catch (\Throwable) {
            return [];
        }
    }

    /** @return array<int, string> */
    public static function odpOptions(): array
    {
        try {
            return Odp::query()->orderBy('name')->limit(5000)->pluck('name', 'id')->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /** @return array<int, string> */
    public static function odcOptions(): array
    {
        try {
            return Odc::query()->orderBy('name')->limit(3000)->pluck('name', 'id')->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /** Opsi tiang untuk daftar tiang kontrak/izin: [id => "KODE — pemilik · alamat"]. */
    public static function poleOptions(): array
    {
        return Pole::query()->where('status', '!=', 'removed')->orderBy('code')->limit(5000)
            ->get(['id', 'code', 'owner_type', 'address'])
            ->mapWithKeys(fn (Pole $p) => [$p->id => $p->code . ' — ' . $p->ownerLabel() . ($p->address ? ' · ' . Str::limit($p->address, 40) : '')])
            ->all();
    }

    // ── Tiang ────────────────────────────────────────────────────────────────
    /** "lat,lng" | [lat, lng] → [?float, ?float]; kosong → [null, null]; di luar rentang → PolesException. */
    public static function parseCoords(mixed $lat, mixed $lng = null): array
    {
        if ($lng === null && is_string($lat) && str_contains($lat, ',')) {
            [$lat, $lng] = array_map('trim', explode(',', $lat, 2));
        }
        $lat = is_string($lat) ? str_replace(' ', '', $lat) : $lat;
        $lng = is_string($lng) ? str_replace(' ', '', $lng) : $lng;
        if (($lat === null || $lat === '') && ($lng === null || $lng === '')) return [null, null];
        if (!is_numeric($lat) || !is_numeric($lng)) throw new PolesException('Koordinat tidak valid. Isi latitude dan longitude berupa angka.');
        $lat = (float) $lat;
        $lng = (float) $lng;
        if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) throw new PolesException('Koordinat di luar rentang (lat -90..90, lng -180..180).');
        return [round($lat, 7), round($lng, 7)];
    }

    /**
     * Simpan tiang (baru / ubah). $data: code, owner_type, owner_name?, latitude?, longitude?, address?, zone_id?,
     * regional_id?, odp_id?, odc_id?, status, notes?. $photoPath = path disk private yang sudah disimpan (null = tidak ganti).
     * Kunci yang tidak ada di $data tidak diubah saat edit (dipakai portal teknisi untuk ubah sebagian).
     */
    public static function savePole(array $data, ?Pole $pole = null, ?User $by = null, ?string $photoPath = null, bool $removePhoto = false): Pole
    {
        $attrs = [];
        if (!$pole || array_key_exists('code', $data)) {
            $code = strtoupper(trim(mb_substr((string) ($data['code'] ?? ''), 0, 60)));
            if ($code === '') throw new PolesException('Kode tiang wajib diisi.');
            $dupe = Pole::query()->where('code', $code)->when($pole, fn ($q) => $q->whereKeyNot($pole->id))->exists();
            if ($dupe) throw new PolesException("Kode tiang {$code} sudah dipakai.");
            $attrs['code'] = $code;
        }
        if (!$pole || array_key_exists('owner_type', $data)) {
            $owner = (string) ($data['owner_type'] ?? 'pln');
            if (!array_key_exists($owner, self::OWNER_TYPES)) throw new PolesException('Pemilik tiang tidak dikenal.');
            $attrs['owner_type'] = $owner;
        }
        if (!$pole || array_key_exists('status', $data)) {
            $status = (string) ($data['status'] ?? 'active');
            if (!array_key_exists($status, self::POLE_STATUSES)) throw new PolesException('Status tiang tidak dikenal.');
            $attrs['status'] = $status;
        }
        if (array_key_exists('latitude', $data) || array_key_exists('longitude', $data)) {
            [$attrs['latitude'], $attrs['longitude']] = self::parseCoords($data['latitude'] ?? null, $data['longitude'] ?? null);
        }
        foreach (['owner_name' => 150, 'address' => 255, 'notes' => 2000] as $k => $max) {
            if (array_key_exists($k, $data)) {
                $v = trim((string) ($data[$k] ?? ''));
                $attrs[$k] = $v === '' ? null : mb_substr($v, 0, $max);
            }
        }
        foreach (['zone_id' => Zone::class, 'regional_id' => Regional::class, 'odp_id' => Odp::class, 'odc_id' => Odc::class] as $k => $class) {
            if (!array_key_exists($k, $data)) continue;
            $id = (int) ($data[$k] ?? 0) ?: null;
            if ($id && !self::exists($class, $id)) throw new PolesException('Data ' . strtoupper(str_replace('_id', '', $k)) . ' tidak ditemukan.');
            $attrs[$k] = $id;
        }
        // Regional mengikuti zona bila regional tidak dipilih.
        if (!empty($attrs['zone_id']) && array_key_exists('regional_id', $attrs) && !$attrs['regional_id']) {
            try {
                $attrs['regional_id'] = (int) Zone::query()->whereKey($attrs['zone_id'])->value('regional_id') ?: null;
            } catch (\Throwable) {
                // kolom regional_id zona tidak ada — abaikan
            }
        }

        $oldPhoto = null;
        if ($photoPath) {
            $oldPhoto = $pole?->photo;
            $attrs['photo'] = $photoPath;
        } elseif ($removePhoto && $pole?->photo) {
            $oldPhoto = $pole->photo;
            $attrs['photo'] = null;
        }

        if ($pole) {
            $pole->fill($attrs + ['updated_by' => $by?->id])->save();
        } else {
            $pole = Pole::create($attrs + ['created_by' => $by?->id, 'updated_by' => $by?->id]);
        }
        if ($oldPhoto && $oldPhoto !== $pole->photo) self::deleteFiles([$oldPhoto]);
        return $pole;
    }

    public static function deletePole(Pole $pole): void
    {
        $photo = $pole->photo;
        DB::transaction(function () use ($pole) {
            DB::table('pole_lease_items')->where('pole_id', $pole->id)->delete();
            DB::table('pole_permit_items')->where('pole_id', $pole->id)->delete();
            $pole->delete();
        });
        self::deleteFiles([$photo]);
    }

    private static function exists(string $class, int $id): bool
    {
        try {
            return $class::query()->whereKey($id)->exists();
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Impor CSV tiang (header baris pertama; pemisah , atau ;). Kolom: code, owner_type, owner_name, latitude,
     * longitude, address, zone (nama atau id zona), status, notes. Kode yang sudah ada → diperbarui (kolom kosong
     * tidak menimpa), kode baru → dibuat.
     * @return array{created:int, updated:int, skipped:int, errors:array<int,string>}
     */
    public static function importCsv(string $path, ?User $by = null): array
    {
        $res = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => []];
        $fh = @fopen($path, 'r');
        if (!$fh) throw new PolesException('Berkas CSV tidak bisa dibaca.');
        try {
            $first = fgets($fh);
            if ($first === false) throw new PolesException('Berkas CSV kosong.');
            $first = preg_replace('/^\xEF\xBB\xBF/', '', $first);
            $delim = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
            $header = array_map(fn ($h) => strtolower(trim((string) $h)), str_getcsv(trim($first), $delim));
            if (!in_array('code', $header, true)) throw new PolesException('Header CSV wajib memuat kolom "code". Unduh templat untuk contoh.');

            $zones = [];
            try {
                foreach (Zone::query()->get(['id', 'name']) as $z) $zones[mb_strtolower(trim((string) $z->name))] = (int) $z->id;
            } catch (\Throwable) {
                $zones = [];
            }
            $ownerByLabel = [];
            foreach (self::OWNER_TYPES as $k => $v) { $ownerByLabel[$k] = $k; $ownerByLabel[mb_strtolower($v)] = $k; }
            $statusByLabel = [];
            foreach (self::POLE_STATUSES as $k => $v) { $statusByLabel[$k] = $k; $statusByLabel[mb_strtolower($v)] = $k; }

            $line = 1;
            $rows = 0;
            while (($cols = fgetcsv($fh, 0, $delim)) !== false) {
                $line++;
                if ($cols === [null] || (count($cols) === 1 && trim((string) $cols[0]) === '')) continue;
                if (++$rows > self::IMPORT_MAX_ROWS) {
                    $res['errors'][] = 'Maksimal ' . self::IMPORT_MAX_ROWS . ' baris per impor — sisa baris dilewati.';
                    break;
                }
                $r = [];
                foreach ($header as $i => $h) $r[$h] = isset($cols[$i]) ? trim((string) $cols[$i]) : '';
                $code = strtoupper((string) ($r['code'] ?? ''));
                if ($code === '') { $res['skipped']++; $res['errors'][] = "Baris {$line}: kode kosong."; continue; }

                $data = ['code' => $code];
                if (($r['owner_type'] ?? '') !== '') {
                    $o = $ownerByLabel[mb_strtolower($r['owner_type'])] ?? null;
                    if (!$o) { $res['skipped']++; $res['errors'][] = "Baris {$line} ({$code}): pemilik \"{$r['owner_type']}\" tidak dikenal."; continue; }
                    $data['owner_type'] = $o;
                }
                if (($r['status'] ?? '') !== '') {
                    $s = $statusByLabel[mb_strtolower($r['status'])] ?? null;
                    if (!$s) { $res['skipped']++; $res['errors'][] = "Baris {$line} ({$code}): status \"{$r['status']}\" tidak dikenal."; continue; }
                    $data['status'] = $s;
                }
                if (($r['latitude'] ?? '') !== '' || ($r['longitude'] ?? '') !== '') {
                    $data['latitude'] = str_replace(',', '.', (string) ($r['latitude'] ?? ''));
                    $data['longitude'] = str_replace(',', '.', (string) ($r['longitude'] ?? ''));
                }
                foreach (['owner_name', 'address', 'notes'] as $k) {
                    if (($r[$k] ?? '') !== '') $data[$k] = $r[$k];
                }
                if (($r['zone'] ?? '') !== '') {
                    $zid = ctype_digit($r['zone']) ? (int) $r['zone'] : ($zones[mb_strtolower($r['zone'])] ?? null);
                    if (!$zid) { $res['skipped']++; $res['errors'][] = "Baris {$line} ({$code}): zona \"{$r['zone']}\" tidak ditemukan."; continue; }
                    $data['zone_id'] = $zid;
                    $data['regional_id'] = null;
                }

                try {
                    $existing = Pole::query()->where('code', $code)->first();
                    if ($existing) {
                        self::savePole($data, $existing, $by);
                        $res['updated']++;
                    } else {
                        self::savePole($data + ['owner_type' => 'pln', 'status' => 'active'], null, $by);
                        $res['created']++;
                    }
                } catch (PolesException $e) {
                    $res['skipped']++;
                    $res['errors'][] = "Baris {$line} ({$code}): " . $e->getMessage();
                }
            }
        } finally {
            fclose($fh);
        }
        $res['errors'] = array_slice($res['errors'], 0, 50);
        return $res;
    }

    /** Titik peta tiang: [{id, code, lat, lng, status, color, owner, address, url}]. */
    public static function mapPoints(array $filters = []): array
    {
        $q = Pole::query()->whereNotNull('latitude')->whereNotNull('longitude');
        if (!empty($filters['status']) && array_key_exists($filters['status'], self::POLE_STATUSES)) $q->where('status', $filters['status']);
        if (!empty($filters['owner_type']) && array_key_exists($filters['owner_type'], self::OWNER_TYPES)) $q->where('owner_type', $filters['owner_type']);
        if (!empty($filters['zone_id'])) $q->where('zone_id', (int) $filters['zone_id']);
        $editRoute = Route::has('poles.poles.show');
        return $q->orderBy('id')->limit(20000)->get(['id', 'code', 'latitude', 'longitude', 'status', 'owner_type', 'owner_name', 'address'])
            ->filter(fn (Pole $p) => $p->hasLocation())
            ->map(fn (Pole $p) => [
                'id'      => $p->id,
                'code'    => $p->code,
                'lat'     => (float) $p->latitude,
                'lng'     => (float) $p->longitude,
                'status'  => $p->statusLabel(),
                'color'   => self::POLE_STATUS_COLOR[$p->status] ?? '#6b7280',
                'owner'   => $p->ownerLabel() . ($p->owner_name ? ' (' . $p->owner_name . ')' : ''),
                'address' => (string) $p->address,
                'url'     => $editRoute ? route('poles.poles.show', $p->id) : null,
            ])->values()->all();
    }

    // ── Kontrak sewa ─────────────────────────────────────────────────────────
    public static function advanceDue(Carbon $due, string $period): Carbon
    {
        return $period === 'yearly' ? $due->copy()->addYearsNoOverflow(1) : $due->copy()->addMonthsNoOverflow(1);
    }

    /**
     * Simpan kontrak (baru / ubah). $data: name, lessor_type, lessor_name, lessor_contact?, contract_number?, pole_count?,
     * price_per_pole, billing_period, start_date, end_date?, next_due_date?, status?, finance_account_id?,
     * finance_category_id?, notes?, pole_ids? (array). Baru: next_due_date default = start_date.
     */
    public static function saveLease(array $data, ?PoleLease $lease = null, ?User $by = null): PoleLease
    {
        $name = trim(mb_substr((string) ($data['name'] ?? ''), 0, 150));
        if ($name === '') throw new PolesException('Nama kontrak wajib diisi.');
        $lessorType = (string) ($data['lessor_type'] ?? 'pln');
        if (!array_key_exists($lessorType, self::OWNER_TYPES)) throw new PolesException('Jenis pemilik (lessor) tidak dikenal.');
        $lessor = trim(mb_substr((string) ($data['lessor_name'] ?? ''), 0, 150));
        if ($lessor === '') throw new PolesException('Nama pemilik / pihak yang menyewakan wajib diisi.');
        $period = (string) ($data['billing_period'] ?? 'monthly');
        if (!array_key_exists($period, self::PERIODS)) $period = 'monthly';
        $status = (string) ($data['status'] ?? ($lease?->status ?? 'active'));
        if (!array_key_exists($status, self::LEASE_STATUSES)) $status = 'active';

        try {
            $start = Carbon::parse((string) ($data['start_date'] ?? ''))->startOfDay();
        } catch (\Throwable) {
            throw new PolesException('Tanggal mulai kontrak wajib diisi.');
        }
        $end = !empty($data['end_date']) ? Carbon::parse((string) $data['end_date'])->startOfDay() : null;
        if ($end && $end->lt($start)) throw new PolesException('Tanggal akhir kontrak tidak boleh sebelum tanggal mulai.');
        $next = !empty($data['next_due_date']) ? Carbon::parse((string) $data['next_due_date'])->startOfDay() : ($lease?->next_due_date ?? $start);

        $poleIds = array_values(array_unique(array_filter(array_map('intval', (array) ($data['pole_ids'] ?? [])))));
        if ($poleIds) {
            $poleIds = Pole::query()->whereIn('id', $poleIds)->pluck('id')->map(fn ($v) => (int) $v)->all();
        }
        $price = (float) ($data['price_per_pole'] ?? 0);
        if ($price < 0) throw new PolesException('Harga per tiang tidak boleh negatif.');

        $accountId = (int) ($data['finance_account_id'] ?? 0) ?: null;
        $categoryId = (int) ($data['finance_category_id'] ?? 0) ?: null;

        $attrs = [
            'name'                => $name,
            'lessor_type'         => $lessorType,
            'lessor_name'         => $lessor,
            'lessor_contact'      => trim((string) ($data['lessor_contact'] ?? '')) !== '' ? mb_substr(trim((string) $data['lessor_contact']), 0, 150) : null,
            'contract_number'     => trim((string) ($data['contract_number'] ?? '')) !== '' ? mb_substr(trim((string) $data['contract_number']), 0, 100) : null,
            'pole_count'          => max(0, min(1000000, (int) ($data['pole_count'] ?? 0))),
            'price_per_pole'      => round($price, 2),
            'billing_period'      => $period,
            'start_date'          => $start->toDateString(),
            'end_date'            => $end?->toDateString(),
            'next_due_date'       => $next?->toDateString(),
            'status'              => $status,
            'finance_account_id'  => $accountId,
            'finance_category_id' => $categoryId,
            'notes'               => isset($data['notes']) && trim((string) $data['notes']) !== '' ? mb_substr((string) $data['notes'], 0, 2000) : null,
        ];
        if (!$poleIds && $attrs['pole_count'] < 1) throw new PolesException('Isi jumlah tiang atau pilih daftar tiang yang disewa.');

        return DB::transaction(function () use ($lease, $attrs, $poleIds, $by) {
            if ($lease) {
                $lease->fill($attrs)->save();
            } else {
                $lease = PoleLease::create($attrs + ['created_by' => $by?->id]);
            }
            $lease->poles()->sync($poleIds);
            return $lease;
        });
    }

    public static function deleteLease(PoleLease $lease): void
    {
        $proofs = PoleLeasePayment::where('lease_id', $lease->id)->whereNotNull('proof_path')->pluck('proof_path')->all();
        DB::transaction(function () use ($lease) {
            DB::table('pole_lease_items')->where('lease_id', $lease->id)->delete();
            PoleLeasePayment::where('lease_id', $lease->id)->delete();
            $lease->delete();
        });
        self::deleteFiles($proofs);
    }

    /**
     * Catat pembayaran satu periode (mulai dari next_due_date). $data: paid_at, amount?, method?, reference?, notes?,
     * finance_account_id?, finance_category_id? — bila akun diisi, dicatat sebagai pengeluaran di Transaksi Kas
     * (finance_transactions), sama dengan pembayaran bagi hasil investor. Jatuh tempo maju satu periode.
     */
    public static function recordPayment(PoleLease $lease, array $data, ?UploadedFile $proof = null, ?int $userId = null): PoleLeasePayment
    {
        $proofPath = $proof ? self::storeFile($proof, 'bukti/' . $lease->id) : null;
        try {
            return DB::transaction(function () use ($lease, $data, $proofPath, $userId) {
                $row = PoleLease::whereKey($lease->id)->lockForUpdate()->first();
                if (!$row) throw new PolesException('Kontrak tidak ditemukan.');
                if ($row->status === 'cancelled') throw new PolesException('Kontrak dibatalkan — pembayaran tidak bisa dicatat.');
                $start = ($row->next_due_date ?? $row->start_date)->copy()->startOfDay();
                $nextDue = self::advanceDue($start, (string) $row->billing_period);
                $end = $nextDue->copy()->subDay();

                $amount = array_key_exists('amount', $data) && $data['amount'] !== null && $data['amount'] !== ''
                    ? round((float) $data['amount'], 2) : $row->periodAmount();
                if ($amount < 0) throw new PolesException('Nominal pembayaran tidak boleh negatif.');
                $paidAt = Carbon::parse((string) ($data['paid_at'] ?? now()->toDateString()))->toDateString();
                $method = (string) ($data['method'] ?? 'transfer');
                if (!array_key_exists($method, self::PAYMENT_METHODS)) $method = 'transfer';

                $trxId = null;
                $accountId = (int) ($data['finance_account_id'] ?? 0);
                if ($accountId > 0 && $amount > 0 && Schema::hasTable('finance_transactions')) {
                    if (!FinanceAccount::whereKey($accountId)->exists()) throw new PolesException('Akun kas/bank tidak ditemukan.');
                    $catId = (int) ($data['finance_category_id'] ?? 0);
                    if ($catId > 0 && !FinanceCategory::whereKey($catId)->where('type', 'expense')->exists()) $catId = 0;
                    $trx = FinanceTransaction::create([
                        'trx_number'  => FinanceTransaction::generateNumber(),
                        'type'        => 'expense',
                        'account_id'  => $accountId,
                        'category_id' => $catId ?: null,
                        'amount'      => $amount,
                        'trx_date'    => $paidAt,
                        'description' => mb_substr('Sewa tiang ' . $row->lessor_name . ' — ' . $row->name . ' periode '
                            . $start->format('d/m/Y') . ' s/d ' . $end->format('d/m/Y'), 0, 250),
                        'reference'   => mb_substr('SEWA-TIANG-' . $row->id . '-' . $start->format('Ymd'), 0, 100),
                        'created_by'  => $userId,
                    ]);
                    $trxId = $trx->id;
                }

                $payment = PoleLeasePayment::create([
                    'lease_id'               => $row->id,
                    'period_start'           => $start->toDateString(),
                    'period_end'             => $end->toDateString(),
                    'amount'                 => $amount,
                    'paid_at'                => $paidAt,
                    'method'                 => $method,
                    'reference'              => isset($data['reference']) && trim((string) $data['reference']) !== '' ? mb_substr(trim((string) $data['reference']), 0, 120) : null,
                    'proof_path'             => $proofPath,
                    'finance_transaction_id' => $trxId,
                    'notes'                  => isset($data['notes']) && trim((string) $data['notes']) !== '' ? mb_substr((string) $data['notes'], 0, 2000) : null,
                    'created_by'             => $userId,
                ]);

                $update = ['next_due_date' => $nextDue->toDateString()];
                // Periode berikutnya melewati akhir kontrak → kontrak berakhir.
                if ($row->end_date && $nextDue->gt($row->end_date)) $update['status'] = 'ended';
                $row->forceFill($update)->save();
                return $payment;
            });
        } catch (\Throwable $e) {
            if ($proofPath) self::deleteFiles([$proofPath]);
            throw $e;
        }
    }

    /**
     * Hapus pembayaran — hanya pembayaran terakhir kontrak. Jatuh tempo kembali ke awal periode pembayaran itu.
     * Transaksi Kas yang sudah tercatat TIDAK ikut dihapus (hapus manual di Keuangan bila perlu).
     * @return bool true bila pembayaran punya transaksi kas terkait.
     */
    public static function deletePayment(PoleLeasePayment $payment): bool
    {
        $hadTrx = (bool) $payment->finance_transaction_id;
        $proof = $payment->proof_path;
        DB::transaction(function () use ($payment) {
            $lease = PoleLease::whereKey($payment->lease_id)->lockForUpdate()->first();
            $latestId = (int) PoleLeasePayment::where('lease_id', $payment->lease_id)->orderByDesc('period_start')->orderByDesc('id')->value('id');
            if ($latestId !== (int) $payment->id) throw new PolesException('Hanya pembayaran terakhir yang bisa dihapus.');
            $payment->delete();
            if ($lease) {
                $upd = ['next_due_date' => $payment->period_start->toDateString()];
                if ($lease->status === 'ended') $upd['status'] = 'active';
                $lease->forceFill($upd)->save();
            }
        });
        self::deleteFiles([$proof]);
        return $hadTrx;
    }

    // ── Izin ─────────────────────────────────────────────────────────────────
    /**
     * Simpan izin. $data: permit_type, title, issuer, permit_number?, valid_from?, valid_until?, scope_type, zone_id?,
     * regional_id?, scope_note?, status?, notes?, pole_ids? (scope_type = poles). $docPath = path disk private baru.
     */
    public static function savePermit(array $data, ?PolePermit $permit = null, ?User $by = null, ?string $docPath = null, bool $removeDoc = false): PolePermit
    {
        $type = (string) ($data['permit_type'] ?? 'lainnya');
        if (!array_key_exists($type, self::PERMIT_TYPES)) throw new PolesException('Jenis izin tidak dikenal.');
        $title = trim(mb_substr((string) ($data['title'] ?? ''), 0, 150));
        if ($title === '') throw new PolesException('Nama izin wajib diisi.');
        $issuer = trim(mb_substr((string) ($data['issuer'] ?? ''), 0, 150));
        if ($issuer === '') throw new PolesException('Penerbit izin wajib diisi.');
        $scope = (string) ($data['scope_type'] ?? 'all');
        if (!array_key_exists($scope, self::PERMIT_SCOPES)) $scope = 'all';
        $from = !empty($data['valid_from']) ? Carbon::parse((string) $data['valid_from'])->startOfDay() : null;
        $until = !empty($data['valid_until']) ? Carbon::parse((string) $data['valid_until'])->startOfDay() : null;
        if ($from && $until && $until->lt($from)) throw new PolesException('Tanggal berlaku sampai tidak boleh sebelum tanggal mulai berlaku.');
        $status = (string) ($data['status'] ?? ($permit?->status ?? 'active'));
        if (!in_array($status, ['active', 'revoked'], true)) $status = 'active';

        $zoneId = $scope === 'area' ? ((int) ($data['zone_id'] ?? 0) ?: null) : null;
        $regionalId = $scope === 'area' ? ((int) ($data['regional_id'] ?? 0) ?: null) : null;
        if ($zoneId && !self::exists(Zone::class, $zoneId)) throw new PolesException('Zona tidak ditemukan.');
        if ($regionalId && !self::exists(Regional::class, $regionalId)) throw new PolesException('Regional tidak ditemukan.');
        if ($scope === 'area' && !$zoneId && !$regionalId && trim((string) ($data['scope_note'] ?? '')) === '') {
            throw new PolesException('Pilih zona / regional atau isi keterangan area izin.');
        }
        $poleIds = [];
        if ($scope === 'poles') {
            $poleIds = array_values(array_unique(array_filter(array_map('intval', (array) ($data['pole_ids'] ?? [])))));
            $poleIds = $poleIds ? Pole::query()->whereIn('id', $poleIds)->pluck('id')->map(fn ($v) => (int) $v)->all() : [];
            if (!$poleIds) throw new PolesException('Pilih minimal satu tiang yang tercakup izin.');
        }

        $attrs = [
            'permit_type'   => $type,
            'title'         => $title,
            'issuer'        => $issuer,
            'permit_number' => trim((string) ($data['permit_number'] ?? '')) !== '' ? mb_substr(trim((string) $data['permit_number']), 0, 120) : null,
            'valid_from'    => $from?->toDateString(),
            'valid_until'   => $until?->toDateString(),
            'scope_type'    => $scope,
            'zone_id'       => $zoneId,
            'regional_id'   => $regionalId,
            'scope_note'    => trim((string) ($data['scope_note'] ?? '')) !== '' ? mb_substr(trim((string) $data['scope_note']), 0, 255) : null,
            'status'        => $status,
            'notes'         => isset($data['notes']) && trim((string) $data['notes']) !== '' ? mb_substr((string) $data['notes'], 0, 2000) : null,
        ];
        $oldDoc = null;
        if ($docPath) {
            $oldDoc = $permit?->document_path;
            $attrs['document_path'] = $docPath;
        } elseif ($removeDoc && $permit?->document_path) {
            $oldDoc = $permit->document_path;
            $attrs['document_path'] = null;
        }

        $permit = DB::transaction(function () use ($permit, $attrs, $poleIds, $by) {
            if ($permit) {
                $permit->fill($attrs)->save();
            } else {
                $permit = PolePermit::create($attrs + ['created_by' => $by?->id]);
            }
            $permit->poles()->sync($poleIds);
            return $permit;
        });
        if ($oldDoc && $oldDoc !== $permit->document_path) self::deleteFiles([$oldDoc]);
        return $permit;
    }

    public static function deletePermit(PolePermit $permit): void
    {
        $doc = $permit->document_path;
        DB::transaction(function () use ($permit) {
            DB::table('pole_permit_items')->where('permit_id', $permit->id)->delete();
            $permit->delete();
        });
        self::deleteFiles([$doc]);
    }

    // ── Ringkasan ────────────────────────────────────────────────────────────
    public static function summary(?Carbon $today = null): array
    {
        $today = ($today ?? now())->copy()->startOfDay();
        $limit = $today->copy()->addDays(self::remindDays())->toDateString();
        $d = $today->toDateString();
        $leases = PoleLease::query()->where('status', 'active')->withCount('poles')->get();
        return [
            'poles'           => Pole::query()->where('status', '!=', 'removed')->count(),
            'poles_damaged'   => Pole::query()->where('status', 'damaged')->count(),
            'poles_no_gps'    => Pole::query()->where('status', '!=', 'removed')->where(fn ($w) => $w->whereNull('latitude')->orWhereNull('longitude'))->count(),
            'leases_active'   => $leases->count(),
            'leases_overdue'  => $leases->filter(fn ($l) => $l->next_due_date && $l->next_due_date->toDateString() < $d)->count(),
            'leases_due_soon' => $leases->filter(fn ($l) => $l->next_due_date && $l->next_due_date->toDateString() >= $d && $l->next_due_date->toDateString() <= $limit)->count(),
            'monthly_cost'    => round((float) $leases->sum(fn ($l) => $l->monthlyCost()), 2),
            'permits_active'  => PolePermit::query()->where('status', 'active')->count(),
            'permits_expired' => PolePermit::query()->where('status', 'active')->whereNotNull('valid_until')->whereDate('valid_until', '<', $d)->count(),
            'permits_expiring'=> PolePermit::query()->where('status', 'active')->whereNotNull('valid_until')
                ->whereDate('valid_until', '>=', $d)->whereDate('valid_until', '<=', $limit)->count(),
        ];
    }

    // ── Pengingat ────────────────────────────────────────────────────────────
    /**
     * Jalankan pengingat untuk semua perusahaan (poles:remind).
     * @return array{leases:int, permits:int, notified:int, wa:int, failed:int}
     */
    public static function remind(?callable $log = null, ?Carbon $today = null): array
    {
        $stats = ['leases' => 0, 'permits' => 0, 'notified' => 0, 'wa' => 0, 'failed' => 0];
        if ((string) setting('poles_enabled', '0') !== '1') return $stats;
        $today = ($today ?? now())->copy()->startOfDay();
        foreach (self::connections() as $conn) {
            self::onConnection($conn, function () use ($conn, $today, $log, &$stats) {
                $r = self::remindConnection($conn, $today, $log);
                foreach ($r as $k => $v) $stats[$k] += $v;
            });
        }
        return $stats;
    }

    /** Pengingat satu perusahaan (koneksi default sudah = $conn). */
    public static function remindConnection(string $conn, Carbon $today, ?callable $log = null): array
    {
        $stats = ['leases' => 0, 'permits' => 0, 'notified' => 0, 'wa' => 0, 'failed' => 0];
        $days = self::remindDays();
        $d = $today->toDateString();
        $limit = $today->copy()->addDays($days)->toDateString();
        $lines = [];
        $leaseIdsSoon = $leaseIdsLate = $permitIdsSoon = $permitIdsLate = [];

        $leases = PoleLease::query()->where('status', 'active')->whereNotNull('next_due_date')
            ->whereDate('next_due_date', '<=', $limit)->withCount('poles')->orderBy('next_due_date')->limit(1000)->get();
        foreach ($leases as $l) {
            $due = $l->next_due_date->toDateString();
            $late = $due < $d;
            if ($late) {
                if ($l->overdue_notified_for && $l->overdue_notified_for->toDateString() === $due) continue;
                $leaseIdsLate[] = $l->id;
            } else {
                if ($l->reminded_for && $l->reminded_for->toDateString() === $due) continue;
                $leaseIdsSoon[] = $l->id;
            }
            $lines[] = ($late ? '⚠ ' : '• ') . 'Sewa ' . $l->name . ' (' . $l->lessor_name . ') — ' . self::rp($l->periodAmount())
                . ', tempo ' . $l->next_due_date->format('d/m/Y') . ($late ? ' (LEWAT ' . abs((int) $l->daysToDue($today)) . ' hari)' : ' (' . (int) $l->daysToDue($today) . ' hari lagi)');
            $stats['leases']++;
        }

        $permits = PolePermit::query()->where('status', 'active')->whereNotNull('valid_until')
            ->whereDate('valid_until', '<=', $limit)->orderBy('valid_until')->limit(1000)->get();
        foreach ($permits as $p) {
            $until = $p->valid_until->toDateString();
            $late = $until < $d;
            if ($late) {
                if ($p->overdue_notified_for && $p->overdue_notified_for->toDateString() === $until) continue;
                $permitIdsLate[] = $p->id;
            } else {
                if ($p->reminded_for && $p->reminded_for->toDateString() === $until) continue;
                $permitIdsSoon[] = $p->id;
            }
            $lines[] = ($late ? '⚠ ' : '• ') . 'Izin ' . $p->title . ($p->permit_number ? ' No. ' . $p->permit_number : '') . ' (' . $p->issuer . ') — berlaku s/d '
                . $p->valid_until->format('d/m/Y') . ($late ? ' (SUDAH HABIS)' : ' (' . (int) $p->daysToExpiry($today) . ' hari lagi)');
            $stats['permits']++;
        }

        if (!$lines) return $stats;

        $title = 'Sewa tiang & izin: ' . ($stats['leases'] ? $stats['leases'] . ' sewa' : '')
            . ($stats['leases'] && $stats['permits'] ? ', ' : '') . ($stats['permits'] ? $stats['permits'] . ' izin' : '') . ' perlu ditindaklanjuti';
        $body = implode("\n", array_slice($lines, 0, 15)) . (count($lines) > 15 ? "\n- dan " . (count($lines) - 15) . ' lainnya' : '');
        $url = Route::has('poles.index') ? route('poles.index') : null;
        foreach (self::adminIds() as $uid) {
            try {
                StaffNotification::create([
                    'user_id' => $uid,
                    'type'    => self::STAFF_NOTIF_TYPE,
                    'title'   => mb_substr($title, 0, 190),
                    'body'    => mb_substr($body, 0, 500),
                    'url'     => $url,
                ]);
                $stats['notified']++;
            } catch (\Throwable $e) {
                $stats['failed']++;
                Log::info('[Poles] notifikasi staf gagal user=' . $uid . ': ' . $e->getMessage());
            }
        }

        $stats['wa'] = self::sendWaDigest($conn, $lines, $today);

        // Tandai sudah diingatkan (per tanggal jatuh tempo) — idempoten.
        foreach ([[$leaseIdsSoon, PoleLease::class, 'reminded_for', 'next_due_date'], [$leaseIdsLate, PoleLease::class, 'overdue_notified_for', 'next_due_date'],
                  [$permitIdsSoon, PolePermit::class, 'reminded_for', 'valid_until'], [$permitIdsLate, PolePermit::class, 'overdue_notified_for', 'valid_until']] as [$ids, $class, $col, $src]) {
            if (!$ids) continue;
            $class::query()->whereIn('id', $ids)->update([$col => DB::raw($src), 'updated_at' => now()]);
        }
        $log && $log("[{$conn}] {$stats['leases']} sewa, {$stats['permits']} izin · notifikasi {$stats['notified']} · WA {$stats['wa']}");
        return $stats;
    }

    private static function sendWaDigest(string $conn, array $lines, Carbon $today): int
    {
        $numbers = OwnerReport::parseNumbers((string) setting('poles_wa_numbers', ''));
        if (!$numbers || !OwnerReport::waReady()) return 0;
        $company = '';
        try {
            if (!CompanyContext::singleCompany()) {
                $company = ' — ' . (CompanyContext::nameFor($conn === CompanyContext::CONNECTION_B ? CompanyContext::COMPANY_B : CompanyContext::COMPANY_A) ?? '');
            }
        } catch (\Throwable) {
            $company = '';
        }
        $msg = '*Pengingat Sewa Tiang & Izin Jaringan*' . $company . "\n" . $today->locale('id')->isoFormat('dddd, D MMMM YYYY') . "\n\n"
            . implode("\n", array_slice($lines, 0, 30)) . (count($lines) > 30 ? "\n- dan " . (count($lines) - 30) . ' lainnya' : '');
        $sent = 0;
        $wa = app(WhatsappService::class);
        foreach ($numbers as $n) {
            try {
                if ($wa->send($n, $msg)) $sent++;
            } catch (\Throwable $e) {
                Log::warning("[Poles] WA pengingat {$n} gagal: " . $e->getMessage());
            }
        }
        return $sent;
    }

    /** Administrator + pemilik poles.index.edit (aktif). */
    public static function adminIds(): array
    {
        try {
            return User::query()->where('is_active', true)->where(function ($w) {
                $w->whereHas('roles', fn ($r) => $r->where('name', 'Administrator'))
                  ->orWhereHas('roles.permissions', fn ($p) => $p->where('name', self::PERMISSION_EDIT));
            })->limit(200)->pluck('id')->map(fn ($v) => (int) $v)->all();
        } catch (\Throwable) {
            return [];
        }
    }

    // ── Berkas (disk private) ────────────────────────────────────────────────
    /** Simpan unggahan ke disk private: poles/{koneksi}/{folder}/{acak}.{ext}. */
    public static function storeFile(UploadedFile $file, string $folder): string
    {
        $conn = preg_replace('/[^a-z0-9_]/i', '', DB::getDefaultConnection()) ?: 'mysql';
        $ext = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'bin');
        $ext = preg_replace('/[^a-z0-9]/', '', $ext) ?: 'bin';
        $path = $file->storeAs('poles/' . $conn . '/' . trim($folder, '/'), now()->format('YmdHis') . '-' . Str::random(10) . '.' . $ext, self::DISK);
        if (!$path) throw new PolesException('Berkas gagal disimpan.');
        return $path;
    }

    public static function deleteFiles(array $paths): void
    {
        foreach (array_filter($paths) as $p) {
            try {
                Storage::disk(self::DISK)->delete((string) $p);
            } catch (\Throwable) {
                // abaikan
            }
        }
    }

    // ── Helper ───────────────────────────────────────────────────────────────
    public static function rp(float|int|string|null $v): string
    {
        return 'Rp ' . number_format((float) $v, 0, ',', '.');
    }

    /** Koneksi perusahaan yang siap (tabel ada). */
    public static function connections(): array
    {
        $out = [];
        foreach (array_unique([CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B]) as $conn) {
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

    /** Model fitur & StaffNotification memakai koneksi default → samakan sementara. */
    private static function onConnection(string $conn, callable $fn): void
    {
        $original = DB::getDefaultConnection();
        try {
            DB::setDefaultConnection($conn);
            $fn();
        } catch (\Throwable $e) {
            Log::warning("[Poles] {$conn}: " . $e->getMessage());
        } finally {
            DB::setDefaultConnection($original);
        }
    }
}
