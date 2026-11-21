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
 * Teknisi → Sales → List Pelanggan (salesCustomers): pelanggan hasil sales teknisi ini
 * (ProspectCustomer.sales_id = user → suggested_customer_id = customers.customer_id). Hanya baca.
 */
class TkSalesCustomersModule extends TeknisiBase
{
    use CustomerListBase;

    public function key(): string { return 'tk-sales-customers'; }
    public function menuRoutes(): array { return ['teknisi.sales.customers.index']; }
    public function title(): string { return 'List Pelanggan'; }
    public function icon(): string { return 'fa-users'; }

    public function query(User $user, Request $request): Builder
    {
        $ids = ProspectCustomer::where('sales_id', $user->id)->whereNotNull('suggested_customer_id')->pluck('suggested_customer_id');
        return Customer::with(['package', 'zone'])->whereIn('customers.customer_id', $ids);
    }

    public function searchable(): array { return ['name', 'customer_id', 'whatsapp']; }
    public function defaultSort(): array { return ['created_at', 'desc']; }
    public function row(Model $model): array { return $this->customerRow($model); }
    public function detailFields(): array { return $this->customerFields(); }
}
