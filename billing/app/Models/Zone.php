<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
class Zone extends Model {
    protected $fillable = ['reseller_id', 'regional_id', 'name', 'description', 'is_active', 'branch_id'];
    protected $casts = ['is_active' => 'boolean'];
    public function reseller(): BelongsTo { return $this->belongsTo(Reseller::class); }
    public function regional(): BelongsTo { return $this->belongsTo(Regional::class); }
    public function customers(): HasMany { return $this->hasMany(Customer::class); }
    public function mikrotikDevices(): HasMany { return $this->hasMany(MikrotikDevice::class); }
    public function oltDevices(): HasMany { return $this->hasMany(OltDevice::class); }
    public function scopeActive($query) { return $query->where('is_active', true); }
    public function scopeSafeMode($query) { return $query; }
}
