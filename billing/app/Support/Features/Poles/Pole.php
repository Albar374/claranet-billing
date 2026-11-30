<?php

namespace App\Support\Features\Poles;

use App\Models\Odc;
use App\Models\Odp;
use App\Models\Regional;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** Satu tiang di registri (lihat migration 2026_12_01_150000). */
class Pole extends Model
{
    protected $table = 'poles';

    protected $fillable = [
        'code', 'owner_type', 'owner_name', 'latitude', 'longitude', 'address', 'zone_id', 'regional_id',
        'odp_id', 'odc_id', 'status', 'photo', 'notes', 'created_by', 'updated_by',
    ];

    protected $casts = [
        'latitude'    => 'float',
        'longitude'   => 'float',
        'zone_id'     => 'integer',
        'regional_id' => 'integer',
        'odp_id'      => 'integer',
        'odc_id'      => 'integer',
    ];

    public function zone(): BelongsTo { return $this->belongsTo(Zone::class, 'zone_id'); }
    public function regional(): BelongsTo { return $this->belongsTo(Regional::class, 'regional_id'); }
    public function odp(): BelongsTo { return $this->belongsTo(Odp::class, 'odp_id'); }
    public function odc(): BelongsTo { return $this->belongsTo(Odc::class, 'odc_id'); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function updater(): BelongsTo { return $this->belongsTo(User::class, 'updated_by'); }

    public function leases(): BelongsToMany
    {
        return $this->belongsToMany(PoleLease::class, 'pole_lease_items', 'pole_id', 'lease_id')->withTimestamps();
    }

    public function permits(): BelongsToMany
    {
        return $this->belongsToMany(PolePermit::class, 'pole_permit_items', 'pole_id', 'permit_id')->withTimestamps();
    }

    public function ownerLabel(): string { return Poles::OWNER_TYPES[$this->owner_type] ?? (string) $this->owner_type; }
    public function statusLabel(): string { return Poles::POLE_STATUSES[$this->status] ?? (string) $this->status; }
    public function statusTone(): string { return Poles::POLE_STATUS_TONE[$this->status] ?? 'neutral'; }

    public function hasLocation(): bool
    {
        return $this->latitude !== null && $this->longitude !== null && ((float) $this->latitude != 0.0 || (float) $this->longitude != 0.0);
    }

    /** "lat,lng" atau null. */
    public function latLng(): ?string
    {
        if (!$this->hasLocation()) return null;
        $f = fn ($v) => rtrim(rtrim(number_format((float) $v, 7, '.', ''), '0'), '.');
        return $f($this->latitude) . ',' . $f($this->longitude);
    }
}
