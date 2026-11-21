<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerUsage extends Model
{
    protected $fillable = [
        'customer_id',
        'bytes_in',
        'bytes_out',
        'last_bytes_in',
        'last_bytes_out',
        'uptime',
        'ip_address',
        'caller_id',
        'recorded_at',
    ];

    protected $casts = [
        'bytes_in'       => 'integer',
        'bytes_out'      => 'integer',
        'last_bytes_in'  => 'integer',
        'last_bytes_out' => 'integer',
        'recorded_at'    => 'datetime',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Akumulasikan pemakaian dari counter sesi PPPoE aktif.
     *
     * `bytes_in`/`bytes_out` = TOTAL akumulasi bulan berjalan (di-reset tiap
     * bulan). `last_bytes_in`/`last_bytes_out` = nilai counter sesi terakhir
     * yang terbaca, dipakai untuk menghitung delta.
     *
     * Counter sesi PPPoE mulai dari 0 setiap koneksi baru, jadi:
     *  - counter naik  → delta = counter - last (trafik dalam sesi yang sama)
     *  - counter turun → pelanggan konek ulang / sesi baru → delta = counter
     * Dengan begitu pemakaian tersimpan TIDAK hilang saat konek ulang.
     *
     * @param  array  $meta  uptime, ip_address, caller_id (opsional)
     */
    public static function accumulate(int $customerId, int $curIn, int $curOut, array $meta = []): self
    {
        $curIn  = max(0, $curIn);
        $curOut = max(0, $curOut);

        $usage = static::firstOrNew(['customer_id' => $customerId]);
        $now   = now();

        // Ganti bulan (atau record baru) → mulai akumulator dari 0.
        $sameMonth = $usage->exists
            && $usage->recorded_at
            && $usage->recorded_at->isSameMonth($now)
            && $usage->recorded_at->isSameYear($now);

        if (!$usage->exists) {
            // Record pertama: tampilkan pemakaian sesi saat ini sebagai titik awal.
            $usage->bytes_in  = $curIn;
            $usage->bytes_out = $curOut;
        } elseif (!$sameMonth) {
            // Reset bulanan: mulai dari 0, hanya trafik setelah ini yang dihitung.
            $usage->bytes_in  = 0;
            $usage->bytes_out = 0;
        } else {
            $deltaIn  = $curIn  >= $usage->last_bytes_in  ? $curIn  - $usage->last_bytes_in  : $curIn;
            $deltaOut = $curOut >= $usage->last_bytes_out ? $curOut - $usage->last_bytes_out : $curOut;
            $usage->bytes_in  = (int) $usage->bytes_in  + $deltaIn;
            $usage->bytes_out = (int) $usage->bytes_out + $deltaOut;
        }

        $usage->last_bytes_in  = $curIn;
        $usage->last_bytes_out = $curOut;
        if (array_key_exists('uptime', $meta))     $usage->uptime     = $meta['uptime'];
        if (array_key_exists('ip_address', $meta))  $usage->ip_address = $meta['ip_address'];
        if (array_key_exists('caller_id', $meta))   $usage->caller_id  = $meta['caller_id'];
        $usage->recorded_at = $now;
        $usage->save();

        return $usage;
    }
}
