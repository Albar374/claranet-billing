<?php

namespace App\Support\Features\Poles;

use App\Models\Regional;
use App\Models\User;
use App\Models\Zone;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** Izin jaringan (lihat migration 2026_12_01_150000). */
class PolePermit extends Model
{
    protected $table = 'pole_permits';

    protected $fillable = [
        'permit_type', 'title', 'issuer', 'permit_number', 'valid_from', 'valid_until', 'document_path', 'scope_type',
        'zone_id', 'regional_id', 'scope_note', 'status', 'reminded_for', 'overdue_notified_for', 'notes', 'created_by',
    ];

    protected $casts = [
        'valid_from'           => 'date',
        'valid_until'          => 'date',
        'reminded_for'         => 'date',
        'overdue_notified_for' => 'date',
        'zone_id'              => 'integer',
        'regional_id'          => 'integer',
    ];

    public function poles(): BelongsToMany
    {
        return $this->belongsToMany(Pole::class, 'pole_permit_items', 'permit_id', 'pole_id')->withTimestamps();
    }

    public function zone(): BelongsTo { return $this->belongsTo(Zone::class, 'zone_id'); }
    public function regional(): BelongsTo { return $this->belongsTo(Regional::class, 'regional_id'); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }

    public function typeLabel(): string { return Poles::PERMIT_TYPES[$this->permit_type] ?? (string) $this->permit_type; }

    /** Status tampilan: expired | expiring | valid | revoked | no_expiry. */
    public function validityState(?Carbon $today = null, ?int $days = null): string
    {
        if ($this->status === 'revoked') return 'revoked';
        if (!$this->valid_until) return 'no_expiry';
        $today = ($today ?? now())->copy()->startOfDay();
        if ($this->valid_until->lt($today)) return 'expired';
        if ($this->valid_until->lte($today->copy()->addDays($days ?? Poles::remindDays()))) return 'expiring';
        return 'valid';
    }

    public function daysToExpiry(?Carbon $today = null): ?int
    {
        if (!$this->valid_until) return null;
        $today = ($today ?? now())->copy()->startOfDay();
        return (int) $today->diffInDays($this->valid_until, false);
    }

    public function scopeLabel(): string
    {
        if ($this->scope_type === 'area') {
            $parts = array_filter([
                $this->regional_id ? 'Regional ' . ($this->regional?->name ?? '#' . $this->regional_id) : null,
                $this->zone_id ? 'Zona ' . ($this->zone?->name ?? '#' . $this->zone_id) : null,
                $this->scope_note ?: null,
            ]);
            return 'Area: ' . ($parts ? implode(' · ', $parts) : '-');
        }
        if ($this->scope_type === 'poles') {
            $n = array_key_exists('poles_count', $this->attributes) ? (int) $this->attributes['poles_count'] : $this->poles()->count();
            return 'Tiang tertentu (' . $n . ')';
        }
        return 'Seluruh jaringan' . ($this->scope_note ? ' · ' . $this->scope_note : '');
    }
}
