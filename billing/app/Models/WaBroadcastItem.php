<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WaBroadcastItem extends Model
{
    protected $table = 'wa_broadcast_items';
    protected $fillable = ['broadcast_id', 'customer_id', 'phone', 'name', 'message', 'status', 'batch_no', 'sent_at', 'replied_at', 'error'];
    protected $casts = ['sent_at' => 'datetime', 'replied_at' => 'datetime'];

    public function broadcast(): BelongsTo
    {
        return $this->belongsTo(WaBroadcast::class, 'broadcast_id');
    }
}
