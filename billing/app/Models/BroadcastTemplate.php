<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BroadcastTemplate extends Model
{
    // Shared config: single source di DB A (mysql), di-mirror ke mysql_b via
    // InventoryMirrorObserver — sama seperti WhatsappTemplate/NotificationChannel.
    protected $connection = 'mysql';

    protected $fillable = [
        'name',
        'qiscus_template_name',
        'qiscus_template_namespace',
        'qiscus_language_code',
        'qiscus_template_params',
        'body',
        'is_active',
        'created_by',
    ];

    protected $casts = [
        'qiscus_template_params' => 'array',
        'is_active'              => 'boolean',
    ];

    /** Config untuk WhatsappService::sendQiscusBroadcast() / sendQiscusWithCustomTemplate(). */
    public function toQiscusConfig(): array
    {
        return [
            'template_name'      => $this->qiscus_template_name,
            'template_namespace' => $this->qiscus_template_namespace ?? '',
            'language_code'      => $this->qiscus_language_code ?: 'id',
            'template_params'    => $this->qiscus_template_params ?? [],
        ];
    }
}
