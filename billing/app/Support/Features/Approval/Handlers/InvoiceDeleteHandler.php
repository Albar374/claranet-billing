<?php

namespace App\Support\Features\Approval\Handlers;

/** Gerbang "Hapus invoice": memutar ulang method controller asli (lihat BaseHandler::replay). */
class InvoiceDeleteHandler extends BaseHandler
{
    public function label(): string
    {
        return 'Hapus invoice';
    }

    protected function allowedControllers(): array
    {
        return [
            \App\Http\Controllers\InvoiceController::class,
            \App\Http\Controllers\ManualInvoiceController::class,
        ];
    }
}
