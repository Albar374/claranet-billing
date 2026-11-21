<?php

namespace App\AppModules\Operasional;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\Customer;
use App\Models\User;
use App\Models\Vendor;
use App\Models\Zone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Vendor → Daftar Vendor (VendorController index/create/edit/show): CRUD + masukkan
 * pelanggan / semua pelanggan zona ke vendor.
 */
class VendorModule extends OperasionalModule
{
    public function key(): string { return 'vendors'; }
    public function menuRoutes(): array { return ['vendor.index']; }
    public function title(): string { return 'Daftar Vendor'; }
    public function icon(): string { return 'fa-screwdriver-wrench'; }

    /** Sama dengan VendorController::index (vendor + jumlah pelanggan). */
    public function query(User $user, Request $request): Builder
    {
        return Vendor::withCount('customers');
    }

    public function defaultSort(): array { return ['name', 'asc']; }
    public function sortable(): array { return ['name' => 'Nama', 'customers_count' => 'Jumlah pelanggan', 'created_at' => 'Tanggal dibuat']; }
    public function searchable(): array { return ['name', 'owner_name', 'phone', 'email']; }

    public function filters(): array
    {
        return [$this->statusFilter()];
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => trim(($model->owner_name ?: '') . ($model->phone ? ' · ' . $model->phone : ''), ' ·') ?: null,
            'badge'    => self::activeBadge((bool) $model->is_active),
            'meta'     => self::num($model->customers_count) . ' pelanggan · bagi hasil ' . (float) $model->profit_share_percent . '%',
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('name', 'Nama Vendor'),
            Field::make('owner_name', 'Pemilik'),
            Field::make('customers_count', 'Pelanggan')->type('number'),
            Field::make('profit_share_percent', 'Bagi Hasil (%)')->type('number'),
            Field::make('is_active', 'Aktif')->type('toggle'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama Vendor'),
            Field::make('owner_name', 'Nama Pemilik'),
            Field::make('phone', 'No. HP')->type('phone'),
            Field::make('email', 'Email')->type('email'),
            Field::make('address', 'Alamat')->type('textarea'),
            Field::make('bank_name', 'Bank'),
            Field::make('bank_account', 'No. Rekening'),
            Field::make('bank_holder', 'Atas Nama'),
            Field::make('profit_share_percent', 'Bagi Hasil (%)')->type('number'),
            Field::make('customers_count', 'Jumlah Pelanggan')->type('number'),
            Field::make('notes', 'Catatan')->type('textarea'),
            Field::make('is_active', 'Aktif')->type('toggle'),
            Field::make('created_at', 'Dibuat')->type('datetime'),
        ];
    }

    public function detail(Model $model): array
    {
        $profit = $model->profitShareTotal();
        $withdrawn = $model->withdrawnTotal();
        $customers = $model->customers()->with('package:id,name')->orderBy('name')->limit(20)->get();

        return parent::detail($model) + ['sections' => [
            ['title' => 'Saldo Bagi Hasil', 'fields' => [
                self::line('Total bagi hasil', self::rupiah($profit)),
                self::line('Sudah dicairkan / diajukan', self::rupiah($withdrawn)),
                self::line('Saldo tersedia', self::rupiah(max(0, round($profit - $withdrawn, 2)))),
            ]],
            ['title' => 'Pelanggan (20 pertama)', 'fields' => $customers->map(fn ($c) => self::line(
                $c->name, $c->customer_id . ' · ' . ($c->package?->name ?? 'Tanpa paket')
            ))->values()->all()],
        ]];
    }

    /** Nama input = VendorController::validateData (vendor/form.blade.php). */
    public function formFields(): array
    {
        return [
            Field::make('name', 'Nama Vendor')->required()->max(150),
            Field::make('owner_name', 'Nama Pemilik')->max(150),
            Field::make('phone', 'No. HP')->type('phone')->max(30),
            Field::make('email', 'Email')->type('email')->max(150),
            Field::make('address', 'Alamat')->type('textarea')->max(500),
            Field::make('bank_name', 'Bank')->max(60),
            Field::make('bank_account', 'No. Rekening')->max(60),
            Field::make('bank_holder', 'Atas Nama Rekening')->max(150),
            Field::make('profit_share_percent', 'Bagi Hasil (%)')->type('number')->min(0)->max(100)->default(0),
            Field::make('notes', 'Catatan')->type('textarea')->max(1000),
            Field::make('is_active', 'Aktif')->type('toggle')->default(true),
        ];
    }

    public function routes(): array
    {
        return [
            'store'   => 'vendor.store',
            'update'  => 'vendor.update',
            'destroy' => 'vendor.destroy',
            'show'    => 'vendor.show',
        ];
    }

    public function actions(): array
    {
        return [
            Action::make('attach-customer', 'Tambah Pelanggan')->route('vendor.customer.attach')->icon('fa-user-plus')
                ->fields([Field::make('customer_id', 'Pelanggan')->type('select')->required()->remote()
                    ->help('Pelanggan yang sudah terikat vendor lain akan dipindahkan')]),
            Action::make('attach-zone', 'Masukkan Pelanggan Zona')->route('vendor.zone.attach')->icon('fa-map-marker-alt')->tone('neutral')
                ->fields([Field::make('zone_id', 'Zona')->type('select')->required()
                    ->options(fn () => Zone::withCount('customers')->orderBy('name')->get(['id', 'name'])
                        ->mapWithKeys(fn ($z) => [$z->id => $z->name . ' (' . $z->customers_count . ' pelanggan)'])->all())])
                ->confirm('Semua pelanggan di zona ini akan dimasukkan ke vendor. Lanjutkan?'),
        ];
    }

    public function options(string $field, string $q): array
    {
        if ($field !== 'customer_id') return [];
        return Customer::with('package:id,name')
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('name', 'like', "%{$q}%")->orWhere('customer_id', 'like', "%{$q}%")))
            ->orderBy('name')->limit(30)->get()
            ->map(fn ($c) => ['value' => $c->id, 'label' => $c->name . ' (' . $c->customer_id . ') — ' . ($c->package?->name ?? 'Tanpa Paket')])->all();
    }
}
