<?php

namespace App\AppModules\Keuangan;

use App\AppModules\Field;
use App\AppModules\Keuangan\Support\ReportModule;
use App\Http\Controllers\ReportController;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Laporan → Rekap Pelanggan Free (ReportController::freeCustomers): total/aktif, per paket free,
 * lalu daftar pelanggan ISP berpaket harga 0 (urut nama).
 */
class ReportFreeCustomersModule extends ReportModule
{
    public function key(): string { return 'report-free-customers'; }
    public function menuRoutes(): array { return ['reports.free-customers']; }
    public function title(): string { return 'Rekap Pelanggan Free'; }
    public function icon(): string { return 'fa-gift'; }

    public function searchable(): array { return ['title', 'subtitle', 't1']; }

    protected function build(User $user, Request $request): array
    {
        $d = $this->webData(ReportController::class, 'freeCustomers', []);
        $st = $d['stats'] ?? [];
        $rows = [
            self::count('total', 'Total Pelanggan Free', $st['total'] ?? 0, 'Ringkasan', null, 'info'),
            self::count('aktif', 'Aktif', $st['active'] ?? 0, 'Ringkasan', null, 'success'),
        ];
        foreach ($d['byPackage'] ?? [] as $i => $r) {
            $rows[] = self::count('paket-' . $i, $r->package, $r->total, 'Per Paket', 'pelanggan');
        }

        $pkg = '(SELECT p.name FROM packages p WHERE p.id = customers.package_id)';
        $zone = '(SELECT z.name FROM zones z WHERE z.id = customers.zone_id)';
        $data = Customer::whereNull('customers.reseller_id')
            ->whereHas('package', fn ($q) => $q->where('price', 0))
            ->toBase()->selectRaw(self::selectCols([
                'id'       => "CONCAT('c', customers.id)",
                'grp'      => "'customer'",
                'title'    => 'customers.name',
                'subtitle' => "CONCAT_WS(' · ', customers.customer_id, {$pkg}, {$zone})",
                'badge'    => "CASE customers.status WHEN 'active' THEN 'Aktif' WHEN 'off_sementara' THEN 'Off Sementara' ELSE 'Nonaktif' END",
                'tone'     => "IF(customers.status = 'active', 'success', 'neutral')",
                'sort_key' => self::DATA_SORT . ' + ROW_NUMBER() OVER (ORDER BY customers.name, customers.id)',
                'ref_id'   => 'customers.id',
                't1'       => 'customers.whatsapp',
                't2'       => $pkg,
                't3'       => $zone,
                'dt'       => 'customers.join_date',
            ]));

        return [$rows, $data];
    }

    public function detailFields(): array
    {
        return [
            Field::make('title', 'Pelanggan'),
            Field::make('subtitle', 'Rincian'),
            Field::make('badge', 'Status / Kelompok'),
            Field::make('t1', 'WhatsApp'),
            Field::make('t2', 'Paket'),
            Field::make('t3', 'Zona'),
            Field::make('dt', 'Tanggal Bergabung')->type('date'),
            Field::make('cnt', 'Jumlah')->type('number'),
        ];
    }
}
