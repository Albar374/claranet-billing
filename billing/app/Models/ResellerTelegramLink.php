<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tautan chat Telegram pribadi pelanggan/teknisi ke bot milik reseller.
 * linkable_type: 'customer' (linkable_id = customers.id) | 'teknisi' (linkable_id = users.id).
 * Tabel ada di koneksi yang SAMA dengan Reseller (mysql / mysql_b) — query lewat
 * $reseller->telegramLinks() atau ResellerTelegramLink::on($reseller->getConnectionName()).
 */
class ResellerTelegramLink extends Model
{
    public const TYPE_CUSTOMER = 'customer';
    public const TYPE_TEKNISI  = 'teknisi';
    public const TYPES = [self::TYPE_CUSTOMER, self::TYPE_TEKNISI];

    protected $fillable = [
        'reseller_id', 'linkable_type', 'linkable_id', 'chat_id', 'username', 'first_name', 'linked_at',
    ];

    protected $casts = [
        'reseller_id' => 'integer',
        'linkable_id' => 'integer',
        'linked_at'   => 'datetime',
    ];

    public function reseller(): BelongsTo
    {
        return $this->belongsTo(Reseller::class);
    }

    /** Label tampilan pemilik link (nama pelanggan / teknisi), '-' bila tidak ditemukan. */
    public function linkableName(): string
    {
        try {
            if ($this->linkable_type === self::TYPE_CUSTOMER) {
                return (string) (\Illuminate\Support\Facades\DB::connection($this->getConnectionName())
                    ->table('customers')->where('id', $this->linkable_id)->value('name') ?? '-');
            }
            // User di-pin ke 'mysql' (staf bersama A & B).
            return (string) (User::query()->whereKey($this->linkable_id)->value('name') ?? '-');
        } catch (\Throwable) {
            return '-';
        }
    }
}
