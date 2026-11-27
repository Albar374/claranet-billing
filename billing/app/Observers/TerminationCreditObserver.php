<?php

namespace App\Observers;

use App\Models\Customer;
use App\Support\Features\Churn\TerminationCredit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * KREDIT BERHENTI LANGGANAN: status pelanggan berubah menjadi 'inactive' (off permanen) →
 * buat record kredit sisa masa aktif 'pending' (bila termination_credit_enabled=1).
 * Tidak pernah menggagalkan penyimpanan pelanggan.
 */
class TerminationCreditObserver
{
    public function updated(Customer $customer): void
    {
        try {
            if (!$customer->wasChanged('status') || $customer->status !== 'inactive') return;
            if (!TerminationCredit::enabled()) return;

            // Tanggal berhenti = hari terakhir layanan dipakai (hari ini). Nonaktif terjadwal:
            // jadwal = hari pertama nonaktif → hari terakhir layanan = sehari sebelumnya.
            $stop = now()->startOfDay();
            $sched = $customer->getOriginal('inactive_scheduled_at');
            if ($sched) {
                $d = Carbon::parse($sched)->startOfDay()->subDay();
                if ($d->lt($stop)) $stop = $d;
            }
            TerminationCredit::createForTermination($customer, $stop);
        } catch (\Throwable $e) {
            Log::warning('[TerminationCredit] gagal membuat kredit cust=' . $customer->id . ': ' . $e->getMessage());
        }
    }
}
