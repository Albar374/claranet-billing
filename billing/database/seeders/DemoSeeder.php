<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Package;
use App\Models\Payment;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * DemoSeeder — mengisi data CONTOH agar dashboard & daftar terlihat berisi
 * (untuk screenshot / demo). Idempoten: aman dijalankan ulang (pakai
 * updateOrCreate berdasarkan kode unik). Jalankan setelah DatabaseSeeder:
 *
 *   php artisan db:seed --class=Database\\Seeders\\DemoSeeder --force
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        // ── Paket tambahan agar halaman Paket berisi ───────────────────────────
        $packages = [
            ['name' => 'Home 10 Mbps',     'price' => 150000, 'dl' => 10,  'ul' => 10],
            ['name' => 'Home 20 Mbps',     'price' => 200000, 'dl' => 20,  'ul' => 20],
            ['name' => 'Home 30 Mbps',     'price' => 250000, 'dl' => 30,  'ul' => 30],
            ['name' => 'Home 50 Mbps',     'price' => 300000, 'dl' => 50,  'ul' => 50],
            ['name' => 'Business 100 Mbps','price' => 750000, 'dl' => 100, 'ul' => 100],
        ];
        $pkgIds = [];
        foreach ($packages as $p) {
            $pkg = Package::updateOrCreate(
                ['name' => $p['name']],
                [
                    'description'     => 'Paket internet rumahan ' . $p['dl'] . ' Mbps',
                    'type'            => 'pppoe',
                    'speed_download'  => $p['dl'],
                    'speed_upload'    => $p['ul'],
                    'price'           => $p['price'],
                    'billing_cycle'   => 1,
                    'mikrotik_profile'=> strtolower(str_replace(' ', '-', $p['name'])),
                    'is_active'       => true,
                ]
            );
            $pkgIds[$p['name']] = $pkg->id;
        }

        $zoneA = DB::table('zones')->where('name', 'Griya Kenari Mas')->value('id');
        $zoneB = DB::table('zones')->where('name', 'Cluster Arjuno, Bromo')->value('id');

        // ── Pelanggan contoh (status campuran agar dashboard beragam) ───────────
        $names = [
            'Budi Santoso', 'Siti Nurhaliza', 'Agus Pratama', 'Dewi Lestari',
            'Rudi Hartono', 'Maya Sari', 'Joko Widodo', 'Rina Melati',
            'Hendra Gunawan', 'Fitri Handayani', 'Bambang Sutrisno', 'Lina Marlina',
            'Andi Wijaya', 'Sri Wahyuni', 'Eko Prasetyo', 'Nur Aini',
        ];
        $pkgNames = array_keys($pkgIds);

        $now = Carbon::now();
        $created = 0;

        foreach ($names as $i => $name) {
            $code    = sprintf('CUST%04d', $i + 1);
            $pkgName = $pkgNames[$i % count($pkgNames)];
            $pkgId   = $pkgIds[$pkgName];
            $price   = (float) Package::find($pkgId)->price;

            // Distribusi status: mayoritas aktif, sebagian isolir/off/nonaktif.
            [$status, $serviceStatus] = match (true) {
                $i % 7 === 6 => ['active',        'isolir'],   // suspended
                $i % 9 === 8 => ['off_sementara', 'aktif'],
                $i % 11 === 10 => ['inactive',    'aktif'],
                default       => ['active',       'aktif'],
            };

            $customer = Customer::updateOrCreate(
                ['customer_id' => $code],
                [
                    'name'                 => $name,
                    'email'                => strtolower(str_replace(' ', '.', $name)) . '@mail.com',
                    'whatsapp'             => '0812' . str_pad((string) (10000000 + $i * 137), 8, '0', STR_PAD_LEFT),
                    'address'              => 'Jl. Melati Blok ' . chr(65 + ($i % 6)) . ' No. ' . ($i + 1),
                    'installation_address' => 'Jl. Melati Blok ' . chr(65 + ($i % 6)) . ' No. ' . ($i + 1),
                    'zone_id'              => $i % 2 === 0 ? $zoneA : $zoneB,
                    'package_id'           => $pkgId,
                    'pppoe_username'       => strtolower(str_replace(' ', '', $name)) . ($i + 1),
                    'pppoe_password'       => 'pppoe' . ($i + 1),
                    'connection_type'      => 'pppoe',
                    'status'               => $status,
                    'service_status'       => $serviceStatus,
                    'billing_date'         => 1,
                    'join_date'            => $now->copy()->subDays(($i + 1) * 23)->toDateString(),
                ]
            );
            $created++;

            // ── Invoice bulan berjalan ──────────────────────────────────────────
            $periodStart = $now->copy()->startOfMonth();
            $periodEnd   = $now->copy()->endOfMonth();
            $dueDate     = $periodStart->copy()->addDays(10);

            // Status invoice: sebagian lunas, sebagian belum, sebagian jatuh tempo.
            $invStatus = match (true) {
                $serviceStatus === 'isolir' => 'overdue',
                $i % 3 === 0                 => 'paid',
                $i % 3 === 1                 => 'unpaid',
                default                      => 'paid',
            };

            $invoice = Invoice::updateOrCreate(
                ['customer_id' => $customer->id, 'period_start' => $periodStart->toDateString()],
                [
                    'invoice_number' => 'INV' . $now->format('Ym') . str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT),
                    'package_id'     => $pkgId,
                    'period_end'     => $periodEnd->toDateString(),
                    'invoice_date'   => $periodStart->toDateString(),
                    'due_date'       => $dueDate->toDateString(),
                    'subtotal'       => $price,
                    'tax_percent'    => 0,
                    'tax_amount'     => 0,
                    'discount_amount'=> 0,
                    'total_amount'   => $price,
                    'paid_amount'    => $invStatus === 'paid' ? $price : 0,
                    'status'         => $invStatus,
                    'is_manual'      => false,
                    'paid_at'        => $invStatus === 'paid' ? $periodStart->copy()->addDays(($i % 9) + 1) : null,
                ]
            );

            // ── Payment untuk invoice lunas ─────────────────────────────────────
            if ($invStatus === 'paid') {
                Payment::updateOrCreate(
                    ['payment_number' => 'PAY' . $now->format('Ym') . str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT)],
                    [
                        'invoice_id'  => $invoice->id,
                        'customer_id' => $customer->id,
                        'amount'      => $price,
                        'method'      => ['cash', 'transfer', 'midtrans'][$i % 3],
                        'paid_at'     => $invoice->paid_at,
                    ]
                );
            }
        }

        $this->command->info("DemoSeeder selesai: {$created} pelanggan + paket + invoice + pembayaran contoh.");
    }
}
