<?php

namespace App\AppModules\Portal;

use App\AppModules\Field;
use App\Models\Customer;
use App\Models\ProspectCustomer;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Sales → Pelanggan Saya (customers): pelanggan hasil prospek sales ini
 * (ProspectCustomer.sales_id = user → suggested_customer_id), urut tanggal bergabung terbaru.
 * Hanya baca. Staf bersama: gabung DB A & B (companies() → CompanyMerge, id pelanggan dari prospek kedua DB).
 */
class SpCustomersModule extends SalesBase
{
    use CustomerListBase;

    public function key(): string { return 'sp-customers'; }
    public function menuRoutes(): array { return ['salesportal.customers.index']; }
    public function title(): string { return 'Pelanggan Saya'; }
    public function icon(): string { return 'fa-users'; }

    public function companies(User $user): array { return self::mergedConnections(); }

    public function query(User $user, Request $request): Builder
    {
        // SalesPortalController::customerIds(): staf bersama → id dari prospek kedua DB.
        $pluck = fn ($q) => $q->where('sales_id', $user->id)->whereNotNull('suggested_customer_id')->pluck('suggested_customer_id');
        $ids = app(\App\Services\CompanyContext::class)->isSharedStaff()
            ? \App\Services\CompanyMerge::collect(fn ($conn) => $pluck(ProspectCustomer::on($conn)))->unique()->values()
            : $pluck(ProspectCustomer::query());
        $q = Customer::with(['package', 'zone'])->whereIn('customers.customer_id', $ids);
        if (($s = $this->takeSearch($request)) !== '') {
            $q->where(fn ($w) => $w->where('customers.name', 'like', "%{$s}%")->orWhere('customers.customer_id', 'like', "%{$s}%")
                ->orWhere('customers.whatsapp', 'like', "%{$s}%")->orWhere('customers.address', 'like', "%{$s}%"));
        }
        return $q;
    }

    public function searchable(): array { return ['name', 'customer_id', 'whatsapp', 'address']; }
    public function defaultSort(): array { return ['join_date', 'desc']; }
    public function sortable(): array { return ['join_date' => 'Tanggal Bergabung', 'name' => 'Nama']; }

    public function filters(): array
    {
        return [Field::make('status', 'Status')->type('select')->options(['active' => 'Aktif', 'inactive' => 'Nonaktif', 'off_sementara' => 'Off Sementara'])];
    }

    public function row(Model $model): array { return $this->customerRow($model); }
    public function detailFields(): array { return $this->customerFields(); }
}
