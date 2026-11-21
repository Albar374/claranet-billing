<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NotificationChannel extends Model
{
    // Mapping notification_type → gateway global — pin ke mysql canonical.
    protected $connection = 'mysql';
    protected $fillable = ['notification_type', 'label', 'whatsapp_gateway_id', 'is_active', 'qiscus_template_name', 'qiscus_template_namespace', 'qiscus_language_code', 'qiscus_template_params'];
    protected $casts    = ['is_active' => 'boolean'];

    public function gateway()
    {
        return $this->belongsTo(WhatsappGateway::class, 'whatsapp_gateway_id');
    }

    /**
     * Ambil gateway untuk tipe notifikasi tertentu.
     *
     * Aturan:
     * 1. Jika row channel ADA di DB dan is_active=false → return NULL (notifikasi dimatikan).
     *    Caller akan skip kirim (semua caller sudah cek null/return-early).
     * 2. Jika row ADA dan is_active=true:
     *    - punya gateway yang juga aktif → pakai gateway itu.
     *    - gateway tidak diset / tidak aktif → fallback ke default gateway.
     * 3. Jika row TIDAK ADA sama sekali (belum pernah dikonfigurasi) → fallback ke default
     *    untuk backward compatibility (sebelum admin set up channel apapun).
     */
    public static function gatewayFor(string $type): ?WhatsappGateway
    {
        $channel = static::where('notification_type', $type)
            ->with('gateway')
            ->first();

        // Row belum pernah dikonfigurasi → fallback default
        if (!$channel) {
            return WhatsappGateway::getDefault();
        }

        // Row ada tapi dimatikan → skip notifikasi (return null)
        if (!$channel->is_active) {
            return null;
        }

        // Row aktif + gateway-nya aktif → pakai gateway itu
        if ($channel->gateway?->is_active) {
            return $channel->gateway;
        }

        // Row aktif tapi gateway null/inactive → fallback default
        return WhatsappGateway::getDefault();
    }
}
