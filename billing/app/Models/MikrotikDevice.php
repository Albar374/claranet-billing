<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class MikrotikDevice extends Model {
    protected $fillable = ['reseller_id','name','host','port','ssh_port','username','password','zone_id','description','is_active','use_radius','last_connected'];
    protected $casts = ['is_active'=>'boolean','use_radius'=>'boolean','last_connected'=>'datetime'];
    protected $hidden = ['password'];
    public function zone(): BelongsTo { return $this->belongsTo(Zone::class); }
    public function reseller(): BelongsTo { return $this->belongsTo(Reseller::class); }
    public function scopeActive($query) { return $query->where('is_active', true); }
    public function scopeAdmin($query)  { return $query->whereNull('reseller_id'); }
}
