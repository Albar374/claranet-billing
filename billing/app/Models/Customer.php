<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Models\Setting;
use Laravel\Sanctum\HasApiTokens;
class Customer extends Model {
    use HasApiTokens;
    protected $fillable = ['customer_id','name','email','whatsapp','id_card','ktp_photo','photo_house','photo_modem','photo_odp','photo_fo_power','photo_speedtest','address','zone_id','regional_id','reseller_id','vendor_id','sales_id','sales_name','package_id','installation_address','latitude','longitude','maps_url','pppoe_username','pppoe_password','connection_type','mikrotik_device_id','use_radius','ip_address','netmask','gateway','dns','mac_address','olt_device_id','olt_port','olt_ont_id','olt_sn','modem_sn','vlan','genieacs_device_id','odp_id','status','service_status','billing_date','join_date','inactive_scheduled_at','temp_off_scheduled_at','notes','addon_ids','tax_enabled','invoice_due_days','created_by','portal_password','portal_password_plain','discount_type','discount_value','discount_period_from','discount_period_to','discount_note','branch_id'];
    protected $casts    = ['join_date' => 'date', 'inactive_scheduled_at' => 'date', 'temp_off_scheduled_at' => 'date', 'addon_ids' => 'array', 'tax_enabled' => 'boolean', 'invoice_due_days' => 'integer', 'portal_password_plain' => 'encrypted', 'discount_value' => 'decimal:2', 'discount_period_from' => 'date', 'discount_period_to' => 'date'];
    // Sengaja TIDAK menyembunyikan portal_password_plain di sini supaya bisa
    // ditampilkan di halaman detail untuk admin/reseller. Akses field ini sudah
    // dibatasi di level controller (ownsCustomer untuk reseller, auth untuk admin).
    protected $hidden   = ['portal_password'];

    /** Set portal_password dengan hashing otomatis. Juga simpan versi plain (terenkripsi at-rest). */
    public function setPortalPasswordAttribute(?string $value): void
    {
        $this->attributes['portal_password']       = $value ? \Illuminate\Support\Facades\Hash::make($value) : null;
        // Cast 'encrypted' akan handle enkripsi sebelum simpan ke DB.
        $this->portal_password_plain = $value ?: null;
    }

    /**
     * Link Google Maps untuk dibagikan: utamakan link asli yang di-paste
     * (maps_url); fallback ke link dari koordinat hasil ekstraksi.
     */
    public function getMapsShareUrlAttribute(): ?string
    {
        if (!empty($this->maps_url)) return $this->maps_url;
        if ($this->latitude && $this->longitude) {
            return 'https://maps.google.com/?q=' . $this->latitude . ',' . $this->longitude;
        }
        return null;
    }

    /** Cek password portal */
    public function checkPortalPassword(string $plain): bool
    {
        return $this->portal_password && \Illuminate\Support\Facades\Hash::check($plain, $this->portal_password);
    }


    /**
     * Normalisasi nomor telepon Indonesia ke format 628xxxx.
     *
     * Aturan:
     *  - '08xxx'      → '628xxx'   (strip 0, prepend 62)
     *  - '628xxx'     → '628xxx'   (sudah benar, passthrough)
     *  - '8xxx'       → '628xxx'   (prepend 62)
     *  - '+62 812-..' → '628xxx'   (sanitize non-digit + passthrough)
     *  - 'xxxxxx'     → '62xxxxxx' (prefix lain → tetap di-prefix 62 supaya WA bisa kirim)
     *  - ''           → ''          (empty stays empty supaya nullable di DB)
     */
    public static function normalizePhoneNumber(?string $phone): string
    {
        if ($phone === null) return '';
        $p = preg_replace('/\D/', '', $phone);
        if ($p === '' || $p === null) return '';
        if (str_starts_with($p, '0'))  return '62' . substr($p, 1);
        if (str_starts_with($p, '62')) return $p;
        return '62' . $p;
    }

