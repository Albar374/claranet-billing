<?php

namespace App\Support\Features\PartnerApi;

use Illuminate\Database\Eloquent\Model;

/** Log permintaan API mitra (dipangkas oleh partner:api-prune). */
class ApiLog extends Model
{
    protected $table = 'partner_api_logs';
    public const UPDATED_AT = null;

    protected $fillable = ['key_id', 'method', 'path', 'status', 'duration_ms', 'ip', 'created_at'];

    protected $casts = ['status' => 'integer', 'duration_ms' => 'integer', 'created_at' => 'datetime'];
}
