<?php

namespace App\Support\Features\Iot\Rules;

use App\Services\WhatsappService;

/**
 * Pengirim WA peringatan IoT (bisa diganti fake di tes lewat container).
 * Memakai gateway default WhatsappService — sama dengan notifikasi cabang.
 * Lempar \Throwable / return false bila gagal.
 */
class IotAlertSender
{
    public function toNumber(string $phone, string $message): bool
    {
        return (bool) app(WhatsappService::class)->send($phone, $message);
    }

    public function toGroup(string $jid, string $message): bool
    {
        return (bool) app(WhatsappService::class)->sendToGroup($jid, $message);
    }
}
