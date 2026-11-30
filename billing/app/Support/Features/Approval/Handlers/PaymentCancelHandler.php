<?php

namespace App\Support\Features\Approval\Handlers;

/** Gerbang "Batalkan pembayaran invoice": memutar ulang method controller asli (lihat BaseHandler::replay). */
class PaymentCancelHandler extends BaseHandler
{
    public function label(): string
    {
        return 'Batalkan pembayaran invoice';
    }

    protected function allowedControllers(): array
    {
        return [
            \App\Http\Controllers\InvoiceController::class,
        ];
    }
}
