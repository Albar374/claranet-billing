<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class InvoiceItem extends Model {
    protected $fillable = ['invoice_id','inventory_item_id','description','quantity','unit_price','total_price'];
    protected $casts = ['unit_price'=>'decimal:2','total_price'=>'decimal:2'];
    public function invoice(): BelongsTo { return $this->belongsTo(Invoice::class); }
    public function inventoryItem(): BelongsTo { return $this->belongsTo(\App\Models\InventoryItem::class); }
}
