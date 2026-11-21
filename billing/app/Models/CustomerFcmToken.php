<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerFcmToken extends Model
{
    protected $fillable = [
        'customer_id', 'token', 'platform',
        'device_name', 'device_brand', 'device_model', 'android_version',
        'app_version', 'app_build', 'ip_address',
        'latitude', 'longitude', 'perm_camera', 'perm_storage',
        'last_used_at', 'last_login_at',
    ];
    protected $casts = [
        'last_used_at'  => 'datetime',
        'last_login_at' => 'datetime',
        'latitude'      => 'float',
        'longitude'     => 'float',
        'perm_camera'   => 'boolean',
        'perm_storage'  => 'boolean',
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Simpan atau perbarui token FCM untuk pelanggan.
     */
    public static function upsertToken(int $customerId, string $token, string $platform = 'android', array $extra = []): void
    {
        static::updateOrCreate(
            ['customer_id' => $customerId, 'token' => $token],
            array_merge(['platform' => $platform, 'last_used_at' => now()], $extra)
        );
    }

    /**
     * Ambil semua token aktif milik pelanggan.
     */
    public static function tokensFor(int $customerId): array
    {
        return static::where('customer_id', $customerId)->pluck('token')->all();
    }
}
