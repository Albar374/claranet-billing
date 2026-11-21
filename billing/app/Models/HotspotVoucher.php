<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Kode voucher hotspot individual (Fitur Voucher). */
class HotspotVoucher extends Model
{
    protected $table = 'hotspot_vouchers';

    protected $fillable = [
        'batch_id', 'profile_id', 'reseller_id', 'sale_id', 'username', 'password', 'status', 'price',
        'mitra_price', 'pushed', 'sold_at', 'first_used_at', 'expires_at', 'uptime_seconds', 'bytes_used',
        'last_mac', 'last_synced_at',
    ];

    protected $casts = [
        'price'          => 'decimal:2',
        'mitra_price'    => 'decimal:2',
        'pushed'         => 'boolean',
        'sold_at'        => 'datetime',
        'first_used_at'  => 'datetime',
        'expires_at'     => 'datetime',
        'last_synced_at' => 'datetime',
        'uptime_seconds' => 'integer',
        'bytes_used'     => 'integer',
    ];

    public const STATUSES = [
        'baru'       => ['Baru',       'bg-blue-100 text-blue-700'],
        'terjual'    => ['Terjual',    'bg-indigo-100 text-indigo-700'],
        'aktif'      => ['Aktif',      'bg-emerald-100 text-emerald-700'],
        'terpakai'   => ['Terpakai',   'bg-gray-200 text-gray-700'],
        'kadaluarsa' => ['Kadaluarsa', 'bg-red-100 text-red-700'],
    ];

    public function batch(): BelongsTo    { return $this->belongsTo(HotspotVoucherBatch::class, 'batch_id'); }
    public function profile(): BelongsTo  { return $this->belongsTo(HotspotVoucherProfile::class, 'profile_id'); }
    public function reseller(): BelongsTo { return $this->belongsTo(Reseller::class); }
    public function sale(): BelongsTo     { return $this->belongsTo(HotspotVoucherSale::class, 'sale_id'); }

    public function statusLabel(): array
    {
        return self::STATUSES[$this->status] ?? [ucfirst((string) $this->status), 'bg-gray-100 text-gray-600'];
    }
}
