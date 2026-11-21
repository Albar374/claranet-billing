<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NotificationRoleSetting extends Model
{
    // Setting per-role mana yang dapat notifikasi — global, pin ke mysql.
    protected $connection = 'mysql';
    protected $fillable = ['notification_type', 'role_name', 'enabled'];

    protected $casts = ['enabled' => 'boolean'];
}
