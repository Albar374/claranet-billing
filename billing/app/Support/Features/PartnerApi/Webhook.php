<?php

namespace App\Support\Features\PartnerApi;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Endpoint webhook keluar milik mitra (per perusahaan / koneksi). Secret disimpan terenkripsi. */
class Webhook extends Model
{
    protected $table = 'partner_webhooks';

    protected $fillable = [
        'name', 'url', 'secret', 'events', 'is_active', 'last_delivery_at', 'last_status', 'failure_count', 'created_by',
    ];

    protected $hidden = ['secret'];

    protected $casts = [
        'secret'           => 'encrypted',
        'events'           => 'array',
        'is_active'        => 'boolean',
        'last_delivery_at' => 'datetime',
        'last_status'      => 'integer',
        'failure_count'    => 'integer',
    ];

    public function subscribes(string $event): bool
    {
        return in_array($event, (array) ($this->events ?? []), true);
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class, 'webhook_id');
    }
}
