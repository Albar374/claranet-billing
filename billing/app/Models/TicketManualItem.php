<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Barang terpasang manual pada tiket (lihat migration ticket_manual_items).
 * Per-DB — mengikuti koneksi default (sama seperti Ticket), tidak di-pin.
 */
class TicketManualItem extends Model
{
    protected $fillable = ['ticket_id', 'name', 'category', 'quantity', 'sn', 'created_by'];

    protected $casts = ['quantity' => 'integer'];

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }
}
