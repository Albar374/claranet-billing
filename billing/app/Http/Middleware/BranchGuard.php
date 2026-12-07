<?php

namespace App\Http\Middleware;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\ProspectCustomer;
use App\Models\Ticket;
use App\Support\Features\Branch\BranchAccess;
use Closure;
use Illuminate\Http\Request;

/**
 * MULTI CABANG — alias `branch.guard`. 404 bila parameter route (pelanggan / tagihan / pembayaran /
 * tiket / calon pelanggan) milik cabang yang tidak boleh diakses user. No-op saat fitur mati,
 * untuk user tanpa batas cabang, dan untuk parameter yang bukan model (belum di-bind).
 */
class BranchGuard
{
    public function handle(Request $request, Closure $next)
    {
        if (!BranchAccess::enabled() || !$request->route() || !$request->user()) {
            return $next($request);
        }
        if (BranchAccess::allowedIds() === null) {
            return $next($request);
        }

        foreach ($request->route()->parameters() as $param) {
            if (!$this->allowed($param)) {
                abort(404);
            }
        }

        return $next($request);
    }

    private function allowed(mixed $param): bool
    {
        if ($param instanceof Customer) {
            return BranchAccess::canAccessCustomer($param);
        }
        if ($param instanceof Ticket) {
            return BranchAccess::canAccessTicket($param);
        }
        if ($param instanceof ProspectCustomer) {
            return BranchAccess::canAccessProspect($param);
        }
        if ($param instanceof Invoice || $param instanceof Payment) {
            if (!$param->customer_id) return true; // tagihan manual tanpa pelanggan
            $c = Customer::on($param->getConnectionName())->find($param->customer_id);
            return $c ? BranchAccess::canAccessCustomer($c) : true;
        }
        return true;
    }
}
