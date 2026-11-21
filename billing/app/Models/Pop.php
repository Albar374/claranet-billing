<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Pop extends Model
{
    // Infrastruktur peta jaringan DIPAKAI BERSAMA A & B → pin ke mysql (sumber tunggal).
    protected $connection = 'mysql';

    protected $fillable = ['name', 'address', 'latitude', 'longitude', 'notes', 'is_active'];
    protected $casts = ['is_active' => 'boolean', 'latitude' => 'float', 'longitude' => 'float'];

    public function routers(): HasMany { return $this->hasMany(NetworkRouter::class); }
    public function scopeActive($q)   { return $q->where('is_active', true); }
}
