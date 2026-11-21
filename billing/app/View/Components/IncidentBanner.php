<?php

namespace App\View\Components;

use App\Models\Customer;
use App\Support\Features\Incidents\IncidentService;
use Illuminate\View\Component;

/** Banner gangguan aktif di portal pelanggan: <x-incident-banner :customer="$customer"/> */
class IncidentBanner extends Component
{
    public $incidents;

    public function __construct(public ?Customer $customer = null)
    {
        $this->incidents = collect();
        if (!$customer) return;
        try {
            $this->incidents = app(IncidentService::class)->activeIncidentsForCustomer($customer);
        } catch (\Throwable) {
            $this->incidents = collect();
        }
    }

    public function shouldRender(): bool
    {
        return $this->incidents->isNotEmpty();
    }

    public function render()
    {
        return view('components.incident-banner');
    }
}
