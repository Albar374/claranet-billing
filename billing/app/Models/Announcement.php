<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Announcement extends Model
{
    protected $fillable = [
        'title', 'body', 'type', 'image', 'is_active', 'send_push', 'published_at', 'created_by',
        'target_type', 'target_reseller_id', 'target_zone_ids',
        'send_whatsapp', 'whatsapp_gateway_id',
    ];

    protected $casts = [
        'is_active'       => 'boolean',
        'send_push'       => 'boolean',
        'send_whatsapp'   => 'boolean',
        'published_at'    => 'datetime',
        'target_zone_ids' => 'array',
    ];

    /** Notifikasi Grup: pengumuman tayang (dibuat aktif, atau diaktifkan kembali). */
    protected static function booted(): void
    {
        $fire = static function (self $a): void {
            try {
                \Illuminate\Support\Facades\DB::connection($a->getConnectionName())
                    ->afterCommit(fn () => \App\Support\GroupNotifyEvents::announcement($a));
            } catch (\Throwable) {
            }
        };
        static::created(fn (self $a) => $fire($a));
        static::updated(function (self $a) use ($fire) {
            if ($a->wasChanged('is_active') && $a->is_active) $fire($a);
        });
    }

    public function targetReseller()
    {
        return $this->belongsTo(Reseller::class, 'target_reseller_id');
    }

    public function whatsappGateway()
    {
        return $this->belongsTo(WhatsappGateway::class, 'whatsapp_gateway_id');
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true)
                     ->where(fn($q) => $q->whereNull('published_at')->orWhere('published_at', '<=', now()));
    }

    public function typeLabel(): string
    {
        return match($this->type) {
            'warning' => 'Peringatan',
            'promo'   => 'Promo',
            default   => 'Info',
        };
    }
}
