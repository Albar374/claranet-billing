<?php

namespace App\Support\Features\Approval\Handlers;

use App\Models\Customer;
use App\Support\Features\Approval\ApprovalException;
use App\Support\Features\Approval\ApprovalRequest;

/**
 * Diskon pelanggan (customers.discount_*) yang ditahan dari CustomerController::update.
 * Form lain sudah tersimpan saat diajukan; handler hanya menerapkan 5 kolom diskon yang sudah
 * dinormalisasi controller. Ditolak bila diskon pelanggan sudah diubah orang lain sejak diajukan.
 * payload: customer_id, fields{discount_type,discount_value,discount_period_from,discount_period_to,discount_note}, old{...}
 */
class CustomerDiscountHandler extends BaseHandler
{
    public const FIELDS = ['discount_type', 'discount_value', 'discount_period_from', 'discount_period_to', 'discount_note'];

    public function label(): string
    {
        return 'Diskon pelanggan';
    }

    /** Snapshot diskon saat ini (untuk payload 'old' & pembanding). */
    public static function snapshot(Customer $c): array
    {
        return [
            'discount_type'        => $c->discount_type ?: null,
            'discount_value'       => $c->discount_value !== null ? round((float) $c->discount_value, 2) : null,
            'discount_period_from' => $c->discount_period_from ? \Carbon\Carbon::parse($c->discount_period_from)->toDateString() : null,
            'discount_period_to'   => $c->discount_period_to ? \Carbon\Carbon::parse($c->discount_period_to)->toDateString() : null,
            'discount_note'        => $c->discount_note,
        ];
    }

    /** Persen efektif diskon terhadap harga paket (fixed → nominal / harga paket). */
    public static function effectivePercent(?string $type, $value, ?float $packagePrice): float
    {
        $v = (float) $value;
        if (!$type || $v <= 0) return 0.0;
        if ($type === 'percentage') return min(100.0, $v);
        return $packagePrice && $packagePrice > 0 ? round(min(100.0, $v / $packagePrice * 100), 2) : 100.0;
    }

    public function execute(ApprovalRequest $r): string
    {
        $c = Customer::query()->find($r->payload['customer_id'] ?? null);
        if (!$c) throw new ApprovalException('Pelanggan sudah tidak ada.');

        $old = (array) ($r->payload['old'] ?? []);
        $now = self::snapshot($c);
        foreach (['discount_type', 'discount_value', 'discount_period_from', 'discount_period_to'] as $k) {
            if ((string) ($old[$k] ?? '') !== (string) ($now[$k] ?? '')) {
                throw new ApprovalException('Diskon pelanggan sudah berubah sejak permintaan dibuat — ajukan ulang.');
            }
        }

        $fields = array_intersect_key((array) ($r->payload['fields'] ?? []), array_flip(self::FIELDS));
        $c->update($fields);

        return 'Diskon pelanggan ' . $c->name . ' diterapkan.';
    }
}
