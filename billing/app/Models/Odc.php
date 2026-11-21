<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Odc extends Model
{
    // Infrastruktur peta jaringan DIPAKAI BERSAMA A & B → pin ke mysql (sumber tunggal).
    protected $connection = 'mysql';

    protected $fillable = ['name', 'address', 'latitude', 'longitude', 'capacity', 'zone_id', 'olt_device_id', 'reseller_id', 'notes', 'is_active', 'photo'];
    protected $casts    = ['is_active' => 'boolean', 'latitude' => 'float', 'longitude' => 'float'];
    protected $appends  = ['photo_url'];

    public function zone(): BelongsTo      { return $this->belongsTo(Zone::class); }
    public function oltDevice(): BelongsTo { return $this->belongsTo(OltDevice::class, 'olt_device_id'); }
    public function reseller(): BelongsTo  { return $this->belongsTo(Reseller::class); }
    public function odps(): HasMany           { return $this->hasMany(Odp::class); }
    public function customers(): HasManyThrough { return $this->hasManyThrough(Customer::class, Odp::class); }
    public function scopeActive($q)           { return $q->where('is_active', true); }

    public function getPhotoUrlAttribute(): ?string
    {
        return $this->photo ? storage_url($this->photo) : null;
    }

    public function getUsedCapacityAttribute(): int
    {
        return $this->odps()->count();
    }
}
