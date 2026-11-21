<?php

namespace App\AppModules\Reseller;

use App\AppModules\Field;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Portal Reseller → Monitoring → Invoice (ResellerPortalController::monitoringInvoice). Read-only:
 * pelanggan AKTIF reseller yang belum punya invoice (selain batal) untuk periode bulan terpilih
 * (default bulan ini), urut nama; cari nama / ID / WhatsApp.
 */
class MonitoringInvoiceModule extends ResellerModule
{
    public function key(): string { return 'reseller-monitoring-invoice'; }
    public function menuRoutes(): array { return ['reseller.monitoring.invoice']; }
    public function title(): string { return 'Monitoring Invoice'; }
    public function icon(): string { return 'fa-file-circle-question'; }

    public function query(User $user, Request $request): Builder
    {
        $q = Customer::where('reseller_id', $this->rid($user))->where('status', 'active')->with(['package:id,name,price', 'zone:id,name']);
        // Detail (route {id}) tidak dibatasi periode supaya baris tetap bisa dibuka setelah invoice dibuat.
        if ($request->route('id') === null) {
            [$start, $end] = self::monthRange((string) ($this->filterValue($request, 'period') ?: now()->format('Y-m')));
            $q->whereDoesntHave('invoices', fn ($w) => $w->whereNotIn('status', ['cancelled'])
                ->where('period_start', '<=', $end)->where('period_end', '>=', $start));
        }
        return $q->orderBy('name');
    }

    public function searchable(): array { return ['name', 'customer_id', 'whatsapp']; }

    public function filters(): array
    {
        return [Field::make('period', 'Periode')->type('select')->options(fn () => self::monthOptions(24, 1))->default(now()->format('Y-m'))->apply(fn () => null)];
    }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => $m->name,
            'subtitle' => collect([$m->customer_id, $m->whatsapp, $m->zone?->name])->filter()->implode(' · '),
            'badge'    => ['label' => 'Belum ada invoice', 'tone' => 'warning'],
            'meta'     => $m->package ? $m->package->name . ' · ' . Field::formatMoney($m->package->price) : null,
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('customer_id', 'ID Pelanggan'),
            Field::make('name', 'Nama'),
            Field::make('whatsapp', 'WhatsApp')->type('phone'),
            Field::make('zone', 'Zona')->value(fn ($m) => $m->zone?->name),
            Field::make('package', 'Paket')->value(fn ($m) => $m->package?->name),
            Field::make('price', 'Harga')->money()->value(fn ($m) => $m->package?->price),
            Field::make('billing_date', 'Tanggal Tagihan')->type('number'),
            Field::make('join_date', 'Bergabung')->type('date'),
        ];
    }
}
