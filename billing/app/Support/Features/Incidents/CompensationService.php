<?php

namespace App\Support\Features\Incidents;

use App\Models\CreditNote;
use App\Models\Customer;
use App\Models\Incident;
use App\Models\Invoice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Kompensasi gangguan: "Berikan kompensasi N hari" untuk pelanggan terdampak.
 * Nominal = harga paket / 30 × N hari (dibulatkan).
 *  - method=wallet  → App\Support\Features\Wallet::credit() (bila fitur Saldo terpasang), langsung applied.
 *  - method=invoice → credit_notes pending; dipotong otomatis saat invoice berikutnya terbit
 *    (hook Invoice::creating/created di FeatureIncidentServiceProvider): discount_amount += kredit,
 *    total_amount -= kredit, discount_note ditambah keterangan. Sisa kredit (bila invoice lebih kecil)
 *    tetap pending untuk invoice berikutnya.
 */
class CompensationService
{
    /** @var \WeakMap<Invoice, array<int, float>>|null  kredit yang dipotong di creating → ditandai di created */
    private static ?\WeakMap $pending = null;
    private static array $readyCache = [];

    public static function walletAvailable(): bool
    {
        return class_exists(\App\Support\Features\Wallet::class) && method_exists(\App\Support\Features\Wallet::class, 'credit');
    }

    public static function ready(): bool
    {
        $conn = DB::getDefaultConnection();
        if (!array_key_exists($conn, self::$readyCache)) {
            try { self::$readyCache[$conn] = Schema::hasTable('credit_notes'); } catch (\Throwable) { self::$readyCache[$conn] = false; }
        }
        return self::$readyCache[$conn];
    }

    public function amountFor(Customer $customer, int $days): float
    {
        $price = (float) ($customer->package?->price ?? 0);
        if ($price <= 0 || $days <= 0) return 0.0;
        return (float) round($price / 30 * $days);
    }

    /**
     * Buat kompensasi untuk semua pelanggan terdampak insiden (yang belum diberi).
     * @return array{created:int, skipped:int, total:float, wallet:int}
     */
    public function compensateIncident(Incident $incident, int $days, string $method = 'invoice', ?int $userId = null): array
    {
        $method = ($method === 'wallet' && self::walletAvailable()) ? 'wallet' : 'invoice';
        $done   = CreditNote::where('incident_id', $incident->id)->where('status', '!=', 'cancelled')->pluck('customer_id')->flip();
        $note   = "Kompensasi gangguan {$incident->code} ({$days} hari)";
        $res    = ['created' => 0, 'skipped' => 0, 'total' => 0.0, 'wallet' => 0];

        DB::table('incident_customers')->where('incident_id', $incident->id)->orderBy('customer_id')
            ->chunk(300, function ($rows) use ($incident, $days, $method, $userId, $note, $done, &$res) {
                $customers = Customer::with('package:id,price')->whereIn('id', $rows->pluck('customer_id'))->get();
                foreach ($customers as $c) {
                    if (isset($done[$c->id])) { $res['skipped']++; continue; }
                    $amount = $this->amountFor($c, $days);
                    if ($amount <= 0) { $res['skipped']++; continue; }

                    $cn = CreditNote::create([
                        'customer_id' => $c->id, 'incident_id' => $incident->id, 'source' => 'incident',
                        'days' => $days, 'amount' => $amount, 'remaining' => $amount,
                        'method' => 'invoice', 'status' => 'pending', 'note' => $note, 'created_by' => $userId,
                    ]);

                    if ($method === 'wallet') {
                        try {
                            \App\Support\Features\Wallet::credit($c, $amount, 'kompensasi', $note, 'incident:' . $incident->id);
                            $cn->update(['method' => 'wallet', 'status' => 'applied', 'remaining' => 0, 'applied_at' => now()]);
                            $res['wallet']++;
                        } catch (\Throwable $e) {
                            Log::warning("Kompensasi saldo gagal (customer {$c->id}), fallback ke invoice: " . $e->getMessage());
                        }
                    }
                    $res['created']++;
                    $res['total'] += $amount;
                }
            });
        return $res;
    }

    /** Batalkan kredit yang belum terpakai. */
    public function cancel(CreditNote $cn): bool
    {
        if ($cn->status !== 'pending') return false;
        return $cn->update(['status' => 'cancelled']);
    }

    // ── Hook Invoice ────────────────────────────────────────────────────

    /** Invoice::creating — potong kredit pending dari total sebelum disimpan. */
    public function applyOnCreating(Invoice $invoice): void
    {
        try {
            if (!self::ready() || !$invoice->customer_id) return;
            if (!in_array((string) $invoice->status, ['unpaid', 'overdue'], true)) return;
            $total = (float) $invoice->total_amount;
            if ($total <= 0) return;

            $notes = CreditNote::where('customer_id', $invoice->customer_id)
                ->where('status', 'pending')->where('method', 'invoice')->where('remaining', '>', 0)
                ->orderBy('id')->get();
            if ($notes->isEmpty()) return;

            $taken = [];
            $sum   = 0.0;
            $labels = [];
            foreach ($notes as $cn) {
                if ($total <= 0) break;
                $take = min((float) $cn->remaining, $total);
                if ($take <= 0) continue;
                $taken[$cn->id] = $take;
                $total -= $take;
                $sum   += $take;
                $labels[] = $cn->note ?: 'Kompensasi';
            }
            if ($sum <= 0) return;

            $invoice->discount_amount = (float) $invoice->discount_amount + $sum;
            $invoice->total_amount    = max(0, (float) $invoice->total_amount - $sum);
            $extra = implode('; ', array_unique($labels));
            $invoice->discount_note   = mb_substr(trim(((string) $invoice->discount_note) . ($invoice->discount_note ? ' + ' : '') . $extra), 0, 255);

            self::$pending ??= new \WeakMap();
            self::$pending[$invoice] = $taken;
        } catch (\Throwable $e) {
            Log::warning('Kompensasi: gagal potong kredit invoice — ' . $e->getMessage());
        }
    }

    /** Invoice::created — tandai kredit yang dipotong. */
    public function markOnCreated(Invoice $invoice): void
    {
        if (!self::$pending || !isset(self::$pending[$invoice])) return;
        $taken = self::$pending[$invoice];
        unset(self::$pending[$invoice]);
        try {
            foreach ($taken as $id => $take) {
                $cn = CreditNote::find($id);
                if (!$cn) continue;
                $left = max(0, round((float) $cn->remaining - $take, 2));
                $cn->update([
                    'remaining'          => $left,
                    'status'             => $left > 0 ? 'pending' : 'applied',
                    'applied_invoice_id' => $invoice->id,
                    'applied_at'         => now(),
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('Kompensasi: gagal menandai kredit terpakai — ' . $e->getMessage());
        }
    }
}
