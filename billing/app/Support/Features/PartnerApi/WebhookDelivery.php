<?php

namespace App\Support\Features\PartnerApi;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu pengiriman event ke satu webhook (antrian + log). */
class WebhookDelivery extends Model
{
    protected $table = 'partner_webhook_deliveries';

    public const STATUSES = [
        'pending' => ['label' => 'Menunggu', 'cls' => 'bg-amber-100 text-amber-700'],
        'sent'    => ['label' => 'Terkirim', 'cls' => 'bg-green-100 text-green-700'],
        'failed'  => ['label' => 'Gagal',    'cls' => 'bg-red-100 text-red-700'],
    ];

    protected $fillable = [
        'webhook_id', 'event', 'event_id', 'payload', 'status', 'attempts', 'next_attempt_at', 'last_attempt_at',
        'response_status', 'response_body', 'error', 'duration_ms',
    ];

    protected $casts = [
        'attempts'        => 'integer',
        'next_attempt_at' => 'datetime',
        'last_attempt_at' => 'datetime',
        'response_status' => 'integer',
        'duration_ms'     => 'integer',
    ];

    public function webhook(): BelongsTo
    {
        return $this->belongsTo(Webhook::class, 'webhook_id');
    }
}
