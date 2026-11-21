<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerOtp extends Model
{
    protected $fillable = ['phone', 'otp', 'expires_at', 'used'];
    protected $casts    = ['expires_at' => 'datetime', 'used' => 'boolean'];

    public function isValid(): bool
    {
        return !$this->used && $this->expires_at->isFuture();
    }

    public static function generate(string $phone): self
    {
        // Hapus OTP lama untuk nomor ini
        static::where('phone', $phone)->delete();

        return static::create([
            'phone'      => $phone,
            'otp'        => str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT),
            'expires_at' => now()->addMinutes(5),
            'used'       => false,
        ]);
    }
}
