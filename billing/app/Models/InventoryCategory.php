<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventoryCategory extends Model
{
    // Inventory shared antar perusahaan — pin ke DB A (canonical), data di-mirror ke DB B via observer
    protected $connection = 'mysql';
    protected $fillable = ['reseller_id', 'name', 'description', 'color', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function items(): HasMany
    {
        return $this->hasMany(InventoryItem::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
