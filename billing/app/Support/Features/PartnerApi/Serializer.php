<?php

namespace App\Support\Features\PartnerApi;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Ticket;
use Carbon\CarbonInterface;

/**
 * Bentuk data untuk API & webhook mitra. DAFTAR PUTIH field — tidak pernah memuat password/PPPoE/token/foto KTP/
 * data gateway mentah. Field nominal hanya disertakan bila $nominal = true (scope nominal.read; webhook selalu true).
 */
class Serializer
{
    private static function ts($v): ?string
    {
        if ($v instanceof CarbonInterface) return $v->toIso8601String();
        if ($v === null || $v === '') return null;
        try {
            return \Carbon\Carbon::parse($v)->toIso8601String();
        } catch (\Throwable) {
            return null;
        }
    }

    private static function date($v): ?string
    {
        if ($v instanceof CarbonInterface) return $v->toDateString();
        if ($v === null || $v === '') return null;
        try {
            return \Carbon\Carbon::parse($v)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    private static function money($v): float
    {
        return round((float) $v, 2);
    }

    public static function customer(Customer $c, bool $nominal = false): array
    {
        $pkg = null;
        try {
            if ($c->package_id) {
                $p = $c->relationLoaded('package') ? $c->package : $c->package()->first();
                if ($p) {
                    $pkg = ['id' => (int) $p->id, 'name' => (string) $p->name];
                    if ($nominal) $pkg['price'] = self::money($p->price);
                }
            }
        } catch (\Throwable) {
            $pkg = null;
        }
        $zone = null;
        try {
            if ($c->zone_id) {
                $z = $c->relationLoaded('zone') ? $c->zone : $c->zone()->first();
                if ($z) $zone = ['id' => (int) $z->id, 'name' => (string) $z->name];
            }
        } catch (\Throwable) {
            $zone = null;
        }

        return [
            'id'                   => (int) $c->id,
            'customer_code'        => (string) $c->customer_id,
            'name'                 => (string) $c->name,
            'email'                => $c->email ?: null,
            'phone'                => $c->whatsapp ?: null,
            'address'              => $c->address ?: null,
            'installation_address' => $c->installation_address ?: null,
            'latitude'             => $c->latitude !== null && $c->latitude !== '' ? (float) $c->latitude : null,
            'longitude'            => $c->longitude !== null && $c->longitude !== '' ? (float) $c->longitude : null,
            'status'               => (string) $c->status,
            'service_status'       => $c->service_status ?: null,
            'isolated'             => (string) $c->service_status === 'isolir',
            'package'              => $pkg,
            'zone'                 => $zone,
            'reseller_id'          => $c->reseller_id ? (int) $c->reseller_id : null,
            'billing_date'         => $c->billing_date !== null ? (int) $c->billing_date : null,
            'join_date'            => self::date($c->join_date),
            'created_at'           => self::ts($c->created_at),
            'updated_at'           => self::ts($c->updated_at),
        ];
    }

    public static function invoice(Invoice $i, bool $nominal = false): array
    {
        $out = [
            'id'             => (int) $i->id,
            'invoice_number' => (string) $i->invoice_number,
            'customer_id'    => (int) $i->customer_id,
            'period_start'   => self::date($i->period_start),
            'period_end'     => self::date($i->period_end),
            'invoice_date'   => self::date($i->invoice_date),
            'due_date'       => self::date($i->due_date),
            'status'         => (string) $i->status,
            'payment_method' => $i->payment_method ?: null,
            'paid_at'        => self::ts($i->paid_at),
            'created_at'     => self::ts($i->created_at),
            'updated_at'     => self::ts($i->updated_at),
        ];
        if ($nominal) {
            $out['subtotal']        = self::money($i->subtotal);
            $out['tax_amount']      = self::money($i->tax_amount);
            $out['discount_amount'] = self::money($i->discount_amount);
            $out['admin_fee']       = self::money($i->admin_fee);
            $out['total_amount']    = self::money($i->total_amount);
            $out['paid_amount']     = self::money($i->paid_amount);
        }
        return $out;
    }

    public static function payment(Payment $p, bool $nominal = false): array
    {
        $out = [
            'id'             => (int) $p->id,
            'payment_number' => (string) $p->payment_number,
            'invoice_id'     => $p->invoice_id ? (int) $p->invoice_id : null,
            'customer_id'    => $p->customer_id ? (int) $p->customer_id : null,
            'method'         => $p->method ?: null,
            'gateway'        => $p->gateway ?: null,
            'paid_at'        => self::ts($p->paid_at),
            'created_at'     => self::ts($p->created_at),
        ];
        if ($nominal) $out['amount'] = self::money($p->amount);
        return $out;
    }

    public static function ticket(Ticket $t): array
    {
        return [
            'id'                => (int) $t->id,
            'ticket_number'     => (string) $t->ticket_number,
            'type'              => $t->type ?: null,
            'customer_id'       => $t->customer_id ? (int) $t->customer_id : null,
            'complaint_type_id' => $t->complaint_type_id ? (int) $t->complaint_type_id : null,
            'title'             => (string) $t->title,
            'description'       => $t->description ?: null,
            'priority'          => $t->priority ?: null,
            'status'            => (string) $t->status,
            'resolved_at'       => self::ts($t->resolved_at),
            'closed_at'         => self::ts($t->closed_at),
            'created_at'        => self::ts($t->created_at),
            'updated_at'        => self::ts($t->updated_at),
        ];
    }
}
