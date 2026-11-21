<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockOpnameItem extends Model
{
    // Inventory shared antar perusahaan — pin ke DB A (canonical).
    protected $connection = 'mysql';

    protected $fillable = [
        'stock_opname_id', 'inventory_item_id', 'system_stock', 'physical_stock', 'physical_sn', 'difference',
    ];

    protected $casts = [
        'system_stock'   => 'integer',
        'physical_stock' => 'integer',
        'difference'     => 'integer',
    ];

    public function opname(): BelongsTo
    {
        return $this->belongsTo(StockOpname::class, 'stock_opname_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id');
    }
}
