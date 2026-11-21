<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Log pengiriman Notifikasi Grup (status: sent | failed | skipped). Dipangkas > 90 hari. */
class GroupChannelLog extends Model
{
    public const UPDATED_AT = null;

    protected $connection = 'mysql';
    protected $table = 'group_notification_logs';

    protected $fillable = [
        'channel_id', 'event', 'subject_type', 'subject_id', 'dedupe_key', 'status', 'message', 'error', 'created_at',
    ];

    protected $casts = ['created_at' => 'datetime'];

    public function channel(): BelongsTo
    {
        return $this->belongsTo(GroupChannel::class, 'channel_id');
    }

    public function getStatusColorAttribute(): string
    {
        return match ($this->status) {
            'sent'    => 'bg-green-100 text-green-700',
            'failed'  => 'bg-red-100 text-red-700',
            default   => 'bg-gray-100 text-gray-600',
        };
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'sent'    => 'Terkirim',
            'failed'  => 'Gagal',
            'skipped' => 'Dilewati',
            default   => (string) $this->status,
        };
    }
}
