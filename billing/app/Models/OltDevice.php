<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
class OltDevice extends Model {
    protected $fillable = ['reseller_id','name','device_type','brand','model','host','port','snmp_port','netconf_port','username','password','enable_password','snmp_community','snmp_version','connection_type','zone_id','router_id','latitude','longitude','description','is_active','last_connected'];
    protected $casts = ['is_active'=>'boolean','last_connected'=>'datetime','latitude'=>'float','longitude'=>'float'];
    protected $hidden = ['password','enable_password'];
    public function reseller(): BelongsTo { return $this->belongsTo(Reseller::class); }
    public function zone(): BelongsTo   { return $this->belongsTo(Zone::class); }
    public function router(): BelongsTo { return $this->belongsTo(NetworkRouter::class, 'router_id'); }
    public function customers(): HasMany { return $this->hasMany(Customer::class); }
    public function odcs(): HasMany     { return $this->hasMany(Odc::class, 'olt_device_id'); }
    public function scopeActive($query) { return $query->where('is_active', true); }
}
