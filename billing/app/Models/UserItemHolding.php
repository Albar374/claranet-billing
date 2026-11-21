<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserItemHolding extends Model
{
    // Inventory shared antar perusahaan — pin ke DB A (canonical), data di-mirror ke DB B via observer
    protected $connection = 'mysql';
    protected $fillable = ['user_id', 'inventory_item_id', 'qty'];
    protected $casts    = ['qty' => 'integer'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id');
    }
}
