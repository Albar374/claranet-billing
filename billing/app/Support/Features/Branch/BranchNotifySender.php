<?php

namespace App\Support\Features\Branch;

use App\Services\WhatsappService;

/**
 * Pengirim WA untuk notifikasi cabang (bisa diganti fake di tes lewat container).
 * Memakai gateway default WhatsappService — sama dengan kirim ad-hoc lain.
 * Lempar \Throwable / return false bila gagal.
 */
class BranchNotifySender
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
