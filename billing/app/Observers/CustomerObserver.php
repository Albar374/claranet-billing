<?php

namespace App\Observers;

use App\Models\Customer;
use App\Services\MikrotikService;
use App\Services\RadiusService;
use Illuminate\Support\Facades\Log;

/**
 * Dua tugas saat pelanggan berubah:
 *  1) DUAL-WRITE RADIUS: setiap TAMBAH/EDIT pelanggan PPPoE (admin & reseller), langsung
 *     tulis secret ke RADIUS (radcheck + radusergroup ber-scope reseller). Lihat syncCustomer.
 *  2) Komentar PPPoE MikroTik: bila customer_id/nama/zona berubah, sesuaikan comment
 *     /ppp/secret ("ID - Nama - Zona") tanpa sync penuh.
 */
class CustomerObserver
{
    /** Pelanggan baru → langsung tulis secret ke RADIUS sesuai paket. */
    public function created(Customer $customer): void
    {
        app(RadiusService::class)->syncCustomer($customer);
    }

    public function updated(Customer $customer): void
    {
        // === DUAL-WRITE RADIUS (admin & reseller) ===
        // Bila username/password/paket berubah → segarkan secret di RADIUS.
        if ($customer->wasChanged(['pppoe_username', 'pppoe_password', 'package_id'])) {
            $radius = app(RadiusService::class);
            // Username berubah → hapus jejak username LAMA dulu (cegah orphan).
            if ($customer->wasChanged('pppoe_username')) {
                $radius->deleteUserByUsername($customer->getOriginal('pppoe_username'));
            }
            $radius->syncCustomer($customer);
            // Perubahan PPPoE (username/password/paket) hanya berlaku pd auth berikutnya →
            // putus sesi aktif supaya CPE redial & langsung pakai kredensial/profil baru.
            if (!empty($customer->pppoe_username)) {
                try { $radius->disconnectUser($customer->pppoe_username, $customer); } catch (\Throwable $e) {}
            }
            // Username berubah: sesi lama memakai username LAMA → putus itu juga.
            if ($customer->wasChanged('pppoe_username')) {
                $old = $customer->getOriginal('pppoe_username');
                if (!empty($old)) { try { $radius->disconnectUser($old, $customer); } catch (\Throwable $e) {} }
            }
        }

        // === Komentar PPPoE MikroTik ===
        if (!$customer->wasChanged(['customer_id', 'name', 'zone_id'])) return;
        if (empty($customer->pppoe_username) || empty($customer->mikrotik_device_id)) return;

        try {
            $device = $customer->mikrotikDevice;
            if (!$device || !$device->is_active) return;

            $customer->loadMissing('zone');
            $service = new MikrotikService();
            if ($service->connect($device)) {
                $service->updatePppoeSecretComment($customer->pppoe_username, $customer->pppoeComment());
                $service->disconnect();
            }
        } catch (\Throwable $e) {
            Log::warning('[CustomerObserver] gagal update comment PPPoE cust=' . $customer->id . ': ' . $e->getMessage());
        }
    }

    /** Pelanggan dihapus → bersihkan jejak secret di RADIUS (cegah masih bisa login). */
    public function deleted(Customer $customer): void
    {
        if (!empty($customer->pppoe_username)) {
            app(RadiusService::class)->deleteUserByUsername($customer->pppoe_username);
        }
    }
}
