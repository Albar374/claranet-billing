<?php

namespace App\Support\Features\Fup\Models;

use App\Models\Package;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Aturan FUP & Night Boost satu paket. Lihat App\Support\Features\Fup\Fup. */
class FupRule extends Model
{
    protected $table = 'fup_rules';

    protected $fillable = [
        'package_id', 'is_active', 'quota_gb', 'throttle_rate_up', 'throttle_rate_down',
        'night_enabled', 'night_start', 'night_end', 'night_rate_up', 'night_rate_down',
        'night_uncounted', 'night_for_throttled',
    ];

    protected $casts = [
        'is_active'           => 'boolean',
        'quota_gb'            => 'decimal:2',
        'night_enabled'       => 'boolean',
        'night_uncounted'     => 'boolean',
        'night_for_throttled' => 'boolean',
    ];

    public function package(): BelongsTo { return $this->belongsTo(Package::class); }

    private static function pair(?string $up, ?string $down): string
    {
        $up = trim((string) $up);
        $down = trim((string) $down);
        return ($up !== '' && $down !== '') ? "{$up}/{$down}" : '';
    }

    /** "upload/download" MikroTik untuk throttle ('' = belum diatur). */
    public function throttleRate(): string { return self::pair($this->throttle_rate_up, $this->throttle_rate_down); }

    /** "upload/download" MikroTik untuk jendela malam ('' = belum diatur). */
    public function nightRate(): string { return self::pair($this->night_rate_up, $this->night_rate_down); }

    /** Kuota (GB) > 0 dan kecepatan throttle lengkap. */
    public function hasQuota(): bool
    {
        return (float) $this->quota_gb > 0 && $this->throttleRate() !== '';
    }

    /** Jendela malam aktif & lengkap (jam + kecepatan). */
    public function hasNight(): bool
    {
        return $this->night_enabled && $this->nightRate() !== ''
            && self::validTime($this->night_start) && self::validTime($this->night_end)
            && $this->night_start !== $this->night_end;
    }

    public static function validTime(?string $v): bool
    {
        return (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $v);
    }
}
