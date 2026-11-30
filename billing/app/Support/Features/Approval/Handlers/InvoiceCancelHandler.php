<?php

namespace App\Support\Features\Approval\Handlers;

/** Gerbang "Batalkan invoice": memutar ulang method controller asli (lihat BaseHandler::replay). */
class InvoiceCancelHandler extends BaseHandler
{
    public function label(): string
    {
        return 'Batalkan invoice';
    }

    protected function allowedControllers(): array
    {
        return [
            \App\Http\Controllers\InvoiceController::class,
            \App\Http\Controllers\ManualInvoiceController::class,
        ];
    }
}
