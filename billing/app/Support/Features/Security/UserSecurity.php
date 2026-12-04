<?php

namespace App\Support\Features\Security;

use Illuminate\Database\Eloquent\Model;

/**
 * Status keamanan per user (2FA + kunci akun). Dipin ke `mysql` seperti User.
 * two_factor_secret di-cast `encrypted` (APP_KEY); kode pemulihan disimpan sebagai hash HMAC.
 * Semua kolom sensitif disembunyikan dari serialisasi.
 */
class UserSecurity extends Model
{
    protected $connection = 'mysql';
    protected $table = 'user_security';

    protected $fillable = [
        'user_id', 'two_factor_method', 'two_factor_secret', 'two_factor_confirmed_at', 'two_factor_recovery_codes',
        'totp_last_step', 'failed_logins', 'last_failed_at', 'locked_until',
    ];

    protected $hidden = ['two_factor_secret', 'two_factor_recovery_codes', 'totp_last_step'];

    protected $casts = [
        'two_factor_secret'         => 'encrypted',
        'two_factor_recovery_codes' => 'array',
        'two_factor_confirmed_at'   => 'datetime',
        'last_failed_at'            => 'datetime',
        'locked_until'              => 'datetime',
        'failed_logins'             => 'integer',
        'totp_last_step'            => 'integer',
    ];

    public function hasTwoFactor(): bool
    {
        return in_array($this->two_factor_method, ['totp', 'wa'], true) && $this->two_factor_confirmed_at !== null;
    }

    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }

    public function recoveryCodesLeft(): int
    {
        return is_array($this->two_factor_recovery_codes) ? count($this->two_factor_recovery_codes) : 0;
    }
}
