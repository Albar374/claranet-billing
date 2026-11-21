<?php

namespace App\Providers;

use App\Models\Ticket;
use App\Observers\TicketCsatObserver;
use Illuminate\Support\ServiceProvider;

/** Fitur Survei Kepuasan (CSAT + NPS): pasang observer penutupan tiket. */
class FeatureCsatServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Ticket::observe(TicketCsatObserver::class);
    }
}
