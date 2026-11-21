<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectTicketItem extends Model
{
    // Ikut ProjectTicket & inventory yang di-pin ke DB A.
    protected $connection = 'mysql';

    protected $fillable = ['project_ticket_id', 'inventory_item_id', 'qty', 'length_m', 'sn'];

    protected $casts = ['qty' => 'integer', 'length_m' => 'decimal:2'];

    public function projectTicket(): BelongsTo
    {
        return $this->belongsTo(ProjectTicket::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id');
    }
}
