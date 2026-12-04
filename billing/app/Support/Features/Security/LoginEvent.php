<?php

namespace App\Support\Features\Security;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu baris riwayat login (web / aplikasi staf). Dipin ke `mysql` seperti User. */
class LoginEvent extends Model
{
    public const UPDATED_AT = null;

    protected $connection = 'mysql';
    protected $table = 'login_events';

    protected $fillable = ['user_id', 'login', 'event', 'channel', 'ip', 'user_agent', 'device', 'note', 'created_at'];
    protected $casts = ['created_at' => 'datetime'];

    public const EVENTS = [
        'success'     => 'Berhasil',
        'failed'      => 'Gagal (password)',
        'locked'      => 'Terkunci',
        'logout'      => 'Logout',
        '2fa_success' => '2FA berhasil',
        '2fa_failed'  => '2FA gagal',
    ];

    public const CHANNELS = ['web' => 'Web', 'staff-app' => 'Aplikasi Staf'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
