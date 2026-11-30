<?php

namespace App\Support\Features\Approval\Handlers;

/** Gerbang "Hapus data pembayaran": memutar ulang method controller asli (lihat BaseHandler::replay). */
class PaymentDeleteHandler extends BaseHandler
{
    public function label(): string
    {
        return 'Hapus data pembayaran';
    }

    protected function allowedControllers(): array
    {
        return [
            \App\Http\Controllers\PaymentController::class,
        ];
    }
}
