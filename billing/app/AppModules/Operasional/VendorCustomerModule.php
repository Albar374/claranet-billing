<?php

namespace App\AppModules\Operasional;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\Customer;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Vendor → Pelanggan (VendorController::customers): pelanggan yang terikat vendor + lepas dari vendor. */
class VendorCustomerModule extends OperasionalModule
{
    public function key(): string { return 'vendor-customers'; }
    public function menuRoutes(): array { return ['vendor.customers']; }
    public function title(): string { return 'Pelanggan Vendor'; }
    public function icon(): string { return 'fa-users'; }

    public function query(User $user, Request $request): Builder
    {
        return Customer::with(['vendor', 'package', 'zone'])->whereNotNull('vendor_id');
    }

    public function defaultSort(): array { return ['created_at', 'desc']; }
    public function sortable(): array { return ['created_at' => 'Terbaru', 'name' => 'Nama']; }
    public function searchable(): array { return ['name', 'customer_id', 'pppoe_username']; }

    public function filters(): array
    {
        return [
            Field::make('vendor_id', 'Vendor')->type('select')->options(fn () => Vendor::orderBy('name')->pluck('name', 'id')->all()),
        ];
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => $model->customer_id . ' · ' . ($model->package?->name ?? 'Tanpa paket'),
            'badge'    => ['label' => $model->vendor?->name ?? 'Vendor', 'tone' => 'info'],
            'meta'     => $model->zone?->name,
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('customer_id', 'ID Pelanggan'),
            Field::make('name', 'Nama'),
            Field::make('vendor', 'Vendor')->value(fn ($m) => $m->vendor?->name),
            Field::make('package', 'Paket')->value(fn ($m) => $m->package?->name),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('customer_id', 'ID Pelanggan'),
            Field::make('name', 'Nama'),
            Field::make('phone', 'No. HP')->type('phone'),
            Field::make('address', 'Alamat')->type('textarea'),
            Field::make('vendor', 'Vendor')->value(fn ($m) => $m->vendor?->name),
            Field::make('package', 'Paket')->value(fn ($m) => $m->package?->name),
            Field::make('zone', 'Zona')->value(fn ($m) => $m->zone?->name),
            Field::make('pppoe_username', 'Username PPPoE'),
            Field::make('status', 'Status'),
            Field::make('created_at', 'Terdaftar')->type('datetime'),
        ];
    }

    public function detail(Model $model): array
    {
        $open = $model->invoices()->whereIn('status', ['unpaid', 'overdue', 'partial']);
        return parent::detail($model) + ['sections' => [
            ['title' => 'Ringkasan Invoice', 'fields' => [
                self::line('Total invoice', self::num($model->invoices()->count())),
                self::line('Lunas', self::num($model->invoices()->where('status', 'paid')->count())),
                self::line('Belum lunas', self::num((clone $open)->count()) . ' · ' . self::rupiah((clone $open)->sum(\DB::raw('total_amount - paid_amount')))),
            ]],
        ]];
    }

    public function actions(): array
    {
        return [
            Action::make('detach', 'Lepas dari Vendor')->route('vendor.customers.bulk-remove')->icon('fa-user-minus')->tone('danger')
                ->params(fn () => [])
                ->input(fn ($m) => ['ids' => [$m->id]])
                ->confirm('Lepas pelanggan ini dari vendor? Data pelanggan tetap utuh.'),
        ];
    }
}
