<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Antrian broadcast WA Mode Aman (per perusahaan — koneksi default / ::on($conn)). */
class WaBroadcast extends Model
{
    protected $table = 'wa_broadcasts';
    protected $fillable = ['source', 'title', 'message', 'gateway_id', 'notification_type', 'status', 'total', 'sent',
        'failed', 'replied', 'current_batch', 'contacts_batch', 'next_send_at', 'last_error', 'created_by', 'finished_at'];
    protected $casts = ['next_send_at' => 'datetime', 'finished_at' => 'datetime'];

    public function items(): HasMany
    {
        return $this->hasMany(WaBroadcastItem::class, 'broadcast_id');
    }

    public function isActive(): bool
    {
        return in_array($this->status, ['queued', 'running'], true);
    }
}
