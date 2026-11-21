<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Profil voucher hotspot (Fitur Voucher). */
class HotspotVoucherProfile extends Model
{
    protected $table = 'hotspot_voucher_profiles';

    protected $fillable = [
        'name', 'mikrotik_device_id', 'hotspot_profile', 'hotspot_server', 'limit_uptime', 'validity_hours',
        'quota_mb', 'price', 'mitra_price', 'code_length', 'code_format', 'prefix', 'user_mode', 'login_url',
        'color', 'mitra_enabled', 'is_active', 'notes', 'created_by',
    ];

    protected $casts = [
        'price'          => 'decimal:2',
        'mitra_price'    => 'decimal:2',
        'validity_hours' => 'integer',
        'quota_mb'       => 'integer',
        'code_length'    => 'integer',
        'mitra_enabled'  => 'boolean',
        'is_active'      => 'boolean',
    ];

    public const CODE_FORMATS = [
        'num'         => 'Angka (0-9)',
        'upper'       => 'Huruf besar (A-Z)',
        'lower'       => 'Huruf kecil (a-z)',
        'alnum_upper' => 'Angka + huruf besar',
        'alnum_lower' => 'Angka + huruf kecil',
        'mixed'       => 'Angka + huruf besar/kecil',
    ];

    public const USER_MODES = [
        'voucher'  => 'Voucher (username = password)',
        'userpass' => 'Username + Password berbeda',
    ];

    public function device(): BelongsTo   { return $this->belongsTo(MikrotikDevice::class, 'mikrotik_device_id'); }
    public function batches(): HasMany    { return $this->hasMany(HotspotVoucherBatch::class, 'profile_id'); }
    public function vouchers(): HasMany   { return $this->hasMany(HotspotVoucher::class, 'profile_id'); }

    public function scopeActive($q) { return $q->where('is_active', true); }

    /** Label durasi ringkas untuk kartu: "1 Hari", "3 Jam", "Unlimited". */
    public function durationLabel(): string
    {
        $secs = \App\Support\Features\Voucher\VoucherService::parseDuration($this->limit_uptime);
        if ($secs <= 0) {
            return $this->validity_hours ? self::humanSeconds((int) $this->validity_hours * 3600) : 'Unlimited';
        }
        return self::humanSeconds($secs);
    }

    public function validityLabel(): ?string
    {
        return $this->validity_hours ? self::humanSeconds((int) $this->validity_hours * 3600) : null;
    }

    public function quotaLabel(): ?string
    {
        if (!$this->quota_mb) return null;
        if ($this->quota_mb < 1024) return $this->quota_mb . ' MB';
        $gb = $this->quota_mb / 1024;
        return (floor($gb) == $gb ? (string) (int) $gb : number_format($gb, 1, ',', '.')) . ' GB';
    }

    public static function humanSeconds(int $s): string
    {
        $parts = [];
        foreach ([604800 => 'Minggu', 86400 => 'Hari', 3600 => 'Jam', 60 => 'Menit'] as $unit => $label) {
            if ($s >= $unit) {
                $parts[] = intdiv($s, $unit) . ' ' . $label;
                $s %= $unit;
            }
        }
        return $parts ? implode(' ', array_slice($parts, 0, 2)) : ($s . ' Detik');
    }
}
