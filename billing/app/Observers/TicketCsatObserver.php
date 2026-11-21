<?php

namespace App\Observers;

use App\Models\Ticket;
use App\Support\Features\Csat;

/** Tiket ditutup (status → closed) → buat & kirim link survei CSAT. Tidak pernah melempar exception. */
class TicketCsatObserver
{
    public function updated(Ticket $ticket): void
    {
        if (!$ticket->wasChanged('status') || $ticket->status !== 'closed') return;
        Csat::onTicketClosed($ticket);
    }
}
