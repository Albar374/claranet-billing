<?php

namespace App\Support\Features\Sla;

use App\Models\Ticket;

/**
 * Observer tabel tickets untuk SLA (didaftarkan di AppServiceProvider::boot, satu baris).
 * Tidak pernah melempar exception & tidak melakukan apa pun bila sla_enabled = 0 / tabel belum ada.
 */
class SlaTicketObserver
{
    public function created(Ticket $ticket): void
    {
        Sla::onCreated($ticket);
    }

    public function updated(Ticket $ticket): void
    {
        Sla::onUpdated($ticket);
    }

    public function deleted(Ticket $ticket): void
    {
        if (!Sla::enabled()) return;
        try {
            $conn = $ticket->getConnectionName() ?: \Illuminate\Support\Facades\DB::getDefaultConnection();
            if (Sla::ready($conn)) TicketSla::on($conn)->where('ticket_id', $ticket->id)->delete();
        } catch (\Throwable) {
            // abaikan
        }
    }
}