    /**
     * Buat query WHERE yang mencocokkan nomor WA/HP dalam format 08 maupun 628.
     * Berguna untuk search & login.
     */
    public static function phoneVariants(string $phone): array
    {
        $p = preg_replace('/\D/', '', $phone);
        $variants = [$p];
        if (str_starts_with($p, '0')) {
            $variants[] = '62' . substr($p, 1);
        } elseif (str_starts_with($p, '62')) {
            $variants[] = '0' . substr($p, 2);
        } else {
            $variants[] = '0' . $p;
            $variants[] = '62' . $p;
        }
        return array_unique($variants);
    }

    /**
     * Temukan semua customer yang cocok dengan nomor WA/HP (mendukung 08 dan 628).
     */
    public static function findByPhone(string $phone): \Illuminate\Database\Eloquent\Collection
    {
        $variants = static::phoneVariants($phone);
        return static::where(function ($q) use ($variants) {
            foreach ($variants as $v) {
                $q->orWhere('whatsapp', $v)->orWhere('phone', $v);
            }
        })->get();
    }
    public function zone(): BelongsTo { return $this->belongsTo(Zone::class); }
    public function regional(): BelongsTo { return $this->belongsTo(Regional::class); }
    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); } // MULTI CABANG
    public function mikrotikDevice(): BelongsTo { return $this->belongsTo(MikrotikDevice::class); }
    public function package(): BelongsTo { return $this->belongsTo(Package::class); }
    public function reseller(): BelongsTo { return $this->belongsTo(Reseller::class); }
    public function vendor(): BelongsTo { return $this->belongsTo(Vendor::class); }
    public function sales(): BelongsTo { return $this->belongsTo(User::class, 'sales_id'); }
    /** Nama sales yang ditampilkan: prefer user relation, fallback ke teks mentah (sales_name). */
    public function getSalesDisplayAttribute(): ?string
    {
        return $this->sales?->name ?? ($this->sales_name ?: null);
    }

    /**
     * Komentar standar untuk PPPoE secret di MikroTik: "ID - Nama - Zona".
     * Satu sumber kebenaran — dipakai semua penulis secret & command resync
     * (pppoe:resync-comments) supaya format komentar selalu seragam & terbaru.
     * Bagian kosong (mis. belum ada zona) di-skip agar tak ada " - " menggantung.
     * Sanitasi spasi→dash & tag MyPandawa ditangani MikrotikService::buildComment().
     */
    public function pppoeComment(): string
    {
        $parts = array_filter([
            trim((string) $this->customer_id),
            trim((string) $this->name),
            trim((string) $this->zone?->name),
        ], fn ($v) => $v !== '');

        return implode(' - ', $parts);
    }
    public function points() { return $this->hasMany(CustomerPoint::class)->latest(); }
    public function oltDevice(): BelongsTo { return $this->belongsTo(OltDevice::class); }
    public function odp(): BelongsTo { return $this->belongsTo(Odp::class); }
