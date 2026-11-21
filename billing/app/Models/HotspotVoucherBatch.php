<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Batch generate voucher hotspot (Fitur Voucher). */
class HotspotVoucherBatch extends Model
{
    protected $table = 'hotspot_voucher_batches';

    protected $fillable = [
        'code', 'profile_id', 'reseller_id', 'qty', 'push_status', 'pushed_at', 'push_message',
        'synced_at', 'notes', 'created_by',
    ];

    protected $casts = [
        'qty'       => 'integer',
        'pushed_at' => 'datetime',
        'synced_at' => 'datetime',
    ];

    public const PUSH_LABELS = [
        'pending' => ['Belum dikirim', 'bg-gray-100 text-gray-600'],
        'partial' => ['Sebagian',      'bg-amber-100 text-amber-700'],
        'pushed'  => ['Di router',     'bg-emerald-100 text-emerald-700'],
        'failed'  => ['Gagal',         'bg-red-100 text-red-700'],
    ];

    public function profile(): BelongsTo  { return $this->belongsTo(HotspotVoucherProfile::class, 'profile_id'); }
    public function reseller(): BelongsTo { return $this->belongsTo(Reseller::class); }
    public function creator(): BelongsTo  { return $this->belongsTo(User::class, 'created_by'); }
    public function vouchers(): HasMany   { return $this->hasMany(HotspotVoucher::class, 'batch_id'); }

    /** Comment yang ditulis ke /ip/hotspot/user (gaya Mikhmon: "vc-<kode>"). */
    public function routerComment(): string
    {
        return 'vc-' . $this->code;
    }

    public function pushLabel(): array
    {
        return self::PUSH_LABELS[$this->push_status] ?? [$this->push_status, 'bg-gray-100 text-gray-600'];
    }
}
