<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Odp extends Model
{
    // Infrastruktur peta jaringan DIPAKAI BERSAMA A & B → pin ke mysql (sumber tunggal).
    // Di-mirror ke mysql_b (id sama) via OdpMirrorObserver agar FK customers.odp_id di B tetap valid.
    protected $connection = 'mysql';

    protected $fillable = ['name', 'address', 'latitude', 'longitude', 'capacity', 'odc_id', 'zone_id', 'reseller_id', 'notes', 'is_active', 'photo'];
    protected $casts    = ['is_active' => 'boolean', 'latitude' => 'float', 'longitude' => 'float'];
    protected $appends  = ['photo_url'];

    public function odc(): BelongsTo      { return $this->belongsTo(Odc::class); }
    public function zone(): BelongsTo     { return $this->belongsTo(Zone::class); }
    public function reseller(): BelongsTo { return $this->belongsTo(Reseller::class); }
    public function customers(): HasMany { return $this->hasMany(Customer::class); }
    public function scopeActive($q)    { return $q->where('is_active', true); }

    public function getPhotoUrlAttribute(): ?string
    {
        return $this->photo ? storage_url($this->photo) : null;
    }

    public function getUsedCapacityAttribute(): int
    {
        return $this->customers()->count();
    }
}
