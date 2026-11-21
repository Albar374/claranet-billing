<?php

namespace App\AppModules\Portal;

use App\AppModules\Field;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Vendor → Daftar Pelanggan (customers + customerShow): pelanggan ber-vendor_id vendor ini,
 * urut nama, cari nama/ID/WhatsApp. Detail = data administrasi + ringkasan & daftar invoice.
 */
class TkVendorCustomersModule extends TkVendorBase
{
    use CustomerListBase;

    public function key(): string { return 'tk-vendor-customers'; }
    public function menuRoutes(): array { return ['teknisi.vendor.customers']; }
    public function title(): string { return 'Daftar Pelanggan'; }
    public function icon(): string { return 'fa-users'; }

    public function query(User $user, Request $request): Builder
    {
        $vendorId = self::vendorOf($user)?->id ?? 0;
        return Customer::with(['package', 'zone'])->where('customers.vendor_id', $vendorId);
    }

    public function searchable(): array { return ['name', 'customer_id', 'whatsapp']; }
    public function defaultSort(): array { return ['name', 'asc']; }
    public function sortable(): array { return ['name' => 'Nama', 'join_date' => 'Tanggal bergabung']; }
    public function row(Model $model): array { return $this->customerRow($model); }
    public function detailFields(): array { return $this->customerFields(); }

    public function detail(Model $model): array
    {
        $inv = $model->invoices();
        $unpaid = ['unpaid', 'overdue', 'partial'];
        $stats = [
            self::line('Total invoice', (clone $inv)->count()),
            self::line('Lunas', (clone $inv)->where('status', 'paid')->count()),
            self::line('Belum lunas', (clone $inv)->whereIn('status', $unpaid)->count()),
            self::money('Total tunggakan', (clone $inv)->whereIn('status', $unpaid)->sum(DB::raw('total_amount - paid_amount'))),
        ];
        $list = (clone $inv)->latest('invoice_date')->limit(24)->get();
        return parent::detail($model) + ['sections' => [
            ['title' => 'Ringkasan Invoice', 'fields' => $stats],
            ['title' => 'Invoice', 'fields' => $list->map(fn ($i) => self::line(
                $i->invoice_number . ' · ' . Field::formatDate($i->invoice_date, 'date'), (float) $i->total_amount,
                Field::formatMoney($i->total_amount) . ' · ' . ucfirst((string) $i->status)
            ))->values()->all()],
        ]];
    }
}
