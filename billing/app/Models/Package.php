<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
class Package extends Model {
    protected $fillable = ['reseller_id','regional_id','name','description','type','speed_download','speed_upload','price','billing_cycle','mikrotik_profile','speed_limit','is_active','is_hidden','is_official','show_on_landing'];

    public function reseller() { return $this->belongsTo(\App\Models\Reseller::class); }
    public function regional() { return $this->belongsTo(\App\Models\Regional::class); }
    protected $casts = ['is_active' => 'boolean', 'is_hidden' => 'boolean', 'is_official' => 'boolean', 'show_on_landing' => 'boolean', 'price' => 'decimal:2'];
    public function customers(): HasMany { return $this->hasMany(Customer::class); }
    public function invoices(): HasMany  { return $this->hasMany(Invoice::class); }
    public function getSpeedLabelAttribute(): string {
        $dl = (int) $this->speed_download;
        $ul = (int) $this->speed_upload;
        if (!$dl && !$ul) return '—';
        $dlStr = $dl >= 1024 ? round($dl/1024,1).'M' : $dl.'K';
        $ulStr = $ul >= 1024 ? round($ul/1024,1).'M' : $ul.'K';
        return "$dlStr/$ulStr";
    }
    public function scopeActive($query) { return $query->where('is_active', true); }
    public function scopeSelectable($query) { return $query->where('is_active', true)->where('is_hidden', false); }
}
