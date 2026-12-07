<?php

namespace App\Support\Features\Branch;

use App\Models\Customer;
use App\Models\ProspectCustomer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * MULTI CABANG — saat pelanggan / calon pelanggan disimpan tanpa cabang, isi dari pemetaan
 * zona → regional (BranchAccess::resolveFor). No-op bila fitur mati (branch_enabled = 0)
 * atau kolom belum dimigrasi. Tidak pernah menggagalkan penyimpanan.
 */
class BranchCustomerObserver
{
    /** Didaftarkan satu baris di AppServiceProvider::boot(). */
    public static function register(): void
    {
        Customer::observe(static::class);
        ProspectCustomer::saving(function (ProspectCustomer $p) {
            static::fill($p, 'prospect_customers');
        });
    }

    public function saving(Customer $customer): void
    {
        static::fill($customer, 'customers');
    }

    private static function fill(Model $m, string $table): void
    {
        try {
            if (!BranchAccess::enabled()) return;
            $current = $m->getAttribute('branch_id');
            if ($current !== null && $current !== '') return;
            $conn = $m->getConnectionName();
            if (!BranchAccess::ready($conn)) return;
            if ($table !== 'customers' && !Schema::connection($conn)->hasColumn($table, 'branch_id')) return;
            $id = BranchAccess::resolveFor($m);
            if ($id) $m->setAttribute('branch_id', $id);
        } catch (\Throwable) {
            // jangan pernah menggagalkan simpan
        }
    }
}