public function createdBy(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function invoices(): HasMany { return $this->hasMany(Invoice::class); }
    public function payments(): HasMany { return $this->hasMany(Payment::class); }
    public function whatsappLogs(): HasMany { return $this->hasMany(WhatsappLog::class); }
    public function usage(): \Illuminate\Database\Eloquent\Relations\HasOne { return $this->hasOne(CustomerUsage::class); }
    public static function generateId(): string {
        do {
            $id = str_pad(random_int(0, 9999999999), 10, '0', STR_PAD_LEFT);
        } while (static::existsAcrossCompanies('customer_id', $id));
        return $id;
    }

    /**
     * Terjemahkan error penulisan customer (terutama duplikat unique) jadi pesan
     * jelas Bahasa Indonesia — supaya user tahu DATA MANA yang bentrok, bukan
     * SQLSTATE mentah. Dipakai di import & approve request reseller.
     * Konstrain: `customers_reseller_pppoe_unique` (reseller_id+pppoe_username),
     * `customers_customer_id_unique`. Fallback: kembalikan pesan asli.
     */
    public static function friendlyWriteError(\Throwable $e): string
    {
        $raw = $e->getMessage();
        if (str_contains($raw, '1062') || str_contains($raw, 'Duplicate entry')) {
            if (preg_match("/Duplicate entry '([^']*)' for key '([^']*)'/", $raw, $m)) {
                $val = $m[1];
                $key = $m[2];
                if (str_contains($key, 'customers_reseller_pppoe_unique')) {
                    // value berformat "<reseller_id>-<pppoe_username>"
                    $pppoe = preg_replace('/^\d+-/', '', $val);
                    return "Username PPPoE '{$pppoe}' sudah dipakai pelanggan lain pada reseller ini.";
                }
                if (str_contains($key, 'customers_customer_id_unique')) {
                    return "ID Pelanggan '{$val}' sudah digunakan.";
                }
                return "Data duplikat: '{$val}' melanggar aturan unik.";
            }
            return 'Data duplikat (melanggar aturan unik).';
        }
        return $raw;
    }

    /**
     * Cek apakah nilai kolom sudah ada di salah satu DB (Perusahaan A atau B).
     * Dipakai agar customer_id / name / pppoe_username unik lintas perusahaan.
     */
    /**
     * @param array $scope Pasangan kolom → nilai (mis. ['reseller_id' => 5]) untuk
     *                    membatasi cek unique pada subset. Berguna agar pppoe_username
     *                    boleh sama antar reseller yang berbeda.
     */
    public static function existsAcrossCompanies(string $column, $value, ?int $exceptId = null, array $scope = []): bool
    {
        foreach ([\App\Services\CompanyContext::CONNECTION_A, \App\Services\CompanyContext::CONNECTION_B] as $conn) {
            try {
                $q = static::on($conn)->where($column, $value);
                foreach ($scope as $col => $val) {
                    $val === null ? $q->whereNull($col) : $q->where($col, $val);
                }
                if ($exceptId !== null) $q->where('id', '!=', $exceptId);
                if ($q->exists()) return true;
            } catch (\Throwable) {
                // koneksi tidak tersedia → skip
            }
        }
        return false;
    }

    /**
     * Cari customer lintas DB berdasar phone (whatsapp + phone columns).
     * Mengembalikan ['customer' => Customer|null, 'connection' => 'mysql'|'mysql_b'|null, 'company' => 1|2|null].
     * Customer yang ditemukan punya getConnectionName() sesuai DB-nya, sehingga
     * relasi & token tetap konsisten saat dipakai.
     */
    public static function findByPhoneAcrossCompanies(string $phone): array
    {
        $normalized = preg_replace('/\D/', '', $phone);
        if (str_starts_with($normalized, '0')) {
            $normalized = '62' . substr($normalized, 1);
        }

        foreach ([
            ['mysql', 1],
            ['mysql_b', 2],
        ] as [$conn, $company]) {
            try {
                $customer = static::on($conn)
                    ->where(function ($q) use ($phone, $normalized) {
                        $q->where('whatsapp', $phone)
                          ->orWhere('phone', $phone)
                          ->orWhere('whatsapp', $normalized)
                          ->orWhere('phone', $normalized);
                    })->first();
                if ($customer) {
                    return ['customer' => $customer, 'connection' => $conn, 'company' => $company];
                }
            } catch (\Throwable) {
                // koneksi tidak tersedia → skip
            }
        }
        return ['customer' => null, 'connection' => null, 'company' => null];
    }

    /**
     * Cari SEMUA customer dengan phone yang sama dari KEDUA DB (multi-akun satu nomor).
     * Mengembalikan Collection of customers (masing-masing punya `_company` attribute).
     */
    public static function findManyByPhoneAcrossCompanies(string $phone): \Illuminate\Support\Collection
    {
        $normalized = preg_replace('/\D/', '', $phone);
        if (str_starts_with($normalized, '0')) {
            $normalized = '62' . substr($normalized, 1);
        }

        $result = collect();
        foreach ([
            ['mysql', 1],
            ['mysql_b', 2],
        ] as [$conn, $company]) {
            try {
                $batch = static::on($conn)
                    ->where(function ($q) use ($phone, $normalized) {
                        $q->where('whatsapp', $phone)
                          ->orWhere('phone', $phone)
                          ->orWhere('whatsapp', $normalized)
                          ->orWhere('phone', $normalized);
                    })->get();
                foreach ($batch as $c) {
                    $c->_company = $company;
                    $result->push($c);
                }
            } catch (\Throwable) {
                // skip
            }
        }
        return $result;
    }

    /**
     * Generate PPPoE username yang belum dipakai di scope yang sesuai.
     * - $resellerId NULL → unique global (admin / pelanggan utama)
     * - $resellerId int  → unique HANYA di scope reseller itu (reseller lain boleh punya username sama)
     */
    /**
     * Apakah pelanggan ini kemungkinan besar orang yang sama dengan prospek tsb —
     * dipakai saat aktivasi ulang: pelanggan ber-ID sama hanya boleh "ditautkan"
     * (bukan dibuat ulang) bila identitasnya cocok, supaya tiket tidak nyasar ke
     * pelanggan lain yang kebetulan memakai ID itu.
     */
    public function matchesProspect(\App\Models\ProspectCustomer $p): bool
    {
        $norm = fn ($v) => strtolower(trim((string) $v));
        $digits = fn ($v) => preg_replace('/\D+/', '', (string) $v);
        if ($norm($p->pppoe_username) !== '' && $norm($p->pppoe_username) === $norm($this->pppoe_username)) return true;
        if ($digits($p->whatsapp) !== '' && $digits($p->whatsapp) === $digits($this->whatsapp)) return true;
        return $norm($p->name) !== '' && $norm($p->name) === $norm($this->name);
    }

    public static function generatePppoe(?string $customerId = null, ?int $resellerId = null): array {
        $domain   = Setting::get('pppoe_domain', 'pandawa.net');
        $base     = $customerId ?? static::generateId();
        $username = $base . '@' . $domain;
        $suffix   = 1;
        $scope    = ['reseller_id' => $resellerId];
        // Cek hanya di scope (reseller_id) yang sama supaya tidak bentrok di reseller itu
        while (static::existsAcrossCompanies('pppoe_username', $username, scope: $scope)) {
            $username = $base . $suffix . '@' . $domain;
            $suffix++;
        }
        return [
            'username' => $username,
            'password' => 'pandawa51617',
            'domain'   => $domain,
        ];
    }
    public function scopeActive($query) { return $query->where('status', 'active'); }

    /**
     * Field yang bisa dicek kelengkapannya, beserta label dropdown filter.
     * Key = nama kolom DB, Value = label tampilan.
     */
    public const CHECKABLE_FIELDS = [
        'id_card'   => 'NIK',
        'whatsapp'  => 'WhatsApp',
        'address'   => 'Alamat',
        'email'     => 'Email',
        'ktp_photo' => 'Foto KTP',
        'latitude'  => 'Koordinat GPS',
    ];

    /** Field identitas inti (dipakai saat filter "Semua" / accessor isDataComplete). */
    public const REQUIRED_FIELDS = ['id_card', 'whatsapp', 'address'];

    /**
     * Filter pelanggan dengan DATA BELUM LENGKAP.
     * - $field = nama kolom valid (mis. 'id_card') → hanya yang kolom ITU kosong
     * - $field = null / 'any' / '1'                → salah satu REQUIRED_FIELDS kosong
     *
     * Untuk 'latitude' (Koordinat GPS), cek latitude ATAU longitude kosong.
     */
    public function scopeIncomplete($query, ?string $field = null)
    {
        // Mode "semua field inti"
        if ($field === null || $field === '' || $field === 'any' || $field === '1') {
            return $query->where(function ($q) {
                foreach (self::REQUIRED_FIELDS as $f) {
                    $q->orWhereNull($f)->orWhere($f, '');
                }
            });
        }

        // Field spesifik — hanya kolom yang valid
        if (!array_key_exists($field, self::CHECKABLE_FIELDS)) {
            return $query; // field tak dikenal → tidak memfilter
        }

        if ($field === 'latitude') {
            // Koordinat GPS: kosong kalau lat ATAU long kosong
            return $query->where(function ($q) {
                $q->whereNull('latitude')->orWhereNull('longitude');
            });
        }

        return $query->where(function ($q) use ($field) {
            $q->whereNull($field)->orWhere($field, '');
        });
    }

    /** True jika SEMUA field inti terisi. */
    public function getIsDataCompleteAttribute(): bool
    {
        foreach (self::REQUIRED_FIELDS as $f) {
            if ($this->{$f} === null || $this->{$f} === '') return false;
        }
        return true;
    }

    /** Daftar field inti yang masih kosong (untuk badge/tooltip). */
    public function getMissingFieldsAttribute(): array
    {
        $missing = [];
        foreach (self::REQUIRED_FIELDS as $f) {
            if ($this->{$f} === null || $this->{$f} === '') {
                $missing[] = self::CHECKABLE_FIELDS[$f] ?? $f;
            }
        }
        return $missing;
    }

    public function getStatusColorAttribute(): string {
        return match($this->status) {
            'active'       => 'green',
            'off_sementara'=> 'purple',
            'inactive'     => 'gray',
            default        => 'gray',
        };
    }

    public function getServiceStatusColorAttribute(): string {
        return $this->service_status === 'isolir' ? 'red' : 'green';
    }

    /** True jika pelanggan aktif tapi layanannya sedang diisolir */
    public function isIsolated(): bool
    {
        return $this->service_status === 'isolir';
    }

    /**
     * Hitung jumlah field penting yang belum diisi.
     * Dipakai untuk badge "Data Belum Lengkap" di tabel pelanggan.
     */
    public function getIncompleteCountAttribute(): int
    {
        $missing = 0;
        // Data pribadi
        if (empty($this->id_card))   $missing++;
        if (empty($this->email))     $missing++;
        if (empty($this->whatsapp))  $missing++;
        if (empty($this->ktp_photo)) $missing++;
        if (empty($this->photo_house)) $missing++;
        // Alamat & lokasi
        if (empty($this->address))   $missing++;
        if (empty($this->latitude) || empty($this->longitude)) $missing++;
        // Layanan
        if (empty($this->package_id)) $missing++;
        // Koneksi
        $isStatic = $this->connection_type === 'static'
                 || (empty($this->pppoe_username) && !empty($this->ip_address));
        $isPppoe  = !$isStatic && ($this->connection_type === 'pppoe' || !empty($this->pppoe_username));
        if ($isPppoe) {
            if (empty($this->mikrotik_device_id)) $missing++;
            if (empty($this->pppoe_username)) $missing++;
            if (empty($this->pppoe_password)) $missing++;
        } elseif ($isStatic) {
            if (empty($this->mikrotik_device_id)) $missing++;
            if (empty($this->ip_address))         $missing++;
            if (empty($this->netmask))            $missing++;
            if (empty($this->gateway))            $missing++;
            if (empty($this->dns))                $missing++;
        } else {
            $missing++; // tipe koneksi belum dipilih
        }
        if (empty($this->vlan))    $missing++;
        if (empty($this->odp_id))  $missing++;
        if (!empty($this->olt_device_id)) {
            if (empty($this->olt_port))   $missing++;
            if (empty($this->olt_ont_id)) $missing++;
            if (empty($this->olt_sn))     $missing++;
        }
        if (empty($this->modem_sn))      $missing++;
        if (empty($this->photo_modem))   $missing++;
        if (empty($this->photo_odp))     $missing++;
        if (empty($this->photo_fo_power))$missing++;
        if (empty($this->photo_speedtest)) $missing++;
        return $missing;
    }

    public function getIsIncompleteAttribute(): bool
    {
        return $this->incomplete_count > 0;
    }
    /**
     * Accessor: WhatsApp number dalam format internasional (62...).
     * Qiscus / WhatsApp Cloud API hanya menerima format ini (bukan 08xxx).
     */
    public function getWhatsappNumberAttribute(): string
    {
        $wa = preg_replace('/\D/', '', (string) ($this->whatsapp ?? ''));
        if ($wa === '') return '';
        if (str_starts_with($wa, '62')) return $wa;            // sudah benar
        if (str_starts_with($wa, '0'))  return '62' . substr($wa, 1);
        if (str_starts_with($wa, '8'))  return '62' . $wa;     // 8xxx → 628xxx
        return $wa;
    }

    // ─── Diskon Pelanggan ─────────────────────────────────────────────────────

    /**
     * Cek apakah diskon aktif untuk bulan tertentu (default: bulan invoice).
     * Pakai start-of-month untuk perbandingan agar tanggal hari tidak relevan.
     */
    public function isDiscountActiveFor(\Carbon\Carbon $periodStart): bool
    {
        if (!$this->discount_type || !$this->discount_value) return false;

        $invMonth = $periodStart->copy()->startOfMonth();

        if ($this->discount_period_from) {
            $fromMonth = \Carbon\Carbon::parse($this->discount_period_from)->startOfMonth();
            if ($invMonth->lt($fromMonth)) return false;
        }
        if ($this->discount_period_to) {
            $toMonth = \Carbon\Carbon::parse($this->discount_period_to)->startOfMonth();
            if ($invMonth->gt($toMonth)) return false;
        }
        return true;
    }

    /**
     * Hitung nominal diskon untuk satu invoice.
     *
     * @param  \Carbon\Carbon  $periodStart  Awal periode invoice (untuk match rentang)
     * @param  float           $subtotal     Subtotal invoice (sebelum diskon)
     * @param  int|null        $prorateDays  Hari periode invoice (untuk prorate). Null = full bulan.
     * @param  int|null        $prorateMonth Jumlah hari dalam bulan ybs (untuk prorate).
     *
     * @return array{amount: float, note: string|null}
     *         amount = 0 kalau tidak ada diskon / tidak match periode
     */
    public function resolveDiscount(\Carbon\Carbon $periodStart, float $subtotal, ?int $prorateDays = null, ?int $prorateMonth = null): array
    {
        if (!$this->isDiscountActiveFor($periodStart)) {
            return ['amount' => 0.0, 'note' => null];
        }

        $value = (float) $this->discount_value;
        if ($this->discount_type === 'percentage') {
            $amount = round($subtotal * $value / 100, 2);
            $label  = $value . '%';
        } else {
            $amount = $value;
            $label  = 'Rp ' . number_format($value, 0, ',', '.');
        }

        // Prorate diskon proporsional dengan hari (kalau invoice prorate)
        if ($prorateDays && $prorateMonth && $prorateDays < $prorateMonth) {
            $amount = round($amount * $prorateDays / $prorateMonth, 2);
        }

        // Cap diskon agar tidak melebihi subtotal (total tidak boleh negatif)
        $amount = min($amount, $subtotal);
        $amount = max(0, $amount);

        $note = 'Diskon ' . $label;
        if ($this->discount_note) $note .= ' — ' . $this->discount_note;

        return ['amount' => $amount, 'note' => $note];
    }

    /** Label status diskon untuk UI badge: aktif / belum / kadaluarsa / tidak ada. */
    public function discountStatus(): string
    {
        if (!$this->discount_type || !$this->discount_value) return 'none';

        $now = now()->startOfMonth();
        if ($this->discount_period_from) {
            $from = \Carbon\Carbon::parse($this->discount_period_from)->startOfMonth();
            if ($now->lt($from)) return 'scheduled';
        }
        if ($this->discount_period_to) {
            $to = \Carbon\Carbon::parse($this->discount_period_to)->startOfMonth();
            if ($now->gt($to)) return 'expired';
        }
        return 'active';
    }
}
