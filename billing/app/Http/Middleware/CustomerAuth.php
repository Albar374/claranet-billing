<?php
namespace App\Http\Middleware;

use App\Models\Customer;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CustomerAuth
{
    public function handle(Request $request, Closure $next)
    {
        $id      = session('customer_portal_id');
        $company = (int) session('customer_portal_company', 1);

        if (!$id) {
            return redirect()->route('pelanggan.login')
                ->with('error', 'Silakan login terlebih dahulu.');
        }

        // Switch koneksi DB untuk pelanggan Perusahaan B
        if ($company === 2) {
            DB::setDefaultConnection('mysql_b');
            config(['database.default' => 'mysql_b']);
        }

        $customer = Customer::find($id);
        if (!$customer) {
            session()->forget(['customer_portal_id', 'customer_portal_name', 'customer_portal_company', 'customer_linked_ids']);
            return redirect()->route('pelanggan.login')
                ->with('error', 'Akun tidak ditemukan. Silakan login kembali.');
        }

        // Pelanggan dengan status 'inactive' (sudah cabut/non-aktif permanen) tidak boleh akses portal.
        // Status 'active', 'suspended', 'temporarily_off' tetap boleh — supaya mereka bisa lihat tagihan & bayar.
        if ($customer->status === 'inactive') {
            session()->forget(['customer_portal_id', 'customer_portal_name', 'customer_portal_company', 'customer_linked_ids']);
            return redirect()->route('pelanggan.login')
                ->with('error', 'Akun Anda sudah tidak aktif. Hubungi customer service untuk informasi lebih lanjut.');
        }

        return $next($request);
    }
}
