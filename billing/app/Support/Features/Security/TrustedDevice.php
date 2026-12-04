<?php

namespace App\Support\Features\Security;

use Illuminate\Database\Eloquent\Model;

/** "Ingat perangkat ini" untuk 2FA — hanya hash sha256 token yang disimpan. */
class TrustedDevice extends Model
{
    protected $connection = 'mysql';
    protected $table = 'security_trusted_devices';

    protected $fillable = ['user_id', 'token_hash', 'label', 'ip', 'last_used_at', 'expires_at'];
    protected $hidden = ['token_hash'];
    protected $casts = ['last_used_at' => 'datetime', 'expires_at' => 'datetime'];
}
