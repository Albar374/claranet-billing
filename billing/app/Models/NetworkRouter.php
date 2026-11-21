<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NetworkRouter extends Model
{
    // Infrastruktur peta jaringan DIPAKAI BERSAMA A & B → pin ke mysql (sumber tunggal).
    protected $connection = 'mysql';

    protected $fillable = ['name', 'host', 'latitude', 'longitude', 'pop_id', 'notes', 'is_active'];
    protected $casts = ['is_active' => 'boolean', 'latitude' => 'float', 'longitude' => 'float'];

    public function pop(): BelongsTo    { return $this->belongsTo(Pop::class); }
    public function oltDevices(): HasMany { return $this->hasMany(OltDevice::class, 'router_id'); }
    public function scopeActive($q)    { return $q->where('is_active', true); }
}
