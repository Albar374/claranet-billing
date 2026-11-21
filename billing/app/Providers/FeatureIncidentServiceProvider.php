<?php

namespace App\Providers;

use App\Models\Invoice;
use App\Models\Ticket;
use App\Support\Features\Incidents\CompensationService;
use App\Support\Features\Incidents\IncidentService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;

/**
 * Fitur STATUS (Insiden Gangguan Massal):
 *  - Ticket::created  → tiket gangguan pelanggan di area insiden aktif ditautkan otomatis.
 *  - Invoice::creating/created → kredit kompensasi pending dipotong ke invoice baru.
 * Didaftarkan di bootstrap/providers.php. Semua hook aman (try/catch, cek tabel).
 */
class FeatureIncidentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(IncidentService::class);
        $this->app->singleton(CompensationService::class);
    }

    public function boot(): void
    {
        Ticket::created(function (Ticket $ticket) {
            try {
                app(IncidentService::class)->autoLinkTicket($ticket);
            } catch (\Throwable $e) {
                Log::warning('Insiden: auto-link tiket gagal — ' . $e->getMessage());
            }
        });

        Invoice::creating(fn (Invoice $invoice) => app(CompensationService::class)->applyOnCreating($invoice));
        Invoice::created(fn (Invoice $invoice) => app(CompensationService::class)->markOnCreated($invoice));
    }
}
