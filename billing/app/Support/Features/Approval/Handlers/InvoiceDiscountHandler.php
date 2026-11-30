<?php

namespace App\Support\Features\Approval\Handlers;

/** Gerbang "Diskon invoice": memutar ulang method controller asli (lihat BaseHandler::replay). */
class InvoiceDiscountHandler extends BaseHandler
{
    public function label(): string
    {
        return 'Diskon invoice';
    }

    protected function allowedControllers(): array
    {
        return [
            \App\Http\Controllers\InvoiceController::class,
        ];
    }
}
