<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * AKUN INDUK (corporate / multi-lokasi): satu pemilik/PIC dengan banyak akun layanan (pelanggan).
 * Per perusahaan (koneksi default, seperti tabel fitur lain). Invoice tetap per layanan;
 * tagihan gabungan dihitung oleh App\Support\Features\CustomerGroups::statement().
 *
 * billing_mode   : consolidated (tagihan gabungan ke PIC) | separate (tiap layanan ditagih sendiri)
 * notify_members : false + consolidated → WA invoice per anggota tidak dikirim (lihat WhatsappService).
 */
class CustomerGroup extends Model
{
    protected $table = 'customer_groups';

    protected $fillable = [
        'name', 'pic_name', 'pic_phone', 'pic_email', 'address', 'npwp',
        'billing_mode', 'notify_members', 'notes', 'created_by', 'last_sent_at',
    ];

    protected $casts = [
        'notify_members' => 'boolean',
        'last_sent_at'   => 'datetime',
    ];

    public const MODES = [
        'consolidated' => 'Tagihan gabungan',
        'separate'     => 'Tagihan terpisah',
    ];

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(Customer::class, 'customer_group_members', 'group_id', 'customer_id')
            ->withTimestamps();
    }

    public function isConsolidated(): bool
    {
        return $this->billing_mode === 'consolidated';
    }

    public function modeLabel(): string
    {
        return self::MODES[$this->billing_mode] ?? $this->billing_mode;
    }

    /** Nomor WA PIC dinormalisasi ke 62xxx ('' bila kosong). */
    public function picWhatsapp(): string
    {
        return Customer::normalizePhoneNumber($this->pic_phone);
    }
}
