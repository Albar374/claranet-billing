<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventoryUnit extends Model
{
    // Inventory shared antar perusahaan — pin ke DB A (canonical), data di-mirror ke DB B via observer
    protected $connection = 'mysql';
    protected $fillable = ['name', 'description', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
