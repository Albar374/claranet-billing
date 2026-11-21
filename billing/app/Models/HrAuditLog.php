<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HrAuditLog extends Model
{
    protected $fillable = ['actor_type', 'actor_id', 'actor_name', 'action', 'entity', 'entity_id', 'metadata', 'ip_address'];

    protected $casts = ['metadata' => 'array'];
}
