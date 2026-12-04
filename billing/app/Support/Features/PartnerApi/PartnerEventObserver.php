<?php

namespace App\Support\Features\PartnerApi;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Ticket;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Observer Eloquent → event webhook mitra. Didaftarkan dengan satu baris di AppServiceProvider
 * (PartnerEventObserver::register()). Tidak melakukan apa pun bila partner_api_enabled = 0 atau belum ada webhook
 * aktif; tidak pernah melempar exception (tidak boleh menggagalkan simpan invoice/pelanggan/tiket).
 *
 * Catatan: perubahan massal lewat query builder (mis. ->update() massal tanpa model) tidak memicu event Eloquent,
 * jadi tidak menghasilkan webhook.
 */
class PartnerEventObserver
{
    private const DONE = ['resolved', 'closed'];

    public static function register(): void
    {
        Customer::observe(self::class);
        Invoice::observe(self::class);
        Ticket::observe(self::class);
    }

    private static function conn(Model $m): string
    {
        return $m->getConnectionName() ?: DB::getDefaultConnection();
    }

    public function created(Model $m): void
    {
        if (!PartnerApi::enabled()) return;
        try {
            $conn = self::conn($m);
            if ($m instanceof Invoice) {
                Webhooks::emit('invoice.created', fn () => ['invoice' => Serializer::invoice($m, true)], $conn);
                if ((string) $m->status === 'paid' && (float) $m->total_amount > 0) $this->invoicePaid($m, $conn);
            } elseif ($m instanceof Customer) {
                Webhooks::emit('customer.created', fn () => ['customer' => Serializer::customer($m, true)], $conn);
            } elseif ($m instanceof Ticket) {
                Webhooks::emit('ticket.created', fn () => ['ticket' => Serializer::ticket($m)], $conn);
            }
        } catch (\Throwable) {
            // abaikan
        }
    }

    public function updated(Model $m): void
    {
        if (!PartnerApi::enabled()) return;
        try {
            $conn = self::conn($m);
            if ($m instanceof Invoice) {
                if ($m->wasChanged('status') && (string) $m->status === 'paid' && (string) $m->getOriginal('status') !== 'paid') {
                    $this->invoicePaid($m, $conn);
                }
            } elseif ($m instanceof Customer) {
                if (!$m->wasChanged('service_status')) return;
                $now = (string) $m->service_status;
                $was = (string) $m->getOriginal('service_status');
                if ($now === 'isolir' && $was !== 'isolir') {
                    Webhooks::emit('customer.isolated', fn () => ['customer' => Serializer::customer($m, true)], $conn);
                } elseif ($was === 'isolir' && $now !== 'isolir') {
                    Webhooks::emit('customer.reactivated', fn () => ['customer' => Serializer::customer($m, true)], $conn);
                }
            } elseif ($m instanceof Ticket) {
                if ($m->wasChanged('status') && in_array((string) $m->status, self::DONE, true)
                    && !in_array((string) $m->getOriginal('status'), self::DONE, true)) {
                    Webhooks::emit('ticket.resolved', fn () => ['ticket' => Serializer::ticket($m)], $conn);
                }
            }
        } catch (\Throwable) {
            // abaikan
        }
    }

    private function invoicePaid(Invoice $m, string $conn): void
    {
        Webhooks::emit('invoice.paid', function () use ($m, $conn) {
            $payment = null;
            try {
                $p = Payment::on($conn)->where('invoice_id', $m->id)->orderByDesc('id')->first();
                if ($p) $payment = Serializer::payment($p, true);
            } catch (\Throwable) {
                $payment = null;
            }
            return ['invoice' => Serializer::invoice($m, true), 'payment' => $payment];
        }, $conn);
    }
}
